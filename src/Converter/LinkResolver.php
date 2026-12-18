<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use InvalidArgumentException;

class LinkResolver {

	use ConversionHelper;

	/** @var array<int, array{scheme: string, host: string, port: int|null, path: string}> */
	private array $selfLinkBases = [];

	public function __construct( private readonly ConversionContext $context ) {
		foreach ( $context->migrationConfig->getConfluenceSelfLinkBaseUrls() as $baseUrl ) {
			$parts = parse_url( rtrim( $baseUrl, '/' ) );
			if (
				$parts === false || !isset( $parts['scheme'] ) || !isset( $parts['host'] )
				|| !in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true )
			) {
				throw new InvalidArgumentException( "Invalid Confluence self-link base URL: $baseUrl" );
			}
			$this->selfLinkBases[] = [
				'scheme' => strtolower( $parts['scheme'] ),
				'host' => strtolower( $parts['host'] ),
				'port' => $parts['port'] ?? null,
				'path' => rtrim( $parts['path'] ?? '', '/' ),
			];
		}
	}

	/**
	 * Resolves a Confluence page reference, retaining a broken-link title if it is unmigrated.
	 *
	 * @return array{title: string, isBroken: bool}
	 */
	public function resolvePage( DOMElement $page ): array {
		$contentId = trim( $page->getAttribute( 'ri:content-id' ) );
		$pageId = $this->parsePageId( $contentId );
		if ( $pageId !== null ) {
			$wikiTitle = $this->resolvePageId( $pageId );
			if ( $wikiTitle !== null ) {
				return [ 'title' => $wikiTitle, 'isBroken' => false ];
			}
		}

		$confluenceTitle = trim( $page->getAttribute( 'ri:content-title' ) );
		$spaceKey = trim( $page->getAttribute( 'ri:space-key' ) );
		$spaceId = $this->context->spaceId ?? 0;
		if ( $spaceKey !== '' ) {
			$spaceId = $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey ) ?? 0;
		}

		if ( $confluenceTitle !== '' ) {
			$wikiTitle = $this->context->dataLookup->getWikiPageTitleForLink(
				$this->context->spaceId ?? 0,
				$spaceId,
				$confluenceTitle
			);
			if ( $wikiTitle !== null ) {
				return [ 'title' => $wikiTitle, 'isBroken' => false ];
			}
		}

		$fallbackTitle = $confluenceTitle;
		if ( $fallbackTitle === '' && $contentId !== '' ) {
			$fallbackTitle = 'content-id-' . $contentId;
		}

		$fallbackSpaceKey = $spaceKey;
		if ( $fallbackSpaceKey === '' ) {
			$fallbackSpaceKey = $this->context->dataLookup->getSpaceKeyFromSpaceId( $spaceId ) ?? '';
		}
		if ( $fallbackSpaceKey !== '' ) {
			$fallbackPageTitle = $this->getConfluencePageKeyFromSpaceKey( $fallbackSpaceKey, $fallbackTitle );
		} else {
			$fallbackPageTitle = $this->getConfluencePageKeyFromSpaceId( $spaceId, $fallbackTitle );
		}

		return [ 'title' => $fallbackPageTitle, 'isBroken' => true ];
	}

	/**
	 * Resolves a Confluence page ID to the wiki title appropriate for the current space.
	 */
	public function resolvePageId( int $pageId ): ?string {
		$targetSpaceId = $this->context->dataLookup->getSpaceIdForPageId( $pageId );
		$confluenceTitle = $this->context->dataLookup->getConfluencePageTitleFromPageId( $pageId );
		if ( $targetSpaceId !== null && $confluenceTitle !== null ) {
			return $this->context->dataLookup->getWikiPageTitleForLink(
				$this->context->spaceId ?? 0,
				$targetSpaceId,
				$confluenceTitle
			);
		}

		return $this->context->dataLookup->getWikiBlogPostTitleFromBlogPostId( $pageId );
	}

	/**
	 * Resolves a configured Confluence self-URL to its migrated wiki target.
	 */
	public function resolveUrl( string $url ): ?string {
		$parts = parse_url( $url );
		if ( $parts === false ) {
			return null;
		}

		$path = $this->getSelfLinkPath( $parts );
		if ( $path === null ) {
			return null;
		}
		$path = '/' . trim( $path, '/' );

		parse_str( $parts['query'] ?? '', $query );
		$target = null;
		$isCommentTarget = false;
		if ( preg_match( '#^/download/attachments/([0-9]+)/(.+)$#i', $path, $matches ) === 1 ) {
			$target = $this->resolveAttachment( (int)$matches[1], rawurldecode( $matches[2] ) );
		} elseif ( preg_match( '#^/spaces/[^/]+/pages/([0-9]+)(?:/|$)#i', $path, $matches ) === 1 ) {
			$target = $this->resolvePageId( (int)$matches[1] );
		} elseif ( preg_match( '#^/spaces/[^/]+/blog/([0-9]+)(?:/|$)#i', $path, $matches ) === 1 ) {
			$target = $this->resolveBlogPostId( (int)$matches[1] );
		} elseif ( preg_match( '#^/spaces/([^/]+)/overview(?:/|$)#i', $path, $matches ) === 1 ) {
			$spaceId = $this->context->dataLookup->getSpaceIdFromSpaceKey( rawurldecode( $matches[1] ) );
			if ( $spaceId !== null ) {
				$target = $this->context->dataLookup->getSpaceMainPageWikiTitleForSpaceId( $spaceId );
			}
		} elseif ( preg_match( '#^/display/~([^/]+)(?:/|$)#i', $path, $matches ) === 1 ) {
			$target = 'User:' . $this->resolveConfluenceUsername( rawurldecode( $matches[1] ) );
		} elseif ( preg_match( '#^/display/([^/]+)/(.+)$#i', $path, $matches ) === 1 ) {
			$spaceKey = rawurldecode( $matches[1] );
			$title = urldecode( $matches[2] );
			if ( preg_match( '#^\d{4}/[^/]+/\d{1,2}/(.+)$#', $title, $blogTitle ) === 1 ) {
				$title = $blogTitle[1];
			}
			$target = $this->resolvePageTitle( $spaceKey, $title );
		} elseif ( preg_match( '#^/users/viewuserprofile\.action$#i', $path ) === 1 ) {
			$target = $this->resolveUser( $query );
		}

		if ( $target === null ) {
			$pageId = $this->parseQueryPageId( $query, [ 'pageId', 'contentId' ] );
			if ( $pageId !== null ) {
				$target = $this->resolvePageId( $pageId );
			}
		}

		if ( $target === null ) {
			$blogPostId = $this->parseQueryPageId( $query, [ 'blogPostId', 'blogpostId' ] );
			if ( $blogPostId !== null ) {
				$target = $this->resolveBlogPostId( $blogPostId );
			}
		}

		if ( $target === null ) {
			$commentId = $this->parseQueryPageId( $query, [ 'focusedCommentId', 'commentId' ] );
			if ( $commentId !== null ) {
				$target = $this->resolveCommentId( $commentId );
				$isCommentTarget = $target !== null;
			}
		}

		if ( $target === null ) {
			return null;
		}

		$fragment = $isCommentTarget
			? ( isset( $parts['fragment'] ) ? rawurldecode( $parts['fragment'] ) : '' )
			: $this->getFragment( $parts, $query );
		return $target . ( $fragment !== '' ? '#' . $fragment : '' );
	}

	/**
	 * Whether a URL belongs to a configured Confluence base or a recognized relative Confluence route.
	 */
	public function isSelfLinkUrl( string $url ): bool {
		$parts = parse_url( $url );
		return $parts !== false && $this->getSelfLinkPath( $parts ) !== null;
	}

	/**
	 * Returns the path relative to the configured Confluence base URL.
	 *
	 * @param array<string, mixed> $urlParts
	 */
	private function getSelfLinkPath( array $urlParts ): ?string {
		$urlPath = $urlParts['path'] ?? '';
		if ( !isset( $urlParts['host'] ) ) {
			if ( preg_match(
				'#^/(?:pages/viewpage\.action|display/|download/attachments/|spaces/|users/viewuserprofile\.action)#i',
				$urlPath
			) === 1 ) {
				return $urlPath;
			}
			return null;
		}

		$urlScheme = strtolower( $urlParts['scheme'] ?? '' );
		$urlHost = strtolower( $urlParts['host'] );
		$urlPort = $urlParts['port'] ?? null;

		foreach ( $this->selfLinkBases as $base ) {
			if (
				$urlScheme !== $base['scheme']
				|| $urlHost !== $base['host']
				|| $urlPort !== $base['port']
			) {
				continue;
			}

			if (
				$base['path'] === ''
				|| $urlPath === $base['path']
				|| str_starts_with( $urlPath, $base['path'] . '/' )
			) {
				return $base['path'] === '' ? $urlPath : substr( $urlPath, strlen( $base['path'] ) );
			}
		}

		return null;
	}

	/** Resolves a blog post ID to its migrated wiki title. */
	private function resolveBlogPostId( int $blogPostId ): ?string {
		return $this->context->dataLookup->getWikiBlogPostTitleFromBlogPostId( $blogPostId );
	}

	/** Resolves a comment ID to its migrated wiki title. */
	private function resolveCommentId( int $commentId ): ?string {
		return $this->context->dataLookup->getPageCommentWikiTitleFromCommentId( $commentId )
			?? $this->context->dataLookup->getBlogPostCommentWikiTitleFromCommentId( $commentId );
	}

	/** Resolves an attachment URL to its migrated Media title. */
	private function resolveAttachment( int $contentId, string $filename ): ?string {
		$spaceId = $this->context->dataLookup->getSpaceIdForPageId( $contentId );
		$confluenceTitle = $this->context->dataLookup->getConfluencePageTitleFromPageId( $contentId );
		if ( $spaceId === null || $confluenceTitle === null ) {
			$spaceId = $this->context->dataLookup->getSpaceIdForBlogPostId( $contentId );
			$confluenceTitle = $this->context->dataLookup->getConfluenceBlogPostTitleFromBlogPostId( $contentId );
		}
		if ( $spaceId === null || $confluenceTitle === null ) {
			return null;
		}

		$fileTitle = $this->context->dataLookup->getWikiFileTitleFromSpaceId(
			$spaceId,
			$confluenceTitle,
			$filename
		);
		return $fileTitle !== null ? 'Media:' . $fileTitle : null;
	}

	/**
	 * Resolves a display URL title in the specified Confluence space.
	 */
	private function resolvePageTitle( string $spaceKey, string $confluenceTitle ): ?string {
		$spaceId = $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
		if ( $spaceId === null ) {
			return null;
		}

		$pageTitle = $this->context->dataLookup->getWikiPageTitleForLink(
			$this->context->spaceId ?? 0,
			$spaceId,
			$confluenceTitle
		);
		return $pageTitle ?? $this->context->dataLookup->getWikiBlogPostTitleFromSpaceId( $spaceId, $confluenceTitle );
	}

	/**
	 * Resolves a user-profile URL to a wiki user title.
	 *
	 * @param array<string, mixed> $query
	 */
	private function resolveUser( array $query ): ?string {
		$userKey = $query['userKey'] ?? null;
		if ( is_string( $userKey ) && $userKey !== '' ) {
			$username = $this->context->dataLookup->getUsernameFromUserKey( $userKey ) ?? $userKey;
			return 'User:' . $username;
		}

		$username = $query['username'] ?? null;
		return is_string( $username ) && $username !== ''
			? 'User:' . $this->resolveConfluenceUsername( $username )
			: null;
	}

	/** Resolves an analyzed Confluence username while preserving unknown names. */
	private function resolveConfluenceUsername( string $confluenceUsername ): string {
		return $this->context->dataLookup->getUsernameFromConfluenceUsername( $confluenceUsername )
			?? $confluenceUsername;
	}

	/**
	 * Returns the first positive content ID found under the supplied query keys.
	 *
	 * @param array<string, mixed> $query
	 * @param string[] $keys
	 */
	private function parseQueryPageId( array $query, array $keys ): ?int {
		foreach ( $keys as $key ) {
			$value = $query[$key] ?? null;
			if ( is_string( $value ) || is_int( $value ) ) {
				$pageId = $this->parsePageId( (string)$value );
				if ( $pageId !== null ) {
					return $pageId;
				}
			}
		}
		return null;
	}

	/**
	 * Preserves a URL fragment or derives one for a focused comment.
	 *
	 * @param array<string, mixed> $urlParts
	 * @param array<string, mixed> $query
	 */
	private function getFragment( array $urlParts, array $query ): string {
		if ( isset( $urlParts['fragment'] ) && $urlParts['fragment'] !== '' ) {
			return rawurldecode( $urlParts['fragment'] );
		}

		$commentId = $this->parseQueryPageId( $query, [ 'focusedCommentId', 'commentId' ] );
		return $commentId !== null ? 'comment-' . $commentId : '';
	}

	private function parsePageId( string $value ): ?int {
		$pageId = filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return is_int( $pageId ) ? $pageId : null;
	}
}
