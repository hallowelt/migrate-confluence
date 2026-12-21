<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use DOMException;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Unfortunately `pandoc` eats <syntaxhighlight> tags.
 * Therefore we preserve the information in the DOM and restore it in the post processing.
 *
 * @see HalloWelt\MigrateConfluence\Converter\Postprocessor\CodeMacro
 */
class Code extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'code';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'SyntaxHighlight' ];

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$replacementElement = $node->ownerDocument->createElement( 'syntaxhighlight' );
		$replacementElement->appendChild(
			$replacementElement->ownerDocument->createTextNode( '###CONTENT###' )
		);

		$this->processParamElements( $node, $replacementElement );
		/* HTML in syntaxhighlight must not be quoted, therefore we must embed any text verbatim */
		$plainTextContent = $this->processPlainTextBody( $node );
		$replacementSource = str_replace(
			'###CONTENT###',
			$plainTextContent,
			$replacementElement->ownerDocument->saveXML( $replacementElement, LIBXML_NOEMPTYTAG ) );
		$replacementSource .= $plainTextContent !== '' ?
			'' :
			$this->getCategoryBrokenMacro( 'code/empty' );

		$node->parentNode->replaceChild( $node->ownerDocument->createTextNode(
			$this->context->placeholderManager->getPlaceholder( $replacementSource ) ),
			$node );
	}

	/**
	 * @param DOMElement $node
	 * @param DOMElement $replacementNode
	 *
	 * @return void
	 * @throws DOMException
	 */
	private function processParamElements( DOMElement $node, DOMElement $replacementNode ): void {
		$paramEls = $node->getElementsByTagName( 'parameter' );
		foreach ( $paramEls as $paramEl ) {
			$paramName = $paramEl->getAttribute( 'ac:name' );

			if ( $paramName === 'language' ) {
				$replacementNode->setAttribute( 'lang', $paramEl->nodeValue );
			}

			if ( $paramName === 'collapse' ) {
				$replacementNode->setAttribute( 'data-collapse', $paramEl->nodeValue );
			}

			if ( $paramName === 'title' ) {
				$headingEl = $replacementNode->ownerDocument->createElement( 'h6' );
				$headingEl->appendChild(
					$this->createTextNode(
						$replacementNode->ownerDocument,
						$paramEl->nodeValue,
						__METHOD__
					)
				);
				$node->parentNode->insertBefore( $headingEl, $node );
			}
		}
	}

	/**
	 * @param DOMElement $node
	 * @return string the content
	 */
	private function processPlainTextBody( DOMElement $node ): string {
		$content = '';
		$plaintextEls = $node->getElementsByTagName( 'plain-text-body' );
		foreach ( $plaintextEls as $plaintextEl ) {
			$content .= $plaintextEl->nodeValue;
		}

		return $content;
	}
}
