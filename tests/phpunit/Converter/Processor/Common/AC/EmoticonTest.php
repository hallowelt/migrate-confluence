<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Emoticon;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class EmoticonTest extends ProcessorTestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Emoticon::process
	 * @return void
	 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/emoticon-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Emoticon(
			ConversionContextTestFactory::fromProcessorArguments( $this->createConverterDataWriter(), 1 )
		);
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$input = file_get_contents( "$dir/emoticon-output.xml" );
		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( $input );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
