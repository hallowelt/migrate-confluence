<?php

namespace HalloWelt\MigrateConfluence\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\IPostprocessor;

/**
 * When a wikitable is nested inside a template, every `|` in the table is
 * misinterpreted as a template-parameter separator.
 * This postprocessor replaces those pipe characters with `{{!}}` so that
 * MediaWiki renders them correctly.
 *
 * It runs while `###BREAK###` markers are still present (before they are
 * replaced with newlines in `postprocessWikiText`), because the body-parameter
 * boundary is identified by `|body = ###BREAK###` when a body parameter is
 * present.
 */
class EscapePipesInTemplateBody implements IPostprocessor {

	/**
	 * @inheritDoc
	 */
	public function postprocess( string $wikiText ): string {
		$offset = 0;
		$result = '';
		$len = strlen( $wikiText );

		$pos = strpos( $wikiText, '{{', $offset );
		while ( $pos !== false ) {
			$result .= substr( $wikiText, $offset, $pos - $offset );

			$closePos = $this->findMatchingClose( $wikiText, $pos, $len );
			if ( $closePos === -1 ) {
				$result .= substr( $wikiText, $pos );
				$offset = $len;
				break;
			}

			$templateContent = substr( $wikiText, $pos, $closePos + 2 - $pos );
			$result .= $this->processTemplate( $templateContent );
			$offset = $closePos + 2;
			$pos = strpos( $wikiText, '{{', $offset );
		}

		$result .= substr( $wikiText, $offset );
		return $result;
	}

	/**
	 * Walk forward from $start tracking `{{`/`}}` nesting depth and return the
	 * position of the matching `}}`, or -1 if not found.
	 */
	private function findMatchingClose( string $text, int $start, int $len ): int {
		$depth = 0;
		$i = $start;
		while ( $i < $len ) {
			if ( substr( $text, $i, 2 ) === '{{' ) {
				$depth++;
				$i += 2;
			} elseif ( $text[$i] === '}' ) {
				// A run of closing braces may be longer than 2, e.g. when a
				// wikitable's `|}` close is immediately followed by the
				// template's `}}` close (`|}}}`). An odd-length run starts
				// with a stray literal `}` that isn't part of any pair, so
				// pairs are matched against the tail of the run.
				$runStart = $i;
				$runLen = 0;
				while ( $i < $len && $text[$i] === '}' ) {
					$runLen++;
					$i++;
				}
				$pairStart = $runStart;
				if ( $runLen % 2 !== 0 ) {
					$pairStart++;
					$runLen--;
				}
				$pairs = intdiv( $runLen, 2 );
				for ( $p = 0; $p < $pairs; $p++ ) {
					$depth--;
					if ( $depth === 0 ) {
						return $pairStart + $p * 2;
					}
				}
			} else {
				$i++;
			}
		}
		return -1;
	}

	/**
	 * If the template contains a wikitable, escape the table's pipe characters
	 * with `{{!}}`.
	 */
	private function processTemplate( string $template ): string {
		// Locate the body parameter marker, with or without a real linebreak.
		if ( preg_match( '/\|body\s*=\s*###BREAK###\n?/s', $template, $matches, PREG_OFFSET_CAPTURE ) ) {
			$matchStart = $matches[0][1];
			$matchText = $matches[0][0];
			$markerEnd = $matchStart + strlen( $matchText );
			// Ensure the marker always reads `body =`, regardless of the original spacing.
			$normalizedMarker = preg_replace( '/body\s*=/', 'body =', $matchText, 1 );
			$before = substr( $template, 0, $matchStart ) . $normalizedMarker;
			$body = substr( $template, $markerEnd, strlen( $template ) - $markerEnd - 2 );
			if ( strpos( $body, '{|' ) === false ) {
				return $template;
			}

			return $before . $this->escapeWikitablePipes( $body ) . '}}';
		}

		$tableStart = strpos( $template, '{|' );
		if ( $tableStart === false ) {
			return $template;
		}

		return substr( $template, 0, $tableStart ) .
			$this->escapeWikitablePipes( substr( $template, $tableStart, strlen( $template ) - $tableStart - 2 ) ) .
			'}}';
	}

	/**
	 * Replace pipe characters that are part of wikitable syntax with `{{!}}`.
	 *
	 * Rules:
	 *  - `{|`  (table open) — becomes `{{{!}}`, on its own line; this relies only on the core
	 *    `{{!}}` magic word, as `{{(!}}` would need a template that is not defined.
	 *  - every other `|` that is not inside a `[[link]]` or nested `{{template}}`
	 *    (row sep, cell, caption, close, `||`, and the `attrs | content` cell
	 *    separator) — becomes `{{!}}`. Pipes inside links and nested templates are
	 *    protected by MediaWiki and stay untouched.
	 */
	private function escapeWikitablePipes( string $body ): string {
		$lines = explode( "\n", $body );
		$braceDepth = 0;
		$linkDepth = 0;
		foreach ( $lines as &$line ) {
			$out = '';
			$len = strlen( $line );
			for ( $i = 0; $i < $len; $i++ ) {
				$two = substr( $line, $i, 2 );
				if ( $two === '{|' && $braceDepth === 0 && $linkDepth === 0 ) {
					// MediaWiki only detects a table open at the start of a line, so a
					// nested table following a cell marker has to be moved to its own line.
					if ( trim( $out ) !== '' ) {
						$out = rtrim( $out, " \t" ) . "\n";
					}
					$out .= '{{{!}}';
					// `{{{!}}}` would be parsed as a `{{{parameter}}}` placeholder
					if ( ( $line[$i + 2] ?? '' ) === '}' ) {
						$out .= ' ';
					}
					$i++;
				} elseif ( $two === '{{' ) {
					$braceDepth++;
					$out .= $two;
					$i++;
				} elseif ( $two === '}}' && $braceDepth > 0 ) {
					$braceDepth--;
					$out .= $two;
					$i++;
				} elseif ( $two === '[[' ) {
					$linkDepth++;
					$out .= $two;
					$i++;
				} elseif ( $two === ']]' && $linkDepth > 0 ) {
					$linkDepth--;
					$out .= $two;
					$i++;
				} elseif ( $line[$i] === '|' && $braceDepth === 0 && $linkDepth === 0 ) {
					$out .= '{{!}}';
				} else {
					$out .= $line[$i];
				}
			}
			$line = $out;
		}
		return implode( "\n", $lines );
	}

}
