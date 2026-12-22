<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HTML;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

/**
 * @group full
 */
class HTMLChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HTML::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/html-macro-input.xml";
		$expectedPath = "$dir/html-macro-output.wikitext";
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
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:SomePage' );
		$this->assertNotNull( $currentPage );
		$writer = $this->createMock( IConverterDataWriter::class );
		$expectedSpaceId = (int)$currentPage['space_id'];
		$writer->expects( $this->exactly( 6 ) )
			->method( 'registerDefaultPage' )
			->willReturnCallback(
				function (
					int $spaceId,
					string $pageName,
					string $namespace = 'Template'
				) use ( $expectedSpaceId ): bool {
					$this->assertSame( $expectedSpaceId, $spaceId );
					$this->assertContains(
						[ $pageName, $namespace ],
						[ [ 'HTML', 'Widget' ], [ 'HTML', 'Template' ] ]
					);
					return true;
				}
			);

		return new HTML( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$writer,
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'SomePage',
			'ABC:SomePage',
			$this->placeholderManager
		) );
	}
}
