<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TableChart;
use HalloWelt\MigrateConfluence\Converter\UnhandledMacroConverter;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class TableChartChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TableChart::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data/TableChart';
		$fixtures = [];
		foreach ( [ 'line', 'column', 'pie', 'unmapped-params', 'negative', 'radar' ] as $case ) {
			$fixtures["table-chart-macro-$case-input.xml"] = "table-chart-macro-$case-output.wikitext";
		}

		foreach ( $fixtures as $inputFixture => $expectedFixture ) {
			$inputPath = "$dir/$inputFixture";
			$expectedPath = "$dir/$expectedFixture";
			$this->assertFileExists( $inputPath, "Missing input fixture $inputFixture" );
			$this->assertFileExists( $expectedPath, "Missing expected fixture $expectedFixture" );
			$inputXml = (string)file_get_contents( $inputPath );
			$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );
			$actual = $this->runChainWithProcessor( $this->createProcessor(), $inputXml );
			$this->assertSame( $expected, $actual, "Mismatch for fixture $inputFixture" );
		}
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		return new TableChart( ConversionContextTestFactory::fromProcessorArguments( $this->placeholderManager ) );
	}

	/**
	 * @param \DOMDocument $dom
	 * @return void
	 */
	protected function runUnhandledMacroProcessor( \DOMDocument $dom ): void {
		$unhandledMacroProcessor = new UnhandledMacroConverter( $this->placeholderManager );
		$unhandledMacroProcessor->process( $dom );
	}

}
