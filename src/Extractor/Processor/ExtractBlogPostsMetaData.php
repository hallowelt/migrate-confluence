<?php

namespace HalloWelt\MigrateConfluence\Extractor\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;

/**
 */
class ExtractBlogPostsMetaData extends ExtractPagesMetaData {

	/**
	 * @return void
	 */
	public function execute(): void {
		$labellingIdsByContent = $this->getLabellingIdsByContent();

		foreach ( $this->workspaceDB->getBlogPosts() as $blogPost ) {
			if ( !isset( $blogPost['page_id'] ) ) {
				continue;
			}

			$pageId = (int)$blogPost['page_id'];
			$collection = json_decode( $blogPost['collection'] ?? '{}', true ) ?? [];
			$labellings = $collection['labellings'] ?? [];
			$labellings = array_values( array_unique( array_merge(
				$labellings,
				$labellingIdsByContent[$pageId] ?? []
			) ) );

			$categories = $this->getCategoryMeta( $labellings );

			if ( empty( $categories ) ) {
				continue;
			}

			$this->writer->addBlogPostMeta(
				$pageId,
				[
					'categories' => $categories
				]
			);

			Log::to( 'db' )->info(
				"Add blog post meta for page {$blogPost['wiki_title']}"
			);
		}
	}

}
