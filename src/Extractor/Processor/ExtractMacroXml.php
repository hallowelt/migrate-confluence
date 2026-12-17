<?php

namespace HalloWelt\MigrateConfluence\Extractor\Processor;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\ProcessorBase;

/**
 * Indexes version-specific Confluence macro XML for downstream processors.
 */
class ExtractMacroXml extends ProcessorBase {

	// Allows parsing macro fragments that use ac: without declaring its namespace.
	private const AC_NAMESPACE = 'http://atlassian.com/content';

	// Allows parsing resource references that use ri: without declaring its namespace.
	private const RI_NAMESPACE = 'http://atlassian.com/resource/identifier';

	private const MACRO_NAMES_TO_STORE = [ 'content-properties', 'details', 'decision' ];

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param IExtractorDataWriter $writer
	 */
	public function __construct( WorkspaceDB $workspaceDB, IExtractorDataWriter $writer ) {
		parent::__construct( $workspaceDB, $writer );
	}

	/**
	 * @inheritDoc
	 */
	public function execute(): void {
		foreach ( $this->workspaceDB->getBodyContents() as $bodyContent ) {
			if ( !isset( $bodyContent['body_content_id'] ) ) {
				Log::to( 'db' )->warning( 'Skipping macro XML extraction for a body content without an ID.' );
				continue;
			}

			$bodyContentId = (int)$bodyContent['body_content_id'];
			$body = $this->workspaceDB->getBodyContentBodyByBodyContentId( $bodyContentId );
			if ( $body === null ) {
				Log::to( 'db' )->warning(
					"No body found in body_content_bodies for body content ID $bodyContentId; "
					. 'macro XML extraction skipped.'
				);
				continue;
			}

			$macroDataBlobs = $this->extractMacroDataBlobs( $body, $bodyContentId );
			if ( $macroDataBlobs === null ) {
				continue;
			}

			foreach ( $macroDataBlobs as $macroDataBlob ) {
				if ( !$this->writer->addMacroDataBlob(
					$bodyContentId,
					$macroDataBlob['macro_name'],
					$macroDataBlob['macro_xml']
				) ) {
					Log::to( 'db' )->error(
						"Could not store macro XML for body content ID $bodyContentId."
					);
				}
			}
		}
	}

	/**
	 * @param string $body
	 * @param int $bodyContentId
	 * @return array<array{macro_name: string, macro_xml: string}>|null
	 */
	private function extractMacroDataBlobs( string $body, int $bodyContentId ): ?array {
		$previousErrorMode = libxml_use_internal_errors( true );
		libxml_clear_errors();

		$document = new DOMDocument( '1.0', 'UTF-8' );
		$xml = '<migration-root xmlns:ac="' . self::AC_NAMESPACE . '" xmlns:ri="'
			. self::RI_NAMESPACE . '">' . $body . '</migration-root>';
		$loaded = $document->loadXML( $xml, LIBXML_NONET | LIBXML_COMPACT );
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $previousErrorMode );

		if ( !$loaded ) {
			$error = isset( $errors[0] ) ? trim( $errors[0]->message ) : 'invalid XML fragment';
			Log::to( 'db' )->warning(
				"Could not parse macro XML in body content ID $bodyContentId: $error."
			);
			return null;
		}

		$xpath = new DOMXPath( $document );
		$macros = $xpath->query(
			'//*[local-name() = "structured-macro" or local-name() = "macro"]'
		);
		if ( $macros === false ) {
			Log::to( 'db' )->warning(
				"Could not find macro XML in body content ID $bodyContentId."
			);
			return null;
		}

		$macroDataBlobs = [];
		foreach ( $macros as $macro ) {
			if ( !$macro instanceof DOMElement ) {
				continue;
			}

			$macroName = $this->getAttributeByLocalName( $macro, 'name' );
			if ( $macroName === null || $macroName === '' ) {
				Log::to( 'db' )->warning(
					"A macro in body content ID $bodyContentId has no name and cannot be indexed."
				);
				continue;
			}

			if ( !in_array( $macroName, self::MACRO_NAMES_TO_STORE, true ) ) {
				continue;
			}

			$macroXml = $this->serializeMacro( $macro );
			if ( $macroXml === null ) {
				Log::to( 'db' )->warning(
					"Could not serialize a macro in body content ID $bodyContentId."
				);
				return null;
			}

			$macroDataBlobs[] = [
				'macro_name' => $macroName,
				'macro_xml' => $macroXml
			];
		}

		return $macroDataBlobs;
	}

	/**
	 * @param DOMElement $macro
	 * @return string|null
	 */
	private function serializeMacro( DOMElement $macro ): ?string {
		$macroDocument = new DOMDocument( '1.0', 'UTF-8' );
		$importedMacro = $macroDocument->importNode( $macro, true );
		if ( !$importedMacro instanceof DOMNode ) {
			return null;
		}

		$macroDocument->appendChild( $importedMacro );
		$serializedMacro = $macroDocument->saveXML( $macroDocument->documentElement );
		return $serializedMacro === false ? null : $serializedMacro;
	}

	/**
	 * @param DOMElement $element
	 * @param string $name
	 * @return string|null
	 */
	private function getAttributeByLocalName( DOMElement $element, string $name ): ?string {
		foreach ( $element->attributes as $attribute ) {
			if ( $attribute->localName === $name ) {
				return $attribute->value;
			}
		}

		return null;
	}
}
