<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DrawioSketch;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class DrawioSketchTest extends ProcessorTestCase {
	/** @var DBConversionDataLookup */
	private $dataLookup;

	private ConverterDirectDataWriter $writer;

	/** @var string */
	private string $tempDir = '';

	protected function tearDown(): void {
		if ( $this->tempDir !== '' && is_dir( $this->tempDir ) ) {
			// Remove files inside the directory tree, then the directories
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $this->tempDir, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $entry ) {
				$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
			}
			rmdir( $this->tempDir );
			$this->tempDir = '';
		}
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DrawioSketch::process
	 * @return void
	 */
	public function testProcess() {
		$this->tempDir = dirname( __DIR__, 6 ) . '/.tmp/confluence-migration-drawio-sketch-test-' . uniqid();
		$workspaceDB = ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat();
		$this->writer = new ConverterDirectDataWriter( $workspaceDB );
		$this->writer->setDestinationPath( $this->tempDir );
		$this->dataLookup = new DBConversionDataLookup( $workspaceDB );

		$this->doTest( 0, 'drawio-sketch-macro-input.xml', 'drawio-sketch-macro-output-1.xml' );
		$this->doTest( 23, 'drawio-sketch-macro-input.xml', 'drawio-sketch-macro-output-2.xml' );
	}

	/**
	 * @param int $spaceId
	 * @param string $input
	 * @param string $output
	 * @return void
	 */
	private function doTest( int $spaceId, string $input, string $output ) {
		$input = file_get_contents( dirname( __DIR__, 4 ) . "/data/$input" );
		$expectedOutput = file_get_contents( dirname( __DIR__, 4 ) . "/data/$output" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$placeholderManager = new PlaceholderManager();
		$processor = new DrawioSketch( ConversionContextTestFactory::fromProcessorArguments(
			$this->writer,
			$this->dataLookup,
			$spaceId,
			'SomePage',
			$placeholderManager
		) );
		$processor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );
		$actualOutput = $dom->saveXML();

		$this->assertEquals( $expectedOutput, $actualOutput );
	}
}
