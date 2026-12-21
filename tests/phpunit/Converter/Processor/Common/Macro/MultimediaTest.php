<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Multimedia;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class MultimediaTest extends TestCase {
	/**
	 * @var mixed
	 */
	private $dataLookup;

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Multimedia::process
	 * @return void
	 */
	public function testProcess() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat() );

		/** SpaceId GENERAL */
		$this->doTest(
			0, "SomePage", 'multimedia-macro-input.xml', 'multimedia-macro-output-1.xml'
		);

		/** Random SpaceId */
		$this->doTest(
			23, "SomePage", 'multimedia-macro-input.xml', 'multimedia-macro-output-2.xml'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Multimedia::process
	 * @return void
	 */
	public function testProcessBrokenMacro() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		// Macros with no params at all, or with a name param but no ri:filename attribute,
		// must be replaced with the broken-macro category marker.
		$this->doTest(
			0, "SomePage", 'multimedia-macro-broken-input.xml', 'multimedia-macro-broken-output.xml'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Multimedia::process
	 * @return void
	 */
	public function testProcessUnmappedFilename() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		// ri:filename is present but not found in the migration map: the macro must still
		// render using the expected wiki filename (red link) and append Broken_attachment_link.
		$this->doTest(
			0, "SomePage", 'multimedia-macro-unmapped-input.xml', 'multimedia-macro-unmapped-output.xml'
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
		$processor = new Multimedia( ConversionContextTestFactory::fromProcessorArguments(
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

	/**
	 * @return IConverterDataWriter
	 */
	protected function createConverterDataWriter(): IConverterDataWriter {
		return $this->createMock( IConverterDataWriter::class );
	}
}
