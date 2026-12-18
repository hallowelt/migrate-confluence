<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

/**
 * @group full
 */
class ListLabelsChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/listlabels-macro-input.xml";
		$expectedPath = "$dir/listlabels-macro-output.wikitext";
		$this->assertFileExists( $inputPath );
		$this->assertFileExists( $expectedPath );

		$actual = $this->runChainWithProcessor(
			$this->createProcessor(),
			(string)file_get_contents( $inputPath )
		);
		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertSame( $expected, $actual );
	}

	private function createProcessor(): IProcessor {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$targetPage = $workspaceDB->getPageByWikiTitle( 'MKT:MyPage' );
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:SomePage' );
		$this->assertNotNull( $targetPage );
		$this->assertNotNull( $currentPage );
		$this->assertTrue( $workspaceDB->addPageMeta(
			(int)$targetPage['page_id'],
			[ 'categories' => [ 'alpha', 'beta', 'zeta' ] ]
		) );

		return new ListLabels( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'SomePage',
			'ABC:SomePage',
			$this->placeholderManager
		) );
	}
}
