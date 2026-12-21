<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Widget;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class WidgetTest extends ProcessorTestCase {

		/**
		 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Widget::preprocess
		 * @return void
		 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/widget-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Widget( ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() ) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$dir/widget-macro-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
