<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * @group full
 */
class DecisionReportChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DecisionReport::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/decision-report-macro-input.xml";
		$expectedPath = "$dir/decision-report-macro-output.wikitext";

		$actual = $this->runChainWithProcessor(
			$this->createProcessor(),
			(string)file_get_contents( $inputPath )
		);

		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertNotSame( '', trim( $expected ), 'Expected output fixture must not be empty.' );
		$this->assertSame( $expected, $actual, "Mismatch for fixture $inputPath" );
	}

	private function createProcessor(): DecisionReport {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$decisionPageId = 100;
		$bodyContentId = 1100;
		$this->addPageVersion(
			$workspaceDB,
			$decisionPageId,
			'Architecture decision',
			'Architecture_Decision',
			'20240101000000',
			$bodyContentId,
			[ $this->decisionXml( 'Adopt Rust', 'Approved for the CLI.' ) ]
		);
		$this->assertTrue( $workspaceDB->addPageMeta(
			$decisionPageId,
			[ 'categories' => [ 'adr' ] ]
		) );
		$this->addPageVersion(
			$workspaceDB,
			200,
			'Summary',
			'Summary',
			'20240101000000',
			null,
			[]
		);

		return new DecisionReport( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			new MigrationConfig( [] ),
			new ConverterDirectDataWriter( $workspaceDB ),
			1,
			200,
			'Summary',
			'Summary'
		) );
	}

	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		?int $bodyContentId,
		array $decisionMacros
	): void {
		$workspaceDB->addPage(
			$pageId,
			1,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			'current',
			$timestamp,
			'User',
			'2',
			-1,
			-1,
			$bodyContentId === null ? [] : [ $bodyContentId ],
			[],
			[],
			[]
		);
		if ( $bodyContentId === null ) {
			return;
		}
		$workspaceDB->addBodyContent( $bodyContentId, $pageId, 'Page', [] );
		foreach ( $decisionMacros as $macroXml ) {
			$workspaceDB->addMacroDataBlob( $bodyContentId, 'decision', $macroXml );
		}
	}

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
}
