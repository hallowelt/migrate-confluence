<?php

namespace HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\IDomPreprocessor;

/**
 * Removes bold/italic wrappers that contain only line breaks or whitespace.
 *
 * Wikitext quotes around a bare <br /> render as stray apostrophes.
 * The content (the line breaks) is kept, only the formatting is dropped.
 */
class UnwrapEmptyEmphasis implements IDomPreprocessor {

	/** @var string[] */
	private const TAGS = [ 'strong', 'b', 'em', 'i' ];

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
		if ( trim( $element->textContent ) !== '' ) {
			return false;
		}
		foreach ( $element->getElementsByTagName( '*' ) as $descendant ) {
			if ( !in_array( $descendant->localName, [ 'br', 'span', ...self::TAGS ] ) ) {
				return false;
			}
		}
		return $element->getElementsByTagName( 'br' )->length > 0;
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
