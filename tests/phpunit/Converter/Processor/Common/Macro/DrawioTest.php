<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class DrawioTest extends ProcessorTestCase {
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
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio::process
	 * @return void
	 */
	public function testProcess() {
		$this->tempDir = dirname( __DIR__, 6 ) . '/.tmp/confluence-migration-drawio-test-' . uniqid();
		$workspaceDB = ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat();
		$this->writer = new ConverterDirectDataWriter( $workspaceDB );
		$this->writer->setDestinationPath( $this->tempDir );
		$this->dataLookup = new DBConversionDataLookup( $workspaceDB );

		$this->doTest( 0, 'drawio-macro-input.xml', 'drawio-macro-output-1.xml' );
		$this->doTest( 23, 'drawio-macro-input.xml', 'drawio-macro-output-2.xml' );
	}

	/**
	 * Regression test: when the macro's diagramName refers to a .drawio data file (not .png),
	 * the converter must look up the corresponding .png by appending ".png" and bake the
	 * diagram XML into that image's tEXt chunk.
	 *
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio::process
	 * @return void
	 */
	public function testBakesDiagramDataIntoImageWhenDiagramNameIsDataFile(): void {
		$this->tempDir = dirname( __DIR__, 6 ) . '/.tmp/confluence-migration-drawio-bake-test-' . uniqid();
		mkdir( $this->tempDir, 0755, true );

		$dataDir = dirname( __DIR__, 4 ) . '/Utility/DrawIOFileHandler/data';
		$drawioDataFile = $dataDir . '/diagram.drawio';
		$drawioPngFile  = $dataDir . '/diagram.drawio.png';

		// Build a minimal workspace DB with one page containing both drawio files
		$db = ( new WorkspaceDbMock() )->createWithDrawioAttachments(
			1,
			'DiagramPage',
			'diagram.drawio',
			$drawioDataFile,
			'diagram.drawio.png',
			$drawioPngFile
		);

		$writerDir = $this->tempDir . '/writer';
		mkdir( $writerDir, 0755, true );
		$writer = new ConverterDirectDataWriter( $db );
		$writer->setDestinationPath( $writerDir );
		$dataLookup = new DBConversionDataLookup( $db );

		$macroXml = <<<'XML'
<xml xmlns:ac="some" xmlns:ri="thing">
	<ac:structured-macro ac:name="drawio" ac:schema-version="1" ac:macro-id="test">
		<ac:parameter ac:name="diagramName">diagram.drawio</ac:parameter>
	</ac:structured-macro>
</xml>
XML;

		$dom = new DOMDocument();
		$dom->loadXML( $macroXml );

		$processor = new Drawio( ConversionContextTestFactory::fromProcessorArguments(
			$writer,
			$dataLookup,
			1,
			'DiagramPage',
			new PlaceholderManager()
		) );
		$processor->process( $dom );

		// The PNG file must have been written with a tEXt chunk containing the diagram XML
		// Generated attachment files are saved under the writer destination's images directory.
		$writtenPng = $writerDir . '/images/DiagramPage-diagram.drawio.png';
		$this->assertFileExists( $writtenPng, 'Baked PNG was not written' );

		$pngContent = file_get_contents( $writtenPng );
		$this->assertNotFalse( $pngContent );

		// Count mxfile tEXt chunks
		$chunks = 0;
		// skip PNG signature
		$i = 8;
		while ( $i < strlen( $pngContent ) ) {
			$length = unpack( 'N', substr( $pngContent, $i, 4 ) )[1];
			$type = substr( $pngContent, $i + 4, 4 );
			if ( $type === 'tEXt' ) {
				$chunks++;
			}
			$i += 12 + $length;
		}
		$this->assertGreaterThanOrEqual(
			1,
			$chunks,
			'PNG must contain at least one mxfile tEXt chunk'
		);
	}

	/**
	 * Regression test: the wiki title of the data file may carry an extension reported by
	 * Confluence (".vnd.jgraph.mxfile"). The template appends ".png" itself, so the emitted
	 * diagramName must be derived from the image title ("foo"), not the data file title.
	 *
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio::process
	 * @return void
	 */
	public function testDiagramNameIgnoresDataFileExtension(): void {
		$this->tempDir = dirname( __DIR__, 6 ) . '/.tmp/confluence-migration-drawio-ext-test-' . uniqid();
		mkdir( $this->tempDir, 0755, true );

		$dataDir = dirname( __DIR__, 4 ) . '/Utility/DrawIOFileHandler/data';
		$db = ( new WorkspaceDbMock() )->createWithDrawioAttachments(
			1,
			'DiagramPage',
			'diagram',
			$dataDir . '/diagram.drawio',
			'diagram.png',
			$dataDir . '/diagram.drawio.png',
			'diagram.vnd.jgraph.mxfile'
		);
		$writer = new ConverterDirectDataWriter( $db );
		$writer->setDestinationPath( $this->tempDir );

		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="some" xmlns:ri="thing">'
			. '<ac:structured-macro ac:name="drawio" ac:schema-version="1" ac:macro-id="t">'
			. '<ac:parameter ac:name="diagramName">diagram</ac:parameter>'
			. '</ac:structured-macro></xml>'
		);

		$placeholderManager = new PlaceholderManager();
		$processor = new Drawio( ConversionContextTestFactory::fromProcessorArguments(
			$writer,
			new DBConversionDataLookup( $db ),
			1,
			'DiagramPage',
			$placeholderManager
		) );
		$processor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );

		$output = $dom->saveXML();
		$this->assertStringContainsString( 'diagramName=DiagramPage-diagram', $output );
		$this->assertStringNotContainsString( 'mxfile', $output );
		$this->assertStringNotContainsString( '.png', $output );
	}

	/**
	 * Regression test: the original attachment names are "Diagram. " (data) and "Diagram. .png"
	 * (image). The wiki titles lose the space ("PageTitle-Diagram." / "PageTitle-Diagram..png"), and
	 * the template must receive "PageTitle-Diagram." (it appends ".png" itself).
	 *
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio::process
	 * @dataProvider provideDiagramNamesWithSpace
	 * @param string $diagramName
	 * @return void
	 */
	public function testDiagramNameWithSpaceAfterDot( string $diagramName ): void {
		$this->tempDir = dirname( __DIR__, 6 ) . '/.tmp/drawio-dot-test-' . uniqid();
		mkdir( $this->tempDir, 0755, true );

		$dataDir = dirname( __DIR__, 4 ) . '/Utility/DrawIOFileHandler/data';
		$db = ( new WorkspaceDbMock() )->createWithDrawioAttachments(
			1,
			'DiagramPage',
			'Diagram. ',
			$dataDir . '/diagram.drawio',
			'Diagram. .png',
			$dataDir . '/diagram.drawio.png',
			'Diagram.. ',
			'Diagram..png'
		);
		$writer = new ConverterDirectDataWriter( $db );
		$writer->setDestinationPath( $this->tempDir );

		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="some" xmlns:ri="thing">'
			. '<ac:structured-macro ac:name="drawio" ac:schema-version="1" ac:macro-id="t">'
			. '<ac:parameter ac:name="diagramName">' . $diagramName . '</ac:parameter>'
			. '</ac:structured-macro></xml>'
		);

		$placeholderManager = new PlaceholderManager();
		$processor = new Drawio( ConversionContextTestFactory::fromProcessorArguments(
			$writer,
			new DBConversionDataLookup( $db ),
			1,
			'DiagramPage',
			$placeholderManager
		) );
		$processor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );

		$this->assertMatchesRegularExpression( '/diagramName=DiagramPage-Diagram\.\s/', $dom->saveXML() );
	}

	public static function provideDiagramNamesWithSpace(): array {
		return [
			'with trailing space' => [ 'Diagram. ' ],
		];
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
		$processor = new Drawio( ConversionContextTestFactory::fromProcessorArguments(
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
