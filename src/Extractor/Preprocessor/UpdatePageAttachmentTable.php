<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

/**
 * Populates the page_attachments table with wiki titles for all page attachments.
 */
class UpdatePageAttachmentTable extends UpdateObjectAttachmentsTableBase {

	/** @inheritDoc */
	protected function getContentItems(): array {
		return $this->workspaceDB->getCurrentPages();
	}

	/** @inheritDoc */
	protected function getContentLabel(): string {
		return 'page';
	}

	/** @inheritDoc */
	protected function storeAttachment(
		int $attachmentId, int $containerId, string $originalFilename, string $targetFilename
	): void {
		$this->writer->addPageAttachment(
			$attachmentId, $containerId, $originalFilename, $targetFilename
		);
	}

}
