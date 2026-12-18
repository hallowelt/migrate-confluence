<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

/**
 * @group full
 */
class SpaceAttachmentsChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments::process
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputPath = "$dir/space-attachments-macro-input.xml";
		$expectedPath = "$dir/space-attachments-macro-output.wikitext";

		$actual = $this->runChainWithProcessor(
			$this->createProcessor(),
			(string)file_get_contents( $inputPath )
		);
		$expected = $this->applyConfluenceFinalReplacements( (string)file_get_contents( $expectedPath ) );

		$this->assertSame( $expected, $actual );
	}

	private function createProcessor(): IProcessor {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->assertTrue( $workspaceDB->addSpace( 1, 'MKT', 'Marketing', 'MKT', '', '', -1, -1 ) );
		$this->assertTrue( $workspaceDB->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', 200, -1 ) );
		$this->assertTrue( $workspaceDB->addPage(
			100,
			1,
			'MyPage',
			'mypage',
			'MKT:MyPage',
			'current',
			'20240101000000',
			'User',
			'1',
			-1,
			-1,
			[],
			[],
			[],
			[]
		) );
		$this->assertTrue( $workspaceDB->addPage(
			200,
			42,
			'Main Page',
			'main page',
			'ABC:Main Page',
			'current',
			'20240101000000',
			'User',
			'1',
			-1,
			-1,
			[],
			[],
			[],
			[]
		) );
		$targetPage = $workspaceDB->getPageByWikiTitle( 'MKT:MyPage' );
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:Main Page' );
		$this->assertNotNull( $targetPage );
		$this->assertNotNull( $currentPage );
		$this->addAttachment( $workspaceDB, $targetPage );

		return new SpaceAttachments( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'Main Page',
			'ABC:Main Page',
			$this->placeholderManager
		) );
	}

	private function addAttachment( WorkspaceDB $workspaceDB, array $page ): void {
		$attachmentId = 91001;
		$this->assertTrue( $workspaceDB->addAttachment(
			$attachmentId,
			(int)$page['space_id'],
			'report.pdf',
			'pdf',
			(int)$page['page_id'],
			'current',
			'1',
			'2024-01-01T00:00:00.000Z',
			'',
			-1,
			'',
			[],
			[],
			[]
		) );
		$this->assertTrue( $workspaceDB->addPageAttachment(
			$attachmentId,
			(int)$page['page_id'],
			'report.pdf',
			'MKT_MyPage-report.pdf'
		) );
	}
}
