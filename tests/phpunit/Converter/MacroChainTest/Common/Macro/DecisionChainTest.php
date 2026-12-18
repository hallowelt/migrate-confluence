<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Decision;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class DecisionChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Decision::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/decision-macro-input.xml";
		$expectedPath = "$dir/decision-macro-output.wikitext";

		$actual = $this->runChainWithProcessor(
			new Decision(),
			(string)file_get_contents( $inputPath )
		);

		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertNotSame( '', trim( $expected ), 'Expected output fixture must not be empty.' );
		$this->assertSame( $expected, $actual, "Mismatch for fixture $inputPath" );
	}
}
