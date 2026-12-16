<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

use Exception;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\ProcessorBase;
use HalloWelt\MigrateConfluence\Utility\FilenameBuilder;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * Base class for preprocessors that populate an attachment table.
 *
 * Subclasses provide the content-type-specific DB operations while
 * this class owns shared filename generation and storage.
 */
abstract class UpdateObjectAttachmentsTableBase extends ProcessorBase {

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param IExtractorDataWriter $writer
	 * @param MigrationConfig $migrationConfig
	 */
	public function __construct(
		WorkspaceDB $workspaceDB,
		IExtractorDataWriter $writer,
		protected MigrationConfig $migrationConfig,
	) {
		parent::__construct( $workspaceDB, $writer );
	}

	/**
	 * Builds base filenames and stores attachments belonging to this table.
	 * @throws Exception
	 */
	public function execute(): void {
		$this->addAttachments();
	}

	/**
	 * Returns all content items (pages or blog posts) as arrays with at least
	 * 'page_id' and 'wiki_title' keys.
	 * Subclasses that rely on the default addAttachments() implementation must override this.
	 *
	 * @return array
	 */
	protected function getContentItems(): array {
		return [];
	}

	/**
	 * Returns a human-readable label for the content type, used in log messages.
	 * E.g. "page" or "blog post".
	 *
	 * @return string
	 */
	abstract protected function getContentLabel(): string;

	/**
	 * Persists a new attachment entry to the attachment table.
	 *
	 * @param int $attachmentId
	 * @param int $containerId
	 * @param string $originalFilename
	 * @param string $targetFilename
	 * @return void
	 */
	abstract protected function storeAttachment(
		int $attachmentId, int $containerId, string $originalFilename, string $targetFilename
	): void;

	/**
	 * Collects eligible attachments and stores their base filenames.
	 * @throws Exception
	 */
	protected function addAttachments(): void {
		$contentIdToWikiTitleMap = [];
		foreach ( $this->getContentItems() as $item ) {
			if ( !isset( $item['page_id'] ) ) {
				continue;
			}

			$contentId = (int)$item['page_id'];
			$wikiTitle = '';
			if ( isset( $item['wiki_title'] ) ) {
				$wikiTitle = (string)$item['wiki_title'];
			}

			if ( $wikiTitle === '' ) {
				$pageTitle = $this->workspaceDB->getWikiPageTitleFromPageId( $contentId );
				if ( $pageTitle !== null ) {
					$wikiTitle = $pageTitle;
				}
			}

			if ( $wikiTitle === '' ) {
				$blogPostTitle = $this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $contentId );
				if ( $blogPostTitle !== null ) {
					$wikiTitle = $blogPostTitle;
				}
			}

			if ( $wikiTitle === '' ) {
				continue;
			}

			$contentIdToWikiTitleMap[$contentId] = $wikiTitle;
		}

		if ( $contentIdToWikiTitleMap === [] ) {
			return;
		}

		$filenameBuilder = $this->createFilenameBuilder();

		/** @var array<int,array{containerId:int,origFilename:string,wikiTitle:string}> $collected */
		$collected = [];

		foreach ( $this->workspaceDB->getAttachments() as $attachment ) {
			if ( !$this->isValid( $attachment ) ) {
				continue;
			}

			$containerId = (int)$attachment['container_id'];
			if ( !isset( $contentIdToWikiTitleMap[$containerId] ) ) {
				continue;
			}

			$attachmentId = (int)$attachment['attachment_id'];
			$attachmentSpaceId = (int)$attachment['space_id'];
			$attachmentOrigFilename = (string)$attachment['filename'];
			$attachmentFileExtension = (string)$attachment['file_extension'];

			Log::to( 'console' )->debug(
				"Creating wiki title for attachment ID $attachmentId with title: $attachmentOrigFilename"
			);

			$attachmentWikiTitle = $this->buildAttachmentWikiTitle(
				$filenameBuilder,
				$attachmentId,
				$attachmentSpaceId,
				$attachmentOrigFilename,
				$attachmentFileExtension,
				'warning'
			);

			$collected[$attachmentId] = [
				'containerId' => $containerId,
				'origFilename' => $attachment['filename'],
				'wikiTitle' => $attachmentWikiTitle,
			];
		}

		$this->finalizeAndStoreAttachments( $collected );
	}

	/**
	 * Checks that an attachment row has all fields and values required to build a wiki title.
	 */
	protected function isValid( array $attachment ): bool {
		/**
		 * Older formats dont have a contentStatus property,
		 * but its safe to treat a missing contentStatus as current because
		 * the analyzer already checks those.
		 */
		if ( isset( $attachment['content_status'] ) && $attachment['content_status'] !== 'current' ) {
			return false;
		}

		// History versions are revisions of the head attachment and are uploaded under its title
		if ( (int)( $attachment['original_version_id'] ?? -1 ) !== -1 ) {
			return false;
		}

		return isset( $attachment['attachment_id'] ) &&
			isset( $attachment['filename'] ) &&
			isset( $attachment['container_id'] );
	}

	/**
	 * Builds a base wiki filename without resolving collisions.
	 *
	 * @param FilenameBuilder $filenameBuilder
	 * @param integer $attachmentId
	 * @param integer $attachmentSpaceId
	 * @param string $attachmentOrigFilename
	 * @param string $attachmentFileExtension
	 * @param string $logLevelOnBuildFailure Log level used when FilenameBuilder throws.
	 * @return string
	 */
	protected function buildAttachmentWikiTitle(
		FilenameBuilder $filenameBuilder,
		int $attachmentId,
		int $attachmentSpaceId,
		string $attachmentOrigFilename,
		string $attachmentFileExtension,
		string $logLevelOnBuildFailure = 'warning'
	): string {
		$extensionWithDot = '';
		if ( $attachmentFileExtension !== '' ) {
			$fileExtension = ltrim( $attachmentFileExtension, '.' );
			if ( $fileExtension !== '' ) {
				$extensionWithDot = '.' . $fileExtension;
			}
		}

		try {
			$attachmentWikiTitle = $filenameBuilder->buildFromAttachmentData(
				$attachmentSpaceId,
				$attachmentOrigFilename,
				''
			);
		} catch ( Exception $ex ) {
			Log::to( 'db' )->log(
				$logLevelOnBuildFailure,
				"Could not build target filename for attachment $attachmentId: "
				. $ex->getMessage()
			);
			throw $ex;
		}

		if ( $attachmentWikiTitle === '' ) {
			$message = "FilenameBuilder delivers empty wiki title for attachment id $attachmentId";
			Log::to( 'db' )->error( $message );
			throw new Exception( $message );
		}

		if ( $extensionWithDot !== '' && !str_ends_with( $attachmentWikiTitle, $extensionWithDot ) ) {
			$attachmentWikiTitle .= $extensionWithDot;
		}

		return $attachmentWikiTitle;
	}

	/**
	 * Persists base filenames; the following preprocessor handles collisions and compression.
	 *
	 * @param array<int,array{containerId:int,origFilename:string,wikiTitle:string}> $collected
	 * @return void
	 */
	protected function finalizeAndStoreAttachments( array $collected ): void {
		foreach ( $collected as $attachmentId => $data ) {
			Log::to( 'console' )->debug(
				"Add {$this->getContentLabel()} attachment for attachment ID $attachmentId"
				. " with title: {$data['wikiTitle']}"
			);

			$this->storeAttachment(
				$attachmentId,
				$data['containerId'],
				$data['origFilename'],
				$data['wikiTitle']
			);
		}
	}

	/**
	 * Builds file titles without a space namespace unless the compatibility mode requires it.
	 */
	protected function createFilenameBuilder(): FilenameBuilder {
		$spaceIdToPrefixMap = $this->getMapSpaceIdToPrefix();
		if ( !$this->migrationConfig->getExtNsFileRepoCompat() ) {
			// TODO: Remove this compatibility-specific namespace handling if the option is retired.
			$spaceIdToPrefixMap = array_fill_keys( array_keys( $spaceIdToPrefixMap ), '' );
		}

		return new FilenameBuilder( $spaceIdToPrefixMap, $this->migrationConfig );
	}

	/**
	 * Builds the space_id => prefix map used for attachment title generation.
	 *
	 * @return array
	 */
	protected function getMapSpaceIdToPrefix(): array {
		return $this->workspaceDB->getMapSpaceIdToPrefix();
	}

}
