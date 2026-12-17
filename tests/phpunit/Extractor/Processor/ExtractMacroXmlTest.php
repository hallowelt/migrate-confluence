<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\Processor\ExtractMacroXml;
use PHPUnit\Framework\TestCase;

class ExtractMacroXmlTest extends TestCase {

	protected function tearDown(): void {
		Log::setDatabaseHandler( null );
		Log::setStep( '' );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\ExtractMacroXml::execute
	 */
	public function testPreservesRepeatedMacrosAcrossBodyContentFragments(): void {
		$workspaceDB = $this->createMock( WorkspaceDB::class );
		$writer = $this->createMock( IExtractorDataWriter::class );
		Log::setDatabaseHandler( $workspaceDB );
		Log::setStep( 'extract' );

		$workspaceDB->method( 'getBodyContents' )->willReturn( [
			[ 'body_content_id' => 101 ],
			[ 'body_content_id' => 102 ],
		] );
		$workspaceDB->method( 'getBodyContentBodyByBodyContentId' )->willReturnMap( [
			[
				101,
				'<ac:structured-macro ac:name="details" ac:macro-id="first">'
				. '<ac:parameter ac:name="id">One</ac:parameter></ac:structured-macro>'
				. '<ac:structured-macro ac:name="panel"/>'
				. '<ac:structured-macro ac:name="details" ac:macro-id="second">'
				. '<ac:parameter ac:name="id">Two</ac:parameter></ac:structured-macro>'
				. '<ac:structured-macro ac:name="decision"/>'
			],
			[
				102,
				'<ac:structured-macro ac:name="details" ac:macro-id="third">'
				. '<ac:parameter ac:name="id">Three</ac:parameter></ac:structured-macro>'
				. '<ac:structured-macro ac:name="content-properties"/>'
				. '<ac:structured-macro ac:name="decision"/>'
			],
		] );

		$storedBlobs = [];
		$writer->expects( $this->exactly( 6 ) )
			->method( 'addMacroDataBlob' )
			->willReturnCallback(
				static function ( int $bodyContentId, string $macroName, string $macroXml ) use ( &$storedBlobs ) {
					$storedBlobs[] = [ $bodyContentId, $macroName, $macroXml ];
					return true;
				}
			);

		$processor = new ExtractMacroXml( $workspaceDB, $writer );
		$processor->execute();

		$this->assertSame( [ 101, 101, 101, 102, 102, 102 ], array_column( $storedBlobs, 0 ) );
		$this->assertSame(
			[ 'details', 'details', 'decision', 'details', 'content-properties', 'decision' ],
			array_column( $storedBlobs, 1 )
		);
		$this->assertStringContainsString( 'xmlns:ac=', $storedBlobs[0][2] );
		$this->assertStringContainsString( 'ac:macro-id="first"', $storedBlobs[0][2] );
		$this->assertStringContainsString( '>One</ac:parameter>', $storedBlobs[0][2] );
	}
}
