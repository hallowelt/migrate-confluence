<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Placeholder;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class PlaceholderTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Placeholder::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$input = file_get_contents( "$this->dir/placeholder-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Placeholder(
			ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() )
		);
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$this->dir/placeholder-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

}
