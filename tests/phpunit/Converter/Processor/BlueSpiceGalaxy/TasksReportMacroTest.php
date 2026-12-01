<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\BlueSpiceGalaxy;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TasksReportMacro;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TasksReportMacroTest extends ProcessorTestCase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 3 ) . '/data/task-report-macro-preserve-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents(
			dirname( __DIR__, 3 ) . '/data/BlueSpiceGalaxy/task-report-macro-output.xml'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TasksReportMacro::process
	 * @return void
	 */
	public function testProcess() {
		$dom = new DOMDocument();
		$dom->loadXML( $this->getInput() );

		$processor = new TasksReportMacro( new PlaceholderManager() );
		$processor->process( $dom );

		$this->assertEquals( $this->getExpectedOutput(), $dom->saveXML() );
	}
}
