<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentPropertiesReport;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * @group full
 */
class ContentPropertiesReportChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentPropertiesReport::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/content-properties-report-macro-input.xml";
		$expectedPath = "$dir/content-properties-report-macro-output.wikitext";

		$actual = $this->runChainWithProcessor(
			$this->createProcessor(),
			(string)file_get_contents( $inputPath )
		);

		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertNotSame( '', trim( $expected ), 'Expected output fixture must not be empty.' );
		$this->assertSame( $expected, $actual, "Mismatch for fixture $inputPath" );
	}

	private function createProcessor(): ContentPropertiesReport {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addPageVersion( $workspaceDB, 100, -1, 'Decision A', '20240101000000', 'Status', 'Approved' );
		$this->assertTrue( $workspaceDB->addPageMeta(
			100,
			[ 'categories' => [ 'architecture-decision' ] ]
		) );
		$workspaceDB->addPage(
			200,
			1,
			'Summary',
			'summary',
			'Summary',
			'current',
			'20240101000000',
			'User',
			'1',
			-1,
			-1,
			[],
			[],
			[],
			[]
		);
		$dataLookup = new DBConversionDataLookup( $workspaceDB );

		return new ContentPropertiesReport( ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			new MigrationConfig( [] ),
			new ConverterDirectDataWriter( $workspaceDB ),
			$this->placeholderManager,
			1,
			200,
			'Summary',
			'Summary'
		) );
	}

	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		int $originalVersionId,
		string $title,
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
			'',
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
		$workspaceDB->addBodyContentBody( $bodyContentId, '<p>Unindexed source body</p>' );
		$macroXml = '<ac:structured-macro xmlns:ac="http://atlassian.com/content"'
			. ' ac:name="content-properties">'
			. '<ac:parameter ac:name="id">decision</ac:parameter>'
			. '<ac:rich-text-body><table><tbody><tr><th>'
			. htmlspecialchars( $property, ENT_XML1 )
			. '</th><td>' . htmlspecialchars( $value, ENT_XML1 )
			. '</td></tr></tbody></table></ac:rich-text-body></ac:structured-macro>';
		$workspaceDB->addMacroDataBlob( $bodyContentId, 'content-properties', $macroXml );
	}
}
