<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\OfficeViewFile;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

/**
 * @group full
 */
class OfficeViewFileChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\OfficeViewFile::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$inputXml = (string)file_get_contents( "$dir/view-file-alias-macro-input.xml" );
		$workspaceDb = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$processor = new OfficeViewFile( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			new DBConversionDataLookup( $workspaceDb ),
			42,
			'SomePage',
			new MigrationConfig( [] )
		) );

		$actual = $this->runChainWithProcessor( $processor, $inputXml );

		$this->assertStringContainsString( '{{ViewFile|filename = ', $actual );
		$this->assertStringContainsString( 'Dummy_2.docx}}', $actual );
	}
}
