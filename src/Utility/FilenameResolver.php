<?php

namespace HalloWelt\MigrateConfluence\Utility;

use DOMElement;
use Exception;
use HalloWelt\MediaWiki\Lib\Migration\InvalidTitleException;

/**
 * Resolves Confluence file data to a MediaWiki file title.
 * When no mapping is found, falls back to generated file title so callers can
 * always render a (red) link. Use 'isBroken' to append a maintenance category.
 */
class FilenameResolver {

	/**
	 * @param DBConversionDataLookup $dataLookup
	 * @param MigrationConfig $migrationConfig
	 */
	public function __construct(
		protected DBConversionDataLookup $dataLookup,
		protected MigrationConfig $migrationConfig ) {
	}

	/**
	 * @param int $spaceId
	 * @param string $confluencePageTitle
	 * @param string $filename
	 *
	 * @return array
	 * @throws Exception
	 */
	public function resolve( int $spaceId, string $confluencePageTitle, string $filename ): array {
		$fileTitle = $this->dataLookup->getWikiFileTitleFromSpaceId(
			$spaceId,
			$confluencePageTitle,
			$filename
		) ?? '';
		if ( $fileTitle !== '' ) {
			return $this->getResult( $fileTitle, false );
		}

		$fileTitle = $this->buildFileTitle( $spaceId, $confluencePageTitle, $filename );

		return $this->getResult( $fileTitle, true );
	}

	/**
	 * Resolves an `ri:attachment` element, honouring a nested `ri:page` (title and space key)
	 * that points to the page the file is attached to. An unknown space key is reported as
	 * broken and resolved without space prefix (space 0).
	 *
	 * @param DOMElement $riAttachment
	 * @param int $currentSpaceId
	 * @param string $currentPageTitle
	 * @return array{title: string, isBroken: bool, spaceId: int, pageTitle: string}
	 * @throws Exception
	 */
	public function resolveAttachment(
		DOMElement $riAttachment, int $currentSpaceId, string $currentPageTitle
	): array {
		$spaceId = $currentSpaceId;
		$pageTitle = $currentPageTitle;
		$unknownSpace = false;

		$page = $riAttachment->getElementsByTagName( 'page' )->item( 0 );
		if ( $page instanceof DOMElement ) {
			if ( !empty( $page->getAttribute( 'ri:content-title' ) ) ) {
				$pageTitle = $page->getAttribute( 'ri:content-title' );
			}
			$spaceKey = $page->getAttribute( 'ri:space-key' );
			if ( !empty( $spaceKey ) ) {
				$resolved = $this->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
				$unknownSpace = $resolved === null;
				$spaceId = $resolved ?? 0;
			}
		}

		$result = $this->resolve( $spaceId, $pageTitle, $riAttachment->getAttribute( 'ri:filename' ) );
		$result['isBroken'] = $result['isBroken'] || $unknownSpace;
		$result['spaceId'] = $spaceId;
		$result['pageTitle'] = $pageTitle;

		return $result;
	}

	/**
	 * @param int $spaceId
	 * @param string $confluencePageTitle
	 * @param string $filename
	 *
	 * @return string
	 * @throws Exception
	 */
	private function buildFileTitle( int $spaceId, string $confluencePageTitle, string $filename ): string {
		$filenameBuilder = new FilenameBuilder(
			$this->dataLookup->getSpaceIdToPrefixMap(),
			$this->migrationConfig
		);

		$shortPageWikiTitle = $this->createShortPageWikiTitle( $spaceId, $confluencePageTitle );

		try {
			$fileTitle = $filenameBuilder->buildFromAttachmentData( $spaceId, $filename, $shortPageWikiTitle );
		} catch ( InvalidTitleException $ex ) {
			$fileTitle = $ex->getInvalidTitle();
		}

		return $fileTitle;
	}

	/**
	 * @param int $spaceId
	 * @param string $confluencePageTitle
	 *
	 * @return string
	 * @throws Exception
	 */
	private function createShortPageWikiTitle( int $spaceId, string $confluencePageTitle ): string {
		$assocTitle = $this->dataLookup->getWikiPageTitleFromSpaceId( $spaceId, $confluencePageTitle );
		if ( !$assocTitle ) {
			$assocTitle = $this->dataLookup->getWikiBlogPostTitleFromSpaceId( $spaceId, $confluencePageTitle );
		}

		if ( !$assocTitle ) {
			return "";
		}

		if ( str_contains( $assocTitle, ':' ) ) {
			$assocTitle = substr( $assocTitle, strrpos( $assocTitle, ':' ) + 1 );
		}

		$pageWikiTitleParts = explode( '/', $assocTitle );

		return end( $pageWikiTitleParts );
	}

	/**
	 * @param string $title
	 * @param bool $broken
	 * @return array
	 */
	private function getResult( string $title, bool $broken ): array {
		return [ 'title' => $title, 'isBroken' => $broken ];
	}
}
