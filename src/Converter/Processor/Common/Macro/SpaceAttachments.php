<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Renders attachments in a space as a static list linked to their owning content.
 */
class SpaceAttachments implements IProcessor {

	use ConversionHelper;

	public const MACRO_NAME = 'space-attachments';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const PARAMETER_NAMES = [ 'showFilter', 'space' ];

	public function __construct( private ConversionContext $context ) {
	}

	/** @inheritDoc */
	public function process( DOMDocument $dom ): void {
		if (
			// Only process the macro if we're on the space homepage of the current space.
			$this->context->contentType !== 'page'
			|| $this->context->spaceId === null
			|| $this->context->pageId !== $this->context->dataLookup->getSpaceHomepageIdForSpaceId(
				$this->context->spaceId
			)
		) {
			return;
		}

		$xpath = new DOMXPath( $dom );
		$macroNodes = [];
		$macroQuery = '//*[local-name()="macro" or local-name()="structured-macro"]';
		foreach ( $xpath->query( $macroQuery ) as $node ) {
			if ( $node instanceof DOMElement && $node->getAttribute( 'ac:name' ) === self::MACRO_NAME ) {
				$macroNodes[] = $node;
			}
		}

		foreach ( $macroNodes as $macro ) {
			if ( $macro->parentNode === null ) {
				continue;
			}
			$params = $this->extractMacroParams( $macro );
			$wikitext = $params === null ? null : $this->renderAttachments( $params );
			$replacement = $wikitext === null
				? $this->getCategoryBrokenMacro( self::MACRO_NAME )
				: $this->context->placeholderManager->getPlaceholder( $wikitext );
			$macro->parentNode->replaceChild(
				$this->createTextNode(
					$dom,
					$replacement,
					__METHOD__
				),
				$macro
			);
		}

		$this->convertInlineMarkup( $xpath );
	}

	/** Converts inline wiki-markup forms of the macro. */
	private function convertInlineMarkup( DOMXPath $xpath ): void {
		foreach ( $xpath->query( '//text()[contains(., "{space-attachments")]' ) as $textNode ) {
			$original = (string)$textNode->nodeValue;
			$rewritten = preg_replace_callback(
				'/\{space-attachments(?::([^}]*))?\}/',
				function ( array $matches ): string {
					$params = $this->parseInlineParams( $matches[1] ?? '' );
					$wikitext = $params === null ? null : $this->renderAttachments( $params );
					return $wikitext === null
						? $this->getCategoryBrokenMacro( self::MACRO_NAME )
						: $this->context->placeholderManager->getPlaceholder( $wikitext );
				},
				$original
			);
			if ( $rewritten !== null ) {
				$textNode->nodeValue = $rewritten;
			}
		}
	}

	/**
	 * Reads and validates parameters from an XML macro.
	 *
	 * @return array<string, string>|null
	 */
	private function extractMacroParams( DOMElement $macro ): ?array {
		$params = [];
		foreach ( $macro->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) || $child->localName !== 'parameter' ) {
				continue;
			}

			$name = $child->getAttribute( 'ac:name' );
			$value = trim( $child->textContent );
			if ( $name === 'space' ) {
				foreach ( $child->childNodes as $spaceNode ) {
					if ( $spaceNode instanceof DOMElement && $spaceNode->localName === 'space' ) {
						$spaceKey = $spaceNode->getAttribute( 'ri:space-key' );
						if ( $spaceKey !== '' ) {
							$value = $spaceKey;
							break;
						}
					}
				}
			}

			if ( !$this->addParam( $params, $name, $value ) ) {
				return null;
			}
		}

		return $params;
	}

	/**
	 * Parses the supported parameters in inline wiki markup.
	 *
	 * @return array<string, string>|null
	 */
	private function parseInlineParams( string $value ): ?array {
		$params = [];
		if ( trim( $value ) === '' ) {
			return $params;
		}

		foreach ( explode( '|', $value ) as $pair ) {
			if ( trim( $pair ) === '' || !str_contains( $pair, '=' ) ) {
				return null;
			}

			[ $name, $paramValue ] = explode( '=', $pair, 2 );
			if ( !$this->addParam( $params, trim( $name ), trim( $paramValue ) ) ) {
				return null;
			}
		}

		return $params;
	}

	/**
	 * Adds one supported parameter, rejecting unknown and duplicate names.
	 *
	 * @param array<string, string> &$params
	 */
	private function addParam( array &$params, string $name, string $value ): bool {
		if ( !in_array( $name, self::PARAMETER_NAMES, true ) || array_key_exists( $name, $params ) ) {
			return false;
		}

		$params[$name] = $value;
		return true;
	}

	/**
	 * Builds a static list of attachments in the selected space.
	 *
	 * @param array<string, string> $params Validated macro parameters.
	 * @return string|null Rendered list, or null when the space or parameters cannot be resolved.
	 */
	private function renderAttachments( array $params ): ?string {
		$spaceKey = trim( $params['space'] ?? '' );
		$spaceId = $spaceKey === ''
			? $this->context->spaceId
			: $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
		if ( $spaceId === null ) {
			return null;
		}

		$showFilter = strtolower( trim( $params['showFilter'] ?? 'true' ) );
		if ( !in_array( $showFilter, [ 'true', 'false' ], true ) ) {
			return null;
		}
		if ( $showFilter === 'true' ) {
			Log::warning(
				"Interactive filters from the space-attachments macro cannot be migrated on page "
				. "'{$this->context->confluencePageTitle}'"
			);
		}

		$rows = [];
		$isBroken = false;
		foreach ( $this->context->dataLookup->getPageAttachments( $spaceId ) as $attachment ) {
			$pageTitle = $this->context->dataLookup->getWikiPageTitleFromPageId(
				(int)$attachment['page_id']
			);
			$this->appendAttachmentRow( $rows, $attachment, $pageTitle, $isBroken );
		}
		foreach ( $this->context->dataLookup->getBlogPostAttachments( $spaceId ) as $attachment ) {
			$blogPostTitle = $this->context->dataLookup->getWikiBlogPostTitleFromBlogPostId(
				(int)$attachment['blog_post_id']
			);
			$this->appendAttachmentRow( $rows, $attachment, $blogPostTitle, $isBroken );
		}

		usort(
			$rows,
			static fn ( array $left, array $right ): int =>
				strnatcasecmp( $left['fileTitle'], $right['fileTitle'] )
					?: strcmp( $left['fileTitle'], $right['fileTitle'] )
					?: strcmp( $left['contentTitle'], $right['contentTitle'] )
		);

		$wikitext = $rows === []
			? 'No attachments found.'
			: "{| class=\"wikitable\"\n! File !! Content\n|-\n";
		foreach ( $rows as $row ) {
			$displayName = $row['originalFilename'] !== ''
				? $row['originalFilename']
				: $row['fileTitle'];
			$fileLink = $row['fileTitle'] === ''
				? $this->escapeLabel( $displayName )
				: '[[Media:' . $row['fileTitle'] . '|' . $this->escapeLabel( $displayName ) . ']]';
			$contentLink = $row['contentTitle'] === ''
				? 'Unknown content (' . $row['contentId'] . ')'
				: '[[' . $row['contentTitle'] . ']]';
			$wikitext .= "| $fileLink\n| $contentLink\n|-\n";
		}
		if ( $rows !== [] ) {
			$wikitext .= '|}';
		}
		if ( $isBroken ) {
			$wikitext .= "\n" . $this->getCategoryBrokenMacro( self::MACRO_NAME );
		}

		return $wikitext;
	}

	/** Adds a listed attachment while preserving rows with incomplete lookup data. */
	private function appendAttachmentRow(
		array &$rows,
		array $attachment,
		?string $contentTitle,
		bool &$isBroken
	): void {
		$fileTitle = (string)( $attachment['target_attachment_filename'] ?? '' );
		$originalFilename = (string)( $attachment['original_attachment_filename'] ?? '' );
		if ( $fileTitle === '' || $contentTitle === null || $contentTitle === '' ) {
			$isBroken = true;
		}
		$rows[] = [
			'fileTitle' => $fileTitle,
			'originalFilename' => $originalFilename,
			'contentTitle' => $contentTitle ?? '',
			'contentId' => (string)( $attachment['page_id'] ?? $attachment['blog_post_id'] ?? '' ),
		];
	}

	/** Escapes characters that would alter the generated wiki link. */
	private function escapeLabel( string $label ): string {
		return str_replace(
			[ '|', '[', ']', "\r", "\n" ],
			[ '&#124;', '&#91;', '&#93;', ' ', ' ' ],
			$label
		);
	}
}
