<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\Excerpt;
use LogicException;
use SplObjectStorage;

/** Assigns distinct names to unnamed excerpts in document order. */
final class ExcerptNames {

	/** @var SplObjectStorage<DOMElement, string> */
	private SplObjectStorage $names;

	private string $markerAttribute = 'data-migrate-excerpt-id';

	/** @var array<string, string> */
	private array $namesByMarker = [];

	public function __construct( DOMDocument $dom ) {
		$this->names = new SplObjectStorage();
		$elements = $dom->getElementsByTagName( '*' );
		$suffix = 0;
		do {
			$conflict = false;
			foreach ( $elements as $element ) {
				if ( $element->hasAttribute( $this->markerAttribute ) ) {
					$conflict = true;
					$this->markerAttribute = 'data-migrate-excerpt-id-' . ++$suffix;
					break;
				}
			}
		} while ( $conflict );
		$macros = [];
		$usedNames = [];

		foreach ( $dom->getElementsByTagName( 'structured-macro' ) as $macro ) {
			if ( !in_array( $macro->getAttribute( 'ac:name' ), [ 'excerpt', 'table-excerpt' ], true ) ) {
				continue;
			}
			$name = '';
			foreach ( $macro->childNodes as $child ) {
				if ( $child instanceof DOMElement && $child->nodeName === 'ac:parameter'
					&& $child->getAttribute( 'ac:name' ) === 'name'
				) {
					$name = trim( $child->textContent );
				}
			}
			$macros[] = [ $macro, $name ];
			if ( !empty( $name ) ) {
				$usedNames[$name] = true;
			}
		}

		$count = 0;
		foreach ( $macros as $index => [ $macro, $name ] ) {
			if ( empty( $name ) ) {
				do {
					$name = Excerpt::EXCERPT_NAME_FALLBACK_PREFIX . $count++;
				} while ( isset( $usedNames[$name] ) );
				$usedNames[$name] = true;
				// Task-list conversion clones nodes before macro conversion.
				$marker = (string)$index;
				$macro->setAttribute( $this->markerAttribute, $marker );
				$this->namesByMarker[$marker] = $name;
			}
			$this->names[$macro] = $name;
		}
	}

	/** Returns the assigned name for an excerpt in the original document. */
	public function getName( DOMElement $macro ): string {
		if ( $this->names->offsetExists( $macro ) ) {
			return $this->names[$macro];
		}
		$marker = $macro->getAttribute( $this->markerAttribute );
		if ( $macro->hasAttribute( $this->markerAttribute ) && isset( $this->namesByMarker[$marker] ) ) {
			return $this->namesByMarker[$marker];
		}
		throw new LogicException( 'Excerpt was not present when names were assigned.' );
	}
}
