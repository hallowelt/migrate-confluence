<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMException;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Align implements IProcessor {

	public const MACRO_NAME = 'align';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	/**
	 * @inheritDoc
	 */
	public function process( DOMDocument $dom ): void {
		$macrosTags = $dom->getElementsByTagName( 'macro' );

		$macros = [];
		foreach ( $macrosTags as $macrosTag ) {
			$macros[] = $macrosTag;
		}

		$macroName = static::MACRO_NAME;
		foreach ( $macros as $macro ) {
			if ( $macro->getAttribute( 'ac:name' ) === $macroName ) {
				$this->doProcessMacro( $macro );
			}
		}
	}

	/**
	 * @param DOMElement $node
	 *
	 * @return void
	 * @throws DOMException
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$macroName = $node->getAttribute( 'ac:name' );

		$macroReplacement = $node->ownerDocument->createElement( 'div' );

		$macroReplacement->setAttribute( 'class', "ac-macro-$macroName" );

		$macroParams = $this->getMacroParams( $node );
		if ( !empty( $macroParams ) ) {
			$macroReplacement->setAttribute( 'data-params', json_encode( $macroParams ) );
		}

		if ( isset( $macroParams['align'] ) ) {
			$style = 'text-align: ' . $macroParams['align'] . ';';
			$macroReplacement->setAttribute( 'style', $style );
		}

		$this->macroBody( $node, $macroReplacement );
		$node->parentNode->replaceChild( $macroReplacement, $node );
	}

	/**
	 * @param DOMElement $macro
	 * @return array
	 */
	private function getMacroParams( DOMElement $macro ): array {
		$params = [];
		foreach ( $macro->childNodes as $childNode ) {
			if ( $childNode->nodeName === 'ac:parameter' ) {
				if ( $childNode instanceof DOMElement === false ) {
					continue;
				}
				$paramName = $childNode->getAttribute( 'ac:name' );
				$params[$paramName] = $childNode->nodeValue;
			}
		}

		return $params;
	}

	/**
	 * @param DOMElement $macro
	 * @param DOMElement $macroReplacement
	 * @return void
	 */
	private function macroBody( DOMElement $macro, DOMElement $macroReplacement ): void {
		foreach ( $macro->childNodes as $childNode ) {
			if ( $childNode->nodeName === 'ac:rich-text-body' ) {
				foreach ( $childNode->childNodes as $node ) {
					$newNode = $node->cloneNode( true );
					$macroReplacement->appendChild( $newNode );
				}
			}
		}
	}
}
