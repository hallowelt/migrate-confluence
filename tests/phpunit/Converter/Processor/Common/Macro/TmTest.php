<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tm;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TmTest extends ProcessorTestCase {

	/**
	 * @param string $inputFile
	 * @param string $expectedOutputFile
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tm::process
	 * @dataProvider provideTestProcessData
	 * @return void
	 */
	public function testProcess( $inputFile, $expectedOutputFile ) {
		$dom = new DOMDocument();
		$dom->load( $inputFile );

		$processor = new Tm(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createMock( IConverterDataWriter::class ),
				1,
				new PlaceholderManager()
			)
		);
		$processor->process( $dom );

		$expectedDom = new DOMDocument();
		$expectedDom->load( $expectedOutputFile );

		$this->assertEquals( $expectedDom->saveXML(), $dom->saveXML() );
	}

	/**
	 * @return array
	 */
	public function provideTestProcessData() {
		$dir = dirname( __DIR__, 4 );
		return [
			'standard' => [
				"$dir/data/tm-standard-input.xml",
				"$dir/data/tm-standard-output.xml",
			],
			'with-attrs' => [
				"$dir/data/tm-with-attrs-input.xml",
				"$dir/data/tm-with-attrs-output.xml",
			],
			'no-body' => [
				"$dir/data/tm-nobody-input.xml",
				"$dir/data/tm-nobody-output.xml",
			],
		];
	}
}
