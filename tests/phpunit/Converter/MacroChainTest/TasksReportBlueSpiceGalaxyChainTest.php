<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest;

use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;

/**
 * @group full
 */
class TasksReportBlueSpiceGalaxyChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 2 ) . '/data';
		$inputXml = (string)file_get_contents( "$dir/task-report-macro-preserve-input.xml" );
		$expected = $this->applyConfluenceFinalReplacements(
			(string)file_get_contents( "$dir/BlueSpiceGalaxy/task-report-macro-output.wikitext" )
		);

		$actual = $this->runChainWithProcessor(
			new TasksReport( ConversionContextTestFactory::fromProcessorArguments( $this->placeholderManager ) ),
			$inputXml
		);

		$this->assertSame( $expected, $actual );
	}
}
