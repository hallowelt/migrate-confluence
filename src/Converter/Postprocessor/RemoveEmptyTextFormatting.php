<?php

namespace HalloWelt\MigrateConfluence\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\IPostprocessor;

/**
 * Drops bold/italic markup that wraps nothing visible (only whitespace, line breaks, span tags,
 * comments or category links).
 * MediaWiki removes comments and category links before parsing quotes, so e.g. `''[[Category:X]]''`
 * would otherwise collapse to `''''` and render as a stray apostrophe with an empty bold element.
 * A bare `''<br />''` renders stray apostrophes as well.
 */
class RemoveEmptyTextFormatting implements IPostprocessor {

	/**
	 * @inheritDoc
	 */
	public function postprocess( string $wikiText ): string {
		// The opener must follow whitespace or markup, so a closing `''` of a previous
		// italic span is never mistaken for an opener.
		$regEx = "#(?<!')(?<![^\s>|(}])('{5}|'{3}|'{2})(?!')"
			. "((?:\s|<br\s*/?>|</?span[^>]*>|<!--.*?-->|\[\[Category:[^\]\n]*\]\])+)"
			. "\\1(?!')#s";

		// Nested formatting is unwrapped from the inside out, one level per pass.
		for ( $i = 0; $i < 5; $i++ ) {
			$result = preg_replace( $regEx, '$2', $wikiText );
			if ( $result === null || $result === $wikiText ) {
				break;
			}
			$wikiText = $result;
		}
		return $wikiText;
	}

}
