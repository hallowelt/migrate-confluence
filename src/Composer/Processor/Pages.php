<?php

namespace HalloWelt\MigrateConfluence\Composer\Processor;

use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;
use HalloWelt\MigrateConfluence\Utility\ComposerSkipHelper;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PageTree;
use Symfony\Component\Console\Output\Output;

class Pages extends ContentProcessorBase {

	/**
	 * @param Builder $builder
	 * @param DBComposerDataLookup $dataLookup
	 * @param Workspace $workspace
	 * @param Output $output
	 * @param string $dest
	 * @param MigrationConfig $migrationConfig
	 * @param ComposerDeploymentInfo $deploymentInfo
	 * @param ComposerSkipHelper $skipHelper
	 */
	public function __construct(
		protected Builder $builder,
		protected DBComposerDataLookup $dataLookup,
		protected Workspace $workspace,
		protected Output $output,
		protected string $dest,
		protected MigrationConfig $migrationConfig,
		protected ComposerDeploymentInfo $deploymentInfo,
		protected ComposerSkipHelper $skipHelper
	) {
		parent::__construct( $builder, $output, $dest, $migrationConfig );
	}

	/** @inheritDoc */
	protected function getOutputName(): string {
		return OutputPaths::PAGES_NAME;
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		$this->addContentPages();

		$this->writeOutputFile();
	}

	private function addContentPages(): void {
		$wikiTitles = $this->collectBySpaceIdsReplaceByKey(
			fn ( array $spaceIds ): array =>
				$this->dataLookup->getPageIdWikiPageTitleMapForSpaceIds( $spaceIds ),
			fn (): array => $this->dataLookup->getPageIdWikiPageTitleMap()
		);

		$hierarchy = $this->buildHierarchy();

		foreach ( $wikiTitles as $pageId => $pageTitle ) {
			if ( $this->skipHelper->skipPage( $pageTitle ) ) {
				Log::to( 'console' )->info( "Skip page $pageTitle." );
				$this->deploymentInfo->addSkippedPage( $pageTitle );
				continue;
			}
			Log::to( 'console' )->debug( "Processing page '$pageTitle' ..." );

			$namespace = $this->getNamespace( $pageTitle );
			$this->registerPageConstraints( $pageTitle, $this->dataLookup->getPageConstraints( $pageId ) );

			$spaceId = $this->dataLookup->getSpaceIdForPageId( $pageId );
			$spaceDescriptions = $this->dataLookup->getSpaceDescriptionRevisionsForSpaceId( $spaceId );
			$homepageId = $this->dataLookup->getSpaceHomepageIdForSpaceId( $spaceId );

			if ( $pageId === $homepageId ) {
				Log::to( 'console' )->info(
					"Page '$pageTitle' is a homepage, adding space description to page content if applicable..."
				);
				$revisions = $this->dataLookup->getPageRevisionsForPageId( $homepageId );
			} else {
				$revisions = $this->dataLookup->getPageRevisionsForPageId( $pageId );
			}

			$i = 0;
			$numRevisions = count( $revisions );
			foreach ( $revisions as $revision ) {
				$i++;

				if ( !$this->hasValidContentIdsJson( (string)( $revision['body_content_ids'] ?? '' ) ) ) {
					continue;
				}

				$timestamp = (string)$revision['revision_timestamp'];

				$pageContent = $this->buildConvertedContentFromIdsJson(
					$this->workspace,
					(string)( $revision['body_content_ids'] ?? '' ),
					'body content',
					'',
					true
				);

				if ( empty( $pageContent ) ) {
					$pageContent = "<!-- This page had no content (page id:" . $pageId . ") -->";
				}

				if ( $homepageId !== null ) {
					$pageContent .= $this->addSpaceDescriptionToMainPage(
						$pageId,
						$homepageId,
						$timestamp,
						$spaceDescriptions
					);
				}

				if ( $pageId === $homepageId && $namespace === 'NS_MAIN' && $i === $numRevisions ) {
					/* the newest revision of the homepage might not be shown, if
					 * the wiki is younger than the export. In some cases MW sorts
					 * revisions strictly by timestamp, so the homepage would remain
					 * in its default state. */
					$timestamp = '';
				}

				$username = $this->resolveRevisionUsername(
					$this->dataLookup,
					(string)( $revision['last_modifier'] ?? '' )
				);

				if ( isset( $hierarchy[$pageId] ) ) {
					// Once per page, and only if the page gets a revision (the block precedes the first one).
					$this->addHierarchyElement( $pageTitle, $hierarchy[$pageId] );
					unset( $hierarchy[$pageId] );
				}

				$this->addRevision(
					$pageTitle,
					$pageContent,
					$timestamp,
					$username
				);
			}

			$this->deploymentInfo->addNamespace( $namespace );
		}
	}

	/**
	 * Maps page IDs to their parent title and sibling ordinal for the PageHierarchies import
	 * format. Empty unless `hierarchy-method` is `page-hierarchies`.
	 *
	 * @return array<int, array{parent: ?string, order: int}>
	 */
	private function buildHierarchy(): array {
		if ( $this->migrationConfig->getHierarchyMethod() !== 'page-hierarchies' ) {
			return [];
		}

		$spaceIds = is_array( $this->currentSpaceIds ) ? $this->currentSpaceIds : [ null ];
		$hierarchy = [];
		// Spaces sharing a namespace share its root, so root ordinals continue across spaces.
		$rootOrder = 0;
		foreach ( $spaceIds as $spaceId ) {
			$pages = array_filter(
				$this->dataLookup->getPagesForSidebar( $spaceId === null ? null : (int)$spaceId ),
				fn ( array $page ): bool => !$this->skipHelper->skipPage( $page['wiki_title'] )
			);
			$titles = array_column( $pages, 'wiki_title', 'page_id' );
			foreach ( PageTree::childrenByParent( $pages ) as $parentId => $siblings ) {
				$order = $parentId === 0 ? $rootOrder : 0;
				foreach ( $siblings as $page ) {
					$hierarchy[$page['page_id']] = [ 'parent' => $titles[$parentId] ?? null, 'order' => $order++ ];
				}
				if ( $parentId === 0 ) {
					$rootOrder = $order;
				}
			}
		}

		return $hierarchy;
	}

	/**
	 * Adds the <pagehierarchy> block read by the PageHierarchies importer. `ns` is omitted, so the
	 * parent lives in the page's own namespace, which holds because Confluence parents share the space.
	 *
	 * @param string $pageTitle
	 * @param array{parent: ?string, order: int} $info
	 */
	private function addHierarchyElement( string $pageTitle, array $info ): void {
		$element = $this->builder->createCustomPageElement( 'pagehierarchy' );
		$element->setAttribute( 'version', '1' );
		$element->setAttribute( 'order', (string)$info['order'] );
		if ( $info['parent'] !== null ) {
			$parent = $this->builder->createCustomPageElement( 'parent' );
			$parent->setAttribute( 'title', $info['parent'] );
			$element->appendChild( $parent );
		}
		$this->builder->addCustomPageElement( $pageTitle, $element );
	}
}
