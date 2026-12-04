<?php

namespace HalloWelt\MigrateConfluence\Analyzer\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Analyzer\DataWriter\IAnalyzeDataWriter;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use SplFileInfo;
use XMLReader;

class Attachments extends ProcessorBase {

	/**
	 * @param IAnalyzeDataWriter $writer
	 * @param MigrationConfig $migrationConfig
	 * @param string $sourceBasePath
	 */
	public function __construct(
		private IAnalyzeDataWriter $writer,
		private MigrationConfig $migrationConfig,
		private string $sourceBasePath
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function doExecute(): void {
		$attachmentId = null;
		$properties = [];
		$collection = [];

		$this->xmlReader->read();
		while ( $this->xmlReader->nodeType !== XMLReader::END_ELEMENT ) {
			if ( $this->xmlReader->name === 'id' ) {
				if ( $this->xmlReader->nodeType === XMLReader::CDATA ) {
					$attachmentId = (int)$this->getCDATAValue();
				} else {
					$attachmentId = (int)$this->getTextValue();
				}
			} elseif ( $this->xmlReader->name === 'property' ) {
				$properties = $this->processPropertyNodes( $properties );
			} elseif ( $this->xmlReader->name === 'collection' ) {
				$collection = $this->processCollectionNodes( $collection );
			}
			$this->xmlReader->next();
		}

		if ( $attachmentId === null ) {
			return;
		}
		$referenceAttachmentId = $attachmentId;

		$confluenceFilename = '';
		if ( isset( $properties['fileName'] ) ) {
			$confluenceFilename = $properties['fileName'];
		}
		if ( $confluenceFilename === '' && isset( $properties['title'] ) ) {
			$confluenceFilename = $properties['title'];
		}

		$spaceId = null;
		if ( isset( $properties['space'] ) ) {
			$spaceId = (int)$properties['space'];
		}

		$containerContentId = -1;
		if ( isset( $properties['containerContent'] ) && $properties['containerContent'] !== '' ) {
			$containerContentId = (int)$properties['containerContent'];
		} elseif ( isset( $properties['content'] ) && $properties['content'] !== '' ) {
			// Older Confluence exports reference the owning page via the "content"
			// property instead of "containerContent".
			$containerContentId = (int)$properties['content'];
		}

		$contentStatus = null;
		if ( isset( $properties['contentStatus'] ) ) {
			$contentStatus = $properties['contentStatus'];
		}

		$version = '';
		if ( isset( $properties['version'] ) ) {
			$version = $properties['version'];
		}

		$originalVersionId = -1;
		if ( isset( $properties['originalVersion'] ) ) {
			$originalVersionId = (int)$properties['originalVersion'];
			$referenceAttachmentId = $originalVersionId;
		}

		if ( !$this->migrationConfig->getIncludeHistory() && $originalVersionId > 0 ) {
			return;
		}

		$historicalIds = [];
		if ( isset( $collection['historicalVersions'] ) ) {
			$historicalIds = $collection['historicalVersions'];
		}

		$lastModificationDate = '';
		if ( isset( $properties['lastModificationDate'] ) && $properties['lastModificationDate'] !== '' ) {
			$lastModificationDate = $properties['lastModificationDate'];
		} elseif ( isset( $properties['creationDate'] ) && $properties['creationDate'] !== '' ) {
			$lastModificationDate = $properties['creationDate'];
		}

		$revisionTimestamp = $this->buildTimestamp( $lastModificationDate );

		$lastModifier = '';
		if ( isset( $properties['lastModifier'] ) && $properties['lastModifier'] !== '' ) {
			$lastModifier = $properties['lastModifier'];
		} elseif ( isset( $properties['creator'] ) && $properties['creator'] !== '' ) {
			$lastModifier = $properties['creator'];
		}

		$attachmentReference = $this->makeAttachmentReference(
			$referenceAttachmentId,
			$containerContentId,
			$properties
		);

		$status = $this->writer->addAttachment(
			$attachmentId,
			$spaceId,
			$confluenceFilename,
			$this->guessFileExtension( $attachmentReference, $confluenceFilename ),
			$containerContentId,
			$contentStatus,
			$version,
			$revisionTimestamp,
			$lastModifier,
			$originalVersionId,
			$attachmentReference,
			$historicalIds,
			$properties,
			$collection
		);

		if ( !$status ) {
			$xmlFile = $this->xmlReader->baseURI;
			$xmlDir = dirname( $xmlFile );
			$xmlFilename = basename( $xmlFile );
			Log::to( 'db' )->critical(
				"Attachment ID $attachmentId already exists in the database."
					. " Source directory: '$xmlDir', file: '$xmlFilename'."
			);
		}
	}

	/**
	 * @param int $attachmentId
	 * @param int $containerContentId
	 * @param array $properties
	 * @return string
	 */
	private function makeAttachmentReference( int $attachmentId, int $containerContentId, array $properties ): string {
		// Try the default path first
		$attachmentsBasePath = $this->sourceBasePath;
		$attachmentsPath = $attachmentsBasePath . '/attachments';
		$potentialAttachmentRef = $attachmentsPath . "/" . $containerContentId . '/' . $attachmentId;

		// If attachment exists in the default path, use it
		if ( is_dir( $potentialAttachmentRef ) ) {
			// Use default path - no need to scan
		} else {
			// Only if not found in default path, scan other subdirectories
			// This handles multi-space conversions where directories have arbitrary names
			$expectedDir = $potentialAttachmentRef;
			$foundInAltDir = false;
			$parentPath = dirname( $this->sourceBasePath );
			if ( is_dir( $parentPath ) ) {
				$dirs = scandir( $parentPath );
				if ( $dirs !== false ) {
					foreach ( $dirs as $dir ) {
						if ( $dir === '.' || $dir === '..' ) {
							continue;
						}
						$potentialAttachmentsPath = $parentPath . '/' . $dir . '/attachments';
						if ( is_dir( $potentialAttachmentsPath ) ) {
							$potentialAttachmentRef = $potentialAttachmentsPath;
							$potentialAttachmentRef .= "/" . $containerContentId . '/' . $attachmentId;
							if ( is_dir( $potentialAttachmentRef ) ) {
								$attachmentsBasePath = $parentPath . '/' . $dir;
								$attachmentsPath = $attachmentsBasePath . '/attachments';
								Log::to( 'db' )->error(
									"Attachment ID $attachmentId not found in expected directory"
										. " '$expectedDir', found in '$potentialAttachmentRef' instead."
								);
								$foundInAltDir = true;
								break;
							}
						}
					}
				}
			}
			if ( !$foundInAltDir ) {
				Log::to( 'db' )->error(
					"Attachment ID $attachmentId not found in expected directory '$expectedDir'"
						. " and not found in any subdirectory of '$parentPath'."
				);
			}
		}

		$attachmentVersion = '';
		if ( isset( $properties['attachmentVersion'] ) ) {
			$attachmentVersion = $properties['attachmentVersion'];
		}
		if ( $attachmentVersion === '' ) {
			$attachmentVersion = $properties['version'];
		}
		if ( $attachmentVersion === '' ) {
			/**
			 * Sometimes there is no explicit version set in the "attachment" object. In such cases
			 * there we always fetch the highest number from the respective directory
			 */
			$attachmentVersion = '__LATEST__';
		}

		return $attachmentsPath . "/" . $containerContentId . '/' . $attachmentId . '/' . $attachmentVersion;
	}

	/**
	 * @param string $attachmentReference
	 * @param string $confluenceFilename
	 *
	 * @return string
	 */
	private function guessFileExtension( string $attachmentReference, string $confluenceFilename ): string {
		$file = new SplFileInfo( $attachmentReference );
		$fileExtension = $file->getExtension();

		if ( $fileExtension === '' ) {
			$filenameParts = explode( '.', $confluenceFilename );
			if ( count( $filenameParts ) > 1 ) {
				$fileExtension = end( $filenameParts );
			}
		}

		// A whitespace-only extension (e.g. from "Diagram. ") counts as none, so the .unknown fallback applies
		return trim( $fileExtension );
	}
}
