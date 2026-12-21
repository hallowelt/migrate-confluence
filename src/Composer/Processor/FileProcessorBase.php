<?php

namespace HalloWelt\MigrateConfluence\Composer\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\IConfluenceComposerProcessor;
use HalloWelt\MigrateConfluence\Composer\ISpaceIdsDependentProcessor;
use HalloWelt\MigrateConfluence\Composer\ISubDirAware;
use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageStorageTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\DefaultStorageTrait;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\DrawIOFileHandler;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PageConstraintsXml;
use HalloWelt\MigrateConfluence\Utility\WikiFileXmlBuilder;
use Symfony\Component\Console\Output\Output;

abstract class FileProcessorBase implements IConfluenceComposerProcessor, ISpaceIdsDependentProcessor, ISubDirAware {

	use DefaultStorageTrait;
	use ContentInstallPackageStorageTrait;

	/** @var WikiFileXmlBuilder */
	protected WikiFileXmlBuilder $builder;

	/** @var bool */
	protected bool $multiXmlOutputEnabled = false;

	/** @var int */
	protected int $limit = 0;

	/** @var int */
	protected int $numOfRevisions = 0;

	/** @var int */
	protected int $outputXmlFile = 0;

	private bool $contentInstallSplitOutputStarted = false;

	/** @var string */
	protected string $subDir = '';

	/** @var int[]|null */
	protected ?array $currentSpaceIds = null;

	/**
	 * @param DBComposerDataLookup $dataLookup
	 * @param Workspace $workspace
	 * @param Output $output
	 * @param string $dest
	 * @param MigrationConfig $migrationConfig
	 */
	public function __construct(
		protected DBComposerDataLookup $dataLookup,
		protected Workspace $workspace,
		protected Output $output,
		protected string $dest,
		protected MigrationConfig $migrationConfig
	 ) {
		$this->builder = new WikiFileXmlBuilder();

		$this->limit = $this->migrationConfig->getComposerPagePerXmlLimit();
		if ( $this->limit > 0 ) {
			$this->multiXmlOutputEnabled = true;
		}
	}

	/**
	 * @param string $name
	 * @return void
	 */
	public function setSubDir( string $name ): void {
		$this->subDir = $name;
	}

	/**
	 * @param int[] $spaceIds
	 * @return void
	 */
	public function setCurrentSpaceIds( array $spaceIds ): void {
		$this->currentSpaceIds = $spaceIds;
	}

	/**
	 * Sets the restrictions to be written for a file page.
	 *
	 * @param string $fileTitle
	 * @param array|null $row Stored constraints of the owning content; null means unowned file
	 * @return void
	 */
	protected function registerPageConstraints( string $fileTitle, ?array $row ): void {
		if ( !$this->migrationConfig->getAddPageConstraints() ) {
			return;
		}
		$this->builder->setPageConstraints( $fileTitle, $row ?? PageConstraintsXml::NONE );
	}

	/**
	 * @param string $fileTitle
	 * @param string $path
	 * @param string $timestamp
	 * @param string $contributor
	 * @param string $pageText
	 * @return void
	 */
	protected function addFileRevision(
		string $fileTitle, string $path,
		string $timestamp = '', string $contributor = '', string $pageText = '' ): void {
		if ( $this->multiXmlOutputEnabled && $this->migrationConfig->getUseContentInstallPackage()
			&& $this->numOfRevisions >= $this->limit
		) {
			$this->writeOutputFile( true );
			$this->numOfRevisions = 0;
		}

		$this->builder->addFileRevision(
			$fileTitle, $path, $timestamp, $contributor, $pageText
		);
		$this->numOfRevisions++;

		if ( $this->multiXmlOutputEnabled && !$this->migrationConfig->getUseContentInstallPackage() ) {
			if ( $this->numOfRevisions >= $this->limit ) {
				$this->writeOutputFile();
				$this->numOfRevisions = 0;
			}
		}
	}

	/**
	 * @return void
	 */
	protected function writeOutputFile( bool $isSplitFile = false ): void {
		$name = $this->getStorageOutputName();

		if ( $this->multiXmlOutputEnabled ) {
			if ( !$this->migrationConfig->getUseContentInstallPackage() || $isSplitFile ) {
				$this->contentInstallSplitOutputStarted = $this->contentInstallSplitOutputStarted || $isSplitFile;
				$this->outputXmlFile++;
			} elseif ( $this->contentInstallSplitOutputStarted ) {
				$this->outputXmlFile++;
			}

			if ( !$this->migrationConfig->getUseContentInstallPackage() || $this->contentInstallSplitOutputStarted ) {
				$num = (string)$this->outputXmlFile;
				$name .= '-' . str_pad( $num, 8, '0', STR_PAD_LEFT );
			}
		}

		$name .= OutputPaths::XML_EXTENSION;

		$basePath = $this->getBasePath();

		$this->builder->buildAndSave( $basePath . $name );
		$this->builder->reset();
	}

	/**
	 * Skip pages automatically that have to long titles or contents.
	 *
	 * @param int $attachmentId
	 * @param string $title
	 * @return bool
	 */
	protected function skipAttachmentId( int $attachmentId, string $title ): bool {
		if ( $this->dataLookup->isAttachmentInvalid( $attachmentId ) ) {
			Log::to( 'console' )->warning( "Attachment $title skipped due to invalid title or content" );
			return true;
		}
		return false;
	}

	/**
	 * We do not need DrawIO data files in our wiki, just PNG image
	 *
	 * @param string $filename
	 * @return bool
	 */
	protected function isDrawioDataFile( string $filename ): bool {
		$drawIoFileHandler = new DrawIOFileHandler();
		return $drawIoFileHandler->isDrawIODataFile( $filename );
	}

	/**
	 * Generalize file title. It can contain a namespace.
	 *
	 * @param string $pageTitle
	 * @return string
	 */
	protected function generalizeFilename( string $pageTitle ): string {
		return str_replace( ':', '_', $pageTitle );
	}

	/**
	 * @param string $title
	 * @return string
	 */
	protected function getNamespace( string $title ): string {
		$colonPos = strpos( $title, ':' );
		if ( $colonPos === false ) {
			return 'NS_MAIN';
		}
		return substr( $title, 0, $colonPos );
	}

	protected function getOutputName(): string {
		return OutputPaths::FILES_NAME;
	}

	/**
	 * strip "result/" prefix from $filePath to get the reference path for the file
	 *
	 * @param string $filePath
	 * @return string
	 */
	protected function getRelativeFilePath( string $filePath ): string {
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			return $this->getContentInstallPackageRelativeFilePath( $filePath, $this->subDir );
		}
		return $this->getDefaultStorageRelativeFilePath( $filePath, $this->subDir );
	}

	/**
	 * @return string
	 */
	protected function getUploadPath(): string {
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			return $this->getContentInstallPackageUploadPath( $this->subDir );
		}
		return $this->getDefaultStorageUploadPath( $this->subDir, $this->getOutputName() );
	}

	/**
	 * @return string
	 */
	private function getBasePath(): string {
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			return $this->getContentInstallPackageBasePath( $this->dest, $this->subDir );
		}
		return $this->getDefaultStorageBasePath( $this->dest, $this->subDir );
	}

	private function getStorageOutputName(): string {
		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			return $this->getContentInstallPackageOutputName( $this->getOutputName(), $this->subDir );
		}
		return $this->getDefaultStorageOutputName( $this->getOutputName() );
	}
}
