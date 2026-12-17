<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Renders the Confluence Content Report Table as a static wiki template.
 *
 * <ac:structured-macro ac:name="content-report-table" ac:schema-version="1" ac:macro-id="example-id">
 *   <ac:parameter ac:name="labels">ops-runbook</ac:parameter>
 *   <ac:parameter ac:name="spaces">OPS</ac:parameter>
 *   <ac:parameter ac:name="maxResults">20</ac:parameter>
 * </ac:structured-macro>
 */
class ContentReportTable extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'content-report-table';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const TEMPLATE_NAME = 'ContentReportTable';

	private const DEFAULT_MAX_RESULTS = 20;

	private const TIMESTAMP_PATTERN = '/^\d{14}$/';

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * Converts one content-report-table macro.
	 *
	 * @param DOMElement $node The structured content-report-table macro.
	 * @return void No value is returned.
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$params = $this->extractParams( $node );
		if ( $params === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		foreach ( array_keys( $params ) as $paramName ) {
			if ( !in_array( $paramName, [ 'labels', 'spaces', 'maxResults' ], true ) ) {
				$this->replaceWithBrokenMacro( $node );
				return;
			}
		}

		$labels = $this->splitList( $params['labels'] ?? '', '/\s*,\s*/' );
		$spaces = array_map(
			static fn ( string $space ): string => mb_strtolower( $space ),
			$this->splitList( $params['spaces'] ?? '', '/[\s,]+/' )
		);
		$maxResults = $this->parseMaxResults( $params['maxResults'] ?? '' );
		if ( $labels === [] || $maxResults === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$pages = $this->context->dataLookup->getPages();
		$blogPosts = $this->context->dataLookup->getBlogPosts();
		$allVersions = array_merge( $pages, $blogPosts );
		$reportVersion = $this->findVersion( $allVersions, $this->context->pageId );
		$includeHistory = $this->context->migrationConfig->getIncludeHistory();
		if ( $includeHistory && ( $this->context->pageId === null || $reportVersion === null ) ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$isHistoricalReport = $includeHistory
			&& $reportVersion !== null
			&& (int)( $reportVersion['original_version_id'] ?? -1 ) !== -1;
		$reportTimestamp = '';
		if ( $isHistoricalReport ) {
			$reportTimestamp = (string)( $reportVersion['revision_timestamp'] ?? '' );
			if ( preg_match( self::TIMESTAMP_PATTERN, $reportTimestamp ) !== 1 ) {
				$this->replaceWithBrokenMacro( $node );
				return;
			}
		}

		$rows = $this->collectRows(
			$pages,
			$blogPosts,
			$labels,
			$spaces,
			$isHistoricalReport,
			$reportTimestamp
		);
		if ( $rows === null || $node->parentNode === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		usort(
			$rows,
			static fn ( array $left, array $right ): int =>
				strcmp( $right['timestamp'], $left['timestamp'] )
				?: strnatcasecmp( $left['title'], $right['title'] )
				?: $left['sourceId'] <=> $right['sourceId']
		);
		$visibleRows = array_slice( $rows, 0, $maxResults );
		$overflowRows = array_slice( $rows, $maxResults );
		$spaceId = $this->context->spaceId;
		if ( $spaceId === null && isset( $reportVersion['space_id'] ) ) {
			$spaceId = (int)$reportVersion['space_id'];
		}
		if ( $spaceId === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$wikitext = '{{' . self::TEMPLATE_NAME
			. "\n|labels=" . $this->escapeTemplateArgument( $params['labels'] ?? '' )
			. "\n|spaces=" . $this->escapeTemplateArgument( $params['spaces'] ?? '' )
			. "\n|maxResults=$maxResults"
			. "\n|rows=" . $this->escapeTemplateArgument( $this->renderRows( $visibleRows ) )
			. "\n|more=" . $this->escapeTemplateArgument( $this->renderOverflow( $overflowRows ) )
			. "\n}}";
		$node->parentNode->replaceChild(
			$this->createTextNode( $node->ownerDocument, $wikitext, __METHOD__ ),
			$node
		);
		$this->context->writer->registerDefaultPage( $spaceId, self::TEMPLATE_NAME );
	}

	/**
	 * Reads unique parameters from the report macro.
	 *
	 * @return array<string, string>|null
	 */
	private function extractParams( DOMElement $node ): ?array {
		$params = [];
		foreach ( $node->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) || $child->localName !== 'parameter' ) {
				continue;
			}

			$name = $child->getAttribute( 'ac:name' );
			if ( $name === '' || array_key_exists( $name, $params ) ) {
				return null;
			}
			$params[$name] = trim( $child->textContent );
		}

		return $params;
	}

	/** Parses the maximum number of visible results. */
	private function parseMaxResults( string $value ): ?int {
		if ( $value === '' ) {
			return self::DEFAULT_MAX_RESULTS;
		}
		if ( preg_match( '/^\d+$/', $value ) !== 1 ) {
			return null;
		}
		return (int)$value;
	}

	/**
	 * Splits a list parameter while discarding empty entries.
	 *
	 * @return string[]
	 */
	private function splitList( string $value, string $separatorPattern ): array {
		$items = preg_split( $separatorPattern, trim( $value ) );
		if ( $items === false ) {
			return [];
		}

		return array_values( array_filter(
			array_map( 'trim', $items ),
			static fn ( string $item ): bool => $item !== ''
		) );
	}

	/**
	 * Collects matching current or historical page and blog post versions.
	 *
	 * The page and blog post arrays contain source content records.
	 *
	 * @param array<int, array<string, mixed>> $pages Page records
	 * @param array<int, array<string, mixed>> $blogPosts Blog post records
	 * @param string[] $labels
	 * @param string[] $spaces
	 * @return array<int, array{
	 *  title:string,
	 *  wikiTitle:string,
	 *  creator:string,
	 *  modified:string,
	 *  timestamp:string,
	 *  sourceId:int
	 * }>|null
	 */
	private function collectRows(
		array $pages,
		array $blogPosts,
		array $labels,
		array $spaces,
		bool $isHistoricalReport,
		string $reportTimestamp
	): ?array {
		$roots = [];
		$versionsByRoot = [];
		$records = [];
		foreach ( $pages as $page ) {
			$records[] = [ 'content' => $page, 'isBlogPost' => false ];
		}
		foreach ( $blogPosts as $blogPost ) {
			$records[] = [ 'content' => $blogPost, 'isBlogPost' => true ];
		}

		foreach ( $records as $entry ) {
			$content = $entry['content'];
			if ( !isset( $content['page_id'] ) ) {
				continue;
			}

			$pageId = (int)$content['page_id'];
			$originalVersionId = (int)( $content['original_version_id'] ?? -1 );
			$rootId = $originalVersionId === -1 ? $pageId : $originalVersionId;
			$versionsByRoot[$rootId][] = $entry;

			if (
				$originalVersionId === -1
				&& ( $content['content_status'] ?? '' ) === 'current'
			) {
				$roots[$pageId] = $entry;
			}
		}

		$rows = [];
		$spaceKeysById = [];
		foreach ( $roots as $rootId => $root ) {
			$version = $this->selectVersion(
				$versionsByRoot[$rootId] ?? [],
				$isHistoricalReport,
				$reportTimestamp
			);
			if ( $version === null ) {
				return null;
			}
			if ( $version === false ) {
				continue;
			}

			$content = $version['content'];
			if ( !$this->matchesSpaces( $content, $spaces, $spaceKeysById ) ) {
				continue;
			}

			if ( !$isHistoricalReport ) {
				$categories = $this->getCategories( $version );
				if ( $categories === null ) {
					return null;
				}
				if ( !$this->hasMatchingLabel( $categories, $labels ) ) {
					continue;
				}
			}

			$creator = $this->getCreator( $root['content'] );
			if ( $creator === null ) {
				return null;
			}
			$timestamp = (string)( $content['revision_timestamp'] ?? '' );
			$rows[] = [
				'title' => (string)( $content['confluence_title'] ?? $root['content']['confluence_title'] ?? '' ),
				'wikiTitle' => (string)( $root['content']['wiki_title'] ?? '' ),
				'creator' => $creator,
				'modified' => $this->formatTimestamp( $timestamp ),
				'timestamp' => $timestamp,
				'sourceId' => (int)$rootId
			];
		}

		return $rows;
	}

	/**
	 * Selects the current source version or the latest version at the report timestamp.
	 *
	 * @param array<int, array{content:array<string, mixed>, isBlogPost:bool}> $versions
	 * @return array{content:array<string, mixed>, isBlogPost:bool}|false|null
	 */
	private function selectVersion(
		array $versions,
		bool $isHistoricalReport,
		string $reportTimestamp
	): array|false|null {
		$currentVersion = null;
		$eligibleVersions = [];
		foreach ( $versions as $version ) {
			$content = $version['content'];
			if (
				(int)( $content['original_version_id'] ?? -1 ) === -1
				&& ( $content['content_status'] ?? '' ) === 'current'
			) {
				$currentVersion = $version;
			}
			if ( !$isHistoricalReport ) {
				continue;
			}

			$timestamp = (string)( $content['revision_timestamp'] ?? '' );
			if ( preg_match( self::TIMESTAMP_PATTERN, $timestamp ) !== 1 ) {
				return null;
			}
			if ( $timestamp <= $reportTimestamp ) {
				$eligibleVersions[] = $version;
			}
		}

		if ( !$isHistoricalReport ) {
			return $currentVersion ?? false;
		}
		if ( $eligibleVersions === [] ) {
			return false;
		}

		usort(
			$eligibleVersions,
			static fn ( array $left, array $right ): int =>
				strcmp(
					(string)$right['content']['revision_timestamp'],
					(string)$left['content']['revision_timestamp']
				)
				?: ( (int)( $right['content']['version'] ?? 0 )
					<=> (int)( $left['content']['version'] ?? 0 ) )
				?: ( (int)$right['content']['page_id'] <=> (int)$left['content']['page_id'] )
		);

		return $eligibleVersions[0];
	}

	/**
	 * Checks whether a content version matches one of the requested spaces.
	 *
	 * @param array<string, mixed> $content Content version to check.
	 * @param string[] $spaces Normalized space keys
	 * @param array<int, string|null> &$spaceKeysById Space keys cached by space ID.
	 */
	private function matchesSpaces( array $content, array $spaces, array &$spaceKeysById ): bool {
		if ( $spaces === [] ) {
			return true;
		}
		if ( !isset( $content['space_id'] ) ) {
			return false;
		}

		$spaceId = (int)$content['space_id'];
		if ( !array_key_exists( $spaceId, $spaceKeysById ) ) {
			$spaceKeysById[$spaceId] = $this->context->dataLookup->getSpaceKeyFromSpaceId( $spaceId );
		}
		$spaceKey = $spaceKeysById[$spaceId];

		return $spaceKey !== null
			&& in_array( mb_strtolower( $spaceKey ), $spaces, true );
	}

	/**
	 * Returns the categories stored for a source content version.
	 *
	 * @param array{content:array<string, mixed>, isBlogPost:bool} $version
	 * @return string[]|null
	 */
	private function getCategories( array $version ): ?array {
		$pageId = (int)$version['content']['page_id'];
		$metaRow = $version['isBlogPost']
			? $this->context->dataLookup->getBlogPostMetaByPageId( $pageId )
			: $this->context->dataLookup->getPageMetaByPageId( $pageId );
		if ( $metaRow === null ) {
			return [];
		}

		$meta = $this->decodeArray( $metaRow['meta'] ?? null );
		if ( $meta === null ) {
			return null;
		}
		$categories = $meta['categories'] ?? [];
		if ( !is_array( $categories ) ) {
			return null;
		}

		foreach ( $categories as $category ) {
			if ( !is_string( $category ) && !is_numeric( $category ) ) {
				return null;
			}
		}
		return array_map( 'strval', $categories );
	}

	/**
	 * Checks whether any source category matches the requested labels.
	 *
	 * @param string[] $categories
	 * @param string[] $labels
	 */
	private function hasMatchingLabel( array $categories, array $labels ): bool {
		$normalizedLabels = array_map( 'mb_strtolower', $labels );
		foreach ( $categories as $category ) {
			if ( in_array( mb_strtolower( $category ), $normalizedLabels, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolves the original creator from the content properties.
	 */
	private function getCreator( array $content ): ?string {
		$properties = $this->decodeArray( $content['properties'] ?? null );
		if ( $properties === null ) {
			return null;
		}
		$creator = $properties['creator'] ?? '';
		if ( !is_string( $creator ) && !is_numeric( $creator ) ) {
			return null;
		}
		$creator = trim( (string)$creator );
		if ( $creator === '' ) {
			return '';
		}
		return $this->context->dataLookup->getUsernameFromUserKey( $creator ) ?? $creator;
	}

	/** Formats a Confluence timestamp as a date while preserving unknown values. */
	private function formatTimestamp( string $timestamp ): string {
		if ( preg_match( self::TIMESTAMP_PATTERN, $timestamp ) !== 1 ) {
			return $timestamp;
		}
		return substr( $timestamp, 0, 4 ) . '-'
			. substr( $timestamp, 4, 2 ) . '-'
			. substr( $timestamp, 6, 2 );
	}

	/**
	 * Builds wikitext rows for the visible results table.
	 *
	 * Each report row contains a title, wiki title, creator, modified date, timestamp, and source ID.
	 *
	 * @param array $rows Report rows
	 */
	private function renderRows( array $rows ): string {
		$markup = '';
		foreach ( $rows as $row ) {
			$markup .= "\n|-\n";
			foreach ( $this->renderCells( $row ) as $cell ) {
				$markup .= '| ' . $cell . "\n";
			}
		}
		return $markup;
	}

	/**
	 * Builds the collapsed overflow table.
	 *
	 * Each report row contains a title, wiki title, creator, modified date, timestamp, and source ID.
	 *
	 * @param array $rows Report rows
	 */
	private function renderOverflow( array $rows ): string {
		if ( $rows === [] ) {
			return '';
		}

		$markup = '<table class="mw-collapsible mw-collapsed wikitable">'
			. '<tr><th colspan="3">More results</th></tr>'
			. '<tr><td colspan="3"><table class="wikitable confluence-content-report-table">'
			. '<tr><th>Page</th><th>Creator</th><th>Modified</th></tr>';
		foreach ( $rows as $row ) {
			$markup .= '<tr>';
			foreach ( $this->renderCells( $row ) as $cell ) {
				$markup .= '<td>' . $cell . '</td>';
			}
			$markup .= '</tr>';
		}
		return $markup . '</table></td></tr></table>';
	}

	/**
	 * Creates the three displayed values for a report row.
	 *
	 * The row contains a title, wiki title, creator, modified date, timestamp, and source ID.
	 *
	 * @param array<string, mixed> $row Report row
	 * @return string[]
	 */
	private function renderCells( array $row ): array {
		$title = $this->escapeCellText( $row['title'] );
		$wikiTitle = trim( $row['wikiTitle'] );
		$pageCell = $wikiTitle === ''
			? $title
			: '[[' . $wikiTitle
				. ( $row['title'] !== '' && $row['title'] !== $wikiTitle ? '|' . $title : '' )
				. ']]';

		return [
			$pageCell,
			$this->escapeCellText( $row['creator'] ),
			$this->escapeCellText( $row['modified'] )
		];
	}

	/** Escapes user-controlled text for a wikitext cell. */
	private function escapeCellText( string $value ): string {
		$value = htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		return str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], $value );
	}

	/** Escapes template argument delimiters while preserving the rendered text. */
	private function escapeTemplateArgument( string $value ): string {
		$value = str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ], $value );
		return str_replace( '|', '{{!}}', $value );
	}

	/**
	 * Finds the revision currently being converted.
	 *
	 * @param array<int, array<string, mixed>> $versions
	 * @return array<string, mixed>|null
	 */
	private function findVersion( array $versions, ?int $pageId ): ?array {
		if ( $pageId === null ) {
			return null;
		}
		foreach ( $versions as $version ) {
			if ( (int)( $version['page_id'] ?? 0 ) === $pageId ) {
				return $version;
			}
		}
		return null;
	}

	/**
	 * Decodes database JSON data.
	 *
	 * @return array<string|int, mixed>|null
	 */
	private function decodeArray( mixed $value ): ?array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( $value === null || $value === '' ) {
			return [];
		}
		if ( !is_string( $value ) ) {
			return null;
		}

		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/** Replaces an unmaterializable report with its broken-macro marker. */
	private function replaceWithBrokenMacro( DOMElement $node ): void {
		if ( $node->parentNode !== null ) {
			$node->parentNode->replaceChild(
				$this->createTextNode( $node->ownerDocument, $this->getBrokenMacroCategory(), __METHOD__ ),
				$node
			);
		}
	}
}
