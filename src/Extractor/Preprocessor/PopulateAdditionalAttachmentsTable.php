<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;

/**
 * Populate additional_attachments with attachments that are not part of page_attachments
 * or blog_post_attachments.
 *
 * The base filename is built from the original filename only.
 */
class PopulateAdditionalAttachmentsTable extends UpdateObjectAttachmentsTableBase {

	/** @inheritDoc */
	protected function getContentLabel(): string {
		return 'additional';
	}

	/** @inheritDoc */
	protected function storeAttachment(
		int $attachmentId, int $containerId, string $originalFilename, string $targetFilename
	): void {
		$this->writer->addAdditionalAttachment( $attachmentId, $originalFilename, $targetFilename );
	}

	protected function isValid( array $attachment ): bool {
		if ( !parent::isValid( $attachment ) ) {
			return false;
		}

		if ( isset( $attachment['space_id'] ) && $attachment['space_id'] !== '' ) {
			return true;
		}

		$attachmentId = (int)$attachment['attachment_id'];
		Log::to( 'db' )->warning(
			"Could not resolve a space for attachment ID $attachmentId; skipping."
		);
		return false;
	}

	/**
	 * Adds attachments that are not already tracked in page_attachments or blog_post_attachments.
	 *
	 * @throws \Exception
	 */
	protected function addAttachments(): void {
		$knownAttachmentIds = [];
		foreach ( $this->workspaceDB->getPageAttachments() as $pageAttachment ) {
			if ( isset( $pageAttachment['attachment_id'] ) ) {
				$knownAttachmentIds[(int)$pageAttachment['attachment_id']] = true;
			}
		}
		foreach ( $this->workspaceDB->getBlogPostAttachments() as $blogPostAttachment ) {
			if ( isset( $blogPostAttachment['attachment_id'] ) ) {
				$knownAttachmentIds[(int)$blogPostAttachment['attachment_id']] = true;
			}
		}

		$filenameBuilder = $this->createFilenameBuilder();

		/** @var array<int,array{containerId:int,origFilename:string,wikiTitle:string}> $collected */
		$collected = [];

		foreach ( $this->workspaceDB->getAttachments() as $attachment ) {
			if ( !$this->isValid( $attachment ) ) {
				continue;
			}

			$attachmentId = (int)$attachment['attachment_id'];
			if ( isset( $knownAttachmentIds[$attachmentId] ) ) {
				continue;
			}

			$containerId = (int)$attachment['container_id'];
			$attachmentSpaceId = (int)$attachment['space_id'];

			$attachmentOrigFilename = (string)$attachment['filename'];

			Log::to( 'console' )->debug(
				"Creating wiki title for attachment ID $attachmentId with title: $attachmentOrigFilename"
			);

			$attachmentWikiTitle = $this->buildAttachmentWikiTitle(
				$filenameBuilder,
				$attachmentId,
				$attachmentSpaceId,
				$attachmentOrigFilename,
				(string)$attachment['file_extension'],
				'error'
			);

			$collected[$attachmentId] = [
				'containerId' => $containerId,
				'origFilename' => (string)$attachment['filename'],
				'wikiTitle' => $attachmentWikiTitle,
			];
		}

		$this->finalizeAndStoreAttachments( $collected );
	}

}
