<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Livesearch;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class LivesearchTest extends ProcessorTestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Livesearch::process
	 * @return void
	 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data/Livesearch';
		$input = file_get_contents( "$dir/livesearch-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Livesearch( ConversionContextTestFactory::fromProcessorArguments(
			$this->createMock( ConverterDirectDataWriter::class ),
			42
		) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$expected = file_get_contents( "$dir/livesearch-macro-output.xml" );
		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( $expected );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
