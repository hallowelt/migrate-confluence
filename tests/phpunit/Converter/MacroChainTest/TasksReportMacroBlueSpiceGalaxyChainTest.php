<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest;

use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TasksReportMacro;

/**
 * @group full
 */
class TasksReportMacroBlueSpiceGalaxyChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TasksReportMacro::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 2 ) . '/data';
		$inputXml = (string)file_get_contents( "$dir/task-report-macro-preserve-input.xml" );
		$expected = $this->applyConfluenceFinalReplacements(
			(string)file_get_contents( "$dir/BlueSpiceGalaxy/task-report-macro-output.wikitext" )
		);

		$actual = $this->runChainWithProcessor(
			new TasksReportMacro( $this->placeholderManager ),
			$inputXml
		);

		$this->assertSame( $expected, $actual );
	}
}
