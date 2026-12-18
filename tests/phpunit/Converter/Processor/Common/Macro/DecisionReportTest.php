<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class DecisionReportTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport::process
	 */
	public function testRendersMatchingDecisionsAndRespectsMax(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			'Architecture decision',
			'Architecture_Decision',
			'20240101000000',
			[
				$this->decisionXml( 'Adopt Rust', 'Approved for the CLI.' ),
				$this->decisionXml( 'Adopt Go', 'Not selected.' )
			]
		);
		$workspaceDB->addPageMeta( 100, [ 'categories' => [ 'adr' ] ] );
		$this->addPageVersion(
			$workspaceDB,
			300,
			-1,
			'Other space decision',
			'Other_Space_Decision',
			'20240101000000',
			[ $this->decisionXml( 'Foreign decision', 'Must be filtered out.' ) ],
			2
		);
		$workspaceDB->addPageMeta( 300, [ 'categories' => [ 'adr' ] ] );

		$dom = $this->createReportDocument( 'space = currentSpace() and label = "adr"', 1 );
		$this->createProcessor( $workspaceDB, 200 )->process( $dom );

		$output = $dom->textContent;
		$this->assertStringContainsString( '{{DecisionReport', $output );
		$this->assertStringContainsString(
			'|cql=space = currentSpace() and label = "adr"',
			$output
		);
		$this->assertStringContainsString( 'Adopt Rust', $output );
		$this->assertStringContainsString( 'Approved for the CLI.', $output );
		$this->assertStringContainsString( '{{!}}-', $output );
		$this->assertStringNotContainsString( '<tr>', $output );
		$this->assertStringNotContainsString( 'Adopt Go', $output );
		$this->assertStringNotContainsString( 'Foreign decision', $output );
		$this->assertSame(
			[ 'DecisionReport' ],
			$workspaceDB->getRegisteredDefaultPagesForSpaceId( 1, 'Template' )['Template'] ?? []
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport::process
	 */
	public function testHistoricalReportUsesExactOrLatestEarlierSourceVersion(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			'Decision A',
			'Decision_A',
			'20240101000000',
			[ $this->decisionXml( 'Current revision', 'Current content.' ) ]
		);
		$this->addPageVersion(
			$workspaceDB,
			101,
			100,
			'Decision A',
			'',
			'20220101000000',
			[ $this->decisionXml( 'Earlier revision', 'Earlier content.' ) ]
		);
		$this->addPageVersion(
			$workspaceDB,
			102,
			100,
			'Decision A',
			'',
			'20230101000000',
			[ $this->decisionXml( 'Exact revision', 'Exact content.' ) ]
		);
		$this->addPageVersion(
			$workspaceDB,
			300,
			-1,
			'Decision B',
			'Decision_B',
			'20240101000000',
			[ $this->decisionXml( 'Current B', 'Current content.' ) ]
		);
		$this->addPageVersion(
			$workspaceDB,
			301,
			300,
			'Decision B',
			'',
			'20220101000000',
			[ $this->decisionXml( 'Earlier B', 'Earlier content.' ) ]
		);
		$this->addPageVersion( $workspaceDB, 200, -1, 'Summary', 'Summary', '20240101000000', [] );
		$this->addPageVersion( $workspaceDB, 201, 200, 'Summary', '', '20230101000000', [] );

		$dom = $this->createReportDocument( 'space = currentSpace()' );
		$this->createProcessor( $workspaceDB, 201, true )->process( $dom );

		$output = $dom->textContent;
		$this->assertStringContainsString( 'Exact revision', $output );
		$this->assertStringContainsString( 'Earlier B', $output );
		$this->assertStringNotContainsString( 'Current revision', $output );
		$this->assertStringNotContainsString( 'Earlier revision', $output );
		$this->assertStringNotContainsString( 'Current B', $output );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport::process
	 */
	public function testUnsupportedCqlUsesBrokenMacroCategory(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$dom = $this->createReportDocument( 'title = "Unsupported"' );

		$this->createProcessor( $workspaceDB, 200 )->process( $dom );

		$this->assertStringContainsString( 'Category:Broken_macro/decisionreport', $dom->textContent );
		$this->assertStringNotContainsString( '{{DecisionReport', $dom->textContent );
	}

	/** Adds a page revision and its indexed decision macros. */
	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		int $originalVersionId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		array $decisionMacros,
		int $spaceId = 1
	): void {
		$bodyContentId = $pageId + 1000;
		$bodyContentIds = $decisionMacros === [] ? [] : [ $bodyContentId ];
		$workspaceDB->addPage(
			$pageId,
			$spaceId,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			$originalVersionId === -1 ? 'current' : 'historical',
			$timestamp,
			'User',
			$originalVersionId === -1 ? '2' : '1',
			$originalVersionId,
			-1,
			$bodyContentIds,
			[],
			[],
			[]
		);

		if ( $decisionMacros === [] ) {
			return;
		}
		$workspaceDB->addBodyContent( $bodyContentId, $pageId, 'Page', [] );
		foreach ( $decisionMacros as $macroXml ) {
			$workspaceDB->addMacroDataBlob( $bodyContentId, 'decision', $macroXml );
		}
	}

	/** Creates one synthetic decision macro for the macro index. */
	private function decisionXml( string $title, string $description ): string {
		return '<ac:structured-macro xmlns:ac="http://atlassian.com/content"'
			. ' xmlns:ri="http://atlassian.com/resource/identifier" ac:name="decision">'
			. '<ac:parameter ac:name="title">' . htmlspecialchars( $title, ENT_XML1 ) . '</ac:parameter>'
			. '<ac:parameter ac:name="status">decided</ac:parameter>'
			. '<ac:parameter ac:name="owner"><ri:user ri:account-id="12345"/></ac:parameter>'
			. '<ac:parameter ac:name="date">2024-01-10</ac:parameter>'
			. '<ac:parameter ac:name="due-date">2024-02-01</ac:parameter>'
			. '<ac:parameter ac:name="outcome">Approved</ac:parameter>'
			. '<ac:rich-text-body><p>' . htmlspecialchars( $description, ENT_XML1 )
			. '</p></ac:rich-text-body></ac:structured-macro>';
	}

	/** Creates the report macro document with the requested filters. */
	private function createReportDocument( string $cql, int $max = 100 ): DOMDocument {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="http://atlassian.com/content">'
			. '<ac:structured-macro ac:name="decisionreport">'
			. '<ac:parameter ac:name="cql">' . htmlspecialchars( $cql, ENT_XML1 ) . '</ac:parameter>'
			. '<ac:parameter ac:name="max">' . $max . '</ac:parameter>'
			. '</ac:structured-macro></root>'
		);
		return $dom;
	}

	/** Creates the report processor with the requested revision context. */
	private function createProcessor(
		WorkspaceDB $workspaceDB,
		int $reportPageId,
		bool $includeHistory = false
	): DecisionReport {
		return new DecisionReport(
			ConversionContextTestFactory::fromProcessorArguments(
				new DBConversionDataLookup( $workspaceDB ),
				new MigrationConfig( [ 'include-history' => $includeHistory ] ),
				new ConverterDirectDataWriter( $workspaceDB ),
				1,
				$reportPageId,
				'Summary',
				'Summary'
			)
		);
	}
}
