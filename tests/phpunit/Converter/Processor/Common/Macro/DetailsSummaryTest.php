<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DetailsSummary;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class DetailsSummaryTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DetailsSummary::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$input = file_get_contents( "$this->dir/details-summary-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new DetailsSummary( ConversionContextTestFactory::fromProcessorArguments() );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$this->dir/details-summary-macro-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

}
