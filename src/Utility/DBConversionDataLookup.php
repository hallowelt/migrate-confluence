<?php

namespace HalloWelt\MigrateConfluence\Utility;

use Exception;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;

class DBConversionDataLookup {

	/**
	 * @param WorkspaceDB $workspaceDB
	 */
	public function __construct( private WorkspaceDB $workspaceDB ) {
	}

	/**
	 * @param string $userKey
	 * @return string|null
	 */
	public function getUsernameFromUserKey( string $userKey ): ?string {
		return $this->workspaceDB->getUsernameFromUserKey( $userKey );
	}

	/** Resolves a MediaWiki username from a Confluence username. */
	public function getUsernameFromConfluenceUsername( string $confluenceUsername ): ?string {
		return $this->workspaceDB->getUsernameFromConfluenceUsername( $confluenceUsername );
	}

	/**
	 * @param int $pageId
	 * @return array|null The properties of the given page or null, if an error occurred
	 */
	public function getPropertiesForPageId( int $pageId ): ?array {
		return $this->workspaceDB->getPropertiesForPageId( $pageId );
	}

	/**
	 * Resolves the cover picture of a page or blog post version.
	 *
	 * @param int $contentId
	 * @param bool $isBlogPost
	 * @return array|null Keys `url` (external cover), `file` (wiki file title of an attachment cover),
	 *  `position` (raw value) and `id`; both `url` and `file` are null if the attachment is missing.
	 */
	public function getCoverPicture( int $contentId, bool $isBlogPost = false ): ?array {
		$cover = $this->workspaceDB->getCoverPictureForContentId( $contentId, $isBlogPost );
		if ( $cover === null ) {
			return null;
		}

		$result = [ 'id' => $cover['id'], 'position' => $cover['position'], 'url' => null, 'file' => null ];
		if ( preg_match( '#^https?://#i', $cover['id'] ) ) {
			$result['url'] = $cover['id'];
		} else {
			$result['file'] = $this->workspaceDB->getAttachmentWikiTitleByFilestoreId(
				$cover['id'], $cover['containerId'], $isBlogPost
			);
		}

		return $result;
	}

	/**
	 * @param int $pageId
	 * @return string|null The wiki title the given Confluence page ID was migrated to, or null
	 */
	public function getWikiPageTitleFromPageId( int $pageId ): ?string {
		return $this->workspaceDB->getWikiPageTitleFromPageId( $pageId );
	}

	/** Returns the migrated title for a blog post ID. */
	public function getWikiBlogPostTitleFromBlogPostId( int $blogPostId ): ?string {
		return $this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $blogPostId );
	}

	/**
	 * @param string $markerRef
	 * @return array|null
	 */
	public function getInlineCommentsForMarkerRef( string $markerRef ): ?array {
		return $this->workspaceDB->getInlineCommentsForMarkerRef( $markerRef );
	}

	/**
	 * @return array
	 */
	public function getSpaceIdToPrefixMap(): array {
		return $this->workspaceDB->getMapSpaceIdToPrefix();
	}

	/**
	 * @param string $spaceKey
	 *
	 * @return int|null
	 */
	public function getSpaceIdFromSpaceKey( string $spaceKey ): ?int {
		// See src/Analyzer/Processor/Spaces
		if ( $spaceKey === 'GENERAL' ) {
			$spaceKey = '';
		}

		return $this->workspaceDB->getSpaceIdFromSpaceKey( $spaceKey );
	}

	/**
	 * Returns unique category labels used by pages, blog posts, and attachments in the given spaces.
	 *
	 * @param int[] $spaceIds
	 * @return string[] Labels found in the supplied spaces.
	 */
	public function getCategoryLabelsForSpaceIds( array $spaceIds ): array {
		return $this->workspaceDB->getCategoryLabelsForSpaceIds( $spaceIds );
	}

	/**
	 * @param int $bodyContentId
	 * @return int|null
	 */
	public function getSpaceIdForBodyContentId( int $bodyContentId ): ?int {
		return $this->workspaceDB->getSpaceIdForBodyContentId( $bodyContentId );
	}

	/**
	 * @param int $bodyContentId
	 * @return string|null
	 */
	public function getWikiTitleForBodyContentId( int $bodyContentId ): ?string {
		return $this->workspaceDB->getWikiTitleForBodyContentId( $bodyContentId );
	}

	/**
	 * @param int $bodyContentId
	 * @return string|null
	 */
	public function getConfluenceTitleForBodyContentId( int $bodyContentId ): ?string {
		return $this->workspaceDB->getConfluenceTitleForBodyContentId( $bodyContentId );
	}

	/**
	 * @param int $spaceId
	 * @return string|null
	 */
	public function getSpaceKeyFromSpaceId( int $spaceId ): ?string {
		return $this->workspaceDB->getSpaceKeyFromSpaceId( $spaceId );
	}

	/** Returns the target wiki language for a space, defaulting to English when unavailable. */
	public function getTargetWikiLanguageForSpaceId( ?int $spaceId ): string {
		if ( $spaceId === null ) {
			return 'en';
		}

		return $this->workspaceDB->getTargetWikiLanguageForSpaceId( $spaceId ) ?? 'en';
	}

	/**
	 * Get the mediawiki namespace for a given space key.
	 * If key is not found return the space key itself as namespace prefix.
	 *
	 * @param string $spaceKey
	 *
	 * @return string
	 */
	public function getSpacePrefixFromSpaceKey( string $spaceKey ): string {
		return $this->workspaceDB->getSpacePrefixFromSpaceKey( $spaceKey );
	}

	/**
	 * Get the mediawiki namespace for a given space key.
	 * If key is not found return the space key itself as namespace prefix.
	 *
	 * @param string $spaceKey
	 *
	 * @return string
	 */
	public function getNamespaceFromSpaceKey( string $spaceKey ): string {
		$spacePrefix = $this->getSpacePrefixFromSpaceKey( $spaceKey );
		if ( $spacePrefix === '' ) {
			return '';
		}
		return $spacePrefix;
	}

	/**
	 * @param int $spaceId
	 * @return string|null
	 */
	public function getSpaceMainPageWikiTitleForSpaceId( int $spaceId ): ?string {
		return $this->workspaceDB->getSpaceMainPageWikiTitleForSpaceId( $spaceId );
	}

	/** Returns the homepage page ID for a space. */
	public function getSpaceHomepageIdForSpaceId( int $spaceId ): ?int {
		return $this->workspaceDB->getSpaceHomepageIdForSpaceId( $spaceId );
	}

	/**
	 * Get the wiki page title for a given space key.
	 *
	 * @param int $spaceId
	 * @param string $confluenceTitle
	 *
	 * @return string|null
	 * @throws Exception
	 */
	public function getWikiPageTitleFromSpaceId(
		int $spaceId, string $confluenceTitle
	): ?string {
		return $this->workspaceDB->getWikiPageTitleFromSpaceId( $spaceId, $confluenceTitle );
	}

	/**
	 * Resolve a page title for links based on wiki grouping:
	 * - same wiki: use wiki_title
	 * - different wiki: use interwiki_title
	 * - if no wiki config exists: treat all spaces as same wiki
	 *
	 * @param int $currentSpaceId
	 * @param int $targetSpaceId
	 * @param string $confluenceTitle
	 *
	 * @return string|null
	 */
	public function getWikiPageTitleForLink(
		int $currentSpaceId,
		int $targetSpaceId,
		string $confluenceTitle
	): ?string {
		$titles = $this->workspaceDB->getPageTitlesFromSpaceId( $targetSpaceId, $confluenceTitle );
		if ( $titles === null ) {
			return null;
		}

		$wikiTitle = $titles['wiki_title'] ?? null;
		$interwikiTitle = $titles['interwiki_title'] ?? null;

		if ( $this->isSameWikiSpace( $currentSpaceId, $targetSpaceId ) ) {
			return $wikiTitle;
		}

		return $interwikiTitle ?: $wikiTitle;
	}

	/**
	 * @param int $spaceId
	 * @return string|null
	 */
	private function getWikiNameForSpaceId( int $spaceId ): ?string {
		$spaceKey = $this->workspaceDB->getSpaceKeyFromSpaceId( $spaceId );
		if ( $spaceKey === null ) {
			return null;
		}

		return $this->workspaceDB->getWikisConfigWikiNameForSpaceKey( $spaceKey );
	}

	/**
	 * @param int $currentSpaceId
	 * @param int $targetSpaceId
	 * @return bool
	 */
	private function isSameWikiSpace( int $currentSpaceId, int $targetSpaceId ): bool {
		if ( $currentSpaceId === $targetSpaceId ) {
			return true;
		}

		$currentWiki = $this->getWikiNameForSpaceId( $currentSpaceId );
		$targetWiki = $this->getWikiNameForSpaceId( $targetSpaceId );

		if ( $currentWiki === null && $targetWiki === null ) {
			// No wiki config present: all spaces are treated as one wiki.
			return true;
		}

		if ( $currentWiki === null || $targetWiki === null ) {
			return false;
		}

		return $currentWiki === $targetWiki;
	}

	/**
	 * Get the wiki blog post title for a given space key.
	 *
	 * @param int $spaceId
	 * @param string $confluenceTitle
	 *
	 * @return string|null
	 * @throws Exception
	 */
	public function getWikiBlogPostTitleFromSpaceId(
		int $spaceId, string $confluenceTitle
	): ?string {
		return $this->workspaceDB->getWikiBlogPostTitleFromSpaceId( $spaceId, $confluenceTitle );
	}

	/** Returns the migrated wiki title for a blog post ID. */
	public function getWikiBlogPostTitleFromBlogPostId( int $blogPostId ): ?string {
		return $this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $blogPostId );
	}

	/** Returns the Confluence title for a blog post ID. */
	public function getConfluenceBlogPostTitleFromBlogPostId( int $blogPostId ): ?string {
		return $this->workspaceDB->getConfluenceBlogPostTitleFromBlogPostId( $blogPostId );
	}

	/** Returns the migrated wiki title for a page comment ID. */
	public function getPageCommentWikiTitleFromCommentId( int $commentId ): ?string {
		return $this->workspaceDB->getPageCommentWikiTitleFromCommentId( $commentId );
	}

	/** Returns the migrated wiki title for a blog post comment ID. */
	public function getBlogPostCommentWikiTitleFromCommentId( int $commentId ): ?string {
		return $this->workspaceDB->getBlogPostCommentWikiTitleFromCommentId( $commentId );
	}

	/** Returns the space ID containing a blog post. */
	public function getSpaceIdForBlogPostId( int $blogPostId ): ?int {
		return $this->workspaceDB->getSpaceIdForBlogPostId( $blogPostId );
	}

	/**
	 * Get the wiki file title for a given space key, confluence title and original attachment filename.
	 * If no entry is found, return the original attachment filename as title
	 * and mark it as broken link (isBroken = true) in the returned array.
	 *
	 * @param int $spaceId
	 * @param string $confluenceTitle
	 * @param string $originalAttachmentFilename
	 * @return string|null
	 */
	public function getWikiFileTitleFromSpaceId(
		int $spaceId, string $confluenceTitle, string $originalAttachmentFilename
	): ?string {
		return $this->workspaceDB->getWikiFileTitleFromSpaceId(
			$spaceId, $confluenceTitle, $originalAttachmentFilename
		);
	}

	/**
	 * Returns target file titles with their full metadata for all attachments on a page.
	 * The returned array is keyed by confluence file key. Each value contains 'targetTitle'
	 * plus any additional metadata fields (e.g. 'labels', 'mediaType', etc.).
	 *
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return array
	 */
	public function getAttachmentMetadataForPage(
		int $spaceId, string $rawPageTitle
	): array {
		return $this->workspaceDB->getAttachmentMetadataForPage( $spaceId, $rawPageTitle );
	}

	/**
	 * Returns target file titles with their full metadata for all attachments on a blog post.
	 * The returned array is keyed by confluence file key. Each value contains 'targetTitle'
	 * plus any additional metadata fields (e.g. 'labels', 'mediaType', etc.).
	 *
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return array
	 */
	public function getAttachmentMetadataForBlogPost(
		int $spaceId, string $rawPageTitle
	): array {
		return $this->workspaceDB->getAttachmentMetadataForBlogPost( $spaceId, $rawPageTitle );
	}

	/**
	 * @param string $attachmentTargetFileTitle
	 * @return string|null
	 */
	public function getAttachmentContent( string $attachmentTargetFileTitle ): ?string {
		$reference = $this->workspaceDB->getAttachmentReference( $attachmentTargetFileTitle );
		if ( $reference === null || !file_exists( $reference ) ) {
			return null;
		}
		$content = file_get_contents( $reference );
		if ( $content === false ) {
			return null;
		}
		return $content;
	}

	/**
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return array
	 */
	public function getWikiFileTitlesForPage( int $spaceId, string $rawPageTitle ): array {
		return $this->workspaceDB->getWikiFileTitlesForPage( $spaceId, $rawPageTitle );
	}

	/**
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return array
	 */
	public function getWikiFileTitlesForBlogPost( int $spaceId, string $rawPageTitle ): array {
		return $this->workspaceDB->getWikiFileTitlesForBlogPost( $spaceId, $rawPageTitle );
	}

	/**
	 * @param int $pageId
	 *
	 * @return array
	 */
	public function getPageAttachmentsForPageId( int $pageId ): array {
		return $this->workspaceDB->getPageAttachmentsForPageId( $pageId );
	}

	/** Returns attachment mappings for pages in a space. */
	public function getPageAttachments( ?int $spaceId = null ): array {
		return $this->workspaceDB->getPageAttachments( $spaceId );
	}

	/** Returns attachment mappings for blog posts in a space. */
	public function getBlogPostAttachments( ?int $spaceId = null ): array {
		return $this->workspaceDB->getBlogPostAttachments( $spaceId );
	}

	/**
	 * @param int $pageId
	 * @return string[]
	 */
	public function getPagesHistoricalBodiesForPageId( int $pageId ): array {
		return $this->workspaceDB->getPagesHistoricalBodiesForPageId( $pageId );
	}

	/**
	 * @param int $templateId
	 * @return string|null
	 */
	public function getTemplateTitleFromTemplateId( int $templateId ): ?string {
		return $this->workspaceDB->getTemplateTitleFromTemplateId( $templateId );
	}

	/**
	 * @param int $pageId
	 * @return string|null
	 */
	public function getInvalidPageWikiTitleReason( int $pageId ): ?string {
		return $this->workspaceDB->getInvalidPageWikiTitleReason( $pageId );
	}

	/**
	 * @param int $blogPostId
	 * @return string|null
	 */
	public function getInvalidBlogPostWikiTitleReason( int $blogPostId ): ?string {
		return $this->workspaceDB->getInvalidBlogPostWikiTitleReason( $blogPostId );
	}

	/**
	 * @param int $templateId
	 * @return string|null
	 */
	public function getInvalidPageTemplateTitleReason( int $templateId ): ?string {
		return $this->workspaceDB->getInvalidPageTemplateTitleReason( $templateId );
	}

	public function getPageByWikiTitle( string $wikiTitle ): ?array {
		return $this->workspaceDB->getPageByWikiTitle( $wikiTitle );
	}

	/**
	 * @param int $pageId
	 * @return string|null
	 */
	public function getConfluencePageTitleFromPageId( int $pageId ): ?string {
		return $this->workspaceDB->getConfluencePageTitleFromPageId( $pageId );
	}

	/**
	 * @param int $pageId
	 * @return int|null
	 */
	public function getSpaceIdForPageId( int $pageId ): ?int {
		return $this->workspaceDB->getSpaceIdForPageId( $pageId );
	}

	public function getConfluencePageBodyContent( array $bodyContentIds ): ?string {
		$bodyContent = "";
		foreach ( $bodyContentIds as $bodyContentId ) {
			$body = $this->workspaceDB->getBodyContentBodyByBodyContentId( $bodyContentId );

			if ( $body ) {
				$bodyContent .= $body;
			}
		}

		if ( empty( $bodyContent ) ) {
			return null;
		}

		return $bodyContent;
	}
}
