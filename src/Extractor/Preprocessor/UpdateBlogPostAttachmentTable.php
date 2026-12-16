<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

/**
 * Populates the blog_post_attachments table with wiki titles for all blog post attachments.
 */
class UpdateBlogPostAttachmentTable extends UpdateObjectAttachmentsTableBase {

	/** @inheritDoc */
	protected function getContentItems(): array {
		return $this->workspaceDB->getCurrentBlogPosts();
	}

	/** @inheritDoc */
	protected function getContentLabel(): string {
		return 'blog post';
	}

	/** @inheritDoc */
	protected function storeAttachment(
		int $attachmentId, int $containerId, string $originalFilename, string $targetFilename
	): void {
		$this->writer->addBlogPostAttachment(
			$attachmentId, $containerId, $originalFilename, $targetFilename
		);
	}

}
