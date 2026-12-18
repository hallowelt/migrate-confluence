<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentReportTable;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * @group full
 */
class ContentReportTableChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentReportTable::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/content-report-table-macro-input.xml";
		$expectedPath = "$dir/content-report-table-macro-output.wikitext";

		$actual = $this->runChainWithProcessor(
			$this->createProcessor(),
			(string)file_get_contents( $inputPath )
		);

		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertNotSame( '', trim( $expected ), 'Expected output fixture must not be empty.' );
		$this->assertSame( $expected, $actual, "Mismatch for fixture $inputPath" );
	}

	private function createProcessor(): ContentReportTable {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$workspaceDB->addSpace( 1, 'OPS', 'Operations', 'OPS', '', '', 0, 0 );
		$workspaceDB->addUser( 'creator-a', 'Alice', '', [] );
		$this->addPageVersion(
			$workspaceDB,
			100,
			'Procedure Page',
			'OPS:Procedure_Page',
			'20240101000000',
			'creator-a'
		);
		$this->assertTrue( $workspaceDB->addPageMeta(
			100,
			[ 'categories' => [ 'ops-runbook' ] ]
		) );

		return new ContentReportTable( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			new MigrationConfig( [] ),
			new ConverterDirectDataWriter( $workspaceDB ),
			1,
			900,
			'Report',
			'Report'
		) );
	}

	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		string $creator
	): void {
		$workspaceDB->addPage(
			$pageId,
			1,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			'current',
			$timestamp,
			$creator,
			'2',
			-1,
			-1,
			[],
			[],
			[ 'creator' => $creator ],
			[]
		);
	}
}
