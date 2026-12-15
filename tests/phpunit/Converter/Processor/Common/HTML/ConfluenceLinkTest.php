<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\HTML;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ConfluenceLink;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class ConfluenceLinkTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ConfluenceLink::process
	 */
	public function testResolvesPageAttachmentBlogPostAndUserLinks(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$pageId = $this->findPageId( $workspaceDB, 42, 'SomePage' );
		$blogPostId = $this->findBlogPostId( $workspaceDB, 'Some Blog Post' );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			42,
			'SomePage',
			new MigrationConfig( [
				'confluence-self-link-base-urls' => [ 'https://confluence.example.test/wiki' ],
			] )
		);
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root>'
			. '<a href="https://confluence.example.test/wiki/pages/viewpage.action?pageId='
			. $pageId . '#details">Page</a>'
			. '<a href="https://confluence.example.test/wiki/download/attachments/'
			. $pageId . '/SomeImage.png">Attachment</a>'
			. '<a href="https://confluence.example.test/wiki/spaces/ABC/blog/'
			. $blogPostId . '/some-blog-post">Blog post</a>'
			. '<a href="/users/viewuserprofile.action?userKey=abc123">User</a>'
			. '<a href="https://external.example.test/docs">External</a>'
			. '</root>'
		);

		( new ConfluenceLink( $context ) )->process( $dom );

		$links = $dom->getElementsByTagName( 'a' );
		$this->assertCount( 1, $links );
		$this->assertSame( 'https://external.example.test/docs', $links->item( 0 )->getAttribute( 'href' ) );
		$output = $context->placeholderManager->replacePlaceholders( $dom->documentElement->textContent );
		$this->assertStringContainsString( '[[ABC:SomePage#details|Page]]', $output );
		$this->assertStringContainsString( '[[Media:ABC_SomePage-SomeImage.png|Attachment]]', $output );
		$this->assertStringContainsString( '[[Blog:ABC/Some_Blog_Post|Blog post]]', $output );
		$this->assertStringContainsString( '[[User:Alice|User]]', $output );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ConfluenceLink::process
	 */
	public function testPreservesAndMarksUnresolvedSelfLinks(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() ),
			42,
			'SomePage',
			new MigrationConfig( [
				'confluence-self-link-base-urls' => [ 'https://confluence.example.test/wiki' ],
			] )
		);
		$href = 'https://confluence.example.test/wiki/pages/viewpage.action?pageId=999999999';
		$dom = new DOMDocument();
		$dom->loadXML( '<root><a href="' . $href . '">Unresolved</a></root>' );

		( new ConfluenceLink( $context ) )->process( $dom );

		$this->assertSame( $href, $dom->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' ) );
		$this->assertStringContainsString( '[[Category:Broken_link]]', $dom->documentElement->textContent );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\LinkResolver::resolveUrl
	 */
	public function testResolvesCommentIdToMigratedCommentTitle(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$workspaceDB->addPage(
			100,
			1,
			'My Page',
			'my page',
			'MKT:My_Page',
			'current',
			'20240301000000',
			'',
			'1',
			-1,
			-1,
			[],
			[],
			[],
			[]
		);
		$workspaceDB->addComment(
			200,
			100,
			'Page',
			'current',
			'abc123',
			[ 300 ],
			'20240302000000',
			'20240303000000',
			[ 'parent' => 10 ],
			[ 'contentProperties' => [ 20 ] ]
		);
		$workspaceDB->addPageComment( 200, 100, 'Talk:MKT:My_Page' );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			1,
			'My Page',
			new MigrationConfig( [
				'confluence-self-link-base-urls' => [ 'https://confluence.example.test' ],
			] )
		);

		$this->assertSame(
			'Talk:MKT:My_Page',
			$context->linkResolver->resolveUrl(
				'https://confluence.example.test/pages/viewpage.action?commentId=200'
			)
		);
	}

	private function findPageId( WorkspaceDB $workspaceDB, int $spaceId, string $title ): int {
		foreach ( $workspaceDB->getPages() as $page ) {
			if ( (int)$page['space_id'] === $spaceId && $page['confluence_title'] === $title ) {
				return (int)$page['page_id'];
			}
		}

		$this->fail( "Could not find page '$title' in space $spaceId" );
	}

	private function findBlogPostId( WorkspaceDB $workspaceDB, string $title ): int {
		foreach ( $workspaceDB->getBlogPosts() as $blogPost ) {
			if ( $blogPost['confluence_title'] === $title ) {
				return (int)$blogPost['page_id'];
			}
		}

		$this->fail( "Could not find blog post '$title'" );
	}
}
