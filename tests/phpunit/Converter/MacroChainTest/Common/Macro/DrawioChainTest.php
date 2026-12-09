<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class DrawioChainTest extends MacroChainTestBase {

	private ?string $clearDir = null;

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$fixtures = [
			'drawio-macro-input.xml' => 'drawio-macro-output.wikitext',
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

		if ( $this->clearDir !== null && is_dir( $this->clearDir ) ) {
			rmdir( $this->clearDir );
		}
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		$workspaceDb = ( new \HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock() )
			->createWithoutExtNsFileRepoCompat();
		$dataLookup = new \HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup( $workspaceDb );
		$writerPath = dirname( __DIR__, 6 ) . '/.tmp/macro-chain-writer-' . uniqid();
		if ( !is_dir( $writerPath ) ) {
			mkdir( $writerPath, 0755, true );
			$this->clearDir = $writerPath;
		}
		$dataWriter = new ConverterDirectDataWriter( $workspaceDb );
		$dataWriter->setDestinationPath( $writerPath );

		return new Drawio( ConversionContextTestFactory::fromProcessorArguments(
			$dataWriter,
			$dataLookup,
			42,
			'SomePage',
			$this->placeholderManager
		) );
	}

}
