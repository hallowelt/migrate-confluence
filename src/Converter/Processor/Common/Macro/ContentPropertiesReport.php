<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMNode;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * The Content Properties Report is a cross-page report.
 * It uses its labels parameter to find pages containing a matching label,
 * then collects values from the Content Properties macros on those pages.
 *
 * The page containing the report macro is just where the results are displayed,
 * it isn’t the only source.
 *
 * The processor materializes these values as a static table in each report-page revision.
 * That revision determines which source-page versions are included.
 *
 * <ac:structured-macro ac:name="content-properties-report" ac:schema-version="1" ac:macro-id="example-id">
 *   <ac:parameter ac:name="labels">architecture-decision</ac:parameter>
 *   <ac:parameter ac:name="id">decision</ac:parameter>
 * </ac:structured-macro>
 */
class ContentPropertiesReport extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'content-properties-report';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const SOURCE_MACRO_NAMES = [ 'content-properties', 'details' ];

	private const TEMPLATE_NAME = 'ContentPropertiesReport';

	private const SUPPORTED_PARAMS = [
		'labels',
		'id',
		'firstcolumn',
		'headings',
		'sortBy',
		'reverseSort',
		'cql'
	];

	private const TIMESTAMP_PATTERN = '/^\d{14}$/';

	/**
	 * Creates a content properties report processor for the current conversion.
	 *
	 * @param ConversionContext $context Dependencies and page-version data for the conversion.
	 * @return void No value is returned.
	 */
	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * Converts one content-properties-report macro into its static report table.
	 *
	 * @param DOMElement $node The structured content-properties-report macro.
	 * @return void No value is returned.
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$params = $this->extractParams( $node );
		if ( $params === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}
		$labels = $this->splitList( $params['labels'] ?? '' );
		if ( count( $labels ) !== 1 ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}
		foreach ( $params as $name => $value ) {
			if ( !in_array( $name, self::SUPPORTED_PARAMS, true ) || ( $name === 'cql' && $value !== '' ) ) {
				$this->replaceWithBrokenMacro( $node );
				return;
			}
		}
		$reverseSort = strtolower( trim( $params['reverseSort'] ?? 'false' ) );
		if ( $reverseSort === '' ) {
			$reverseSort = 'false';
		}
		if ( !in_array( $reverseSort, [ 'true', 'false' ], true ) ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$pages = $this->context->dataLookup->getPages();
		$reportPage = $this->findPageVersion( $pages, $this->context->pageId );
		if (
			$this->context->migrationConfig->getIncludeHistory()
			&& ( $this->context->pageId === null || $reportPage === null )
		) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}
		$isHistoricalReport = $this->context->migrationConfig->getIncludeHistory()
			&& $reportPage !== null
			&& (int)( $reportPage['original_version_id'] ?? -1 ) !== -1;
		$reportTimestamp = '';
		if ( $isHistoricalReport ) {
			$reportTimestamp = (string)( $reportPage['revision_timestamp'] ?? '' );
			if ( preg_match( self::TIMESTAMP_PATTERN, $reportTimestamp ) !== 1 ) {
				$this->replaceWithBrokenMacro( $node );
				return;
			}
		}

		$rows = $this->collectRows(
			$pages,
			$labels,
			trim( $params['id'] ?? '' ),
			$isHistoricalReport,
			$reportTimestamp
		);
		if ( $rows === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$headings = $this->splitList( $params['headings'] ?? '' );
		$firstColumn = trim( $params['firstcolumn'] ?? '' );
		$sortBy = trim( $params['sortBy'] ?? '' );
		if (
			$sortBy !== ''
			&& strcasecmp( $sortBy, $firstColumn !== '' ? $firstColumn : 'Page' ) !== 0
			&& strcasecmp( $sortBy, 'Page' ) !== 0
			&& !$this->hasPropertyColumn( $rows, $sortBy )
		) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$table = $this->createReportTable(
			$node->ownerDocument,
			$rows,
			$firstColumn,
			$headings,
			$sortBy,
			$reverseSort === 'true'
		);
		$spaceId = $this->context->spaceId;
		if ( $spaceId === null && isset( $reportPage['space_id'] ) ) {
			$spaceId = (int)$reportPage['space_id'];
		}
		if ( $spaceId === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$this->replaceWithTemplate( $node, $table, $params, $spaceId );
	}

	/**
	 * Replaces the macro with a template call whose body is converted by the normal DOM pipeline.
	 *
	 * @param DOMElement $node Report macro to replace.
	 * @param DOMElement $table Report table to include in the template call.
	 * @param array<string, string> $params Macro parameters used by the template.
	 * @param int $spaceId Space where the default template is registered.
	 */
	private function replaceWithTemplate(
		DOMElement $node,
		DOMElement $table,
		array $params,
		int $spaceId
	): void {
		if ( $node->parentNode === null ) {
			return;
		}

		$prefix = '{{' . self::TEMPLATE_NAME;
		foreach ( [ 'labels', 'id', 'firstcolumn', 'headings', 'sortBy', 'reverseSort', 'cql' ] as $name ) {
			if ( isset( $params[$name] ) ) {
				$prefix .= "\n|$name=" . $this->escapeTemplateArgument( $params[$name] );
			}
		}
		$prefix .= "\n|body = ###BREAK###\n";
		$document = $node->ownerDocument;
		$fragment = $document->createDocumentFragment();
		$fragment->appendChild( $document->createTextNode(
			$this->context->placeholderManager->getPlaceholder( $prefix )
		) );
		$fragment->appendChild( $table );
		$fragment->appendChild( $document->createTextNode(
			$this->context->placeholderManager->getPlaceholder( "\n}}" )
		) );

		$node->parentNode->replaceChild( $fragment, $node );
		$this->context->writer->registerDefaultPage( $spaceId, self::TEMPLATE_NAME );
	}

	/** Escapes template argument delimiters while preserving the rendered text. */
	private function escapeTemplateArgument( string $value ): string {
		$value = str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ], $value );
		return str_replace( '|', '{{!}}', $value );
	}

	/**
	 * Reads unique report parameters from the macro.
	 *
	 * @param DOMElement $node The structured content-properties-report macro.
	 * @return array<string, string>|null
	 *  Parameter names mapped to values, or null when a name is duplicated.
	 */
	private function extractParams( DOMElement $node ): ?array {
		$params = [];
		foreach ( $node->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) || $child->localName !== 'parameter' ) {
				continue;
			}

			$name = $child->getAttribute( 'ac:name' );
			if ( $name !== '' ) {
				if ( array_key_exists( $name, $params ) ) {
					return null;
				}
				$params[$name] = trim( $child->textContent );
			}
		}

		return $params;
	}

	/**
	 * Collects matching property sets from the source page versions.
	 *
	 * @param array<int, array<string, mixed>> $pages All page versions available to the report.
	 * @param string[] $labels Labels used to select source pages.
	 * @param string $macroId ID used to select source property macros.
	 * @param bool $isHistoricalReport Whether to select source versions at the report timestamp.
	 * @param string $reportTimestamp Timestamp of the report revision for historical selection.
	 * @return array<int, array{
	 *     title: string,
	 *     wikiTitle: string,
	 *     sourceId: int,
	 *     properties: array<string, DOMNode[]>
	 * }>|null Matching property rows, or null when source data is invalid.
	 */
	private function collectRows(
		array $pages,
		array $labels,
		string $macroId,
		bool $isHistoricalReport,
		string $reportTimestamp
	): ?array {
		$roots = [];
		$versionsByRoot = [];
		foreach ( $pages as $page ) {
			if ( !isset( $page['page_id'] ) ) {
				continue;
			}

			$pageId = (int)$page['page_id'];
			$originalVersionId = (int)( $page['original_version_id'] ?? -1 );
			if ( $originalVersionId === -1 ) {
				$roots[$pageId] = $page;
			}
			$rootId = $originalVersionId === -1 ? $pageId : $originalVersionId;
			$versionsByRoot[$rootId][] = $page;
		}

		$rows = [];
		foreach ( $roots as $rootId => $rootPage ) {
			$metaRow = $this->context->dataLookup->getPageMetaByPageId( (int)$rootId );
			if ( $metaRow === null ) {
				continue;
			}

			$meta = json_decode( (string)( $metaRow['meta'] ?? '' ), true );
			if ( !is_array( $meta ) ) {
				return null;
			}
			$categories = $meta['categories'] ?? [];
			if ( !is_array( $categories ) ) {
				return null;
			}
			if ( !$this->hasMatchingLabel( $categories, $labels ) ) {
				continue;
			}

			$version = $this->selectPageVersion(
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

			$bodyContentIds = $this->decodeArray( $version['body_content_ids'] ?? null );
			if ( $bodyContentIds === null ) {
				return null;
			}
			if ( $bodyContentIds === [] ) {
				continue;
			}

			$macroDataBlobs = $this->context->dataLookup->getMacroDataBlobsForContentId(
				(int)$version['page_id']
			);
			$properties = $this->extractPropertiesFromMacroData(
				$macroDataBlobs,
				$bodyContentIds,
				$macroId
			);
			if ( $properties === null ) {
				return null;
			}

			$title = (string)( $version['confluence_title'] ?? $rootPage['confluence_title'] ?? '' );
			foreach ( $properties as $propertySet ) {
				if ( $propertySet === [] ) {
					continue;
				}
				$rows[] = [
					'title' => $title,
					'wikiTitle' => (string)( $rootPage['wiki_title'] ?? '' ),
					'sourceId' => (int)$rootId,
					'properties' => $propertySet
				];
			}
		}

		usort(
			$rows,
			static fn ( array $left, array $right ): int =>
				strnatcasecmp( $left['title'], $right['title'] )
				?: $left['sourceId'] <=> $right['sourceId']
		);

		return $rows;
	}

	/**
	 * Selects the page version visible to the report revision.
	 *
	 * @param array<int, array<string, mixed>> $versions Versions belonging to one source page.
	 * @param bool $isHistoricalReport Whether to select a version as of the report revision.
	 * @param string $reportTimestamp Timestamp of the report revision for historical selection.
	 * @return array<string, mixed>|false|null Selected version, false if none qualifies, or null if invalid.
	 */
	private function selectPageVersion(
		array $versions,
		bool $isHistoricalReport,
		string $reportTimestamp
	): array|false|null {
		$currentVersion = null;
		$eligibleVersions = [];
		foreach ( $versions as $version ) {
			if ( (int)( $version['original_version_id'] ?? -1 ) === -1 ) {
				$currentVersion = $version;
			}

			if ( !$isHistoricalReport ) {
				continue;
			}

			$timestamp = (string)( $version['revision_timestamp'] ?? '' );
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
				( (string)$right['revision_timestamp'] <=> (string)$left['revision_timestamp'] )
				?: ( (int)$right['version'] <=> (int)$left['version'] )
				?: ( (int)$right['page_id'] <=> (int)$left['page_id'] )
		);

		return $eligibleVersions[0];
	}

	/**
	 * Extracts property sets from the indexed macro XML for a page version.
	 *
	 * @param array<int, array<string, mixed>> $macroDataBlobs Indexed macro records for the page version.
	 * @param int[] $bodyContentIds Body-content IDs belonging to the page version.
	 * @param string $macroId ID used to select source property macros.
	 * @return array<int, array<string, DOMNode[]>>|null
	 *  Extracted property sets, or null when indexed macro data is invalid.
	 */
	private function extractPropertiesFromMacroData(
		array $macroDataBlobs,
		array $bodyContentIds,
		string $macroId
	): ?array {
		$macroXmlByBodyContentId = [];
		foreach ( $macroDataBlobs as $macroDataBlob ) {
			if (
				!isset( $macroDataBlob['body_content_id'] )
				|| !isset( $macroDataBlob['macro_name'] )
				|| !isset( $macroDataBlob['macro_xml'] )
				|| !is_string( $macroDataBlob['macro_name'] )
				|| !is_string( $macroDataBlob['macro_xml'] )
			) {
				return null;
			}
			if ( !in_array( $macroDataBlob['macro_name'], self::SOURCE_MACRO_NAMES, true ) ) {
				continue;
			}

			$macroXmlByBodyContentId[(int)$macroDataBlob['body_content_id']][] = $macroDataBlob['macro_xml'];
		}

		$macroXml = '';
		foreach ( $bodyContentIds as $bodyContentId ) {
			$macroXml .= implode( '', $macroXmlByBodyContentId[(int)$bodyContentId] ?? [] );
		}

		return $this->extractPropertiesFromMacroXml( $macroXml, $macroId );
	}

	/**
	 * Extracts property sets from serialized source macro XML.
	 *
	 * @param string $macroXml Serialized XML containing source macros.
	 * @param string $macroId ID used to select source property macros.
	 * @return array<int, array<string, DOMNode[]>>|null
	 *  Extracted property sets, or null when the XML is malformed.
	 */
	private function extractPropertiesFromMacroXml( string $macroXml, string $macroId ): ?array {
		$sourceDom = new DOMDocument( '1.0', 'UTF-8' );
		$previousErrorMode = libxml_use_internal_errors( true );
		try {
			$loaded = $sourceDom->loadXML(
				'<report-source xmlns:ac="http://atlassian.com/content"'
				. ' xmlns:ri="http://atlassian.com/resource/identifier">'
				. $macroXml . '</report-source>',
				LIBXML_NONET
			);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previousErrorMode );
		}

		if ( !$loaded ) {
			return null;
		}

		$allPropertySets = [];
		foreach ( $sourceDom->getElementsByTagName( '*' ) as $sourceMacro ) {
			if (
				!( $sourceMacro instanceof DOMElement )
				|| !in_array( $sourceMacro->localName, [ 'structured-macro', 'macro' ], true )
				|| !in_array( $sourceMacro->getAttribute( 'ac:name' ), self::SOURCE_MACRO_NAMES, true )
			) {
				continue;
			}
			if ( $macroId !== '' && $this->getMacroParameter( $sourceMacro, 'id' ) !== $macroId ) {
				continue;
			}

			$table = $this->findFirstTable( $sourceMacro );
			if ( $table === null ) {
				continue;
			}

			$macroPropertySets = $this->extractPropertySets( $table );
			if ( $macroPropertySets === null ) {
				return null;
			}
			$allPropertySets = array_merge( $allPropertySets, $macroPropertySets );
		}

		return $allPropertySets;
	}

	/**
	 * Reads vertical or horizontal property tables.
	 *
	 * @param DOMElement $table Source property table.
	 * @return array<int, array<string, DOMNode[]>>|null
	 *  Property sets, or null when the table contains duplicate property names.
	 */
	private function extractPropertySets( DOMElement $table ): ?array {
		$rows = $this->getTableRows( $table );
		if ( $rows === [] ) {
			return [];
		}

		$headerCells = $this->getRowCells( $rows[0] );
		$isHorizontal = count( $headerCells ) > 1;
		foreach ( $headerCells as $cell ) {
			if ( $cell->localName !== 'th' ) {
				$isHorizontal = false;
				break;
			}
		}

		if ( $isHorizontal ) {
			$sets = [];
			foreach ( array_slice( $rows, 1 ) as $row ) {
				$cells = $this->getRowCells( $row );
				$properties = [];
				foreach ( $headerCells as $index => $headerCell ) {
					$key = trim( $headerCell->textContent );
					if ( $key === '' ) {
						continue;
					}
					if ( array_key_exists( $key, $properties ) ) {
						return null;
					}
					$properties[$key] = isset( $cells[$index] )
						? $this->getCellContents( $cells[$index] )
						: [];
				}
				if ( $properties !== [] ) {
					$sets[] = $properties;
				}
			}
			return $sets;
		}

		$properties = [];
		foreach ( $rows as $row ) {
			$cells = $this->getRowCells( $row );
			if ( count( $cells ) < 2 ) {
				continue;
			}
			$key = trim( $cells[0]->textContent );
			if ( $key !== '' ) {
				if ( array_key_exists( $key, $properties ) ) {
					return null;
				}
				$properties[$key] = $this->getCellContents( $cells[1] );
			}
		}

		return $properties === [] ? [] : [ $properties ];
	}

	/**
	 * Finds the first property table inside a macro.
	 *
	 * @param DOMElement $macro Source content-properties or details macro.
	 * @return DOMElement|null The first table, or null if none exists.
	 */
	private function findFirstTable( DOMElement $macro ): ?DOMElement {
		foreach ( $macro->getElementsByTagName( 'table' ) as $table ) {
			if ( $table instanceof DOMElement ) {
				return $table;
			}
		}
		return null;
	}

	/**
	 * Returns rows belonging to the outer table, excluding nested tables.
	 *
	 * @param DOMElement $table Source property table.
	 * @return DOMElement[]
	 *  Rows belonging directly to the outer table.
	 */
	private function getTableRows( DOMElement $table ): array {
		$rows = [];
		foreach ( $table->getElementsByTagName( 'tr' ) as $row ) {
			$parent = $row->parentNode;
			$isNested = false;
			while ( $parent !== null && $parent !== $table ) {
				if ( $parent instanceof DOMElement && $parent->localName === 'table' ) {
					$isNested = true;
					break;
				}
				$parent = $parent->parentNode;
			}
			if ( !$isNested && $row instanceof DOMElement ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Returns the cells directly contained by a table row.
	 *
	 * @param DOMElement $row Source table row.
	 * @return DOMElement[]
	 *  Cells directly contained by the row.
	 */
	private function getRowCells( DOMElement $row ): array {
		$cells = [];
		foreach ( $row->childNodes as $child ) {
			if ( $child instanceof DOMElement && in_array( $child->localName, [ 'td', 'th' ], true ) ) {
				$cells[] = $child;
			}
		}
		return $cells;
	}

	/**
	 * Returns the value markup contained by a property cell.
	 *
	 * @param DOMElement $cell Source property cell.
	 * @return DOMNode[]
	 *  Direct child nodes carrying the cell value.
	 */
	private function getCellContents( DOMElement $cell ): array {
		$nodes = [];
		foreach ( $cell->childNodes as $child ) {
			$nodes[] = $child;
		}
		return $nodes;
	}

	/**
	 * Builds a static wiki table from the extracted property sets.
	 *
	 * Each row contains a title, wiki title, source ID, and property nodes keyed by property name.
	 *
	 * @param DOMDocument $dom Target document for the report table.
	 * @param mixed $rows Extracted property rows to render.
	 * @param string $firstColumn Heading of the page-title column.
	 * @param string[] $headings Requested property column headings.
	 * @param string $sortBy Column used to order the rows.
	 * @param bool $reverseSort Whether to reverse the selected sort order.
	 * @return DOMElement The generated report table.
	 */
	private function createReportTable(
		DOMDocument $dom,
		array $rows,
		string $firstColumn,
		array $headings,
		string $sortBy,
		bool $reverseSort
	): DOMElement {
		$columns = [];
		if ( $headings !== [] ) {
			$seenColumns = [];
			foreach ( $headings as $heading ) {
				$normalizedHeading = mb_strtolower( $heading );
				if ( !isset( $seenColumns[$normalizedHeading] ) ) {
					$columns[] = $heading;
					$seenColumns[$normalizedHeading] = true;
				}
			}
		} else {
			foreach ( $rows as $row ) {
				foreach ( array_keys( $row['properties'] ) as $column ) {
					if ( !in_array( $column, $columns, true ) ) {
						$columns[] = $column;
					}
				}
			}
		}
		$firstColumn = $firstColumn !== '' ? $firstColumn : 'Page';
		$this->sortRows( $rows, $sortBy, $firstColumn, $reverseSort );

		$table = $dom->createElement( 'table' );
		$table->setAttribute( 'class', 'wikitable' );

		$header = $dom->createElement( 'tr' );
		$headerCell = $dom->createElement( 'th' );
		$headerCell->appendChild( $dom->createTextNode( $firstColumn ) );
		$header->appendChild( $headerCell );
		foreach ( $columns as $column ) {
			$cell = $dom->createElement( 'th' );
			$cell->appendChild( $dom->createTextNode( $column ) );
			$header->appendChild( $cell );
		}
		$table->appendChild( $header );

		foreach ( $rows as $row ) {
			$tableRow = $dom->createElement( 'tr' );
			$pageCell = $dom->createElement( 'td' );
			$wikiTitle = trim( $row['wikiTitle'] );
			if ( $wikiTitle !== '' ) {
				$link = '[[' . $wikiTitle;
				if ( $row['title'] !== '' && $row['title'] !== $wikiTitle ) {
					$link .= '|' . $row['title'];
				}
				$link .= ']]';
				$pageCell->appendChild( $dom->createTextNode(
					$this->context->placeholderManager->getPlaceholder( $link )
				) );
			} else {
				$pageCell->appendChild( $dom->createTextNode( $row['title'] ) );
			}
			$tableRow->appendChild( $pageCell );

			foreach ( $columns as $column ) {
				$cell = $dom->createElement( 'td' );
				$propertyName = $this->findPropertyName( $row, $column );
				if ( $propertyName !== null ) {
					foreach ( $row['properties'][$propertyName] as $sourceNode ) {
						$cell->appendChild( $dom->importNode( $sourceNode, true ) );
					}
				}
				$tableRow->appendChild( $cell );
			}
			$table->appendChild( $tableRow );
		}

		return $table;
	}

	/**
	 * Sorts report rows by the requested property or by page title.
	 *
	 * Each row contains a title, wiki title, source ID, and property nodes keyed by property name.
	 * @param mixed &$rows Rows to reorder.
	 * @param string $sortBy Property or title column used for sorting.
	 * @param string $firstColumn Display name of the page-title column.
	 * @param bool $reverseSort Whether to reverse the sort order.
	 * @return void No value is returned.
	 */
	private function sortRows( array &$rows, string $sortBy, string $firstColumn, bool $reverseSort ): void {
		usort(
			$rows,
			function ( array $left, array $right ) use ( $sortBy, $firstColumn, $reverseSort ): int {
				if (
					$sortBy === ''
					|| strcasecmp( $sortBy, $firstColumn ) === 0
					|| strcasecmp( $sortBy, 'Page' ) === 0
				) {
					$comparison = strnatcasecmp( $left['title'], $right['title'] );
				} else {
					$propertyName = $this->findPropertyName( $left, $sortBy )
						?? $this->findPropertyName( $right, $sortBy )
						?? $sortBy;
					$comparison = strnatcasecmp(
						$this->getPropertyText( $left['properties'][$propertyName] ?? [] ),
						$this->getPropertyText( $right['properties'][$propertyName] ?? [] )
					);
				}

				if ( $comparison === 0 ) {
					$comparison = $left['sourceId'] <=> $right['sourceId'];
				}
				return $reverseSort ? -$comparison : $comparison;
			}
		);
	}

	/**
	 * Checks whether a report row contains the requested property column.
	 *
	 * Each row contains a title, wiki title, source ID, and property nodes keyed by property name.
	 * @param mixed $rows Report rows to inspect.
	 * @param string $name Property column name to find.
	 * @return bool Whether any row contains the requested property.
	 */
	private function hasPropertyColumn( array $rows, string $name ): bool {
		foreach ( $rows as $row ) {
			if ( $this->findPropertyName( $row, $name ) !== null ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Finds a property's original spelling in a row.
	 *
	 * The row contains a title, wiki title, source ID, and property nodes keyed by property name.
	 * @param mixed $row Report row to inspect.
	 * @param string $name Property name to find.
	 * @return string|null Original property spelling, or null if the row has no such property.
	 */
	private function findPropertyName( array $row, string $name ): ?string {
		foreach ( array_keys( $row['properties'] ) as $propertyName ) {
			if ( strcasecmp( $propertyName, $name ) === 0 ) {
				return $propertyName;
			}
		}
		return null;
	}

	/**
	 * Returns the text content of a property's markup.
	 *
	 * @param DOMNode[] $nodes Markup nodes whose text content is combined.
	 * @return string Combined and trimmed text content.
	 */
	private function getPropertyText( array $nodes ): string {
		$text = '';
		foreach ( $nodes as $node ) {
			$text .= $node->textContent;
		}
		return trim( $text );
	}

	/**
	 * Finds the revision currently being converted.
	 *
	 * @param array<int, array<string, mixed>> $pages Page versions to search.
	 * @param int|null $pageId ID of the report-page revision being converted.
	 * @return array<string, mixed>|null Matching page revision, or null if it is unavailable.
	 */
	private function findPageVersion( array $pages, ?int $pageId ): ?array {
		if ( $pageId === null ) {
			return null;
		}
		foreach ( $pages as $page ) {
			if ( (int)( $page['page_id'] ?? 0 ) === $pageId ) {
				return $page;
			}
		}
		return null;
	}

	/**
	 * Decodes a database JSON array.
	 *
	 * @param mixed $value Raw JSON value from the database.
	 * @return array<int, mixed>|null
	 *  Decoded array, or null when the value contains invalid JSON.
	 */
	private function decodeArray( mixed $value ): ?array {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( !is_string( $value ) || $value === '' ) {
			return [];
		}

		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Checks whether a page has any report label.
	 *
	 * @param string[] $categories Labels assigned to a source page.
	 * @param string[] $labels Labels requested by the report.
	 * @return bool Whether any page category matches a requested label.
	 */
	private function hasMatchingLabel( array $categories, array $labels ): bool {
		$normalizedLabels = array_map( 'mb_strtolower', $labels );
		foreach ( $categories as $category ) {
			if ( in_array( mb_strtolower( (string)$category ), $normalizedLabels, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Splits a comma-separated macro parameter.
	 *
	 * @param string $value Raw comma-separated parameter value.
	 * @return string[]
	 *  Non-empty trimmed parameter values.
	 */
	private function splitList( string $value ): array {
		return array_values( array_filter(
			array_map( 'trim', explode( ',', $value ) ),
			static fn ( string $item ): bool => $item !== ''
		) );
	}

	/**
	 * Reads one parameter from a source macro.
	 *
	 * @param DOMElement $macro Source macro element.
	 * @param string $name Name of the parameter to read.
	 * @return string Trimmed parameter value, or an empty string if it is absent.
	 */
	private function getMacroParameter( DOMElement $macro, string $name ): string {
		foreach ( $macro->childNodes as $child ) {
			if (
				$child instanceof DOMElement
				&& $child->localName === 'parameter'
				&& $child->getAttribute( 'ac:name' ) === $name
			) {
				return trim( $child->textContent );
			}
		}
		return '';
	}

	/**
	 * Replaces an unmaterializable report with the broken-macro marker.
	 *
	 * @param DOMElement $node Report macro to replace.
	 * @return void No value is returned.
	 */
	private function replaceWithBrokenMacro( DOMElement $node ): void {
		if ( $node->parentNode !== null ) {
			$node->parentNode->replaceChild(
				$this->createTextNode( $node->ownerDocument, $this->getBrokenMacroCategory(), __METHOD__ ),
				$node
			);
		}
	}
}
