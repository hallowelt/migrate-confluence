<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use Exception;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Class is named IncludeMacro because Include is a reserved keyword in PHP and cannot be used as a class name.
 */
class IncludeMacro extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'include';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private bool $isBroken;

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 * @throws Exception
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$this->isBroken = false;
		$replacement = '';

		$wikiTitle = $this->getWikiPageTitle( $node );
		if ( !$wikiTitle ) {
			$this->isBroken = true;
		} else {
			$replacement = "{{:" . $wikiTitle . "}}";
		}

		if ( $this->isBroken ) {
			$replacement .= $this->getCategoryBrokenMacro( 'Include' );
		}

		$node->parentNode->replaceChild( $this->createTextNode(
			$node->ownerDocument,
			$replacement,
			__METHOD__
		), $node );
	}

	/**
	 * @throws Exception
	 */
	private function getWikiPageTitle( DOMElement $node ): ?string {
		$pageEl = $node->getElementsByTagName( 'page' )->item( 0 );
		if ( $pageEl === null ) {
			return null;
		}

		$targetSpaceId = $this->context->spaceId;
		$spaceKey = $pageEl->getAttribute( 'ri:space-key' );
		if ( $spaceKey !== '' ) {
			$targetSpaceId = $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey ) ?? 0;
		}

		$targetPageName = $pageEl->getAttribute( 'ri:content-title' );

		$wikiTitle = $this->context->dataLookup->getWikiPageTitleForLink(
			$this->context->spaceId,
			$targetSpaceId,
			$targetPageName
		);

		if ( $wikiTitle ) {
			return $wikiTitle;
		}

		// Fallback to confluence page key
		$this->isBroken = true;
		if ( empty( $spaceKey ) ) {
			return $this->getConfluencePageKeyFromSpaceId( $targetSpaceId, $targetPageName );
		}

		return $this->getConfluencePageKeyFromSpaceKey( $spaceKey, $targetPageName );
	}
}
