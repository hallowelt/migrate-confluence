<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Markdown;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class MarkdownTest extends ProcessorTestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Markdown::process
	 * @return void
	 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/markdown-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Markdown( ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() ) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( file_get_contents( "$dir/markdown-macro-output.xml" ) );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Markdown::process
	 * @return void
	 */
	public function testProcessBrokenMacro() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/markdown-macro-broken-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new Markdown( ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() ) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$expectedDom = new DOMDocument();
		$expectedDom->loadXML( file_get_contents( "$dir/markdown-macro-broken-output.xml" ) );
		$expectedOutput = $expectedDom->saveXML( $expectedDom->documentElement );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
