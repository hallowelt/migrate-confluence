<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Roadmap;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

/**
 * @group full
 */
class RoadmapChainTest extends MacroChainTestBase {

	private ?string $clearDir = null;

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Roadmap::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$fixtures = [
			'roadmap-macro-input.xml' => 'roadmap-macro-output.wikitext',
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

		$svgPath = $this->clearDir . '/images/Roadmap-5a90a69a-e83b-4107-9d59-b30f28e5a62e.svg';
		$this->assertFileExists( $svgPath, 'Roadmap macro did not write the SVG file' );
		$svg = (string)file_get_contents( $svgPath );
		$this->assertStringStartsWith( '<svg', $svg );
		$this->assertStringContainsString( '</svg>', $svg );

		unlink( $svgPath );
		rmdir( $this->clearDir . '/images' );
		rmdir( $this->clearDir );
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		$workspaceDb = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$dataLookup = new DBConversionDataLookup( $workspaceDb );
		$dataWriter = new ConverterDirectDataWriter( $workspaceDb );
		$writerPath = dirname( __DIR__, 6 ) . '/.tmp/macro-chain-roadmap-writer-' . uniqid();
		if ( !is_dir( $writerPath ) ) {
			mkdir( $writerPath, 0755, true );
		}
		$this->clearDir = $writerPath;
		$dataWriter->setDestinationPath( $writerPath );

		return new Roadmap(
			ConversionContextTestFactory::fromProcessorArguments(
				$dataLookup,
				$dataWriter,
				42,
				'SomePage'
			)
		);
	}

}
