<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Toc;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;

class TocTest extends ProcessorTestCase {

		/**
		 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Toc::process
		 * @return void
		 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/toc-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$macroUsage = new TocMacroUsage();
		$this->assertFalse( $macroUsage->getStatus() );

		$processor = new Toc( ConversionContextTestFactory::fromProcessorArguments( $macroUsage ) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$input = file_get_contents( "$dir/toc-macro-output.xml" );
		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( $input );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
		$this->assertTrue( $macroUsage->getStatus() );
	}
}
