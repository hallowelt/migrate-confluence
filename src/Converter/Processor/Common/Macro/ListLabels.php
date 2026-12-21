<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\Sanitizer;

/**
 * Renders labels used in a Confluence space as links to wiki categories.
 *
 * https://confluence.atlassian.com/doc/labels-list-macro-180846844.html
 */
class ListLabels implements IProcessor {

	use ConversionHelper;

	public const MACRO_NAME = 'listlabels';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const DEFAULT_COUNT = 100;

	private const PARAMETER_NAMES = [ 'count', 'excludedLabels', 'spaceKey' ];

	/** Creates a processor for space-scoped label lookups. */
	public function __construct( private ConversionContext $context ) {
	}

	/** @inheritDoc */
	public function process( DOMDocument $dom ): void {
		$xpath = new DOMXPath( $dom );
		$macroNodes = [];
		foreach ( $xpath->query( '//*[local-name()="macro" or local-name()="structured-macro"]' ) as $node ) {
			if ( $node instanceof DOMElement && $node->getAttribute( 'ac:name' ) === self::MACRO_NAME ) {
				$macroNodes[] = $node;
			}
		}

		foreach ( $macroNodes as $macro ) {
			$this->convertMacro( $macro );
		}

		$this->convertInlineMarkup( $xpath );
	}

	/** Converts an XML macro element into its rendered label links. */
	private function convertMacro( DOMElement $macro ): void {
		if ( $macro->parentNode === null ) {
			return;
		}

		$this->context->writer->registerDefaultPage(
			$this->context->spaceId,
			'ListCategories'
		);

		$params = $this->extractMacroParams( $macro );
		$wikitext = $params === null ? null : $this->renderLabelList( $params );
		$macro->parentNode->replaceChild(
			$this->createTextNode(
				$macro->ownerDocument,
				$wikitext ?? $this->getCategoryBrokenMacro( self::MACRO_NAME ),
				__METHOD__
			),
			$macro
		);
	}

	/** Converts inline wiki-markup forms of the macro. */
	private function convertInlineMarkup( DOMXPath $xpath ): void {
		foreach ( $xpath->query( '//text()[contains(., "{listlabels")]' ) as $textNode ) {
			$original = (string)$textNode->nodeValue;
			$rewritten = preg_replace_callback(
				'/\{listlabels(?::([^}]*))?\}/',
				function ( array $matches ): string {
					$params = $this->parseInlineParams( $matches[1] ?? '' );
					$wikitext = $params === null ? null : $this->renderLabelList( $params );
					return $wikitext ?? $this->getCategoryBrokenMacro( self::MACRO_NAME );
				},
				$original
			);
			if ( $rewritten !== null ) {
				$textNode->nodeValue = $rewritten;
			}
		}
	}

	/**
	 * Reads the supported parameters from an XML macro element.
	 *
	 * @param DOMElement $macro Macro element to inspect.
	 * @return array<string, string>|null
	 */
	private function extractMacroParams( DOMElement $macro ): ?array {
		$params = [];
		foreach ( $macro->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) || $child->localName !== 'parameter' ) {
				continue;
			}

			$name = $child->getAttribute( 'ac:name' );
			$value = trim( $child->textContent );
			if ( $name === 'spaceKey' ) {
				foreach ( $child->childNodes as $spaceNode ) {
					if ( $spaceNode instanceof DOMElement && $spaceNode->localName === 'space' ) {
						$spaceKey = $spaceNode->getAttribute( 'ri:space-key' );
						if ( $spaceKey !== '' ) {
							$value = $spaceKey;
							break;
						}
					}
				}
			}

			if ( !$this->addParam( $params, $name, $value ) ) {
				return null;
			}
		}

		return $params;
	}

	/**
	 * Parses the parameters in inline wiki markup.
	 *
	 * @return array<string, string>|null
	 */
	private function parseInlineParams( string $value ): ?array {
		$params = [];
		if ( trim( $value ) === '' ) {
			return $params;
		}

		foreach ( explode( '|', $value ) as $pair ) {
			if ( trim( $pair ) === '' ) {
				continue;
			}
			if ( !str_contains( $pair, '=' ) ) {
				return null;
			}

			[ $name, $paramValue ] = explode( '=', $pair, 2 );
			if ( !$this->addParam( $params, trim( $name ), trim( $paramValue ) ) ) {
				return null;
			}
		}

		return $params;
	}

	/**
	 * Adds one supported parameter, rejecting unknown and duplicate names.
	 *
	 * @param array<string, string> &$params
	 * @param string $name
	 * @param string $value
	 * @return bool
	 */
	private function addParam( array &$params, string $name, string $value ): bool {
		if (
			!in_array( $name, self::PARAMETER_NAMES, true )
			|| array_key_exists( $name, $params )
		) {
			return false;
		}

		$params[$name] = $value;
		return true;
	}

	/**
	 * Builds a template invocation containing the selected category names.
	 *
	 * @param array<string, string> $params Validated macro parameters.
	 * @return string|null Rendered links, or null when the macro cannot be resolved.
	 */
	private function renderLabelList( array $params ): ?string {
		$countValue = $params['count'] ?? '';
		if ( $countValue === '' ) {
			$count = self::DEFAULT_COUNT;
		} elseif ( preg_match( '/^[0-9]+$/', $countValue ) === 1 ) {
			$count = (int)$countValue;
		} else {
			return null;
		}

		$spaceKey = trim( $params['spaceKey'] ?? '' );
		$spaceId = $spaceKey === ''
			? $this->context->spaceId
			: $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
		if ( $spaceId === null ) {
			return null;
		}

		$excludedLabels = array_map(
			'mb_strtolower',
			array_filter(
				array_map( 'trim', explode( ',', $params['excludedLabels'] ?? '' ) ),
				static fn ( string $label ): bool => $label !== ''
			)
		);
		$excluded = array_fill_keys( $excludedLabels, true );
		$labels = $this->context->dataLookup->getCategoryLabelsForSpaceIds( [ $spaceId ] );
		$labels = array_values( array_filter(
			$labels,
			static fn ( string $label ): bool => !isset( $excluded[mb_strtolower( $label )] )
		) );
		usort(
			$labels,
			static fn ( string $left, string $right ): int =>
				strnatcasecmp( $left, $right ) ?: strcmp( $left, $right )
		);

		$categories = [];
		foreach ( array_slice( $labels, 0, $count ) as $label ) {
			$category = Sanitizer::sanitizeCategory( $label );
			if ( $category === '' ) {
				return null;
			}
			$categories[] = $category;
		}

		if ( $categories === [] ) {
			return '';
		}

		return '{{ListCategories|' . implode( '{{!}}', $categories ) . '}}';
	}
}
