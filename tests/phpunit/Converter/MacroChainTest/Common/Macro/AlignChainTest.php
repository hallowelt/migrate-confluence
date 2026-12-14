<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use DOMDocument;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use ReflectionMethod;

/**
 * @group full
 */
class AlignChainTest extends MacroChainTestBase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::processMacroNodesRecursively
	 */
	public function testRecursiveMacroConversionProducesWikitext(): void {
		$converter = new class ( [], $this->createMock( Workspace::class ) ) extends ConfluenceConverterBase {
		};
		$processor = new class ( $converter ) implements IProcessor {
			public function __construct( private ConfluenceConverterBase $converter ) {
			}

			public function process( DOMDocument $dom ): void {
				( new ReflectionMethod( ConfluenceConverterBase::class, 'processMacroNodesRecursively' ) )
					->invoke( $this->converter, $dom, [ 'align' => new Align() ] );
			}
		};
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/align-macro-input.xml" );
		$expected = $this->applyConfluenceFinalReplacements( file_get_contents( "$dir/align-macro-output.wikitext" ) );
		$this->assertSame( $expected, $this->runChainWithProcessor( $processor, $input ) );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$fixtures = [
			'align-macro-input.xml' => 'align-macro-output.wikitext',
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
		return new Align();
	}

}
