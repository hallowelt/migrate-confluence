<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

use Exception;
use HalloWelt\MediaWiki\Lib\Migration\ApplyCompressedTitle;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\TitleCompressor;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\ProcessorBase;
use HalloWelt\MigrateConfluence\Utility\TitleBuilder;
use HalloWelt\MigrateConfluence\Utility\TitleValidityChecker;
use HalloWelt\MigrateConfluence\Utility\TranslatableString;
use HalloWelt\MigrateConfluence\Utility\WikisConfig;
use HalloWelt\MigrateConfluence\Utility\WikiTitleUniquifier;

/**
 */
class UpdatePagesTableWithWikiTitle extends ProcessorBase {

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param IExtractorDataWriter $writer
	 * @param WikisConfig $wikisConfig
	 */
	public function __construct(
		WorkspaceDB $workspaceDB,
		IExtractorDataWriter $writer,
		private WikisConfig $wikisConfig
	) {
		parent::__construct( $workspaceDB, $writer );
	}

	/**
	 * @return void
	 * @throws Exception
	 */
	public function execute(): void {
		$this->updateWikiTitles();
		$this->checkWikiTitles();
	}

	/**
	 * @return void
	 * @throws Exception
	 */
	private function updateWikiTitles(): void {
		$spaceIdPrefixMap = $this->getSpaceIdPrefixMap();
		$spaceIdMainpageTitleMap = $this->getSpaceIdMainpageTitleMap( $spaceIdPrefixMap );

		$titleBuilder = new TitleBuilder(
			$spaceIdPrefixMap,
			$this->workspaceDB->getMapSpaceIdToHomepageId(),
			$this->workspaceDB->getMapPageIdtoParentPageId(),
			$this->workspaceDB->getMapPageIdToConfluenceTitle(),
			$spaceIdMainpageTitleMap
		);

		$pages = $this->workspaceDB->getPages();
		$pageIdToWikiTitleMap = [];
		$pageIdToSpaceIdMap = [];
		foreach ( $pages as $page ) {
			if ( !isset( $page['page_id'] ) ) {
				Log::to( 'db' )->warning(
					'Skipping page without page_id while updating wiki titles'
				);
				continue;
			}

			$pageId = (int)$page['page_id'];

			if ( !isset( $page['space_id'] ) || !isset( $page['confluence_title'] ) ) {
				Log::to( 'db' )->warning(
					"Skipping page $pageId while updating wiki titles: missing space_id or confluence_title"
				);
				continue;
			}

			// historical versions
			if ( (int)$page['original_version_id'] !== -1 ) {
				Log::to( 'db' )->info(
					"Skipping historical page $pageId while updating wiki titles"
				);
				continue;
			}

			// Non-current (e.g. deleted/trashed) pages are never composed into the
			// final wiki output. Skip them here so they neither claim a title nor
			// compete with actually-exported pages during uniquification.
			if ( isset( $page['content_status'] ) && $page['content_status'] !== 'current' ) {
				Log::to( 'db' )->info(
					"Skipping non-current page $pageId while updating wiki titles"
				);
				continue;
			}

			// Skip pages that already have a wiki_title set (e.g. templates).
			if ( isset( $page['wiki_title'] ) && $page['wiki_title'] !== '' ) {
				continue;
			}

			$spaceId = (int)$page['space_id'];
			$confluenceTitle = (string)$page['confluence_title'];

			Log::to( 'console' )->debug(
				"Creating wiki title for page ID $pageId with confluence title '$confluenceTitle'"
			);

			try {
				$wikiTitle = $titleBuilder->buildTitle( $spaceId, $pageId, $confluenceTitle );
				$pageIdToWikiTitleMap[$pageId] = $wikiTitle;
				$pageIdToSpaceIdMap[$pageId] = $spaceId;
			} catch ( Exception $ex ) {
				Log::to( 'db' )->warning(
					"Could not build wiki title for page $pageId: " . $ex->getMessage()
				);
			}

			if ( empty( $wikiTitle ) ) {
				$message = "TitleBuilder delivers empty wiki title for page $confluenceTitle (page id $pageId)";

				Log::to( 'db' )->error( $message );

				throw new Exception(
					$message
				);
			}
		}

		if ( $pageIdToWikiTitleMap === [] ) {
			Log::to( 'db' )->warning(
				"Could not find page with wiki title"
			);
			return;
		}

		$titleCompressor = new TitleCompressor();
		$compressedTitlesMap = $titleCompressor->execute( $pageIdToWikiTitleMap );
		$applyCompressedTitles = new ApplyCompressedTitle( $compressedTitlesMap );
		$compressedPageIdToWikiTitleMap = $applyCompressedTitles->toMapValues( $pageIdToWikiTitleMap );

		$spaceIdToWikiGroup = $this->workspaceDB->getSpaceIdToWikiGroupMap();
		$titlesMap = WikiTitleUniquifier::makeUniquePerWiki(
			$compressedPageIdToWikiTitleMap,
			$pageIdToSpaceIdMap,
			$spaceIdToWikiGroup,
			fn ( array $spaceIds ) => $this->workspaceDB->getPageWikiTitles( $spaceIds )
		);

		foreach ( $titlesMap as $pageId => $wikiTitle ) {
			if ( empty( $wikiTitle ) ) {
				$message = "TitleCompressor delivers empty wiki title for page id $pageId";

				Log::to( 'db' )->error( $message );
				throw new Exception(
					$message
				);
			}
			Log::to( 'console' )->debug(
				"Updated wiki title for page ID $pageId with title: $wikiTitle"
			);
			$this->writer->updatePageWikiTitle( (int)$pageId, $wikiTitle );

			$interwikiTitle = $this->getInterwikiTitle( (int)$pageId, $wikiTitle );
			$this->workspaceDB->updatePageInterwikiTitle( (int)$pageId, $interwikiTitle );
		}
	}

	/**
	 * Resolves the localized main page title for each target space.
	 *
	 * @param array<int,string> $spaceIdPrefixMap
	 * @return array<int,string>
	 * @throws Exception
	 */
	private function getSpaceIdMainpageTitleMap( array $spaceIdPrefixMap ): array {
		$translatableStrings = [];
		$spaceIdMainpageTitleMap = [];

		foreach ( array_keys( $spaceIdPrefixMap ) as $spaceId ) {
			$language = $this->workspaceDB->getTargetWikiLanguageForSpaceId( (int)$spaceId ) ?? 'en';
			if ( !isset( $translatableStrings[$language] ) ) {
				$translatableStrings[$language] = new TranslatableString( $language );
			}

			$message = $translatableStrings[$language]->getMessage( 'utility-title-builder-mainpage' );
			if ( !$message->isValid() ) {
				$error = "Could not resolve the main page title for target wiki language '$language'.";
				Log::to( 'db' )->error( $error );
				throw new Exception( $error );
			}

			$spaceIdMainpageTitleMap[(int)$spaceId] = $message->plain();
		}

		return $spaceIdMainpageTitleMap;
	}

	/**
	 * @return array
	 */
	private function getSpaceIdPrefixMap(): array {
		$spaceIdPrefixMap = [];
		foreach ( $this->workspaceDB->getSpaces() as $space ) {
			if ( !isset( $space['space_id'] ) || !isset( $space['space_key'] ) ) {
				Log::to( 'db' )->warning(
					"Skipping space without space_id or space_key while building spaceIdPrefixMap"
				);
				continue;
			}
			$spaceId = (int)$space['space_id'];
			$spaceKey = (string)$space['space_key'];

			$prefix = $this->getNamespaceForSpaceKey( $spaceKey );
			$prefix .= $this->getRootPage( $spaceKey );
			$spaceIdPrefixMap[$spaceId] = $prefix;
		}
		return $spaceIdPrefixMap;
	}

	/**
	 * @param string|null $spaceKey
	 * @return string
	 */
	private function getNamespaceForSpaceKey( ?string $spaceKey ): string {
		if ( empty( $spaceKey ) ) {
			return '';
		}

		$namespace = $this->wikisConfig->getNamespaceForSpaceKey( $spaceKey );
		if ( !empty( $namespace ) ) {
			// Ensure that the namespace ends with a colon
			$namespace = trim( $namespace, ':' ) . ':';
			return $namespace;
		}

		return '';
	}

	/**
	 * @param string|null $spaceKey
	 * @return string
	 */
	private function getRootPage( ?string $spaceKey ): string {
		if ( empty( $spaceKey ) ) {
			return '';
		}

		$rootpage = $this->wikisConfig->getRootPageForSpaceKey( $spaceKey );
		if ( !empty( $rootpage ) ) {
			// Ensure that the root page ends with a slash
			$rootpage = trim( $rootpage, '/' ) . '/';

			return $rootpage;
		}

		return '';
	}

	/**
	 * @param int $pageId
	 * @param string $wikiTitle
	 * @return string
	 */
	private function getInterwikiTitle( int $pageId, string $wikiTitle ): string {
		$spaceId = $this->workspaceDB->getSpaceIdForPageId( $pageId );
		$spaceKey = $this->workspaceDB->getSpaceKeyFromSpaceId( $spaceId );
		$interwikiPrefix = $this->wikisConfig->getInterwikiPrefixForSpaceKey( $spaceKey );

		return $interwikiPrefix . ':' . $wikiTitle;
	}

	/**
	 * @return void
	 */
	private function checkWikiTitles(): void {
		$titles = [];
		foreach ( $this->workspaceDB->getPages() as $page ) {
			$title = '';
			$pageId = $page['page_id'];
			if ( isset( $page['wiki_title'] ) && $page['wiki_title'] !== '' ) {
				$title = (string)$page['wiki_title'];
			}

			if ( $title !== '' ) {
				$titles[$pageId] = $title;
			}
		}

		$validityChecker = new TitleValidityChecker();

		foreach ( $titles as $pageId => $title ) {
			if ( !$validityChecker->hasValidEnding( $title ) ) {
				$this->writer->addInvalidPageWikiTitle(
					$pageId, $title, 'Title ends with invalid character'
				);
			}

			if ( str_contains( $title, ':' ) ) {
				if ( $validityChecker->hasDoubleColon( $title ) ) {
					$this->writer->addInvalidPageWikiTitle(
						$pageId, $title, 'Title contains multiple colons'
					);
				}
				$namespace = substr( $title, 0, strpos( $title, ':' ) );
				$text = substr( $title, strpos( $title, ':' ) + 1 );

				if ( !$validityChecker->hasValidNamespace( $namespace ) ) {
					$this->writer->addInvalidPageWikiTitle(
						$pageId, $title, 'Invalid namespace character detected'
					);
				}

				if ( !$validityChecker->hasValidLength( $text ) ) {
					$this->writer->addInvalidPageWikiTitle(
						$pageId, $title, 'Title contains too many characters (>255)'
					);
				}
			} else {
				if ( !$validityChecker->hasValidLength( $title ) ) {
					$this->writer->addInvalidPageWikiTitle(
						$pageId, $title, 'Title contains too many characters (>255)'
					);
				}
			}
		}
	}
}
