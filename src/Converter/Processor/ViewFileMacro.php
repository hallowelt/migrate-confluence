<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor;

use DOMElement;
use HalloWelt\MediaWiki\Lib\WikiText\Template;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\FilenameResolver;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class ViewFileMacro extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'view-file';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	/**
	 * @param IConverterDataWriter $writer
	 * @param DBConversionDataLookup $dataLookup
	 * @param int $currentSpaceId
	 * @param string $rawPageTitle
	 * @param MigrationConfig $migrationConfig
	 */
	public function __construct(
		protected IConverterDataWriter $writer,
		protected DBConversionDataLookup $dataLookup,
		protected int $currentSpaceId,
		protected string $rawPageTitle,
		protected MigrationConfig $migrationConfig ) {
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

		$riFilename = $params['_riFilename'];
		unset( $params['_riFilename'] );

		// The attachment may live on another page (and space) than the current one.
		$spaceId = $this->currentSpaceId;
		$pageTitle = $params['_riPageTitle'] ?? $this->rawPageTitle;
		if ( isset( $params['_riSpaceKey'] ) ) {
			$spaceId = $this->dataLookup->getSpaceIdFromSpaceKey( $params['_riSpaceKey'] ) ?? $spaceId;
		}
		unset( $params['_riPageTitle'], $params['_riSpaceKey'] );

		$filenameResolver = new FilenameResolver( $this->dataLookup, $this->migrationConfig );
		[ 'title' => $targetFilename, 'isBroken' => $isBrokenLink ] =
			$filenameResolver->resolve( $spaceId, $pageTitle, $riFilename );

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

		$this->writer->registerDefaultPage(
			$this->currentSpaceId,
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
							$pageEl = $attachmentNode->getElementsByTagName( 'page' )->item( 0 );
							if ( $pageEl instanceof DOMElement ) {
								if ( $pageEl->getAttribute( 'ri:content-title' ) !== '' ) {
									$params['_riPageTitle'] = $pageEl->getAttribute( 'ri:content-title' );
								}
								if ( $pageEl->getAttribute( 'ri:space-key' ) !== '' ) {
									$params['_riSpaceKey'] = $pageEl->getAttribute( 'ri:space-key' );
								}
							}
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
