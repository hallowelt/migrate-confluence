<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Excerpt;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class ExcerptChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Excerpt::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data/PageExcerpt';
		$inputXml = (string)file_get_contents( "$dir/excerpt-macro-input.xml" );
		$wikiText = $this->runChainWithProcessor( $this->createProcessor(), $inputXml );

		$this->assertStringContainsString( '{{Excerpt|type=block', $wikiText );
		$this->assertStringContainsString( '{{Excerpt|type=inline', $wikiText );
		$this->assertStringContainsString( '[[Category:Broken_macro/excerpt]]', $wikiText );
		$this->assertStringContainsString( "'''text'''", $wikiText );
		$this->assertStringContainsString( 'First paragraph of the excerpt.', $wikiText );
		$this->assertStringContainsString( '{{ExcerptEnd}}', $wikiText );
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$this->placeholderManager,
			42
		);

		return new Excerpt( $context );
	}
}
