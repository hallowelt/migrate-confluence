<?php

namespace HalloWelt\MigrateConfluence\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\IPostprocessor;

class FixMultilineTable implements IPostprocessor {

	/** @var string[] */
	private const BLOCK_CHARS = [ '*', '#', ':', ';', '=' ];

	/**
	 * @inheritDoc
	 */
	public function postprocess( string $wikiText ): string {
		$processedWikiText = $wikiText;

		do {
			$previousWikiText = $processedWikiText;
			$processedWikiText = '';
			$offset = 0;
			foreach ( $this->findOutermostTables( $previousWikiText ) as [ $start, $end ] ) {
				$processedWikiText .= substr( $previousWikiText, $offset, $start - $offset );
				$processedWikiText .= $this->normalizeTable( substr( $previousWikiText, $start, $end - $start ) );
				$offset = $end;
			}
			$processedWikiText .= substr( $previousWikiText, $offset );
		} while ( $processedWikiText !== $previousWikiText );

		return $processedWikiText;
	}

	/**
	 * Finds the outermost balanced `{|` ... `|}` spans without recursion, which
	 * would exhaust the PCRE stack on large tables and silently skip them.
	 *
	 * @param string $wikiText
	 * @return array[] List of [ start, end ) byte offsets, ordered by start
	 */
	private function findOutermostTables( string $wikiText ): array {
		preg_match_all( '/\{\||\|\}/', $wikiText, $matches, PREG_OFFSET_CAPTURE );

		$openStarts = [];
		$closed = [];
		foreach ( $matches[0] as [ $token, $pos ] ) {
			if ( $token === '{|' ) {
				$openStarts[] = $pos;
			} elseif ( $openStarts ) {
				$closed[] = [ array_pop( $openStarts ), $pos + 2 ];
			}
		}

		// Tables nested in another closed table are handled as part of it. Unclosed
		// opens are ignored, but tables closed inside them are still kept.
		usort( $closed, static fn ( array $a, array $b ): int => $a[0] <=> $b[0] );
		$outermost = [];
		$lastEnd = 0;
		foreach ( $closed as [ $start, $end ] ) {
			if ( $start >= $lastEnd ) {
				$outermost[] = [ $start, $end ];
				$lastEnd = $end;
			}
		}
		return $outermost;
	}

	private function normalizeTable( string $tableText ): string {
		$blockCharsRegex = '[' . preg_quote( implode( '', self::BLOCK_CHARS ), '/' ) . ']';

		// Remove blank lines between table rows and cells
		$tableText = preg_replace( '#(^\|-[^\n]*\R)(?:[\s\t]*\R)+(?=^\|-[^\n]*$)#mu', '$1', $tableText );
		$tableText = preg_replace( '#(^![^\n]*\R)(?:[\s\t]*\R)+(?=^![^\n]*$)#mu', '$1', $tableText );
		$tableText = preg_replace( '#(^\|[^\n]*\R)(?:[\s\t]*\R)+(?=^\|[^\n]*$)#mu', '$1', $tableText );

		// Force nested tables to start on a new line
		$tableText = preg_replace( '/^(\h*[|!][^\n]*?)\h+(\{\|)/mu', "$1\n$2", $tableText );

		// Pandoc splits a styled cell that contains block-level content (e.g. <h5>)
		// into a bare cell marker on its own line followed by the attributes+content:
		//   |
		//   style="text-align: left;"|
		//===== heading =====
		// MediaWiki requires both on one line but not the cell content:
		//   | style="text-align: left;"|
		//   ===== heading =====
		$tableText = preg_replace(
			'/^([|!])[\s\t]*\n([\w][\w:-]*[\s\t]*=)/mu',
			'$1 $2',
			$tableText
		);

		// Force cell content starting with block chars to a new line
		$tableText = preg_replace(
			'/^([|!])\h+(' . $blockCharsRegex . '.*)$/mu',
			"$1\n$2",
			$tableText
		);
		$tableText = preg_replace(
			'/^([|!]\h*[^\n]*?[|!])\h+(' . $blockCharsRegex . '.*)$/mu',
			"$1\n$2",
			$tableText
		);

		return $tableText;
	}

}
