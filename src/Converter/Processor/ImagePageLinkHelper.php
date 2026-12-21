<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;

class ImagePageLinkHelper {

	use ConversionHelper;

	/**
	 * @var int
	 */
	protected int $spaceId;

	/**
	 * @var string
	 */
	protected string $confluencePageTitle;

	/**
	 * @var bool
	 */
	private bool $isBrokenLink = false;

	/** @var string */
	private string $spaceKey = '';

	public function __construct( protected ConversionContext $context ) {
		$this->spaceId = $this->context->spaceId;
		$this->confluencePageTitle = $this->context->confluencePageTitle;
	}

	/**
	 * @param DOMElement $node
	 * @return string
	 */
	public function getLinkTarget( DOMElement $node ): string {
		if ( $node->nodeName === 'ac:link' ) {
			$page = $node->getElementsByTagName( 'page' )->item( 0 );

			if ( $page instanceof DOMElement ) {
				$this->confluencePageTitle = $page->getAttribute( 'ri:content-title' );
				$this->spaceId = $this->ensureSpaceId( $page );
			}

			$targetTitle = $this->context->dataLookup->getWikiPageTitleForLink(
				$this->context->spaceId,
				$this->spaceId,
				$this->confluencePageTitle
			);
			if ( $targetTitle !== null ) {
				return $targetTitle;
			}
			$this->isBrokenLink = true;
			// If not in migration data, save some info for manual post migration work
			return $this->generateConfluenceKey( $this->spaceId, $this->confluencePageTitle );
		}

		return '';
	}

	/**
	 * @return bool
	 */
	public function isBrokenLink(): bool {
		return $this->isBrokenLink;
	}

	/**
	 * @param DOMElement $node
	 * @return int
	 */
	private function ensureSpaceId( DOMElement $node ): int {
		$spaceId = $this->spaceId;
		$this->spaceKey = $node->getAttribute( 'ri:space-key' );
		if ( !empty( $this->spaceKey ) ) {
			$spaceId = $this->context->dataLookup->getSpaceIdFromSpaceKey( $this->spaceKey ) ?? 0;
			// TODO: Log if spaceId is null, but we should be able to
			// resolve the filename without spaceId as well, so we can continue processing
		} else {
			$this->spaceKey = $this->context->dataLookup->getSpaceKeyFromSpaceId( $spaceId );
		}

		return $spaceId;
	}

	/**
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return string
	 */
	private function generateConfluenceKey( int $spaceId, string $rawPageTitle ): string {
		if ( !empty( $this->spaceKey ) ) {
			return $this->getConfluencePageKeyFromSpaceKey( $this->spaceKey, $rawPageTitle );
		}
		return $this->getConfluencePageKeyFromSpaceId( $spaceId, $rawPageTitle );
	}
}
