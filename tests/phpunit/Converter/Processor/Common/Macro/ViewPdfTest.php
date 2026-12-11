<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewPdf;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class ViewPdfTest extends ProcessorTestCase {
	/**
	 * @var mixed
	 */
	private $dataLookup;

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/view-pdf-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/view-pdf-macro-output.xml' );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewPdf::preprocess
	 * @return void
	 */
	public function testProcess() {
		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat() );

		/** SpaceId GENERAL */
		$this->doTest(
			0, "SomePage", 'view-pdf-macro-input.xml', 'view-pdf-macro-output-1.xml'
		);

		/** Random SpaceId */
		$this->doTest(
			23, "SomePage", 'view-pdf-macro-input.xml', 'view-pdf-macro-output-2.xml'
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
		$processor = new ViewPdf( ConversionContextTestFactory::fromProcessorArguments(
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
