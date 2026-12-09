<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LoremIpsum;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class LoremIpsumTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LoremIpsum::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$input = $this->getInput();

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$preprocessor = new LoremIpsum(
			ConversionContextTestFactory::fromProcessorArguments( $this->createConverterDataWriter(), 1 )
		);
		$preprocessor->process( $dom );

		$actualOutput = $dom->saveXML();

		$expectedOutput = $this->getExpectedOutput();

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	protected function getInput(): string {
		return file_get_contents( $this->dir . '/loremipsum-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( $this->dir . '/loremipsum-macro-output.xml' );
	}
}
