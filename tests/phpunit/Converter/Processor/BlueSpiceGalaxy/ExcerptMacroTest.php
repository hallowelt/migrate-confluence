<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\BlueSpiceGalaxy;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\ExcerptMacro;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class ExcerptMacroTest extends ProcessorTestCase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 3 ) . '/data/PageExcerpt/excerpt-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents(
			dirname( __DIR__, 3 ) . '/data/PageExcerpt/BlueSpiceGalaxy/excerpt-macro-output.xml'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\ExcerptMacro::process
	 * @return void
	 */
	public function testProcess() {
		$input = $this->getInput();
		$expectedOutput = $this->getExpectedOutput();

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new ExcerptMacro(
			ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() )
		);
		$processor->process( $dom );
		$actualOutput = $dom->saveXML();

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\ExcerptMacro::process
	 * @return void
	 */
	public function testNameIsEscaped() {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="http://www.atlassian.com/schema/confluence/4/ac/">' .
			'<ac:structured-macro ac:name="excerpt">' .
			'<ac:parameter ac:name="name">Q&amp;A "intro"</ac:parameter>' .
			'<ac:rich-text-body><p>x</p></ac:rich-text-body></ac:structured-macro></root>'
		);

		$placeholders = new PlaceholderManager();
		( new ExcerptMacro( $placeholders ) )->process( $dom );

		$this->assertStringContainsString(
			'<excerpt-block name="Q&amp;A &quot;intro&quot;">',
			$placeholders->replacePlaceholders( $dom->saveXML() )
		);
	}
}
