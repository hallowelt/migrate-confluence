<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CsvTable;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\JsonFromTable;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class SpreadsheetTableMacroTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\SpreadsheetTableMacroBase::process
	 * @dataProvider provideCases
	 * @param string $processorClass
	 * @param string $macroName
	 * @param string $parameters
	 * @param string $expected
	 * @param bool $expectMacroKept
	 * @return void
	 */
	public function testProcess(
		string $processorClass, string $macroName, string $parameters, string $expected, bool $expectMacroKept
	) {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="sample_namespace"><p>'
			. "<ac:structured-macro ac:name=\"$macroName\">$parameters</ac:structured-macro>"
			. '</p></xml>'
		);

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat() );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			23,
			'SomePage',
			new MigrationConfig( [] )
		);
		$processor = new $processorClass( $context );
		$processor->process( $dom );
		$actual = $dom->saveXML( $dom->documentElement );

		$this->assertStringContainsString( $expected, $actual );
		$this->assertSame( $expectMacroKept, str_contains( $actual, 'ac:structured-macro' ) );
	}

	/**
	 * @return array
	 */
	public static function provideCases(): array {
		$attachment = static fn ( string $file ) => "<ac:parameter ac:name=\"attachment\">$file</ac:parameter>"
			. '<ac:parameter ac:name="source">attachment</ac:parameter>';

		return [
			'csv-table' => [
				CsvTable::class, 'csv-table', $attachment( 'Dummy_3.xls' ),
				'{{#spreadsheetrange:DEVOPS:SomePage-Dummy_3.xls|format=table}}', false
			],
			'json-from-table' => [
				JsonFromTable::class, 'json-from-table',
				$attachment( 'Dummy_3.xls' ) . '<ac:parameter ac:name="format">markdown</ac:parameter>',
				'{{#spreadsheetrange:DEVOPS:SomePage-Dummy_3.xls|format=table}}', false
			],
			'attachment not migrated' => [
				CsvTable::class, 'csv-table', $attachment( 'Unknown.csv' ),
				'[[Category:Broken_macro/csv-table]]', true
			],
			'source other than attachment' => [
				JsonFromTable::class, 'json-from-table',
				'<ac:parameter ac:name="source">url</ac:parameter>',
				'[[Category:Broken_macro/json-from-table]]', true
			],
		];
	}
}
