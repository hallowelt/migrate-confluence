<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\NoFormat;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class NoFormatTest extends ProcessorTestCase {

	/**
	 * @param string $inputFile
	 * @param string $expectedOutputFile
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\NoFormatNoFormat::process
	 * @dataProvider provideTestProcessData
	 * @return void
	 */
	public function testProcess( $inputFile, $expectedOutputFile ) {
		$dom = new DOMDocument();
		$dom->load( $inputFile );

		$codeMacroProcessor = new NoFormat();
		$codeMacroProcessor->process( $dom );

		$expectedDom = new DOMDocument();
		$expectedDom->load( $expectedOutputFile );

		$this->assertEquals( $expectedDom->saveXML(), $dom->saveXML() );
	}

	/**
	 *
	 * @return array
	 */
	public function provideTestProcessData() {
		$dir = dirname( __DIR__, 4 );
		return [
			'standard' => [
				"$dir/data/noformat-standard-input.xml",
				"$dir/data/noformat-standard-output.xml",
			],
			'no-body' => [
				"$dir/data/noformat-nobody-input.xml",
				"$dir/data/noformat-nobody-output.xml",
			]
		];
	}
}
