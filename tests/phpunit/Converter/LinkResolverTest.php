<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class LinkResolverTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\LinkResolver::resolvePageId
	 * @covers \HalloWelt\MigrateConfluence\Converter\LinkResolver::resolveUrl
	 */
	public function testResolvesPageIdAndConfiguredConfluenceUrl(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$pageId = $this->findPageId( $workspaceDB, 23, 'Page Title3' );
		$dataLookup = new DBConversionDataLookup( $workspaceDB );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			42,
			'SomePage',
			new MigrationConfig( [
				'confluence-base-urls' => [ 'https://confluence.example.test/wiki' ],
			] )
		);

		$this->assertSame( 'DEVOPS:Page_Title3', $context->linkResolver->resolvePageId( $pageId ) );
		$this->assertSame(
			'DEVOPS:Page_Title3#installation',
			$context->linkResolver->resolveUrl(
				'https://confluence.example.test/wiki/pages/viewpage.action?pageId=' . $pageId . '#installation'
			)
		);
		$externalUrl = 'https://external.example.test/pages/viewpage.action?pageId=' . $pageId;
		$this->assertNull( $context->linkResolver->resolveUrl( $externalUrl ) );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\LinkResolver::resolveUrl
	 */
	public function testResolvesConfluenceUsernameUrlsThroughAnalyzerUsermap(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$workspaceDB->addUser( 'confluence-user-key', 'WikiAccount', '', [], 'confluence-name' );
		$workspaceDB->addUser( 'ambiguous-key-1', 'WikiAccountA', '', [], 'ambiguous-name' );
		$workspaceDB->addUser( 'ambiguous-key-2', 'WikiAccountB', '', [], 'ambiguous-name' );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			42,
			'SomePage',
			new MigrationConfig( [
				'confluence-base-urls' => [ 'https://confluence.example.test' ],
			] )
		);

		$this->assertSame(
			'User:WikiAccount',
			$context->linkResolver->resolveUrl( 'https://confluence.example.test/display/~CONFLUENCE-NAME' )
		);
		$this->assertSame(
			'User:WikiAccount',
			$context->linkResolver->resolveUrl(
				'https://confluence.example.test/users/viewuserprofile.action?username=Confluence-Name'
			)
		);
		$this->assertSame(
			'User:ambiguous-name',
			$context->linkResolver->resolveUrl(
				'https://confluence.example.test/display/~ambiguous-name'
			)
		);
	}

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param int $spaceId
	 * @param string $confluenceTitle
	 * @return int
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
