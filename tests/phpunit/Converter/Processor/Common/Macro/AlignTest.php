<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class AlignTest extends ProcessorTestCase {

		/**
		 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align::process
		 * @return void
		 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/align-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Align();
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$expected = file_get_contents( "$dir/align-macro-output.xml" );
		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( $expected );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
