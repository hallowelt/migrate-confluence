<?php

namespace HalloWelt\MigrateConfluence\Composer\Processor;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;

/**
 * Generates Blog_Talk pages with cs-comments JSON slot for blog posts that have
 * Confluence blog-post-level comments.
 */
class BlogPostComments extends PageComments {

	/** @inheritDoc */
	protected function getOutputName(): string {
		return OutputPaths::BLOG_TALK_NAME;
	}

	/**
	 * @param int $pageId
	 * @return string|null
	 */
	protected function getWikiTitle( int $pageId ): ?string {
		return $this->dataLookup->getWikiBlogPostTitleFromBlogPostId( $pageId );
	}

	/**
	 * @param int $pageId
	 * @return string|null
	 */
	protected function getTalkTitle( int $pageId ): ?string {
		return $this->dataLookup->getWikiBlogPostCommentsFromBlogPostId( $pageId );
	}

	/**
	 * @return array
	 */
	protected function getComments(): array {
		$comments = [];
		if ( is_array( $this->currentSpaceIds ) ) {
			foreach ( $this->currentSpaceIds as $spaceId ) {
				$comments = array_merge(
					$comments,
					$this->dataLookup->getCommentsForBlogPosts( (int)$spaceId )
				);
			}
		} else {
			$comments = $this->dataLookup->getCommentsForBlogPosts();
		}

		return $comments;
	}

	/**
	 * @param string $wikiTitle
	 * @param string $talkTitle
	 * @return bool
	 */
	protected function skip( string $wikiTitle, string $talkTitle ): bool {
		if ( $this->skipHelper->skipBlogPost( $wikiTitle )
			|| $this->skipTalkTitleByConfiguration( $talkTitle ) ) {
			return true;
		}
		return false;
	}
}
