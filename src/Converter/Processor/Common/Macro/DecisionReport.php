<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use DOMNode;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Decision Report is a live aggregation of individual decision macros across pages.
 * The export stores its CQL and max settings, not the rendered results; static
 * rendering requires cross-page collection of decisions and CQL evaluation.
 * Another macro exists that is called decision and handles individual decisions,
 * which this report aggregates.
 *
 * <ac:structured-macro ac:name="decisionreport" ac:schema-version="1" data-layout="default" ac:macro-id="...">
 * <ac:parameter ac:name="max">100</ac:parameter>
 *  <ac:parameter ac:name="cql">space = currentSpace()</ac:parameter>
 * </ac:structured-macro>
 */
class DecisionReport extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'decisionreport';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const TEMPLATE_NAME = 'DecisionReport';

	private const DEFAULT_MAX = 100;

	private const TIMESTAMP_PATTERN = '/^\d{14}$/';

	private const AC_NAMESPACE = 'http://atlassian.com/content';

	private const RI_NAMESPACE = 'http://atlassian.com/resource/identifier';

	private const DECISION_FIELDS = [ 'title', 'status', 'owner', 'date', 'due-date', 'outcome' ];

	private const HTML_ELEMENTS = [
		'a', 'b', 'blockquote', 'br', 'code', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
		'hr', 'i', 'li', 'ol', 'p', 'pre', 's', 'span', 'strong', 'sub', 'sup', 'table', 'tbody',
		'td', 'th', 'thead', 'tr', 'u', 'ul'
	];

	/**
	 * Creates a decision report processor for the current conversion.
	 *
	 * @param ConversionContext $context Dependencies and page-version data for the conversion.
	 * @return void No value is returned.
	 */
	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * Converts one decision-report macro into its static template invocation.
	 *
	 * @param DOMElement $node The structured decision-report macro.
	 * @return void No value is returned.
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$params = $this->extractParams( $node );
		$max = $params === null ? null : $this->parseMax( $params['max'] ?? '' );
		if ( $params === null || $max === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		foreach ( array_keys( $params ) as $paramName ) {
			if ( !in_array( $paramName, [ 'cql', 'max' ], true ) ) {
				$this->replaceWithBrokenMacro( $node );
				return;
			}
		}

		$originalCql = $params['cql'] ?? '';
		$cql = trim( $originalCql );
		if ( $cql === '' ) {
			$cql = 'space = currentSpace()';
		}
		$clauses = $this->parseCql( $cql );
		if ( $clauses === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$pages = $this->context->dataLookup->getPages();
		$reportPage = $this->findPageVersion( $pages, $this->context->pageId );
		$includeHistory = $this->context->migrationConfig->getIncludeHistory();
		if ( $includeHistory && ( $this->context->pageId === null || $reportPage === null ) ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$isHistoricalReport = $includeHistory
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

		$currentSpaceId = $this->context->spaceId;
		if ( $currentSpaceId === null && isset( $reportPage['space_id'] ) ) {
			$currentSpaceId = (int)$reportPage['space_id'];
		}
		if ( $this->usesCurrentSpace( $clauses ) && $currentSpaceId === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$rows = $this->collectDecisions(
			$pages,
			$clauses,
			$currentSpaceId,
			$isHistoricalReport,
			$reportTimestamp,
			$max
		);
		if ( $rows === null || $node->parentNode === null ) {
			$this->replaceWithBrokenMacro( $node );
			return;
		}

		$wikitext = '{{' . self::TEMPLATE_NAME
			. "\n|cql=" . $this->escapeTemplateArgument( $originalCql )
			. "\n|max=$max"
			. "\n|rows=" . $this->escapeTemplateArgument( $this->renderRows( $rows ) )
			. "\n}}";
		$node->parentNode->replaceChild(
			$this->createTextNode( $node->ownerDocument, $wikitext, __METHOD__ ),
			$node
		);
		$this->context->writer->registerDefaultPage( $this->context->spaceId, self::TEMPLATE_NAME );
	}

	/**
	 * Reads unique parameters from the report macro.
	 *
	 * @param DOMElement $node The structured decision-report macro.
	 * @return array<string, string>|null Parameter names mapped to values, or null for missing or duplicate names.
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

	/**
	 * Parses the maximum number of decision rows.
	 *
	 * @param string $value The raw max parameter value.
	 * @return int|null The requested maximum, the default, or null if the value is invalid.
	 */
	private function parseMax( string $value ): ?int {
		if ( $value === '' ) {
			return self::DEFAULT_MAX;
		}
		if ( preg_match( '/^\d+$/', $value ) !== 1 ) {
			return null;
		}
		return (int)$value;
	}

	/**
	 * Parses the supported space/label CQL subset.
	 *
	 * @param string $cql The CQL expression from the macro.
	 * @return array<int, array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * }>|null Parsed clauses, or null when the expression is unsupported or invalid.
	 */
	private function parseCql( string $cql ): ?array {
		if ( preg_match( '#\border\s+by\b#i', $cql ) ) {
			return null;
		}

		$parts = $this->splitCql( $cql );
		if ( $parts === null ) {
			return null;
		}

		$clauses = [];
		foreach ( $parts as $part ) {
			if ( !preg_match(
				'#^(?:(not)\s+)?([a-z][a-z0-9_.]*)\s*(not\s+in|!=|=|in)\s*(.+)$#Ai',
				$part['clause'],
				$matches
			) ) {
				return null;
			}

			$field = strtolower( $matches[2] );
			if ( !in_array( $field, [ 'space', 'label' ], true ) ) {
				return null;
			}
			$operator = strtolower( preg_replace( '#\s+#', ' ', $matches[3] ) );
			$values = $this->parseCqlValues( $operator, trim( $matches[4] ) );
			if ( $values === null ) {
				return null;
			}
			foreach ( $values as $value ) {
				if (
					preg_match( '#^[a-z][a-z0-9_]*\(\)$#i', $value )
					&& !( $field === 'space' && strcasecmp( $value, 'currentSpace()' ) === 0 )
				) {
					return null;
				}
			}

			$clauses[] = [
				'joiner' => $part['joiner'],
				'field' => $field,
				'operator' => $operator,
				'values' => $values,
				'leadingNot' => !empty( $matches[1] )
			];
		}

		return $clauses;
	}

	/**
	 * Splits CQL into top-level clauses while preserving values in quotes and lists.
	 *
	 * @param string $cql The CQL expression to split.
	 * @return array<int, array{joiner: ?string, clause: string}>|null Parsed clauses, or null for invalid syntax.
	 */
	private function splitCql( string $cql ): ?array {
		$parts = [];
		$current = '';
		$quote = '';
		$depth = 0;
		$pendingJoiner = null;
		$offset = 0;
		$length = strlen( $cql );

		while ( $offset < $length ) {
			$char = $cql[$offset];
			if ( $quote !== '' ) {
				$current .= $char;
				if ( $char === $quote ) {
					$quote = '';
				}
				$offset++;
				continue;
			}
			if ( $char === '"' || $char === "'" ) {
				$quote = $char;
				$current .= $char;
				$offset++;
				continue;
			}
			if ( $char === '(' ) {
				$depth++;
				$current .= $char;
				$offset++;
				continue;
			}
			if ( $char === ')' ) {
				$depth--;
				if ( $depth < 0 ) {
					return null;
				}
				$current .= $char;
				$offset++;
				continue;
			}
			if (
				$depth === 0
				&& preg_match( '#\G\s+(and|or)\s+#Ai', $cql, $match, 0, $offset )
			) {
				if ( trim( $current ) === '' ) {
					return null;
				}
				$parts[] = [
					'joiner' => $pendingJoiner,
					'clause' => trim( $current )
				];
				$pendingJoiner = strtolower( $match[1] );
				$current = '';
				$offset += strlen( $match[0] );
				continue;
			}

			$current .= $char;
			$offset++;
		}

		if ( $quote !== '' || $depth !== 0 || trim( $current ) === '' ) {
			return null;
		}
		$parts[] = [
			'joiner' => $pendingJoiner,
			'clause' => trim( $current )
		];

		return $parts;
	}

	/**
	 * Parses the values following a CQL operator.
	 *
	 * @param string $operator The CQL comparison operator.
	 * @param string $value The raw value or parenthesized value list.
	 * @return string[]|null Normalized values, or null when the syntax is invalid.
	 */
	private function parseCqlValues( string $operator, string $value ): ?array {
		if ( $operator === 'in' || $operator === 'not in' ) {
			if ( !preg_match( '#^\((.*)\)$#s', $value, $matches ) ) {
				return null;
			}
			return $this->splitCqlValueList( $matches[1] );
		}

		$normalized = $this->normalizeCqlValue( $value );
		return $normalized === null ? null : [ $normalized ];
	}

	/**
	 * Splits and normalizes a comma-separated CQL value list.
	 *
	 * @param string $valueList The parenthesized list contents.
	 * @return string[]|null Normalized values, or null when a value is invalid.
	 */
	private function splitCqlValueList( string $valueList ): ?array {
		$values = [];
		$current = '';
		$quote = '';
		for ( $i = 0, $length = strlen( $valueList ); $i < $length; $i++ ) {
			$char = $valueList[$i];
			if ( $quote !== '' ) {
				$current .= $char;
				if ( $char === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( $char === '"' || $char === "'" ) {
				$quote = $char;
				$current .= $char;
				continue;
			}
			if ( $char === ',' ) {
				$normalized = $this->normalizeCqlValue( $current );
				if ( $normalized === null ) {
					return null;
				}
				$values[] = $normalized;
				$current = '';
				continue;
			}
			$current .= $char;
		}

		if ( $quote !== '' ) {
			return null;
		}
		$normalized = $this->normalizeCqlValue( $current );
		if ( $normalized === null ) {
			return null;
		}
		$values[] = $normalized;
		return $values;
	}

	/**
	 * Normalizes one quoted or unquoted CQL value.
	 *
	 * @param string $value The raw CQL value.
	 * @return string|null The normalized value, or null when it is empty or malformed.
	 */
	private function normalizeCqlValue( string $value ): ?string {
		$value = trim( $value );
		if ( $value === '' ) {
			return null;
		}
		$first = $value[0];
		if ( $first === '"' || $first === "'" ) {
			if ( strlen( $value ) < 2 || substr( $value, -1 ) !== $first ) {
				return null;
			}
			$value = substr( $value, 1, -1 );
		} elseif ( str_contains( $value, '"' ) || str_contains( $value, "'" ) ) {
			return null;
		}

		return trim( $value ) === '' ? null : trim( $value );
	}

	/**
	 * Collects decisions from matching source page versions.
	 *
	 * @param array<int, array<string, mixed>> $pages
	 * @param array<int, array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * }> $clauses Supported CQL clauses to apply to the root pages.
	 * @param int|null $currentSpaceId Space ID used to resolve currentSpace().
	 * @param bool $isHistoricalReport Whether to select source versions at the report timestamp.
	 * @param string $reportTimestamp The timestamp of the report revision when history is enabled.
	 * @param int $max Maximum number of decision records to collect.
	 * @return array<int, array<string, mixed>>|null Matching decision records, or null if source data is invalid.
	 */
	private function collectDecisions(
		array $pages,
		array $clauses,
		?int $currentSpaceId,
		bool $isHistoricalReport,
		string $reportTimestamp,
		int $max
	): ?array {
		if ( $max === 0 ) {
			return [];
		}

		$roots = [];
		$versionsByRoot = [];
		foreach ( $pages as $page ) {
			if ( !isset( $page['page_id'] ) ) {
				continue;
			}
			$pageId = (int)$page['page_id'];
			$originalVersionId = (int)( $page['original_version_id'] ?? -1 );
			$rootId = $originalVersionId === -1 ? $pageId : $originalVersionId;
			$versionsByRoot[$rootId][] = $page;
			if ( $originalVersionId === -1 ) {
				$roots[$rootId] = $page;
			}
		}

		$rootPages = array_values( $roots );
		usort(
			$rootPages,
			static fn ( array $left, array $right ): int =>
				strnatcasecmp(
					(string)( $left['confluence_title'] ?? '' ),
					(string)( $right['confluence_title'] ?? '' )
				) ?: (int)$left['page_id'] <=> (int)$right['page_id']
		);

		$needsLabels = $this->clausesUseField( $clauses, 'label' );
		$rows = [];
		foreach ( $rootPages as $rootPage ) {
			$rootId = (int)$rootPage['page_id'];
			$categories = [];
			if ( $needsLabels ) {
				$categories = $this->getPageCategories( $rootId );
				if ( $categories === null ) {
					return null;
				}
			}
			if ( !$this->matchesCql( $rootPage, $categories, $clauses, $currentSpaceId ) ) {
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

			$bodyContentIds = $this->decodeBodyContentIds( $version['body_content_ids'] ?? null );
			if ( $bodyContentIds === null ) {
				return null;
			}
			if ( $bodyContentIds === [] ) {
				continue;
			}

			$macroDataByBodyContentId = [];
			foreach ( $this->context->dataLookup->getMacroDataBlobsForContentId(
				(int)$version['page_id']
			) as $macroDataBlob ) {
				if (
					!isset(
						$macroDataBlob['body_content_id'],
						$macroDataBlob['macro_name'],
						$macroDataBlob['macro_xml']
					)
					|| !is_string( $macroDataBlob['macro_name'] )
					|| !is_string( $macroDataBlob['macro_xml'] )
				) {
					return null;
				}
				if ( $macroDataBlob['macro_name'] !== 'decision' ) {
					continue;
				}

				$bodyContentId = (int)$macroDataBlob['body_content_id'];
				if ( in_array( $bodyContentId, $bodyContentIds, true ) ) {
					$macroDataByBodyContentId[$bodyContentId][] = $macroDataBlob['macro_xml'];
				}
			}

			foreach ( $bodyContentIds as $bodyContentId ) {
				foreach ( $macroDataByBodyContentId[$bodyContentId] ?? [] as $macroXml ) {
					$decision = $this->parseDecisionMacro( $macroXml );
					if ( $decision === null ) {
						return null;
					}
					$rows[] = [
						'pageTitle' => (string)( $version['confluence_title'] ?? '' ),
						'wikiTitle' => (string)( $rootPage['wiki_title'] ?? '' ),
						'fields' => $decision['fields'],
						'description' => $decision['description']
					];
					if ( count( $rows ) >= $max ) {
						return $rows;
					}
				}
			}
		}

		return $rows;
	}

	/**
	 * Selects the page version visible to the report revision.
	 *
	 * @param array<int, array<string, mixed>> $versions
	 * @param bool $isHistoricalReport Whether to select a version as of the report revision.
	 * @param string $reportTimestamp The report revision timestamp used for historical selection.
	 * @return array<string, mixed>|false|null The selected version, false if none qualifies, or null if invalid.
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
	 * Evaluates the supported CQL filter against one root page.
	 *
	 * @param array<string, mixed> $page
	 * @param string[] $categories Labels assigned to the root page.
	 * @param array<int, array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * }> $clauses Parsed CQL clauses.
	 * @param int|null $currentSpaceId Space ID used to resolve currentSpace().
	 * @return bool Whether the page matches the complete CQL expression.
	 */
	private function matchesCql(
		array $page,
		array $categories,
		array $clauses,
		?int $currentSpaceId
	): bool {
		$groups = [ [] ];
		foreach ( $clauses as $clause ) {
			if ( $clause['joiner'] === 'or' ) {
				$groups[] = [];
			}
			$groups[count( $groups ) - 1][] = $clause;
		}

		foreach ( $groups as $group ) {
			$matches = true;
			foreach ( $group as $clause ) {
				if ( !$this->matchesCqlClause( $page, $categories, $clause, $currentSpaceId ) ) {
					$matches = false;
					break;
				}
			}
			if ( $matches ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Evaluates one CQL clause against a page.
	 *
	 * @param array<string, mixed> $page
	 * @param string[] $categories Labels assigned to the root page.
	 * @param array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * } $clause The parsed clause to evaluate.
	 * @param int|null $currentSpaceId Space ID used to resolve currentSpace().
	 * @return bool Whether the page satisfies the clause.
	 */
	private function matchesCqlClause(
		array $page,
		array $categories,
		array $clause,
		?int $currentSpaceId
	): bool {
		$hasMatch = false;
		if ( $clause['field'] === 'space' ) {
			$pageSpaceId = (int)( $page['space_id'] ?? -1 );
			foreach ( $clause['values'] as $value ) {
				$spaceId = strcasecmp( $value, 'currentSpace()' ) === 0
					? $currentSpaceId
					: $this->context->dataLookup->getSpaceIdFromSpaceKey( $value );
				if ( $spaceId !== null && $pageSpaceId === $spaceId ) {
					$hasMatch = true;
					break;
				}
			}
		} else {
			$normalizedCategories = array_map( 'mb_strtolower', $categories );
			foreach ( $clause['values'] as $value ) {
				if ( in_array( mb_strtolower( $value ), $normalizedCategories, true ) ) {
					$hasMatch = true;
					break;
				}
			}
		}

		$negated = in_array( $clause['operator'], [ '!=', 'not in' ], true )
			!== $clause['leadingNot'];
		return $negated ? !$hasMatch : $hasMatch;
	}

	/**
	 * Checks whether a CQL expression refers to the current space.
	 *
	 * @param array<int, array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * }> $clauses Parsed CQL clauses.
	 * @return bool Whether any space clause uses currentSpace().
	 */
	private function usesCurrentSpace( array $clauses ): bool {
		foreach ( $clauses as $clause ) {
			if ( $clause['field'] !== 'space' ) {
				continue;
			}
			foreach ( $clause['values'] as $value ) {
				if ( strcasecmp( $value, 'currentSpace()' ) === 0 ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Checks whether the CQL expression refers to a given field.
	 *
	 * @param array<int, array{
	 *     joiner: ?string,
	 *     field: string,
	 *     operator: string,
	 *     values: array<int, string>,
	 *     leadingNot: bool
	 * }> $clauses Parsed CQL clauses.
	 * @param string $field Field name to search for.
	 * @return bool Whether a clause uses the field.
	 */
	private function clausesUseField( array $clauses, string $field ): bool {
		foreach ( $clauses as $clause ) {
			if ( $clause['field'] === $field ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reads the category labels stored for a page.
	 *
	 * @param int $pageId ID of the root page.
	 * @return string[]|null Page categories, or null if the stored metadata is invalid.
	 */
	private function getPageCategories( int $pageId ): ?array {
		$metaRow = $this->context->dataLookup->getPageMetaByPageId( $pageId );
		if ( $metaRow === null ) {
			return [];
		}

		$meta = json_decode( (string)( $metaRow['meta'] ?? '' ), true );
		if ( !is_array( $meta ) ) {
			return null;
		}
		$categories = $meta['categories'] ?? [];
		if ( !is_array( $categories ) ) {
			return null;
		}

		return array_map( 'strval', array_values( $categories ) );
	}

	/**
	 * Decodes the indexed body-content IDs for a page version.
	 *
	 * @param mixed $bodyContentIds Raw database value containing the IDs.
	 * @return int[]|null Decoded IDs, or null if the value is malformed.
	 */
	private function decodeBodyContentIds( mixed $bodyContentIds ): ?array {
		$decoded = is_array( $bodyContentIds )
			? $bodyContentIds
			: json_decode( (string)$bodyContentIds, true );
		if ( !is_array( $decoded ) ) {
			return null;
		}

		$ids = [];
		foreach ( $decoded as $id ) {
			if ( !is_int( $id ) && !( is_string( $id ) && ctype_digit( $id ) ) ) {
				return null;
			}
			$ids[] = (int)$id;
		}
		return $ids;
	}

	/**
	 * Finds the report page revision currently being converted.
	 *
	 * @param array<int, array<string, mixed>> $pages
	 * @param int|null $pageId ID of the report-page revision being converted.
	 * @return array<string, mixed>|null The matching page revision, or null if it is unavailable.
	 */
	private function findPageVersion( array $pages, ?int $pageId ): ?array {
		if ( $pageId === null ) {
			return null;
		}
		foreach ( $pages as $page ) {
			if ( isset( $page['page_id'] ) && (int)$page['page_id'] === $pageId ) {
				return $page;
			}
		}
		return null;
	}

	/**
	 * Extracts decision fields from their indexed XML.
	 *
	 * @param string $macroXml Indexed XML for one decision macro.
	 * @return array{fields:array<string,string[]>, description:string}|null
	 *  Extracted fields and description, or null if the XML is malformed or unsupported.
	 */
	private function parseDecisionMacro( string $macroXml ): ?array {
		$document = new \DOMDocument( '1.0', 'UTF-8' );
		$previousErrorMode = libxml_use_internal_errors( true );
		try {
			$loaded = $document->loadXML(
				'<report-decision xmlns:ac="' . self::AC_NAMESPACE . '" xmlns:ri="'
				. self::RI_NAMESPACE . '">' . $macroXml . '</report-decision>',
				LIBXML_NONET
			);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previousErrorMode );
		}
		if ( !$loaded ) {
			return null;
		}

		$macro = null;
		foreach ( $document->documentElement->childNodes as $child ) {
			if ( $child instanceof DOMElement ) {
				$macro = $child;
				break;
			}
		}
		if (
			$macro === null
			|| !in_array( $macro->localName, [ 'structured-macro', 'macro' ], true )
			|| $macro->getAttribute( 'ac:name' ) !== 'decision'
		) {
			return null;
		}

		$fields = array_fill_keys( self::DECISION_FIELDS, [] );
		$description = [];
		foreach ( $macro->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) ) {
				continue;
			}
			if ( $child->localName === 'parameter' ) {
				$name = $child->getAttribute( 'ac:name' );
				$value = $this->getParameterValue( $child, $name );
				if ( array_key_exists( $name, $fields ) ) {
					$fields[$name][] = $value;
				} else {
					$label = $name !== '' ? $name : 'Parameter';
					$description[] = '<p><strong>' . $this->escapeHtml( $label )
						. ':</strong> ' . $this->escapeHtml( $value ) . '</p>';
				}
			} elseif ( in_array( $child->localName, [ 'rich-text-body', 'plain-text-body' ], true ) ) {
				$bodyHtml = $this->renderDescriptionChildren( $child );
				if ( $bodyHtml !== '' ) {
					$description[] = $bodyHtml;
				}
			} else {
				$childHtml = $this->renderDescriptionNode( $child );
				if ( $childHtml !== '' ) {
					$description[] = $childHtml;
				}
			}
		}

		return [
			'fields' => $fields,
			'description' => implode( '<br />', $description )
		];
	}

	/**
	 * Reads plain parameter text or resolves an owner reference.
	 *
	 * @param DOMElement $parameter Decision macro parameter element.
	 * @param string $name Parameter name used to detect owner references.
	 * @return string Parameter text or the resolved user identifier.
	 */
	private function getParameterValue( DOMElement $parameter, string $name ): string {
		$value = trim( $parameter->textContent );
		if ( $value !== '' || $name !== 'owner' ) {
			return $value;
		}

		foreach ( $parameter->getElementsByTagNameNS( self::RI_NAMESPACE, 'user' ) as $user ) {
			if ( !$user instanceof DOMElement ) {
				continue;
			}
			$userKey = $user->getAttribute( 'ri:userkey' );
			if ( $userKey !== '' ) {
				return $this->context->dataLookup->getUsernameFromUserKey( $userKey ) ?? $userKey;
			}
			foreach ( [ 'ri:username', 'ri:account-id' ] as $attribute ) {
				$value = $user->getAttribute( $attribute );
				if ( $value !== '' ) {
					return $value;
				}
			}
		}

		return '';
	}

	/**
	 * Renders the child nodes of a decision description as safe static HTML.
	 *
	 * @param DOMNode $node Description body whose children are rendered.
	 * @return string Safe HTML for the node's child content.
	 */
	private function renderDescriptionChildren( DOMNode $node ): string {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $this->renderDescriptionNode( $child );
		}
		return $html;
	}

	/**
	 * Renders one rich-text node without leaving Confluence namespace tags.
	 *
	 * @param DOMNode $node Source node to render.
	 * @return string Safe static HTML or text for the node.
	 */
	private function renderDescriptionNode( DOMNode $node ): string {
		if ( $node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE ) {
			return $this->escapeHtml( $node->nodeValue ?? '' );
		}
		if ( !( $node instanceof DOMElement ) ) {
			return '';
		}

		if ( $node->namespaceURI === self::RI_NAMESPACE ) {
			return $this->escapeHtml( $this->getReferenceValue( $node ) );
		}
		if ( $node->namespaceURI === self::AC_NAMESPACE ) {
			if ( $node->localName === 'emoticon' ) {
				$name = $node->getAttribute( 'ac:name' );
				return $name === '' ? '' : $this->escapeHtml( ':' . $name . ':' );
			}
			if ( $node->localName === 'link' ) {
				foreach ( $node->childNodes as $child ) {
					if (
						$child instanceof DOMElement
						&& in_array( $child->localName, [ 'link-body', 'plain-text-link-body' ], true )
					) {
						return $this->renderDescriptionChildren( $child );
					}
				}
			}
			return $this->renderDescriptionChildren( $node );
		}

		$name = strtolower( $node->localName );
		if ( !in_array( $name, self::HTML_ELEMENTS, true ) ) {
			return $this->renderDescriptionChildren( $node );
		}

		$attributes = '';
		foreach ( [ 'class', 'title', 'href', 'colspan', 'rowspan' ] as $attribute ) {
			if ( $node->hasAttribute( $attribute ) ) {
				$attributes .= ' ' . $attribute . '="'
					. $this->escapeHtml( $node->getAttribute( $attribute ) ) . '"';
			}
		}
		if ( in_array( $name, [ 'br', 'hr' ], true ) ) {
			return '<' . $name . $attributes . ' />';
		}

		return '<' . $name . $attributes . '>'
			. $this->renderDescriptionChildren( $node )
			. '</' . $name . '>';
	}

	/**
	 * Returns a displayable value for Confluence resource references.
	 *
	 * @param DOMElement $node Confluence resource-reference element.
	 * @return string Display value for the reference.
	 */
	private function getReferenceValue( DOMElement $node ): string {
		if ( $node->localName === 'user' ) {
			return $this->getParameterValueForUser( $node );
		}
		foreach ( [ 'ri:content-title', 'ri:filename', 'ri:value' ] as $attribute ) {
			$value = $node->getAttribute( $attribute );
			if ( $value !== '' ) {
				return $value;
			}
		}
		return trim( $node->textContent );
	}

	/**
	 * Resolves a Confluence user reference to a display value.
	 *
	 * @param DOMElement $user Confluence user-reference element.
	 * @return string Resolved username or fallback identifier.
	 */
	private function getParameterValueForUser( DOMElement $user ): string {
		$userKey = $user->getAttribute( 'ri:userkey' );
		if ( $userKey !== '' ) {
			return $this->context->dataLookup->getUsernameFromUserKey( $userKey ) ?? $userKey;
		}
		foreach ( [ 'ri:username', 'ri:account-id' ] as $attribute ) {
			$value = $user->getAttribute( $attribute );
			if ( $value !== '' ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Builds wikitext table rows for the report template.
	 *
	 * @param array<int, array{
	 *  pageTitle:string,
	 *  wikiTitle:string,
	 *  fields:array<string,string[]>,
	 *  description:string
	 * }> $rows Decision records to render.
	 * @return string Wikitext rows for the template's table body.
	 */
	private function renderRows( array $rows ): string {
		$markup = '';
		foreach ( $rows as $row ) {
			$pageTitle = $row['pageTitle'];
			$wikiTitle = trim( $row['wikiTitle'] );
			$pageCell = $wikiTitle === ''
				? $this->escapeHtml( $pageTitle )
				: '[[' . $wikiTitle
					. ( $pageTitle !== '' && $pageTitle !== $wikiTitle ? '|' . $pageTitle : '' )
					. ']]';

			$cells = [ $pageCell ];
			foreach ( self::DECISION_FIELDS as $field ) {
				$values = array_map(
					fn ( string $value ): string => $this->escapeHtml( $value ),
					$row['fields'][$field] ?? []
				);
				$cells[] = implode( '<br />', $values );
			}
			$cells[] = $row['description'];

			$markup .= "\n|-\n";
			foreach ( $cells as $cell ) {
				$markup .= '| ' . $cell . "\n";
			}
		}
		return $markup;
	}

	/**
	 * Escapes text for inclusion in the generated HTML table.
	 *
	 * @param string $value Raw decision text.
	 * @return string HTML-escaped text.
	 */
	private function escapeHtml( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Escapes template argument delimiters while preserving their rendered text.
	 *
	 * @param string $value Raw template argument value.
	 * @return string Value safe to place in the template invocation.
	 */
	private function escapeTemplateArgument( string $value ): string {
		$value = str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ], $value );
		return str_replace( '|', '{{!}}', $value );
	}

	/**
	 * Replaces an unmaterializable report with its broken-macro marker.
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
