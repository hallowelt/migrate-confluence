<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class ViewFileTest extends ProcessorTestCase {
	/**
	 * @var mixed
	 */
	private $dataLookup;

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile::process
	 * @return void
	 */
	public function testProcess() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat() );

		/** SpaceId GENERAL */
		$this->doTest(
			0, "SomePage", 'view-file-macro-input.xml', 'view-file-macro-output-1.xml'
		);

		/** Random SpaceId */
		$this->doTest(
			23, "SomePage", 'view-file-macro-input.xml', 'view-file-macro-output-2.xml'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile::process
	 * @return void
	 */
	public function testProcessBrokenMacro() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		// Macros with no params at all, or with a name param but no ri:filename attribute,
		// must be replaced with the broken-macro category marker.
		$this->doTest(
			0, "SomePage", 'view-file-macro-broken-input.xml', 'view-file-macro-broken-output.xml'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile::process
	 * @return void
	 */
	public function testProcessUnmappedFilename() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		// ri:filename is present but not found in the migration map: the macro must still
		// render using the expected wiki filename (red link) and append Broken_attachment_link.
		$this->doTest(
			0, "SomePage", 'view-file-macro-unmapped-input.xml', 'view-file-macro-unmapped-output.xml'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile::process
	 * @return void
	 */
	public function testProcessAttachmentOnOtherPage() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		// The nested ri:page must decide the file title, not the page embedding the macro.
		$this->doTest(
			0, "SomePage", 'view-file-macro-other-page-input.xml', 'view-file-macro-other-page-output.xml'
		);
	}

	/**
	 * @param int $spaceId
	 * @param string $pageName
	 * @param string $input
	 * @param string $output
	 */
	private function doTest( $spaceId, $pageName, $input, $output ) {
		$dom = new \DOMDocument();
		$dom->load( dirname( __DIR__, 4 ) . '/data/' . $input );
		$expectedOutput = file_get_contents( dirname( __DIR__, 4 ) . '/data/' . $output );
		$processor = new ViewFile( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			$this->dataLookup,
			$spaceId,
			$pageName,
			new MigrationConfig( [] )
		) );
		$processor->process( $dom );
		$actualOutput = $dom->saveXML();
		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
