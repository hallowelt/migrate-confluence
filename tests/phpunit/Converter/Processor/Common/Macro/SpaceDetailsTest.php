<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceDetails;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class SpaceDetailsTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceDetailsTest::process
	 * @return void
	 */
	public function testProcess() {
		/** SpaceId GENERAL */
		$this->doTest( 'space-details-macro-input.xml', 'space-details-macro-output.xml' );
	}

	/**
	 * @param string $input
	 * @param string $output
	 */
	private function doTest( $input, $output ) {
		$dom = new \DOMDocument();
		$dom->load( dirname( __DIR__, 4 ) . '/data/' . $input );
		$expectedOutput = file_get_contents( dirname( __DIR__, 4 ) . '/data/' . $output );
		$processor = new SpaceDetails( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			1
		) );
		$processor->process( $dom );
		$actualOutput = $dom->saveXML();
		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
