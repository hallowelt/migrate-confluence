<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PreserveTimeTag;
use HalloWelt\MigrateConfluence\Converter\Processor\UserLink;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * @group full
 */
class DetailsMacroChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 2 ) . '/data';
		$fixtures = [
			'details-macro-input.xml' => 'details-macro-output.wikitext',
			'details-macro-vertical-table-input.xml' => 'details-macro-vertical-table-output.wikitext',
			'details-macro-horizontal-table-input.xml' => 'details-macro-horizontal-table-output.wikitext',
		];

		foreach ( $fixtures as $inputFixture => $expectedFixture ) {
			$inputPath = "$dir/$inputFixture";
			$expectedPath = "$dir/$expectedFixture";
			$this->assertFileExists( $inputPath, "Missing input fixture $inputFixture" );
			$this->assertFileExists( $expectedPath, "Missing expected fixture $expectedFixture" );
			$inputXml = (string)file_get_contents( $inputPath );
			$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );
			$actual = $this->runChainWithProcessor( $this->createProcessors(), $inputXml );
			$this->assertSame( $expected, $actual, "Mismatch for fixture $inputFixture" );
		}
	}

	/**
	 * Processors in the order of the converter, so that user links and dates in the
	 * page properties are converted as well.
	 *
	 * @return IProcessor[]
	 */
	private function createProcessors(): array {
		return [
			new PreserveTimeTag( $this->placeholderManager ),
			new UserLink( $this->dataLookup, 42, 'SomePage', new MigrationConfig( [] ) ),
			new DetailsMacro( $this->placeholderManager ),
		];
	}

}
