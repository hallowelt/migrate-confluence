<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\Sanitizer;

/**
 * Converts the tasks report into the `galaxy_tasks` tag of the BlueSpiceGalaxyDistributionConnector.
 *
 * Parameters without an equivalent are kept in an HTML comment next to the tag.
 */
class TasksReport extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'tasks-report-macro';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	public const REQUIRED_EXTENSIONS = [ 'SimpleTasks', 'BlueSpiceGalaxyDistributionConnector' ];

	/** Editor-internal flag of the Confluence macro browser, without meaning for the output. */
	private const IGNORED_PARAMS = [ 'isMissingRequiredParameters' ];

	private const DATE_PARAMS = [
		'createddateFrom' => 'createdfrom',
		'createddateTo' => 'createdto',
		'completeddateFrom' => 'completedfrom',
		'completeddateTo' => 'completedto',
		'duedateFrom' => 'duefrom',
		'duedateTo' => 'dueto',
	];

	public function __construct( private readonly ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$attributes = [];
		$notes = [];

		foreach ( $this->readParams( $node ) as $name => $paramNode ) {
			$value = trim( $paramNode->textContent );
			if ( $name === 'spaces' ) {
				$attributes = array_merge( $attributes, $this->mapSpaces( $value, $notes ) );
			} elseif ( $name === 'pages' ) {
				$this->mapPages( $paramNode, $attributes, $notes );
			} elseif ( $name === 'labels' ) {
				$this->mapLabels( $value, $attributes );
			} elseif ( $name === 'assignees' || $name === 'creators' ) {
				$this->mapUsers( $name, $paramNode, $attributes, $notes );
			} elseif ( $name === 'status' ) {
				$this->mapStatus( $value, $attributes, $notes );
			} elseif ( $name === 'pageSize' ) {
				if ( ctype_digit( $value ) && (int)$value > 0 ) {
					$attributes['limit'] = $value;
				} else {
					$notes[] = "$name=$value";
				}
			} elseif ( isset( self::DATE_PARAMS[$name] ) ) {
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
					$attributes[self::DATE_PARAMS[$name]] = $value;
				} else {
					$notes[] = "$name=$value";
				}
			} else {
				$notes[] = "$name=$value";
			}
		}

		$wikiText = '<galaxy_tasks';
		foreach ( $attributes as $name => $value ) {
			$wikiText .= " $name=\"" . htmlspecialchars( $value, ENT_COMPAT ) . '"';
		}
		$wikiText .= ' />';
		if ( $notes ) {
			$wikiText .= '<!-- tasks-report-macro parameters not fully migrated: '
				. str_replace( '--', '- -', implode( ', ', $notes ) ) . ' -->';
		}

		$node->parentNode->replaceChild(
			$this->createTextNode(
				$node->ownerDocument,
				$this->context->placeholderManager->getPlaceholder( $wikiText ),
				__METHOD__
			),
			$node
		);
	}

	/**
	 * @param DOMElement $macro
	 * @return DOMElement[] Parameter nodes with content, by parameter name
	 */
	private function readParams( DOMElement $macro ): array {
		$params = [];
		foreach ( $macro->childNodes as $childNode ) {
			if ( !$childNode instanceof DOMElement || $childNode->nodeName !== 'ac:parameter' ) {
				continue;
			}
			$name = $childNode->getAttribute( 'ac:name' );
			if ( in_array( $name, self::IGNORED_PARAMS, true ) ) {
				continue;
			}
			if ( $childNode->childElementCount === 0 && trim( $childNode->textContent ) === '' ) {
				continue;
			}
			$params[$name] = $childNode;
		}
		return $params;
	}

	/**
	 * Maps the current space to its namespace. Explicit space keys are not supported until the tag
	 * accepts instance names, as the wiki IDs of the target farm are not known during conversion.
	 *
	 * @param string $value
	 * @param string[] &$notes
	 * @return string[] Tag attributes
	 */
	private function mapSpaces( string $value, array &$notes ): array {
		$self = false;
		foreach ( explode( ',', $value ) as $spaceKey ) {
			$spaceKey = trim( $spaceKey );
			if ( $spaceKey === '@all' ) {
				return [];
			}
			if ( $spaceKey === '@self' ) {
				$self = true;
			} elseif ( $spaceKey !== '' ) {
				$notes[] = "spaces=$spaceKey";
			}
		}
		if ( !$self ) {
			return [];
		}
		$currentSpaceKey = $this->getCurrentSpaceKey();
		if ( $currentSpaceKey === null ) {
			$notes[] = 'spaces=@self';
			return [];
		}

		$namespace = rtrim( $this->context->dataLookup->getNamespaceFromSpaceKey( $currentSpaceKey ), ':' );
		return [ 'namespaces' => $namespace === '' ? '0' : $namespace, 'wikis' => 'local' ];
	}

	/**
	 * @param DOMElement $paramNode
	 * @param string[] &$attributes
	 * @param string[] &$notes
	 */
	private function mapPages( DOMElement $paramNode, array &$attributes, array &$notes ): void {
		$titles = [];
		$hasPageReference = false;
		foreach ( $paramNode->childNodes as $childNode ) {
			if ( !$childNode instanceof DOMElement || $childNode->nodeName !== 'ri:page' ) {
				continue;
			}
			$hasPageReference = true;
			$confluenceTitle = $childNode->getAttribute( 'ri:content-title' );
			$spaceKey = $childNode->getAttribute( 'ri:space-key' );
			$spaceId = $spaceKey === ''
				? $this->context->spaceId
				: $this->context->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
			$title = $spaceId === null
				? null
				: $this->context->dataLookup->getWikiPageTitleFromSpaceId( $spaceId, $confluenceTitle );
			if ( $title === null ) {
				$notes[] = "pages=$confluenceTitle";
				continue;
			}
			$titles[] = $title;
		}
		if ( $titles ) {
			$attributes['pages'] = implode( '|', array_unique( $titles ) );
		} elseif ( !$hasPageReference ) {
			$notes[] = 'pages=' . trim( $paramNode->textContent );
		}
	}

	/**
	 * @param string $value
	 * @param string[] &$attributes
	 */
	private function mapLabels( string $value, array &$attributes ): void {
		$categories = [];
		foreach ( explode( ',', $value ) as $label ) {
			$category = Sanitizer::sanitizeCategory( trim( $label ) );
			if ( $category !== '' ) {
				$categories[] = $category;
			}
		}
		if ( $categories ) {
			$attributes['categories'] = implode( '|', array_unique( $categories ) );
		}
	}

	/**
	 * @param string $name Confluence parameter name, identical to the tag attribute
	 * @param DOMElement $paramNode
	 * @param string[] &$attributes
	 * @param string[] &$notes
	 */
	private function mapUsers( string $name, DOMElement $paramNode, array &$attributes, array &$notes ): void {
		$users = [];
		foreach ( $paramNode->childNodes as $childNode ) {
			if ( !$childNode instanceof DOMElement || $childNode->nodeName !== 'ri:user' ) {
				continue;
			}
			$key = $childNode->getAttribute( 'ri:userkey' );
			$users[] = $this->context->dataLookup->getUsernameFromUserKey( $key ) ?? $key;
		}
		if ( $users ) {
			$attributes[$name] = implode( ',', array_unique( $users ) );
		} else {
			$notes[] = "$name=" . trim( $paramNode->textContent );
		}
	}

	/**
	 * @param string $value
	 * @param string[] &$attributes
	 * @param string[] &$notes
	 */
	private function mapStatus( string $value, array &$attributes, array &$notes ): void {
		$states = array_map( 'trim', explode( ',', $value ) );
		$complete = in_array( 'complete', $states, true );
		$incomplete = in_array( 'incomplete', $states, true );
		if ( !$complete && !$incomplete ) {
			$notes[] = "status=$value";
		} elseif ( $complete && $incomplete ) {
			$attributes['status'] = 'all';
		} else {
			$attributes['status'] = $complete ? 'completed' : 'open';
		}
	}

	/**
	 * @return string|null
	 */
	private function getCurrentSpaceKey(): ?string {
		if ( $this->context->spaceId === null ) {
			return null;
		}
		return $this->context->dataLookup->getSpaceKeyFromSpaceId( $this->context->spaceId );
	}
}
