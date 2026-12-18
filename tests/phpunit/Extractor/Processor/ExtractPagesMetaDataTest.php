<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\ExtractorDirectDataWriter;
use HalloWelt\MigrateConfluence\Extractor\Processor\ExtractPagesMetaData;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class ExtractPagesMetaDataTest extends TestCase {

	protected function tearDown(): void {
		Log::setDatabaseHandler( null );
		Log::setStep( '' );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\ExtractPagesMetaData::execute
	 */
	public function testAddsPageMetaForCurrentAndHistoricalVersions(): void {
		$workspaceDB = $this->createMock( WorkspaceDB::class );
		Log::setDatabaseHandler( $workspaceDB );
		Log::setStep( 'extract' );
		$migrationConfig = $this->createMock( MigrationConfig::class );
		$writer = $this->createMock( ExtractorDirectDataWriter::class );

		$migrationConfig->method( 'getCategories' )->willReturn( [ 'ConfiguredCategory' ] );
		$workspaceDB->method( 'getPages' )->willReturn( [
			[
				'page_id' => 30,
				'wiki_title' => 'TEST:Page',
				'original_version_id' => -1,
				'collection' => json_encode( [ 'labellings' => [ 200 ] ] ),
			],
			[
				'page_id' => 31,
				'wiki_title' => 'TEST:Page',
				'original_version_id' => 30,
				'collection' => json_encode( [ 'labellings' => [] ] ),
			],
		] );
		$workspaceDB->method( 'getLabellings' )->willReturn( [
			[
				'labelling_id' => 201,
				'properties' => json_encode( [ 'content' => 31 ] ),
			],
		] );
		$workspaceDB->method( 'getLabellingById' )->willReturnMap( [
			[ 200, [ 'label_id' => 300 ] ],
			[ 201, [ 'label_id' => 301 ] ],
		] );
		$workspaceDB->method( 'getLabelById' )->willReturnMap( [
			[ 300, [ 'name' => 'LabelCategory' ] ],
			[ 301, [ 'name' => 'HistoricalLabel' ] ],
		] );

		$writer->expects( $this->exactly( 2 ) )
			->method( 'addPageMeta' )
			->willReturnCallback( function ( int $pageId, array $meta ): bool {
				$expected = [
					30 => [ 'ConfiguredCategory', 'LabelCategory' ],
					31 => [ 'ConfiguredCategory', 'HistoricalLabel' ],
				];
				$this->assertSame( $expected[$pageId], $meta['categories'] );
				return true;
			} );

		$workspaceDB->expects( $this->exactly( 2 ) )->method( 'addLogEntry' );

		$processor = new ExtractPagesMetaData( $workspaceDB, $writer, $migrationConfig );
		$processor->execute();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\ExtractPagesMetaData::execute
	 */
	public function testDoesNotLeakLabelCategoriesBetweenPages(): void {
		$workspaceDB = $this->createMock( WorkspaceDB::class );
		Log::setDatabaseHandler( $workspaceDB );
		Log::setStep( 'extract' );
		$migrationConfig = $this->createMock( MigrationConfig::class );
		$writer = $this->createMock( ExtractorDirectDataWriter::class );

		$migrationConfig->method( 'getCategories' )->willReturn( [] );
		$workspaceDB->method( 'getPages' )->willReturn( [
			[
				'page_id' => 10,
				'wiki_title' => 'TEST:PageWithLabel',
				'original_version_id' => -1,
				'collection' => json_encode( [ 'labellings' => [ 200 ] ] ),
			],
			[
				'page_id' => 20,
				'wiki_title' => 'TEST:PageWithoutLabel',
				'original_version_id' => -1,
				'collection' => json_encode( [ 'labellings' => [] ] ),
			],
			[
				'page_id' => 30,
				'wiki_title' => 'TEST:PageWithoutInheritedLabel',
				'original_version_id' => 10,
				'collection' => json_encode( [ 'labellings' => [] ] ),
			],
		] );
		$workspaceDB->method( 'getLabellings' )->willReturn( [] );
		$workspaceDB->method( 'getLabellingById' )->with( 200 )->willReturn( [ 'label_id' => 300 ] );
		$workspaceDB->method( 'getLabelById' )->with( 300 )->willReturn( [ 'name' => 'LabelCategory' ] );

		$writer->expects( $this->once() )
			->method( 'addPageMeta' )
			->with(
				10,
				[ 'categories' => [ 'LabelCategory' ] ]
			);

		$processor = new ExtractPagesMetaData( $workspaceDB, $writer, $migrationConfig );
		$processor->execute();
	}
}
