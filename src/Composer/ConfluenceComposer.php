<?php

namespace HalloWelt\MigrateConfluence\Composer;

use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\ComposerBase;
use HalloWelt\MediaWiki\Lib\Migration\DataBuckets;
use HalloWelt\MediaWiki\Lib\Migration\IOutputAwareInterface;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\Processor\BlogPostComments;
use HalloWelt\MigrateConfluence\Composer\Processor\BlogPosts;
use HalloWelt\MigrateConfluence\Composer\Processor\Categories;
use HalloWelt\MigrateConfluence\Composer\Processor\DefaultFiles;
use HalloWelt\MigrateConfluence\Composer\Processor\DefaultPages;
use HalloWelt\MigrateConfluence\Composer\Processor\Files;
use HalloWelt\MigrateConfluence\Composer\Processor\InvalidContents;
use HalloWelt\MigrateConfluence\Composer\Processor\PageComments;
use HalloWelt\MigrateConfluence\Composer\Processor\Pages;
use HalloWelt\MigrateConfluence\Composer\Processor\Sidebar;
use HalloWelt\MigrateConfluence\Composer\Processor\Templates;
use HalloWelt\MigrateConfluence\Composer\Processor\Users;
use HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageStorageTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\FileExtensionsImportTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\ManifestTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\NamespaceImportTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\ParallelProcessingTrait;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\IDestinationPathAware;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;
use HalloWelt\MigrateConfluence\Utility\ComposerSkipHelper;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\Version;
use Symfony\Component\Console\Output\Output;

/**
 * All Confluence migrations are composed on a per-wiki basis: one output directory per
 * target wiki below workspace/result, each containing namespace directories and a
 * wiki-local _shared directory for wiki-scoped defaults.
 *
 * Not intended to be extended; all helper members are private.
 */
final class ConfluenceComposer extends ComposerBase implements IOutputAwareInterface, IDestinationPathAware {

	use ContentInstallPackageStorageTrait;
	use FileExtensionsImportTrait;
	use ManifestTrait;
	use NamespaceImportTrait;
	use ParallelProcessingTrait;

	/** @var MigrationConfig */
	private MigrationConfig $migrationConfig;

	/** @var string */
	private string $dest = '';

	private Output $output;

	private DBComposerDataLookup $dataLookup;

	/** @var ComposerSkipHelper */
	private ComposerSkipHelper $skipHelper;

	/** @var WorkspaceDB|null */
	private ?WorkspaceDB $workspaceDB = null;

	/**
	 * @var array<string,string[]> subDir (wikiName/namespace) => file extensions, collected
	 * from all workers by the orchestrator (via ComposerDataWriter over the fd-3 DB pipe) and
	 * passed through here for the finalize pass to consume. Empty outside a finalize pass.
	 * See finalizeWikis().
	 */
	private array $namespaceFileExtensions = [];

	/**
	 * The language code of the current wiki, used for generating wiki metadata.
	 * @var string
	 */
	private string $wikiLang = 'en';

	/**
	 * @param array $config
	 * @param Workspace $workspace
	 * @param DataBuckets $buckets
	 */
	public function __construct( $config, Workspace $workspace, DataBuckets $buckets ) {
		parent::__construct( $config, $workspace, $buckets );

		$this->migrationConfig = $config[MigrationConfig::KEY]
			?? new MigrationConfig( $config['config'] ?? [] );

		$this->initializeParallelProcessing( $config );
		$this->namespaceFileExtensions = $config['namespace-file-extensions'] ?? [];

		$this->workspace = $workspace;
	}

	/**
	 * @param Output $output
	 */
	public function setOutput( Output $output ): void {
		$this->output = $output;
	}

	/**
	 * @inheritDoc
	 */
	public function setDestinationPath( string $dest ): void {
		$this->dest = $dest;
	}

	/**
	 * @param Builder $builder
	 * @return void
	 */
	public function buildXML( Builder $builder ): void {
		// Workers open the DB read-only: they never write to it, and concurrent
		// writers would be unsafe. Only the single (non-parallel) run writes the
		// version log entry.
		$this->workspaceDB = WorkspaceDB::open( $this->dest, $this->isWorker() );
		$this->dataLookup = new DBComposerDataLookup( $this->workspaceDB );
		if ( !$this->isWorker() ) {
			Log::setDatabaseHandler( $this->workspaceDB );
			$this->logMigrateConfluenceToolVersion();
		}
		$this->skipHelper = new ComposerSkipHelper( $this->dataLookup, $this->migrationConfig );

		$this->doBuildXML( $builder );
	}

	/**
	 * @param Builder $builder
	 * @return void
	 */
	private function doBuildXML( Builder $builder ): void {
		$wikiNames = $this->dataLookup->getWikisConfigWikiNames();

		if ( $this->isFinalizeOnly() ) {
			// Workers only produced per-namespace artifacts (self-contained). Aggregate the
			// once-per-wiki artifacts here, in a single non-parallel pass, without redoing
			// any of the actual (expensive) content processing.
			$this->finalizeWikis( $wikiNames, $builder );
			$this->writeUserReadableDBLog();
			return;
		}

		// Run space dependent processors for each space, grouped by target wiki.
		Log::to( 'console' )->debug( "Data is assigned to some wikis." );

		$fileExtensionsPerWiki = [];
		foreach ( $wikiNames as $wikiName ) {
			$spaces = $this->dataLookup->getWikisConfigSpacesForWikiName( $wikiName );

			if ( $spaces === [] ) {
				Log::to( 'console' )->notice( "No spaces found for wiki '$wikiName'." );
				continue;
			}

			// Shared content and the wiki-level sidebar/deployment.txt/wikiimport.sh are
			// once-per-wiki artifacts. If multiple workers process namespaces of the *same*
			// wiki concurrently, only one of them (the single, non-parallel run) may write
			// these; otherwise workers would race on the same files or overwrite each other's
			// (partial) ComposerDeploymentInfo. They are produced later by the finalize pass
			// instead — see isFinalizeOnly() above.
			if ( !$this->isWorker() ) {
				$this->runSharedContentProcessors(
					$builder,
					$this->getSharedStorageSubDir( $wikiName ),
					array_map( 'intval', array_column( $spaces, 'space_id' ) )
				);
			}

			$spacesMap = $this->buildSpacesMap( $spaces );
			$deploymentInfo = $this->storeMigrationResult( $spacesMap, $builder, $wikiName, $wikiNames );

			if ( !$this->isWorker() ) {
				$sidebarProcessor = new Sidebar(
					$this->dataLookup, $this->migrationConfig, $this->dest, $spaces
				);
				$sidebarProcessor->setSubDir( $this->getWikiStorageSubDir( $wikiName ) );
				$sidebarProcessor->execute();
				$this->writeCategories( $builder, $wikiName, $spaces, $wikiNames );

				$this->addWikiImportHelper( $wikiName );
				$this->writeDeploymentLog( $deploymentInfo, $wikiName );
				$this->writeNamespaceImportConfig( $deploymentInfo, $wikiName );
			}

			$fileExtensionsPerWiki[$wikiName] = $deploymentInfo->getFileExtensions();
			Log::to( 'console' )->debug( "Processing wiki '$wikiName' with " . count( $spaces ) . " spaces." );
		}

		if ( !$this->isWorker() ) {
			$this->writeUsers();
			$this->writeUserReadableDBLog();
			$this->writeFileExtensionsImportConfigs( $fileExtensionsPerWiki );
			if ( $this->migrationConfig->getUseContentInstallPackage() ) {
				foreach ( $wikiNames as $wikiName ) {
					$wikiLang = $this->dataLookup->getTargetWikiLanguageForWikiName( $wikiName );
					$this->writeContentInstallPackageWikiMetadata( $wikiName, $wikiLang );
				}
			}
			$this->writeManifest( $fileExtensionsPerWiki );
		}
	}

	/**
	 * Run the per-namespace processors for this worker's assigned slice of $spacesMap.
	 * Namespaces are round-robin sliced across worker processes (namespace-level, not
	 * wiki-level, granularity); namespace size is not taken into account.
	 *
	 * @param array $spacesMap
	 * @param Builder $builder
	 * @param string $wikiName
	 * @param string[] $wikiNames
	 * @return ComposerDeploymentInfo Aggregated over the namespaces *this call* processed
	 *   (all of them for a single-process run, only this worker's slice otherwise).
	 */
	private function storeMigrationResult(
		array $spacesMap, Builder $builder, string $wikiName, array $wikiNames
	): ComposerDeploymentInfo {
		$wikiDeploymentInfo = new ComposerDeploymentInfo();

		foreach ( $spacesMap as $namespace => $spaces ) {
			if ( $this->skipHelper->skipNamespaceByConfiguration( $namespace ) ) {
				Log::to( 'console' )->debug( "Skip namespace '$namespace' by configuration." );
				continue;
			}

			if ( !$this->isMyNextShare() ) {
				continue;
			}

			if ( $wikiName === '' ) {
				Log::to( 'console' )->notice( "Wikiname for namespace '$namespace' is empty. -> skipping" );
				continue;
			}
			$subDir = $wikiName . '/' . $namespace;
			$storageSubDir = $this->getNamespaceStorageSubDir( $wikiName, $namespace );
			$logSubDir = $this->getNamespaceLogStorageSubDir( $wikiName, $namespace );
			$invalidSubDir = $this->getNamespaceInvalidStorageSubDir( $wikiName, $namespace );

			// Own instance per namespace: keeps this namespace's processing (and its
			// skipped-pages log) self-contained and safe to run concurrently with other
			// workers processing other namespaces of the same wiki.
			$namespaceDeploymentInfo = new ComposerDeploymentInfo();
			$namespaceDeploymentInfo->addNamespace( $namespace );

			$processors = $this->initProcessorsForSpaceContent( $builder, $namespaceDeploymentInfo );

			$spaceIds = array_keys( $spaces );
			foreach ( $processors as $processor ) {
				if ( $processor instanceof ISubDirAware ) {
					$processor->setSubDir( $storageSubDir );
				}
				if ( $processor instanceof ISpaceIdsDependentProcessor ) {
					$processor->setCurrentSpaceIds( $spaceIds );
				}
				$processor->execute();
			}

			if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
				// Add enhanced sidebar to the namespace directory, not shared. It is a namespace-scoped feature.
				$sidebarProcessor = new Sidebar(
					$this->dataLookup, $this->migrationConfig, $this->dest, $spaces
				);
				$sidebarProcessor->setSubDir( $subDir );
				$sidebarProcessor->execute();
			}

			$this->writeSkippedPagesLog( $namespace, $namespaceDeploymentInfo, $logSubDir );
			$this->writeInvalidPagesLog( $spaceIds, $namespace, $invalidSubDir );
			$this->writeInvalidBlogPostsLog( $spaceIds, $namespace, $invalidSubDir );
			$this->writeInvalidAttachmentsLog( $spaceIds, $namespace, $invalidSubDir );
			$this->writeInvalidPageTemplatesLog( $spaceIds, $namespace, $invalidSubDir );

			$wikiDeploymentInfo->addNamespace( $namespace );
			foreach ( $namespaceDeploymentInfo->getFileExtensions() as $extension ) {
				$wikiDeploymentInfo->addFileExtension( $extension );
			}

			if ( $this->isWorker() ) {
				// The wiki-level deployment.txt is deferred to the finalize pass (it may need
				// to merge contributions from other workers touching the same wiki). Send
				// this namespace's file extensions over the DB pipe (fd 3) so the orchestrator
				// can hand them to the finalize pass in memory — no temp files, mirroring how
				// Analyze/Convert stream results back to the parent process.
				$this->getPipeChannel()->send(
					[ 'addNamespaceExtensions', $subDir, $namespaceDeploymentInfo->getFileExtensions() ]
				);
			}
		}

		return $wikiDeploymentInfo;
	}

	/**
	 * Non-parallel pass run once after all compose workers have finished. Produces the
	 * once-per-wiki artifacts (shared content, wiki-level sidebar, deployment.txt,
	 * wikiimport.sh, namespace configuration) that workers skipped while processing
	 * their namespace slices, plus the migration-wide manifest.json.
	 *
	 * @param array $wikiNames
	 * @param Builder $builder
	 * @return void
	 */
	private function finalizeWikis( array $wikiNames, Builder $builder ): void {
		$fileExtensionsPerWiki = [];
		foreach ( $wikiNames as $wikiName ) {
			$spaces = $this->dataLookup->getWikisConfigSpacesForWikiName( $wikiName );
			if ( $spaces === [] ) {
				continue;
			}

			$this->runSharedContentProcessors(
				$builder,
				$this->getSharedStorageSubDir( $wikiName ),
				array_map( 'intval', array_column( $spaces, 'space_id' ) )
			);

			$spacesMap = $this->buildSpacesMap( $spaces );
			$deploymentInfo = $this->mergeWikiDeploymentInfo( $spacesMap, $wikiName );

			$sidebarProcessor = new Sidebar(
				$this->dataLookup, $this->migrationConfig, $this->dest, $spaces
			);
			$sidebarProcessor->setSubDir( $this->getWikiStorageSubDir( $wikiName ) );
			$sidebarProcessor->execute();
			$this->writeCategories( $builder, $wikiName, $spaces, $wikiNames );

			$this->addWikiImportHelper( $wikiName );
			$this->writeDeploymentLog( $deploymentInfo, $wikiName );
			$this->writeNamespaceImportConfig( $deploymentInfo, $wikiName );

			$fileExtensionsPerWiki[$wikiName] = $deploymentInfo->getFileExtensions();
		}

		$this->writeUsers();
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			foreach ( $wikiNames as $wikiName ) {
				$wikiLang = $this->dataLookup->getTargetWikiLanguageForWikiName( $wikiName );
				$this->writeContentInstallPackageWikiMetadata( $wikiName, $wikiLang );
			}
		}
		$this->writeFileExtensionsImportConfigs( $fileExtensionsPerWiki );
		$this->writeManifest( $fileExtensionsPerWiki );
	}

	/**
	 * Writes the wiki-wide categories.xml next to the namespace directories.
	 *
	 * @param Builder $builder
	 * @param string $wikiName
	 * @param array $spaces
	 * @param string[] $wikiNames
	 * @return void
	 */
	private function writeCategories( Builder $builder, string $wikiName, array $spaces, array $wikiNames ): void {
		$processor = new Categories(
			$builder, $this->output, $this->dest, $this->migrationConfig, $this->dataLookup
		);
		$processor->setSubDir( $this->getWikiStorageSubDir( $wikiName ) );
		$processor->setCurrentSpaceIds( array_map( 'intval', array_column( $spaces, 'space_id' ) ) );
		$processor->execute();
	}

	/** Writes one user export for the complete migration. */
	private function writeUsers(): void {
		$processor = new Users( $this->dataLookup, $this->output, $this->dest );
		$processor->execute();
	}

	/**
	 * Reconstruct the wiki-level ComposerDeploymentInfo from each namespace's file
	 * extensions, collected in memory from workers (via ComposerDataWriter) and passed
	 * through $this->namespaceFileExtensions, without re-running any content processing.
	 *
	 * @param array $spacesMap
	 * @param string $wikiName
	 * @return ComposerDeploymentInfo
	 */
	private function mergeWikiDeploymentInfo( array $spacesMap, string $wikiName ): ComposerDeploymentInfo {
		$deploymentInfo = new ComposerDeploymentInfo();

		foreach ( $spacesMap as $namespace => $spaces ) {
			if ( $this->skipHelper->skipNamespaceByConfiguration( $namespace ) ) {
				continue;
			}
			$deploymentInfo->addNamespace( $namespace );

			$subDir = $wikiName . '/' . $namespace;
			foreach ( $this->namespaceFileExtensions[$subDir] ?? [] as $extension ) {
				$deploymentInfo->addFileExtension( $extension );
			}
		}

		return $deploymentInfo;
	}

	/**
	 * @param string $subDir
	 * @return void
	 */
	private function addWikiImportHelper( string $subDir = '' ): void {
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			return;
		}

		$sourcePaths = glob( __DIR__ . '/_shell/*' );
		if ( $sourcePaths === false || $sourcePaths === [] ) {
			return;
		}

		$targetDir = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY;
		if ( $subDir !== '' ) {
			$targetDir .= "/$subDir";
			$sourcePath = __DIR__ . '/_shell/' . OutputPaths::WIKI_IMPORT_SCRIPT;
			$this->copyShellScript( $sourcePath, $targetDir . '/' . OutputPaths::WIKI_IMPORT_SCRIPT );
		}
	}

	/**
	 * Resolves the output directory for one namespace.
	 *
	 * @param string $wikiName
	 * @param string $namespace
	 * @return string
	 */
	private function getNamespaceStorageSubDir( string $wikiName, string $namespace ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName . '/' . $namespace;
		}

		return $this->getContentInstallWikiRoot( $wikiName )
			. '/' . OutputPaths::NAMESPACE_MARKER . '/' . rawurlencode( $namespace );
	}

	/** Resolves the log directory for a namespace. */
	private function getNamespaceLogStorageSubDir( string $wikiName, string $namespace ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName . '/' . $namespace;
		}

		return $this->getContentInstallWikiRoot( $wikiName )
			. '/' . OutputPaths::PACKAGE_LOG_DIRECTORY . '/' . rawurlencode( $namespace );
	}

	/** Resolves the invalid-content report directory for a namespace. */
	private function getNamespaceInvalidStorageSubDir( string $wikiName, string $namespace ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName . '/' . $namespace;
		}

		return $this->getContentInstallWikiRoot( $wikiName )
			. '/' . OutputPaths::INVALID_DIRECTORY . '/' . rawurlencode( $namespace );
	}

	/**
	 * Resolves the output directory for wiki-scoped default content.
	 *
	 * @param string $wikiName
	 * @return string
	 */
	private function getSharedStorageSubDir( string $wikiName ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName . '/' . OutputPaths::SHARED_DIRECTORY;
		}

		return $this->getContentInstallWikiRoot( $wikiName ) . '/' . OutputPaths::SHARED_DIRECTORY;
	}

	/**
	 * Resolves the output directory for wiki-scoped package content.
	 *
	 * @param string $wikiName
	 * @return string
	 */
	private function getWikiStorageSubDir( string $wikiName ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName;
		}

		return $this->getContentInstallWikiRoot( $wikiName ) . '/' . OutputPaths::WIKI_MARKER;
	}

	/** Resolves the package directory for a target wiki. */
	private function getContentInstallWikiRoot( string $wikiName ): string {
		return OutputPaths::WIKIS_DIRECTORY . '/' . $wikiName;
	}

	/**
	 * @param array $spaces
	 * @return array
	 */
	private function buildSpacesMap( array $spaces ): array {
		$map = [];
		foreach ( $spaces as $space ) {
			$spaceId = (int)$space['space_id'];
			$namespace = empty( $space['namespace_prefix'] ) ? 'NS_MAIN' : $space['namespace_prefix'];

			if ( !isset( $map[$namespace] ) ) {
				$map[$namespace] = [];
			}
			$map[$namespace][$spaceId] = $space;
		}

		return $map;
	}

	/**
	 * @param Builder $builder
	 * @return array
	 */
	private function initProcessorsForSharedContent(
		Builder $builder
	): array {
		return [
			new DefaultFiles(
				$this->dataLookup, $this->workspace, $this->output, $this->dest, $this->migrationConfig
			),
			new DefaultPages(
				$builder, $this->output, $this->dest, $this->migrationConfig, $this->dataLookup
			),
		];
	}

	/**
	 * @param Builder $builder
	 * @param string $subDir
	 * @param int[] $spaceIds
	 * @return void
	 */
	private function runSharedContentProcessors( Builder $builder, string $subDir, array $spaceIds ): void {
		foreach ( $this->initProcessorsForSharedContent( $builder ) as $processor ) {
			$processor->setSubDir( $subDir );
			if ( $processor instanceof ISpaceIdsDependentProcessor ) {
				$processor->setCurrentSpaceIds( $spaceIds );
			}
			$processor->execute();
		}
	}

	/**
	 * @param Builder $builder
	 * @return array
	 */
	private function initProcessorsForSpaceContent(
		Builder $builder, ComposerDeploymentInfo $deploymentInfo
	): array {
		return [
			new Files(
				$this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new Pages(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new BlogPosts(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new Templates(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new PageComments(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new BlogPostComments(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig,
				$deploymentInfo, $this->skipHelper
			),
			new InvalidContents(
				$builder, $this->dataLookup, $this->workspace,
				$this->output, $this->dest, $this->migrationConfig
			),
		];
	}

	/**
	 * @param ComposerDeploymentInfo $deploymentInfo
	 * @param string $subDir
	 * @return void
	 */
	private function writeDeploymentLog(
		ComposerDeploymentInfo $deploymentInfo, string $subDir
	): void {
		$content = "# Namespaces\n\n";
		$namespaces = $deploymentInfo->getNamespaces();
		$content .= $this->makeListContent( $namespaces );

		$content .= "\n\n# File extensions\n\n";
		$fileExtensions = $deploymentInfo->getFileExtensions();
		$content .= $this->makeListContent( $fileExtensions );

		$logDir = $this->ensureDeploymentInfoPath( $this->getWikiMetadataStorageSubDir( $subDir ) );
		file_put_contents( $logDir . '/' . OutputPaths::DEPLOYMENT_FILE, $content );
	}

	/**
	 * @param string $namespace
	 * @param ComposerDeploymentInfo $deploymentInfo
	 * @param string $subDir
	 * @return void
	 */
	private function writeSkippedPagesLog(
		string $namespace, ComposerDeploymentInfo $deploymentInfo, string $subDir = ''
	): void {
		$skippedPages = $deploymentInfo->getSkippedPages();
		$content = $this->makeListContent( $skippedPages );

		$logDir = $this->ensureLogPath( $subDir );
		file_put_contents( $logDir . '/' . OutputPaths::SKIPPED_PAGES_LOG, $content );
	}

	/**
	 * @return void
	 */
	private function writeUserReadableDBLog(): void {
		$this->writeDBLogContent( 'error' );
		$this->writeDBLogContent( 'warning' );
	}

	/**
	 * @param array $data
	 * @return string
	 */
	private function makeListContent( array $data ): string {
		$content = '';
		foreach ( $data as $item ) {
			$content .= "$item\n";
		}
		return $content;
	}

	/**
	 * @param string $type
	 * @return void
	 */
	private function writeDBLogContent( string $type ): void {
		$data = $this->workspaceDB->getLogEntriesForStep( 'compose', $type );
		if ( !$data ) {
			return;
		}
		$content = '';
		foreach ( $data as $item ) {
			$content .= $item['caller'] . ': ' . $item['text'] . "\n";
		}
		file_put_contents(
			$this->dest . '/' . OutputPaths::COMPOSER_LOG_PREFIX . $type . OutputPaths::LOG_EXTENSION,
			$content
		);
	}

	/**
	 * @param array $spaceIds
	 * @param string $namespace
	 * @param string $subDir
	 *
	 * @return void
	 */
	private function writeInvalidPagesLog( array $spaceIds, string $namespace = '', string $subDir = '' ): void {
		$data = [];
		foreach ( $spaceIds as $spaceId ) {
			$data = array_merge( $data, $this->dataLookup->getInvalidPages( (int)$spaceId ) );
		}
		$content = "page_id;space_id;confluence_title;wiki_title;text\n";
		foreach ( $data as $item ) {
			$line = $item['page_id'] . ';';
			$line .= $item['space_id'] . ';';
			$line .= $item['confluence_title'] . ';';
			$line .= $item['wiki_title'] . ';';
			$line .= $item['text'] . ';';
			$content .= $line . "\n";
		}
		$logDir = $this->ensureLogPath( $subDir );
		file_put_contents( $logDir . '/' . OutputPaths::INVALID_PAGES_LOG, $content );
	}

	/**
	 * @param array $spaceIds
	 * @param string $namespace
	 * @param string $subDir
	 *
	 * @return void
	 */
	private function writeInvalidBlogPostsLog( array $spaceIds, string $namespace = '', string $subDir = '' ): void {
		$data = [];
		foreach ( $spaceIds as $spaceId ) {
			$data = array_merge( $data, $this->dataLookup->getInvalidBlogPosts( (int)$spaceId ) );
		}
		$content = "blog_post_id;space_id;confluence_title;wiki_title;text\n";
		foreach ( $data as $item ) {
			$line = $item['blog_post_id'] . ';';
			$line .= $item['space_id'] . ';';
			$line .= $item['confluence_title'] . ';';
			$line .= $item['wiki_title'] . ';';
			$line .= $item['text'] . ';';
			$content .= $line . "\n";
		}
		$logDir = $this->ensureLogPath( $subDir );
		file_put_contents( $logDir . '/' . OutputPaths::INVALID_BLOG_POSTS_LOG, $content );
	}

	/**
	 * @param array $spaceIds
	 * @param string $namespace
	 * @param string $subDir
	 *
	 * @return void
	 */
	private function writeInvalidPageTemplatesLog(
		array $spaceIds, string $namespace = '', string $subDir = ''
	): void {
		$data = [];
		foreach ( $spaceIds as $spaceId ) {
			$data = array_merge( $data, $this->dataLookup->getInvalidPageTemplates( (int)$spaceId ) );
		}
		$content = "template_id;confluence_title;wiki_title;text\n";
		foreach ( $data as $item ) {
			$line = $item['template_id'] . ';';
			$line .= $item['confluence_title'] . ';';
			$line .= $item['wiki_title'] . ';';
			$line .= $item['text'] . ';';
			$content .= $line . "\n";
		}
		$logDir = $this->ensureLogPath( $subDir );
		file_put_contents( $logDir . '/' . OutputPaths::INVALID_PAGE_TEMPLATES_LOG, $content );
	}

	/**
	 * @param array $spaceIds
	 * @param string $namespace
	 * @param string $subDir
	 *
	 * @return void
	 */
	private function writeInvalidAttachmentsLog(
		array $spaceIds, string $namespace = '', string $subDir = ''
	): void {
		$data = [];
		foreach ( $spaceIds as $spaceId ) {
			$data = array_merge( $data, $this->dataLookup->getInvalidAttachments( (int)$spaceId ) );
		}
		$content = "attachment_id;page_id;confluence_title;wiki_title;text\n";
		foreach ( $data as $item ) {
			$line = $item['attachment_id'] . ';';
			$line .= $item['page_id'] . ';';
			$line .= $item['confluence_title'] . ';';
			$line .= $item['wiki_title'] . ';';
			$line .= $item['text'] . ';';
			$content .= $line . "\n";
		}
		$logDir = $this->ensureLogPath( $subDir );
		file_put_contents( $logDir . '/' . OutputPaths::INVALID_ATTACHMENTS_LOG, $content );
	}

	/**
	 * @param string $subDir
	 * @return string
	 */
	private function ensureLogPath( string $subDir ): string {
		$path = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY;
		$path .= "/$subDir";
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			$path .= '/' . OutputPaths::LOG_DIRECTORY;
		}
		DirectoryHelper::ensure( $path );

		return $path;
	}

	/**
	 * @param string $subDir
	 * @return string
	 */
	private function ensureDeploymentInfoPath( string $subDir ): string {
		$path = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY;
		$path .= "/$subDir";
		DirectoryHelper::ensure( $path );

		return $path;
	}

	/**
	 * Add version information of the migrate confluence tool to the database
	 *
	 * @return void
	 */
	private function logMigrateConfluenceToolVersion(): void {
		Log::to( 'db' )->info( sprintf( '[%s] use version %s', date( 'c' ), Version::getVersion() ) );
	}

	/**
	 * @param string $sourcePath
	 * @param string $targetPath
	 * @return void
	 */
	private function copyShellScript( string $sourcePath, string $targetPath ): void {
		if ( !file_exists( $sourcePath ) ) {
			throw new \RuntimeException( 'Could not find shell script: ' . $sourcePath );
		}

		if ( !copy( $sourcePath, $targetPath ) ) {
			throw new \RuntimeException( 'Failed to copy shell script: ' . $sourcePath );
		}

		$sourcePerms = fileperms( $sourcePath );
		if ( $sourcePerms !== false ) {
			// keep the owner able to write, so that re-runs can overwrite the file
			chmod( $targetPath, ( $sourcePerms & 0777 ) | 0200 );
		}
	}

}
