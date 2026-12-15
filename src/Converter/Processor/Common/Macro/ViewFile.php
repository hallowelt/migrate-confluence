<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MediaWiki\Lib\WikiText\Template;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\FilenameResolver;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class ViewFile extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'view-file';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$params = $this->readParams( $node );

		// No ri:filename attribute at all — macro is genuinely broken.
		if ( !isset( $params['_riFilename'] ) ) {
			$node->parentNode->replaceChild(
				$this->createTextNode(
					$node->ownerDocument,
					$this->getBrokenMacroCategory(),
					__METHOD__
				),
				$node
			);
			return;
		}

		unset( $params['_riFilename'] );

		$filenameResolver = new FilenameResolver(
			$this->context->dataLookup,
			$this->context->migrationConfig
		);
		[ 'title' => $targetFilename, 'isBroken' => $isBrokenLink ] =
			$filenameResolver->resolveAttachment(
				$params['_riNode'],
				$this->context->spaceId,
				$this->context->confluencePageTitle
			);
		unset( $params['_riNode'] );

		// Insert filename first so the template renders params in the expected order.
		$params = array_merge( [ 'filename' => $targetFilename ], $params );

		$wikitextTemplate = new Template( $this->getWikiTextTemplateName(), $params );
		$wikitextTemplate->setRenderFormatted( false );
		$text = $wikitextTemplate->render();
		if ( $isBrokenLink ) {
			$text .= $this->getCategoryBroken( 'attachment_link' );
		}

		$node->parentNode->replaceChild(
			$this->createTextNode( $node->ownerDocument, $text, __METHOD__ ),
			$node
		);

		$this->context->writer->registerDefaultPage(
			$this->context->spaceId,
			$this->getWikiTextTemplateName()
		);
	}

	/**
	 * @return string
	 */
	protected function getWikiTextTemplateName(): string {
		return 'ViewFile';
	}

	/**
	 * @param DOMElement $node
	 * @return array
	 */
	protected function readParams( DOMElement $node ): array {
		$params = [];
		foreach ( $node->childNodes as $childNode ) {
			if ( $childNode->nodeName === 'ac:parameter' ) {
				if ( $childNode instanceof DOMElement === false ) {
					continue;
				}
				$paramName = $childNode->getAttribute( 'ac:name' );
				if ( $paramName === 'name' ) {
					foreach ( $childNode->childNodes as $attachmentNode ) {
						if ( $attachmentNode instanceof DOMElement === false ) {
							continue;
						}
						if ( $attachmentNode->nodeName === 'ri:attachment' ) {
							if ( $attachmentNode->hasAttribute( 'ri:filename' ) ) {
								$params['_riFilename'] = $attachmentNode->getAttribute( 'ri:filename' );
							}
							$params['_riNode'] = $attachmentNode;
							if ( $attachmentNode->hasAttribute( 'ri:version-at-save' ) ) {
								$params['version-at-save'] = $attachmentNode
									->getAttribute( 'ri:version-at-save' );
							}
						}
					}
				} else {
					$paramValue = $childNode->nodeValue;
					$params[$paramName] = $paramValue;
				}
			}
		}
		return $params;
	}
}
