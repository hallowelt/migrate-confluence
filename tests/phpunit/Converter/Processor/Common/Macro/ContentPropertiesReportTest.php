<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentPropertiesReport;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class ContentPropertiesReportTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentPropertiesReport::process
	 */
	public function testMaterializesTheCurrentContentPropertiesAsATable(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			'Decision A',
			'',
			'20240101000000',
			'Status',
			'Approved'
		);
		$workspaceDB->addPageMeta( 100, [ 'categories' => [ 'architecture-decision' ] ] );
		$workspaceDB->addPage(
			200, 1, 'Summary', 'summary', 'Summary', 'current', '20240101000000', 'User',
			'1', -1, -1, [], [], [], []
		);

		$dom = $this->createReportDocument();
		$placeholderManager = new PlaceholderManager();
		$this->createProcessor( $workspaceDB, 200, false, $placeholderManager )->process( $dom );

		$table = $dom->getElementsByTagName( 'table' )->item( 0 );
		$this->assertNotNull( $table );
		$this->assertStringContainsString( 'Decision A', $dom->textContent );
		$this->assertStringContainsString( 'Status', $dom->textContent );
		$this->assertStringContainsString( 'Approved', $dom->textContent );
		$this->assertStringNotContainsString( 'content-properties-report', $dom->saveXML() );
		$this->resolvePlaceholders( $dom, $placeholderManager );
		$output = $dom->saveXML();
		$this->assertStringContainsString( '{{ContentPropertiesReport', $output );
		$this->assertStringContainsString( '|body = ###BREAK###', $output );
		$this->assertStringContainsString( 'class="wikitable"', $output );
		$this->assertSame(
			[ 'ContentPropertiesReport' ],
			$workspaceDB->getRegisteredDefaultPagesForSpaceId( 1, 'Template' )['Template'] ?? []
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentPropertiesReport::process
	 */
	public function testHistoricalReportUsesSourceVersionValidAtItsTimestamp(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			'Decision A',
			'Decision_A',
			'20240101000000',
			'Status',
			'Current'
		);
		$this->addPageVersion(
			$workspaceDB,
			101,
			100,
			'Decision A',
			'',
			'20220101000000',
			'Status',
			'Historical'
		);
		$this->addPageVersion(
			$workspaceDB,
			300,
			-1,
			'Decision B',
			'Decision_B',
			'20250101000000',
			'Status',
			'Future'
		);
		$workspaceDB->addPageMeta( 100, [ 'categories' => [ 'architecture-decision' ] ] );
		$workspaceDB->addPageMeta( 300, [ 'categories' => [ 'architecture-decision' ] ] );
		$workspaceDB->addPage(
			200, 1, 'Summary', 'summary', 'Summary', 'current', '20240101000000', 'User',
			'2', -1, -1, [], [], [], []
		);
		$workspaceDB->addPage(
			201, 1, 'Summary', 'summary', '', 'historical', '20230101000000', 'User',
			'1', 200, -1, [], [], [], []
		);

		$dom = $this->createReportDocument();
		$this->createProcessor( $workspaceDB, 201, true )->process( $dom );

		$this->assertStringContainsString( 'Historical', $dom->textContent );
		$this->assertStringNotContainsString( 'Current', $dom->textContent );
		$this->assertStringNotContainsString( 'Future', $dom->textContent );
	}

	/** Adds a page revision with Content Properties XML in the macro index. */
	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		int $originalVersionId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		string $property,
		string $value
	): void {
		$bodyContentId = $pageId + 1000;
		$workspaceDB->addPage(
			$pageId,
			1,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			$originalVersionId === -1 ? 'current' : 'historical',
			$timestamp,
			'User',
			$originalVersionId === -1 ? '2' : '1',
			$originalVersionId,
			-1,
			[ $bodyContentId ],
			[],
			[],
			[]
		);
		$workspaceDB->addBodyContent( $bodyContentId, $pageId, 'Page', [] );
		$workspaceDB->addBodyContentBody(
			$bodyContentId,
			'<p>Unindexed source body</p>'
		);
		$macroXml = '<ac:structured-macro xmlns:ac="http://atlassian.com/content"'
			. ' ac:name="content-properties">'
			. '<ac:parameter ac:name="id">decision</ac:parameter>'
			. '<ac:rich-text-body><table><tbody><tr><th>'
			. htmlspecialchars( $property, ENT_XML1 )
			. '</th><td>' . htmlspecialchars( $value, ENT_XML1 )
			. '</td></tr></tbody></table></ac:rich-text-body></ac:structured-macro>';
		$workspaceDB->addMacroDataBlob( $bodyContentId, 'content-properties', $macroXml );
	}

	/** Creates a report macro document for the architecture-decision label. */
	private function createReportDocument(): DOMDocument {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="http://atlassian.com/content">'
			. '<ac:structured-macro ac:name="content-properties-report">'
			. '<ac:parameter ac:name="labels">architecture-decision</ac:parameter>'
			. '<ac:parameter ac:name="id">decision</ac:parameter>'
			. '</ac:structured-macro></root>'
		);
		return $dom;
	}

	/** Creates the report processor with the requested revision context. */
	private function createProcessor(
		WorkspaceDB $workspaceDB,
		int $reportPageId,
		bool $includeHistory = false,
		?PlaceholderManager $placeholderManager = null
	): ContentPropertiesReport {
		return new ContentPropertiesReport(
			ConversionContextTestFactory::fromProcessorArguments(
				new DBConversionDataLookup( $workspaceDB ),
				new MigrationConfig( [ 'include-history' => $includeHistory ] ),
				new ConverterDirectDataWriter( $workspaceDB ),
				$placeholderManager ?? new PlaceholderManager(),
				1,
				$reportPageId,
				'Summary',
				'Summary'
			)
		);
	}
}
