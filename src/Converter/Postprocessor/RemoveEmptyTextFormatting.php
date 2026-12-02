<?php

namespace HalloWelt\MigrateConfluence\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\IPostprocessor;

/**
 * Drops bold/italic markup that wraps nothing visible (only whitespace, comments or category links).
 * MediaWiki removes category links before parsing quotes, so e.g. `''[[Category:X]]''` would
 * otherwise collapse to `''''` and render as a stray apostrophe with an empty bold element.
 */
class RemoveEmptyTextFormatting implements IPostprocessor {

	/**
	 * @inheritDoc
	 */
	public function postprocess( string $wikiText ): string {
		// The opener must follow whitespace or markup, so a closing `''` of a previous
		// italic span is never mistaken for an opener.
		$regEx = "#(?<!')(?<![^\s>|(}])('{5}|'{3}|'{2})(?!')"
			. "((?:\s|<!--.*?-->|\[\[Category:[^\]\n]*\]\])+)"
			. "\\1(?!')#s";

		$result = preg_replace( $regEx, '$2', $wikiText );
		return $result ?? $wikiText;
	}

}
