<?php

namespace HalloWelt\MigrateConfluence\Tests\Database;

use PHPUnit\Framework\TestCase;

class MultiSpaceTitleMapTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getPageIdWikiPageTitleMapForSpaceIds
	 */
	public function testPageTitleMapMatchesSeparateSpaceLookupsInRequestedOrder(): void {
		$db = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$spaceIds = [ 42, 23 ];

		$this->assertSame(
			$this->mergeSpaceMaps( $spaceIds, static fn ( int $spaceId ): array =>
				$db->getPageIdWikiPageTitleMap( $spaceId )
			),
			$db->getPageIdWikiPageTitleMapForSpaceIds( $spaceIds )
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getBlogPostIdWikiBlogPostTitleMapForSpaceIds
	 */
	public function testBlogPostTitleMapMatchesSeparateSpaceLookupsInRequestedOrder(): void {
		$db = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$spaceIds = [ 42, 23 ];

		$this->assertSame(
			$this->mergeSpaceMaps( $spaceIds, static fn ( int $spaceId ): array =>
				$db->getBlogPostIdWikiBlogPostTitleMap( $spaceId )
			),
			$db->getBlogPostIdWikiBlogPostTitleMapForSpaceIds( $spaceIds )
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getPageTemplateIdWikiTitleMapForSpaceIds
	 */
	public function testTemplateTitleMapMatchesSeparateSpaceLookupsInRequestedOrder(): void {
		$db = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$spaceIds = [ 42, 23 ];

		$this->assertSame(
			$this->mergeSpaceMaps( $spaceIds, static fn ( int $spaceId ): array =>
				$db->getPageTemplateIdWikiTitleMap( $spaceId )
			),
			$db->getPageTemplateIdWikiTitleMapForSpaceIds( $spaceIds )
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getPageIdWikiPageTitleMapForSpaceIds
	 */
	public function testPageTitleMapHandlesMoreThanOneQueryChunk(): void {
		$db = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$spaceIds = array_merge( [ 42 ], range( 1000, 1498 ), [ 23 ] );
		$expected = array_replace(
			$db->getPageIdWikiPageTitleMap( 42 ),
			$db->getPageIdWikiPageTitleMap( 23 )
		);

		$this->assertSame( $expected, $db->getPageIdWikiPageTitleMapForSpaceIds( $spaceIds ) );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getPageIdWikiPageTitleMapForSpaceIds
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getBlogPostIdWikiBlogPostTitleMapForSpaceIds
	 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getPageTemplateIdWikiTitleMapForSpaceIds
	 */
	public function testEmptySpaceIdsReturnEmptyMaps(): void {
		$db = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();

		$this->assertSame( [], $db->getPageIdWikiPageTitleMapForSpaceIds( [] ) );
		$this->assertSame( [], $db->getBlogPostIdWikiBlogPostTitleMapForSpaceIds( [] ) );
		$this->assertSame( [], $db->getPageTemplateIdWikiTitleMapForSpaceIds( [] ) );
	}

	/**
	 * Merges individual-space query results using the same overwrite semantics as the composer.
	 *
	 * @param int[] $spaceIds
	 * @param callable $lookup Callback that returns the title map for a space ID.
	 * @return array<int, string|null>
	 */
	private function mergeSpaceMaps( array $spaceIds, callable $lookup ): array {
		$map = [];
		foreach ( $spaceIds as $spaceId ) {
			$map = array_replace( $map, $lookup( $spaceId ) );
		}
		return $map;
	}
}
