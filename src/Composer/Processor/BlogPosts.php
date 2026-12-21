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
use Symfony\Component\Console\Output\Output;

class BlogPosts extends ContentProcessorBase {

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
		return OutputPaths::BLOGS_NAME;
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		$this->addBlogPages();

		$this->writeOutputFile();
	}

	private function addBlogPages(): void {
		$wikiTitles = $this->collectBySpaceIdsReplaceByKey(
			fn ( array $spaceIds ): array =>
				$this->dataLookup->getBlogPostIdWikiBlogPostTitleMapForSpaceIds( $spaceIds ),
			fn (): array => $this->dataLookup->getBlogPostIdWikiBlogPostTitleMap()
		);

		foreach ( $wikiTitles as $blogPostId => $blogPostTitle ) {
			if ( $this->skipHelper->skipBlogPost( $blogPostTitle ) ) {
				Log::to( 'console' )->info( "Skip blog post $blogPostTitle." );
				$this->deploymentInfo->addSkippedPage( $blogPostTitle );
				continue;
			}
			Log::to( 'console' )->debug( "Processing blog post '$blogPostTitle' ..." );

			$namespace = $this->getNamespace( $blogPostTitle );
			$this->registerPageConstraints(
				$blogPostTitle,
				$this->dataLookup->getPageConstraints( $blogPostId )
			);

			$revisions = $this->dataLookup->getBlogPostRevisionsForBlogPostId( $blogPostId );
			foreach ( $revisions as $revision ) {
				$timestamp = (string)$revision['revision_timestamp'];
				if ( !$this->hasValidContentIdsJson( (string)( $revision['body_content_ids'] ?? '' ) ) ) {
					continue;
				}
				$pageContent = $this->buildConvertedContentFromIdsJson(
					$this->workspace,
					(string)( $revision['body_content_ids'] ?? '' ),
					'body content',
					'',
					true
				);

				$username = $this->resolveRevisionUsername(
					$this->dataLookup,
					(string)( $revision['last_modifier'] ?? '' )
				);

				$this->addRevision(
					$blogPostTitle,
					$pageContent,
					$timestamp,
					$username,
					'blog_post',
				);
			}

			$this->deploymentInfo->addNamespace( $namespace );
		}
	}
}
