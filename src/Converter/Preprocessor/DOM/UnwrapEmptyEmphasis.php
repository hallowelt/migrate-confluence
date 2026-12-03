<?php

namespace HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\IDomPreprocessor;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

/**
 * Removes bold/italic wrappers that contain only line breaks, whitespace or
 * invisible broken-macro output (hidden comment and broken-macro category).
 *
 * Wikitext quotes around such content render as stray apostrophes.
 * The content is kept, only the formatting is dropped.
 */
class UnwrapEmptyEmphasis implements IDomPreprocessor {

	/** @var string[] */
	private const TAGS = [ 'strong', 'b', 'em', 'i' ];

	/**
	 * @param PlaceholderManager|null $placeholderManager Needed to recognize placeholders of
	 *  hidden comments; without it only line breaks are considered.
	 */
	public function __construct(
		private readonly ?PlaceholderManager $placeholderManager = null
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function preprocess( DOMDocument $dom ): void {
		$elements = [];
		foreach ( self::TAGS as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $element ) {
				$elements[] = $element;
			}
		}

		foreach ( $elements as $element ) {
			if ( $element->parentNode !== null && $this->hasOnlyBreaks( $element ) ) {
				$this->unwrap( $element );
			}
		}
	}

	/**
	 * @param DOMElement $element
	 * @return bool
	 */
	private function hasOnlyBreaks( DOMElement $element ): bool {
		$text = $element->textContent;
		$hidden = 0;
		if ( $this->placeholderManager !== null ) {
			$text = preg_replace_callback(
				'/convert:placeholder=\d+/',
				function ( array $matches ) use ( &$hidden ) {
					$original = $this->placeholderManager->getOriginal( $matches[0] );
					if ( $original === null || !str_starts_with( $original, '<!--' ) ) {
						return $matches[0];
					}
					$hidden++;
					return '';
				},
				$text
			);
			$text = preg_replace( '/\[\[Category:Broken_[^\]\n]*\]\]/', '', $text, -1, $categories );
			$hidden += $categories;
		}
		if ( trim( $text ) !== '' ) {
			return false;
		}
		foreach ( $element->getElementsByTagName( '*' ) as $descendant ) {
			if ( !in_array( $descendant->localName, [ 'br', 'span', ...self::TAGS ] ) ) {
				return false;
			}
		}
		return $hidden > 0 || $element->getElementsByTagName( 'br' )->length > 0;
	}

	/**
	 * @param DOMElement $element
	 * @return void
	 */
	private function unwrap( DOMElement $element ): void {
		$parent = $element->parentNode;
		while ( $element->firstChild ) {
			$parent->insertBefore( $element->firstChild, $element );
		}
		$parent->removeChild( $element );
	}
}
