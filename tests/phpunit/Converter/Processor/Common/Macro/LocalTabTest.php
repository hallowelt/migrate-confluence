<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LocalTab;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class LocalTabTest extends ProcessorTestCase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/local-tab-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/local-tab-macro-output.xml' );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LocalTab::preprocess
	 * @return void
	 */
	public function testProcess() {
		$input = $this->getInput();
		$expectedOutput = $this->getExpectedOutput();

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new LocalTab();
		$processor->process( $dom );
		$actualOutput = $dom->saveXML();

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
