<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\ExtractorDirectDataWriter;
use HalloWelt\MigrateConfluence\Extractor\Processor\ExtractBlogPostsMetaData;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class ExtractBlogPostsMetaDataTest extends TestCase {

	protected function tearDown(): void {
		Log::setDatabaseHandler( null );
		Log::setStep( '' );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\ExtractBlogPostsMetaData::execute
	 */
	public function testAddsBlogPostMetaForCurrentAndHistoricalVersions(): void {
		$workspaceDB = $this->createMock( WorkspaceDB::class );
		Log::setDatabaseHandler( $workspaceDB );
		Log::setStep( 'extract' );
		$migrationConfig = $this->createMock( MigrationConfig::class );
		$writer = $this->createMock( ExtractorDirectDataWriter::class );

		$migrationConfig->method( 'getCategories' )->willReturn( [] );
		$workspaceDB->method( 'getBlogPosts' )->willReturn( [
			[
				'page_id' => 40,
				'wiki_title' => 'Blog:TEST/Entry',
				'original_version_id' => -1,
				'collection' => json_encode( [ 'labellings' => [ 201 ] ] ),
			],
			[
				'page_id' => 41,
				'wiki_title' => 'Blog:TEST/Entry',
				'original_version_id' => 40,
				'collection' => json_encode( [ 'labellings' => [] ] ),
			],
		] );
		$workspaceDB->method( 'getLabellings' )->willReturn( [
			[
				'labelling_id' => 202,
				'properties' => json_encode( [ 'content' => 41 ] ),
			],
		] );
		$workspaceDB->method( 'getLabellingById' )->willReturnMap( [
			[ 201, [ 'label_id' => 301 ] ],
			[ 202, [ 'label_id' => 302 ] ],
		] );
		$workspaceDB->method( 'getLabelById' )->willReturnMap( [
			[ 301, [ 'name' => 'BlogLabel' ] ],
			[ 302, [ 'name' => 'HistoricalBlogLabel' ] ],
		] );

		$writer->expects( $this->exactly( 2 ) )
			->method( 'addBlogPostMeta' )
			->willReturnCallback( function ( int $pageId, array $meta ): bool {
				$expected = [
					40 => [ 'BlogLabel' ],
					41 => [ 'HistoricalBlogLabel' ],
				];
				$this->assertSame( $expected[$pageId], $meta['categories'] );
				return true;
			} );

		$workspaceDB->expects( $this->exactly( 2 ) )->method( 'addLogEntry' );

		$processor = new ExtractBlogPostsMetaData( $workspaceDB, $writer, $migrationConfig );
		$processor->execute();
	}
}
