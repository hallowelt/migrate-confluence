<?php

namespace HalloWelt\MigrateConfluence\Composer\Processor;

use HalloWelt\Mediawiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;
use HalloWelt\MigrateConfluence\Utility\ComposerSkipHelper;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\DrawIOFileHandler;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use Symfony\Component\Console\Output\Output;

class Files extends FileProcessorBase {

	/**
	 * @param DBComposerDataLookup $dataLookup
	 * @param Workspace $workspace
	 * @param Output $output
	 * @param string $dest
	 * @param MigrationConfig $migrationConfig
	 * @param ComposerDeploymentInfo $deploymentInfo
	 * @param ComposerSkipHelper $skipHelper
	 */
	public function __construct(
		protected DBComposerDataLookup $dataLookup,
		protected Workspace $workspace,
		protected Output $output,
		protected string $dest,
		protected MigrationConfig $migrationConfig,
		protected ComposerDeploymentInfo $deploymentInfo,
		protected ComposerSkipHelper $skipHelper
	) {
		parent::__construct( $dataLookup, $workspace, $output, $dest, $migrationConfig );
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		$this->addPageAttachments();
		$this->addBlogPostAttachments();
		$this->addAdditionalAttachments();
		$this->addGeneratedSvgs();

		if ( $this->numOfRevisions > 0 ) {
			$this->writeOutputFile();
		}
	}

	/**
	 * Add files related to pages
	 *
	 * @return void
	 */
	private function addPageAttachments(): void {
		Log::to( 'console' )->debug( "Adding page attachments..." );

		$pageAttachments = [];
		if ( is_array( $this->currentSpaceIds ) ) {
			foreach ( $this->currentSpaceIds as $spaceId ) {
				$pageAttachments = array_merge(
					$pageAttachments,
					$this->dataLookup->getPageAttachments( (int)$spaceId )
				);
			}
		} else {
			$pageAttachments = $this->dataLookup->getPageAttachments();
		}

		foreach ( $pageAttachments as $pageAttachment ) {
			$assocPageTitle = $this->dataLookup->getWikiPageTitleFromPageId(
				$pageAttachment['page_id']
			);
			if ( $this->skipHelper->skipWikiTitle( $assocPageTitle ) ) {
				Log::to( 'console' )->info( "Skip attachments for page title $assocPageTitle." );
				continue;
			}
			Log::to( 'console' )->debug( "Processing attachments for page title $assocPageTitle ..." );
			$this->processAttachment(
				$pageAttachment,
				$assocPageTitle,
				$this->dataLookup->getPageConstraints( (int)$pageAttachment['page_id'] )
			);
		}
	}

	/**
	 * Add files related to blog posts
	 *
	 * @return void
	 */
	private function addBlogPostAttachments(): void {
		Log::to( 'console' )->debug( "Adding blog post attachments..." );

		$blogPostAttachments = [];
		if ( is_array( $this->currentSpaceIds ) ) {
			foreach ( $this->currentSpaceIds as $spaceId ) {
				$blogPostAttachments = array_merge(
					$blogPostAttachments,
					$this->dataLookup->getBlogPostAttachments( (int)$spaceId )
				);
			}
		} else {
			$blogPostAttachments = $this->dataLookup->getBlogPostAttachments();
		}

		foreach ( $blogPostAttachments as $blogPostAttachment ) {
			$assocPageTitle = $this->dataLookup->getWikiBlogPostTitleFromBlogPostId(
				$blogPostAttachment['blog_post_id']
			);
			if ( $this->skipHelper->skipWikiTitle( $assocPageTitle ) ) {
				Log::to( 'console' )->info( "Skip attachments for blog post title $assocPageTitle." );
				continue;
			}
			Log::to( 'console' )->debug( "Processing attachments for blog post title $assocPageTitle ..." );
			$this->processAttachment(
				$blogPostAttachment,
				$assocPageTitle,
				$this->dataLookup->getPageConstraints( (int)$blogPostAttachment['blog_post_id'] )
			);
		}
	}

	/**
	 * Process a single attachment entry (from either page_attachments or blog_post_attachments)
	 * and write all its file revisions into the output XML.
	 *
	 * @param array $attachmentRecord Row from page_attachments or blog_post_attachments,
	 *   must contain 'attachment_id' and 'target_attachment_filename'.
	 * @param string|null $assocPageTitle Wiki title of the owning page or blog post.
	 * @param array|null $ownerConstraints Constraints of the owning page or blog post.
	 * @return void
	 */
	private function processAttachment(
		array $attachmentRecord, ?string $assocPageTitle, ?array $ownerConstraints
	): void {
		$attachmentId = $attachmentRecord['attachment_id'];
		$attachmentPageTitle = $attachmentRecord['target_attachment_filename'];

		if ( $this->skipAttachmentId( $attachmentId, $attachmentPageTitle ) ) {
			$this->deploymentInfo->addSkippedPage( $attachmentPageTitle );
			return;
		}

		$filename = $this->generalizeFilename( $attachmentPageTitle );

		// We do not need DrawIO data files in our wiki, just PNG image
		if ( $this->isDrawioDataFile( $filename ) ) {
			return;
		}

		$this->registerPageConstraints( $attachmentPageTitle, $ownerConstraints );

		$uploadPath = $this->getUploadPath();
		$pageText = $this->dataLookup->getAttachmentDescription( (int)$attachmentId );

		$attachments = $this->dataLookup->getAttachmentRevisionsForAttachmentId( $attachmentId );
		foreach ( $attachments as $attachment ) {
			if ( isset( $attachment['attachment_reference'] ) ) {
				$timestamp = $attachment['revision_timestamp'];
				/* the file's author is in $attachment['last_modifier'] . To use this information,
				 * though, we need to make sure somehow that the user exists in the wiki,
				 * otherwise the file import will crash.
				 */
				$filePath = $attachment['attachment_reference'];

				if ( file_exists( $filePath ) ) {
					Log::to( 'console' )->debug( "Attachment: $filename in version from $timestamp" );
				} else {
					Log::to( 'console' )->warning( "Attachment $filename in version from $timestamp was not found!" );
					continue;
				}

				$doHardLinks = true;
				$testFilePath = $this->dest . '/images/' . $filename;
				if ( file_exists( $testFilePath ) ) {
					Log::to( 'console' )->info( "Attachment file override detected. Using override!" );
					$filePath = $testFilePath;
					$doHardLinks = false;
				} elseif ( file_exists( $filePath ) ) {
					Log::to( 'console' )->debug( "Upload attachment file." );
				} else {
					Log::to( 'console' )->warning( "Attachment file not found (ID: $attachmentId)!" );
					continue;
				}

				$uploadFilePath = "$uploadPath/$timestamp-$filename";
				$this->workspace->copyFile(
					$filePath,
					$uploadFilePath,
					$doHardLinks
				);

				// XML containing files is supported by MediaWiki dumpBackup but can not be imported
				$this->addFileRevision(
					$attachmentPageTitle,
					$this->getRelativeFilePath( $uploadFilePath ),
					$timestamp,
					'',
					$pageText
				);

				// Log file extension
				$this->deploymentInfo->addFileExtension( $attachment['file_extension'] );
			} else {
				Log::to( 'console' )->warning(
					"Attachment file '{$attachment['attachment_reference']}' was not found!" );
			}
		}
	}

	/**
	 * Add additional files related to spaces but not to pages
	 *
	 * @return void
	 */
	private function addAdditionalAttachments(): void {
		Log::to( 'console' )->debug( "Adding additional attachments..." );

		$additionalAttachments = [];
		if ( is_array( $this->currentSpaceIds ) ) {
			foreach ( $this->currentSpaceIds as $spaceId ) {
				$additionalAttachments = array_merge(
					$additionalAttachments,
					$this->dataLookup->getAdditionalAttachments( (int)$spaceId )
				);
			}
		} else {
			$additionalAttachments = $this->dataLookup->getAdditionalAttachments();
		}

		$uploadPath = $this->getUploadPath();

		foreach ( $additionalAttachments as $additionalAttachment ) {

			$attachmentId = $additionalAttachment['attachment_id'];

			$attachmentPageTitle = $additionalAttachment['target_attachment_filename'];

			if ( $this->skipAttachmentId( $attachmentId, $attachmentPageTitle ) ) {
				$this->deploymentInfo->addSkippedPage( $attachmentPageTitle );
				continue;
			}

			$filename = $this->generalizeFilename( $attachmentPageTitle );

			$attachments = $this->dataLookup->getAttachmentRevisionsForAttachmentId( $attachmentId );
			foreach ( $attachments as $attachment ) {

				$drawIoFileHandler = new DrawIOFileHandler();

				// We do not need DrawIO data files in our wiki, just PNG image
				if ( $drawIoFileHandler->isDrawIODataFile( $filename ) ) {
					continue;
				}

				if ( isset( $attachment['attachment_reference'] ) ) {
					$filePath = $attachment['attachment_reference'];

					if ( file_exists( $filePath ) ) {
						Log::to( 'console' )->debug( "Attachment: $filename" );
					} else {
						Log::to( 'console' )->warning(
							"Attachment file '{$attachment['attachment_reference']}' was not found!" );
						continue;
					}

					$doHardLinks = true;
					// Check for temporary files created by converter (e.g. a drawio file)
					$testFilePath = $this->dest . '/images/' . $filename;
					if ( file_exists( $testFilePath ) ) {
						Log::to( 'console' )->info( "Attachment file override detected. Using override!" );
						$filePath = $testFilePath;
						$doHardLinks = false;
					} elseif ( file_exists( $filePath ) ) {
						Log::to( 'console' )->debug( "Upload attachment file." );
					} else {
						Log::to( 'console' )->warning( "Attachment file not found (ID: $attachmentId)!" );
						continue;
					}

					$uploadFilePath = "$uploadPath/$filename";
					$this->workspace->copyFile(
						$filePath,
						$uploadFilePath,
						$doHardLinks
					);

					$timestamp = $attachment['revision_timestamp'];
					/* same as above: to use the author info in $attachment['last_modifier'],
					 * we need target wiki user info (or be sure that we import the user ourselfs).
					 */

					$pageText = $this->dataLookup->getAttachmentDescription( (int)$attachmentId );

					// Not attached to a page or blog post: nobody to inherit from
					$this->registerPageConstraints( $attachmentPageTitle, null );

					// XML containing files is supported by MediaWiki dumpBackup but can not be imported
					$this->addFileRevision(
						$attachmentPageTitle,
						$this->getRelativeFilePath( $uploadFilePath ),
						$timestamp,
						'',
						$pageText
					);

					// Log file extension
					$this->deploymentInfo->addFileExtension( $attachment['file_extension'] );
				} else {
					Log::to( 'console' )->warning(
						"Attachment file '{$attachment['attachment_reference']}' was not found!" );
				}
			}
		}
	}

	/**
	 * Add SVG files generated during conversion (e.g. rendered roadmap diagrams).
	 * Unlike regular attachments these have no Confluence attachment record; the
	 * Converter step already wrote them to $this->dest . '/images/' and logged
	 * them via IConverterDataWriter::addRoadmapSvg().
	 *
	 * @return void
	 */
	private function addGeneratedSvgs(): void {
		Log::to( 'console' )->debug( "Adding generated SVGs..." );

		$generatedSvgs = [];
		if ( is_array( $this->currentSpaceIds ) ) {
			foreach ( $this->currentSpaceIds as $spaceId ) {
				$generatedSvgs = array_merge(
					$generatedSvgs,
					$this->dataLookup->getRoadmapSvgs( (int)$spaceId )
				);
			}
		} else {
			$generatedSvgs = $this->dataLookup->getRoadmapSvgs();
		}

		$uploadPath = $this->getUploadPath();

		foreach ( $generatedSvgs as $generatedSvg ) {
			$filename = $generatedSvg['svg_filename'];

			$wikiTitle = $this->getGeneratedSvgWikiTitle( $generatedSvg );
			if ( $wikiTitle !== null && $this->skipHelper->skipWikiTitle( $wikiTitle ) ) {
				Log::to( 'console' )->info( "Skip generated SVG $filename for $wikiTitle." );
				continue;
			}

			$filePath = $this->dest . '/images/' . $filename;
			if ( !file_exists( $filePath ) ) {
				Log::to( 'console' )->warning( "Generated SVG not found: $filename" );
				continue;
			}
			Log::to( 'console' )->debug( "Generated SVG: $filename" );

			$svgContent = file_get_contents( $filePath );
			$uploadFilePath = $this->workspace->saveUploadFile( $filename, $svgContent, $uploadPath );

			$this->registerPageConstraints( $filename, null );
			$this->addFileRevision(
				$filename,
				$this->getRelativeFilePath( $uploadFilePath ),
				'',
				'',
				''
			);

			$this->deploymentInfo->addFileExtension( 'svg' );
		}
	}

	/**
	 * Finds the wiki title of the page or blog post that contains the macro which
	 * generated the SVG. Returns null if it can't be told, so the SVG is kept.
	 *
	 * @param array $generatedSvg Row from roadmap_svgs
	 * @return string|null
	 */
	private function getGeneratedSvgWikiTitle( array $generatedSvg ): ?string {
		if ( $generatedSvg['space_id'] === null ) {
			return null;
		}
		$spaceId = (int)$generatedSvg['space_id'];
		$title = $generatedSvg['confluence_title'];

		return $this->dataLookup->getWikiPageTitleFromSpaceId( $spaceId, $title )
			?? $this->dataLookup->getWikiBlogPostTitleFromSpaceId( $spaceId, $title );
	}
}
