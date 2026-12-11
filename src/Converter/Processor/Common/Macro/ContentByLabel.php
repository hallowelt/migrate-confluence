<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\CQLParser\DplCQLParser;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class ContentByLabel extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'contentbylabel';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'DynamicPageList3' ];

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$paramNodes = [];
		foreach ( $node->childNodes as $childNode ) {
			if ( $childNode->nodeName === 'ac:parameter' ) {
				$paramNodes[] = $childNode;
			}
		}

		$params = [];
		foreach ( $paramNodes as $paramNode ) {
			if ( $paramNode instanceof DOMElement === false ) {
				continue;
			}

			if ( !$paramNode->hasAttributes() ) {
				continue;
			}

			$name = $paramNode->getAttribute( 'ac:name' );
			if ( $name === 'page' ) {
				$params[$name] = $this->context->wikiPageTitle;
				continue;
			}

			$params[$name] = trim( (string)$paramNode->nodeValue );
		}

		if ( isset( $params['labels' ] ) ) {
			$value = $params['labels' ];
			$values = explode( ',', $value );
			$vals = [];
			foreach ( $values as $val ) {
				if ( strpos( $val, '+' ) === 0 || strpos( $val, '-' ) === 0 ) {
					// "+" or "-" is sometimes added to label
					$val = substr( $val, 1 );
				}
				$val = ucfirst( $val );
				$vals[] = $val;
			}
			$params['labels'] = implode( ', ', $vals );
		}

		$cqlError = false;
		if ( isset( $params['cql'] ) ) {
			$params['conditions'] = $this->getConditionsForCQL( $params['cql'] );
			if ( $params['conditions'] === '' ) {
				$cqlError = true;
			}
		}

		$templateParams = '';
		foreach ( $params as $key => $value ) {
			$templateParams .= "|$key=$value\n";
		}

		if ( empty( $params ) || $cqlError === true ) {
			$textNode = $this->createTextNode(
				$node->ownerDocument,
				$this->getBrokenMacroCategory(),
				__METHOD__
			);
		} else {
			// https://github.com/JeroenDeDauw/SubPageList/blob/master/doc/USAGE.md
			$textNode = $this->createTextNode(
				$node->ownerDocument,
				"{{ContentByLabel\n$templateParams}}",
				__METHOD__
			);
		}

		$node->parentNode->replaceChild( $textNode, $node );

		$this->context->writer->registerDefaultPage(
			$this->context->spaceId,
			'ContentByLabel'
		);
	}

	/**
	 * @param string $cql
	 * @return string
	 */
	private function getConditionsForCQL( string $cql ): string {
		$cqlParser = new DplCQLParser();
		$conditions = $cqlParser->parse( $cql );

		return $conditions;
	}
}
