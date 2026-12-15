<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\BlueSpiceGalaxy;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\Excerpt;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class ExcerptChainTest extends MacroChainTestBase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\Excerpt
	 */
	public function testUnnamedExcerptsHaveDistinctWikitextNames(): void {
		$input = '<root xmlns:ac="urn:ac">'
			. '<ac:structured-macro ac:name="excerpt"><ac:rich-text-body><p>First</p></ac:rich-text-body>'
			. '</ac:structured-macro>'
			. '<ac:structured-macro ac:name="excerpt"><ac:rich-text-body><p>Second</p></ac:rich-text-body>'
			. '</ac:structured-macro></root>';
		$output = $this->runChainWithProcessor( $this->createProcessor(), $input );
		$this->assertStringContainsString(
			"<excerpt-block name=\"excerpt-0\">\n\nFirst\n\n</excerpt-block>",
			$output
		);
		$this->assertStringContainsString(
			"<excerpt-block name=\"excerpt-1\">\n\nSecond\n\n</excerpt-block>",
			$output
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\Excerpt::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 3 ) . '/data/PageExcerpt';
		$fixtures = [
			'excerpt-macro-input.xml' => 'BlueSpiceGalaxy/excerpt-macro-output.wikitext',
		];

		foreach ( $fixtures as $inputFixture => $expectedFixture ) {
			$inputPath = "$dir/$inputFixture";
			$expectedPath = "$dir/$expectedFixture";
			$this->assertFileExists( $inputPath, "Missing input fixture $inputFixture" );
			$this->assertFileExists( $expectedPath, "Missing expected fixture $expectedFixture" );
			$inputXml = (string)file_get_contents( $inputPath );
			$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );
			$actual = $this->runChainWithProcessor( $this->createProcessor(), $inputXml );
			$this->assertSame( $expected, $actual, "Mismatch for fixture $inputFixture" );
		}
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		return new Excerpt(
			ConversionContextTestFactory::fromProcessorArguments( $this->placeholderManager )
		);
	}

}
