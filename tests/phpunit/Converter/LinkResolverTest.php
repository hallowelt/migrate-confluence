<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use PHPUnit\Framework\TestCase;

class LinkResolverTest extends TestCase {

	public function testResolvesPageIdAndConfiguredConfluenceUrl(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$pageId = $this->findPageId( $workspaceDB, 23, 'Page Title3' );
		$dataLookup = new DBConversionDataLookup( $workspaceDB );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			42,
			'SomePage',
			new MigrationConfig( [
				'confluence-self-link-base-urls' => [ 'https://confluence.example.test/wiki' ],
			] )
		);

		$this->assertSame( 'DEVOPS:Page_Title3', $context->linkResolver->resolvePageId( $pageId ) );
		$this->assertSame(
			'DEVOPS:Page_Title3#installation',
			$context->linkResolver->resolveUrl(
				'https://confluence.example.test/wiki/pages/viewpage.action?pageId=' . $pageId . '#installation'
			)
		);
		$this->assertNull(
			$context->linkResolver->resolveUrl( 'https://external.example.test/pages/viewpage.action?pageId=' . $pageId )
		);
	}

	/**
	 * @param \HalloWelt\MigrateConfluence\Database\WorkspaceDB $workspaceDB
	 */
	private function findPageId( $workspaceDB, int $spaceId, string $confluenceTitle ): int {
		foreach ( $workspaceDB->getPages() as $page ) {
			if ( (int)$page['space_id'] === $spaceId && $page['confluence_title'] === $confluenceTitle ) {
				return (int)$page['page_id'];
			}
		}

		$this->fail( "Could not find page '$confluenceTitle' in space $spaceId" );
	}
}
