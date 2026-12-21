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

class Templates extends ContentProcessorBase {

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
		return OutputPaths::TEMPLATES_NAME;
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		$wikiTitles = $this->collectBySpaceIdsReplaceByKey(
			fn ( array $spaceIds ): array =>
				$this->dataLookup->getPageTemplateIdWikiTitleMapForSpaceIds( $spaceIds ),
			fn (): array => $this->dataLookup->getPageTemplateIdWikiTitleMap()
		);

		foreach ( $wikiTitles as $templateId => $pageTitle ) {
			if ( $this->skipHelper->skipTemplate( $pageTitle ) ) {
				Log::to( 'console' )->info( "Skip template '$pageTitle'" );
				$this->deploymentInfo->addSkippedPage( $pageTitle );
				continue;
			}
			Log::to( 'console' )->debug( "Processing template '$pageTitle' ..." );

			$namespace = $this->getNamespace( $pageTitle );

			$revisions = $this->dataLookup->getPageTemplateRevisionsForTemplateId( $templateId );

			foreach ( $revisions as $revision ) {
				$timestamp = (string)$revision['revision_timestamp'];
				if ( !$this->hasValidContentIdsJson( (string)( $revision['template_content_ids'] ?? '' ) ) ) {
					continue;
				}
				$pageContent = $this->buildConvertedContentFromIdsJson(
					$this->workspace,
					(string)( $revision['template_content_ids'] ?? '' ),
					'template content',
					'pt_',
					true
				);

				$this->addRevision(
					$pageTitle,
					$pageContent,
					$timestamp,
					''
				);
			}

			$this->deploymentInfo->addNamespace( $namespace );
		}

		$this->writeOutputFile();
	}
}
