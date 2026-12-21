<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\BlueSpiceGalaxy;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TasksReportTest extends ProcessorTestCase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 3 ) . '/data/task-report-macro-preserve-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents(
			dirname( __DIR__, 3 ) . '/data/BlueSpiceGalaxy/task-report-macro-output.xml'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport::process
	 * @return void
	 */
	public function testProcess() {
		$dom = new DOMDocument();
		$dom->loadXML( $this->getInput() );

		$processor = new TasksReport(
			ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() )
		);
		$processor->process( $dom );

		$this->assertEquals( $this->getExpectedOutput(), $dom->saveXML() );
	}
}
