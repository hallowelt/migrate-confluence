<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMText;
use DOMXPath;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use RuntimeException;

/**
 * Renders Confluence HTML macro bodies through the MediaWiki Widgets extension.
 */
class HTML implements IProcessor, IUsesPlaceholder {

	use ConversionHelper;

	public const MACRO_NAME = 'html';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	public const REQUIRED_EXTENSIONS = [ 'Widgets', 'SyntaxHighlight' ];

	/**
	 * We use a template for conversion because raw html in a mediawiki widget
	 * can be problematic and unwanted. In the template the user can decide
	 * if it should be shown as widget or if it should be rendered as syntaxhighlight.
	 * As default it should be rendered as syntaxhightlight.
	 * But we add the Widget:HTML as well to the default pages.
	 */
	public function __construct( private ConversionContext $context ) {
	}

	/** @inheritDoc */
	public function process( DOMDocument $dom ): void {
		$xpath = new DOMXPath( $dom );
		$macros = [];
		foreach ( $xpath->query( '//*[local-name()="macro" or local-name()="structured-macro"]' ) as $node ) {
			if ( $node instanceof DOMElement && $node->getAttribute( 'ac:name' ) === self::MACRO_NAME ) {
				$macros[] = $node;
			}
		}

		foreach ( $macros as $macro ) {
			if ( $macro->parentNode === null ) {
				continue;
			}

			$html = $this->getBodyContent( $macro );
			if ( $html === null ) {
				$replacement = $this->getCategoryBrokenMacro( self::MACRO_NAME );
			} else {
				$this->context->writer->registerDefaultPage(
					$this->context->spaceId,
					'HTML',
					'Widget'
				);
				$this->context->writer->registerDefaultPage(
					$this->context->spaceId,
					'HTML'
				);
				$widget = '{{HTML|html=' . $this->maskTemplateSyntax( $html ) . '}}';
				$nextSibling = $macro->nextSibling;
				while ( $nextSibling instanceof DOMText && trim( $nextSibling->textContent ) === '' ) {
					$nextSibling = $nextSibling->nextSibling;
				}
				if (
					$nextSibling instanceof DOMElement
					&& in_array( $nextSibling->localName, [ 'macro', 'structured-macro' ], true )
					&& $nextSibling->getAttribute( 'ac:name' ) === self::MACRO_NAME
				) {
					$widget .= "\n\n";
				}
				$replacement = $this->context->placeholderManager->getPlaceholder(
					$widget
				);
			}

			$macro->parentNode->replaceChild(
				$this->createTextNode( $dom, $replacement, __METHOD__ ),
				$macro
			);
		}
	}

	/**
	 * Collects the direct plain-text or rich-text macro body without losing markup.
	 */
	private function getBodyContent( DOMElement $macro ): ?string {
		$body = '';
		$hasBody = false;
		foreach ( $macro->childNodes as $child ) {
			if ( !$child instanceof DOMElement ) {
				continue;
			}

			if ( $child->localName === 'plain-text-body' ) {
				$body .= $child->textContent;
				$hasBody = true;
			} elseif ( $child->localName === 'rich-text-body' ) {
				$hasBody = true;
				foreach ( $child->childNodes as $bodyNode ) {
					$serializedNode = $macro->ownerDocument->saveXML( $bodyNode );
					if ( $serializedNode === false ) {
						throw new RuntimeException( 'Unable to serialize HTML macro body.' );
					}
					$body .= $serializedNode;
				}
			}
		}

		return $hasBody ? $body : null;
	}

	/**
	 * Prevents template syntax in the HTML from changing the widget call's arguments.
	 */
	private function maskTemplateSyntax( string $html ): string {
		$html = preg_replace( '/([{}])(?=\1)/', '$1 ', $html );
		if ( $html === null ) {
			throw new RuntimeException( 'Unable to mask template syntax in HTML macro body.' );
		}

		return str_replace( [ '|', '=' ], [ '{{!}}', '{{=}}' ], $html );
	}
}
