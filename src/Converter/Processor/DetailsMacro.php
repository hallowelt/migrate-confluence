<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor;

use DOMElement;
use DOMNode;
use DOMText;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

/**
 * Converts the "Page Properties" macro into a `<propertiestable>` tag of the
 * PropertiesTable extension. Macro parameters become tag attributes, the
 * rich text bodies become the tag content.
 *
 * <ac:structured-macro ac:name="details" ac:schema-version="1" ac:macro-id="...">
 *   <ac:parameter ac:name="id">control</ac:parameter>
 *   <ac:parameter ac:name="hidden">true</ac:parameter>
 *   <ac:rich-text-body>
 *     <h3>Control details</h3>
 *     <table class="wrapped">...</table>
 *   </ac:rich-text-body>
 *   <ac:rich-text-body>
 *     <h3>There may be multiple rich texts</h3>
 *   </ac:rich-text-body>
 * </ac:structured-macro>
 */
class DetailsMacro extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'details';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'PropertiesTable' ];

	private const TAG_NAME = 'propertiestable';

	/**
	 * Elements that pandoc renders as blocks of their own
	 */
	private const BLOCK_ELEMENTS = [
		'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'ul', 'ol', 'dl', 'div', 'blockquote', 'pre', 'hr'
	];

	/**
	 * Attribute name syntax accepted by MediaWiki's `Sanitizer::decodeTagAttributes()`
	 */
	private const VALID_ATTRIBUTE_NAME = '/^[:_\p{L}\p{N}][:_\p{L}\p{N}.\-]*$/u';

	/**
	 * Attribute name for a parameter without name (the Confluence "default parameter")
	 */
	private const UNNAMED_ATTRIBUTE_NAME = 'unnamed';

	public function __construct(
		private readonly PlaceholderManager $placeholderManager
	) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$dom = $node->ownerDocument;
		$parentNode = $node->parentNode;

		[ $attributes, $renamed ] = $this->buildAttributes( $node );

		$opening = '';
		foreach ( $renamed as $attributeName => $originalName ) {
			$opening .= $this->buildRenameComment( $originalName, $attributeName ) . "\n";
		}
		$opening .= '<' . self::TAG_NAME;
		foreach ( $attributes as $name => $value ) {
			$opening .= sprintf( ' %s="%s"', $name, $this->escapeAttributeValue( $value ) );
		}
		$opening .= '>';

		// Only the direct rich-text-body children, not those of nested macros.
		$bodyNodes = [];
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			if ( $child instanceof DOMElement && $child->localName === 'rich-text-body' ) {
				array_push( $bodyNodes, ...iterator_to_array( $child->childNodes ) );
			}
		}
		$significantBodyNodes = array_values( array_filter( $bodyNodes, [ $this, 'isSignificant' ] ) );

		// Pandoc renders the tags on their own lines if they are next to block elements.
		// Next to inline content, line breaks are added inside the placeholders.
		$opening = $this->lineBreakIf( $this->isInline( $this->getSignificantSibling( $node, false ) ) )
			. $opening
			. $this->lineBreakIf( $this->isInline( $significantBodyNodes[0] ?? null ) || !$significantBodyNodes );
		$closing = $this->lineBreakIf( $this->isInline( end( $significantBodyNodes ) ?: null ) )
			. '</' . self::TAG_NAME . '>';
		if ( $this->isInline( $this->getSignificantSibling( $node, true ) ) ) {
			$closing .= "\n";
			// Leading whitespace would turn the following line into preformatted text
			$this->trimLeadingWhitespace( $node );
		}

		// The tags are hidden from pandoc, which would drop or escape them otherwise
		$parentNode->insertBefore(
			$this->createTextNode( $dom, $this->placeholderManager->getPlaceholder( $opening ), __METHOD__ ),
			$node
		);
		foreach ( $bodyNodes as $bodyNode ) {
			$parentNode->insertBefore( $bodyNode, $node );
		}
		$parentNode->insertBefore(
			$this->createTextNode( $dom, $this->placeholderManager->getPlaceholder( $closing ), __METHOD__ ),
			$node
		);

		$parentNode->removeChild( $node );
	}

	/**
	 * Removes the whitespace at the beginning of the text following the node.
	 */
	private function trimLeadingWhitespace( DOMNode $node ): void {
		$sibling = $node->nextSibling;
		while ( $sibling instanceof DOMText ) {
			$next = $sibling->nextSibling;
			$trimmed = ltrim( $sibling->nodeValue );
			if ( $trimmed !== '' ) {
				$sibling->nodeValue = $trimmed;
				return;
			}
			$sibling->parentNode->removeChild( $sibling );
			$sibling = $next;
		}
	}

	private function lineBreakIf( bool $condition ): string {
		return $condition ? "\n" : '';
	}

	/**
	 * Whether a node has an effect on the output, as opposed to whitespace and comments.
	 */
	private function isSignificant( DOMNode $node ): bool {
		if ( $node instanceof DOMText ) {
			return trim( $node->nodeValue ) !== '';
		}
		return $node instanceof DOMElement;
	}

	private function getSignificantSibling( DOMNode $node, bool $next ): ?DOMNode {
		$sibling = $next ? $node->nextSibling : $node->previousSibling;
		while ( $sibling !== null && !$this->isSignificant( $sibling ) ) {
			$sibling = $next ? $sibling->nextSibling : $sibling->previousSibling;
		}
		return $sibling;
	}

	/**
	 * Whether pandoc renders the node as part of a paragraph, i.e. on the same line as a
	 * neighbouring placeholder.
	 */
	private function isInline( ?DOMNode $node ): bool {
		if ( $node === null ) {
			return false;
		}
		return !( $node instanceof DOMElement && in_array( $node->localName, self::BLOCK_ELEMENTS, true ) );
	}

	/**
	 * Maps the direct `ac:parameter` children of the macro to tag attributes.
	 *
	 * @param DOMElement $node
	 * @return array{0: array<string, string>, 1: array<string, string>} attributes (name => value)
	 *  and renamed parameters (attribute name => original parameter name)
	 */
	private function buildAttributes( DOMElement $node ): array {
		$attributes = [];
		$renamed = [];
		foreach ( $node->childNodes as $child ) {
			if ( !( $child instanceof DOMElement ) || $child->localName !== 'parameter' ) {
				continue;
			}
			$paramName = $child->getAttribute( 'ac:name' );
			$attributeName = $this->sanitizeAttributeName( $paramName );

			// MediaWiki lower-cases attribute names, so names differing only in case would collide
			$uniqueName = $attributeName;
			$suffix = 2;
			while ( $this->hasAttribute( $attributes, $uniqueName ) ) {
				$uniqueName = $attributeName . '_' . $suffix;
				$suffix++;
			}

			if ( $uniqueName !== $paramName ) {
				$renamed[$uniqueName] = $paramName;
			}
			$attributes[$uniqueName] = $child->nodeValue;
		}
		return [ $attributes, $renamed ];
	}

	/**
	 * @param array<string, string> $attributes
	 * @param string $name
	 * @return bool
	 */
	private function hasAttribute( array $attributes, string $name ): bool {
		foreach ( array_keys( $attributes ) as $existingName ) {
			if ( strtolower( (string)$existingName ) === strtolower( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Turns a Confluence parameter name into a valid tag attribute name.
	 */
	private function sanitizeAttributeName( string $name ): string {
		if ( $name === '' ) {
			return self::UNNAMED_ATTRIBUTE_NAME;
		}
		if ( preg_match( self::VALID_ATTRIBUTE_NAME, $name ) ) {
			return $name;
		}
		$sanitized = preg_replace( '/[^:_\p{L}\p{N}.\-]/u', '_', $name );
		if ( !preg_match( '/^[:_\p{L}\p{N}]/u', $sanitized ) ) {
			$sanitized = '_' . $sanitized;
		}
		return $sanitized;
	}

	/**
	 * Escapes an attribute value, keeping line breaks and tabs as character references
	 * so that they survive the attribute parsing in MediaWiki.
	 */
	private function escapeAttributeValue( string $value ): string {
		$escaped = htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		return strtr( $escaped, [ "\r" => '&#13;', "\n" => '&#10;', "\t" => '&#9;' ] );
	}

	/**
	 * Records the original name of a parameter that had to be renamed to become an attribute.
	 */
	private function buildRenameComment( string $originalName, string $attributeName ): string {
		$original = str_replace( '--', '&#45;&#45;', htmlspecialchars( $originalName, ENT_QUOTES, 'UTF-8' ) );
		return sprintf(
			'<!--details macro parameter "%s" is stored in attribute "%s"-->',
			$original,
			$attributeName
		);
	}
}
