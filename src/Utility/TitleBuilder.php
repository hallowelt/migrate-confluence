<?php

namespace HalloWelt\MigrateConfluence\Utility;

use HalloWelt\MediaWiki\Lib\Migration\InvalidTitleException;
use HalloWelt\MediaWiki\Lib\Migration\TitleBuilder as GenericTitleBuilder;

class TitleBuilder {

	/**
	 * @var int
	 */
	private int $currentTitlesSpaceHomePageId = -1;

	/**
	 * @param array $spaceIdPrefixMap
	 * @param array $spaceIdHomepages
	 * @param array $pageIdParentPageIdMap
	 * @param array $pageIdConfluenceTitleMap
	 * @param array<int,string> $spaceIdMainpageTitleMap Localized main page titles by space ID.
	 */
	public function __construct(
		private array $spaceIdPrefixMap,
		private array $spaceIdHomepages,
		private array $pageIdParentPageIdMap,
		private array $pageIdConfluenceTitleMap,
		private array $spaceIdMainpageTitleMap = []
	) {
	}

	/**
	 * @param int $spaceId
	 * @param int $pageId
	 * @param string $title
	 *
	 * @return string
	 * @throws InvalidTitleException
	 */
	public function buildTitle( int $spaceId, int $pageId, string $title ): string {
		$simpleSpaceIdPrefixMap = $this->simplifySpaceIdPrefixMap( $this->spaceIdPrefixMap );
		$builder = new GenericTitleBuilder( $simpleSpaceIdPrefixMap );
		$builder->setNamespace( $spaceId );
		$mainpage = $this->spaceIdMainpageTitleMap[$spaceId] ?? 'Main_Page';

		$prefixRoot = '';
		if ( !str_ends_with( $this->spaceIdPrefixMap[$spaceId], ':' ) ) {
			$prefixRoot = substr(
				$this->spaceIdPrefixMap[$spaceId],
				strpos( $this->spaceIdPrefixMap[$spaceId], ':' ) + 1
			);
		}

		$this->currentTitlesSpaceHomePageId = -1;
		if ( isset( $this->spaceIdHomepages[$spaceId] ) ) {
			$this->currentTitlesSpaceHomePageId = $this->spaceIdHomepages[$spaceId];
		}

		// If the prefix has a root page configured this root page should be the main page of
		// the space. This way we can move two or more spaces in one namespace.
		//
		// If two or more spaces are moved into one namespace withot a root page the main page will
		// be created but only one of the spaces main page content will be the main page content in the wiki.
		if ( $pageId === $this->currentTitlesSpaceHomePageId && empty( $prefixRoot ) ) {
			$builder->appendTitleSegment( $mainpage );
			return $builder->build();
		} elseif ( $pageId === $this->currentTitlesSpaceHomePageId ) {
			$prefixRootParts = explode( '/', $prefixRoot );
			$PrefixRootPartsReverse = array_reverse( $prefixRootParts );
			foreach ( $PrefixRootPartsReverse as $prefixRootPart ) {
				$builder->appendTitleSegment( $prefixRootPart );
			}
			return $builder->build();
		}

		$titleParts = $this->addParentTitles( $pageId, $title, $mainpage );

		foreach ( $titleParts as $titlePart ) {
			$builder->appendTitleSegment( $titlePart );
		}

		if ( !empty( $prefixRoot ) ) {
			$prefixRootParts = explode( '/', $prefixRoot );
			$PrefixRootPartsReverse = array_reverse( $prefixRootParts );
			foreach ( $PrefixRootPartsReverse as $prefixRootPart ) {
				$builder->appendTitleSegment( $prefixRootPart );
			}
		}

		return $builder->invertTitleSegments()->build();
	}

	/**
	 * @param array $spaceIdPrefixMap
	 * @return array
	 */
	private function simplifySpaceIdPrefixMap( array $spaceIdPrefixMap ): array {
		$simpleMap = [];
		foreach ( $spaceIdPrefixMap as $spaceId => $prefix ) {
			if ( !str_ends_with( $prefix, ':' ) ) {
				$prefix = substr( $prefix, 0, strpos( $prefix, ':' ) + 1 );
			}
			$simpleMap[$spaceId] = $prefix;
		}
		return $simpleMap;
	}

	/**
	 * @param int $pageId
	 * @param string $title
	 * @param string $mainpage Localized main page title for the current space.
	 * @return array
	 */
	private function addParentTitles( int $pageId, string $title, string $mainpage ): array {
		$titles = [];
		if ( $pageId === $this->currentTitlesSpaceHomePageId ) {
				$titles[] = $mainpage;
		} else {
			$titles[] = $title;
		}

		if ( isset( $this->pageIdParentPageIdMap[$pageId] ) ) {
			$parentPageId = $this->pageIdParentPageIdMap[$pageId];
		} else {
			$parentPageId = null;
		}

		while ( $parentPageId !== null ) {
			if ( $parentPageId === $this->currentTitlesSpaceHomePageId ) {
				break;
			} elseif ( isset( $this->pageIdConfluenceTitleMap[$parentPageId] ) ) {
				$parentTitle = $this->pageIdConfluenceTitleMap[$parentPageId];
			} else {
				break;
			}

			$titles[] = $parentTitle;

			if ( isset( $this->pageIdParentPageIdMap[$parentPageId] ) ) {
				$parentPageId = $this->pageIdParentPageIdMap[$parentPageId];
			} else {
				$parentPageId = null;
			}
		}

		return $titles;
	}
}
