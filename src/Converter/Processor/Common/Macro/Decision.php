<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use DOMNode;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Example of an individual decision in Confluence storage format:
 * <ac:structured-macro xmlns:ac="http://atlassian.com/content"
 *     xmlns:ri="http://atlassian.com/resource/identifier"
 *     ac:name="decision" ac:schema-version="1" ac:macro-id="example-id">
 *   <ac:parameter ac:name="title">Adopt Rust</ac:parameter>
 *   <ac:parameter ac:name="status">decided</ac:parameter>
 *   <ac:parameter ac:name="owner"><ri:user ri:account-id="12345" /></ac:parameter>
 *   <ac:parameter ac:name="date">2024-01-10</ac:parameter>
 *   <ac:parameter ac:name="due-date">2024-02-01</ac:parameter>
 *   <ac:parameter ac:name="outcome">Approved</ac:parameter>
 *   <ac:rich-text-body>
 *     <p>We will build the CLI tooling in Rust.</p>
 *   </ac:rich-text-body>
 * </ac:structured-macro>
 */
class Decision extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'decision';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	private const PARAMETER_LABELS = [
		'title' => 'Title',
		'status' => 'Status',
		'owner' => 'Owner',
		'date' => 'Date',
		'due-date' => 'Due date',
		'outcome' => 'Outcome'
	];

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$document = $node->ownerDocument;
		$parent = $node->parentNode;
		if ( $document === null || $parent === null ) {
			return;
		}

		$table = $document->createElement( 'table' );
		$table->setAttribute( 'class', 'confluence-decision' );
		$body = $document->createElement( 'tbody' );
		$table->appendChild( $body );

		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof DOMElement ) {
				if ( $child->localName === 'parameter' ) {
					$name = $child->getAttribute( 'ac:name' );
					$label = self::PARAMETER_LABELS[$name] ?? ( $name !== '' ? $name : 'Parameter' );
					$this->appendRow( $document, $body, $label, $child );
				} elseif ( in_array( $child->localName, [ 'rich-text-body', 'plain-text-body' ], true ) ) {
					$this->appendRow( $document, $body, 'Description', $child );
				} else {
					$this->appendRow( $document, $body, $child->localName, $child, true );
				}
			} elseif ( $child->nodeType === XML_TEXT_NODE && trim( $child->nodeValue ?? '' ) !== '' ) {
				$this->appendRow( $document, $body, 'Content', $child, true );
			}
		}

		$parent->replaceChild( $table, $node );
	}

	/**
	 * Adds one labeled decision value to the static table.
	 */
	private function appendRow(
		DOMDocument $document,
		DOMElement $tableBody,
		string $label,
		DOMNode $content,
		bool $includeContentNode = false
	): void {
		$row = $document->createElement( 'tr' );
		$heading = $document->createElement( 'th' );
		$heading->setAttribute( 'scope', 'row' );
		$heading->appendChild( $document->createTextNode( $label ) );
		$value = $document->createElement( 'td' );

		if ( $includeContentNode ) {
			$value->appendChild( $content->cloneNode( true ) );
		} else {
			foreach ( $content->childNodes as $child ) {
				$value->appendChild( $child->cloneNode( true ) );
			}
		}

		$row->appendChild( $heading );
		$row->appendChild( $value );
		$tableBody->appendChild( $row );
	}
}
