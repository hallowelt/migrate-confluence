<?php

namespace HalloWelt\MigrateConfluence\Tests\Composer\Processor;

use DOMDocument;
use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\Processor\Pages;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;
use HalloWelt\MigrateConfluence\Utility\ComposerSkipHelper;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Console\Output\Output;

class PagesTest extends TestCase {

	/** @var string */
	private $tmpDir = '';

	protected function setUp(): void {
		parent::setUp();
		$this->tmpDir = sys_get_temp_dir() . '/migrate-confluence-pages-test-' . uniqid( '', true );
		mkdir( $this->tmpDir . '/workspace/content/wikitext', 0755, true );
		mkdir( $this->tmpDir . '/result', 0755, true );
	}

	protected function tearDown(): void {
		$this->deleteDir( $this->tmpDir );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\Pages::addSpaceDescriptionToMainPage
	 */
	public function testAddSpaceDescriptionUsesNewestRevisionNotNewerThanPageRevision() {
		$builder = $this->createMock( Builder::class );
		$dataLookup = $this->createMock( DBComposerDataLookup::class );
		$workspace = $this->createMock( Workspace::class );
		$migrationConfig = $this->createMock( MigrationConfig::class );

		$migrationConfig->method( 'getComposerPagePerXmlLimit' )
			->willReturn( 0 );

		$workspace->expects( $this->once() )
			->method( 'getConvertedContent' )
			->with( 200 )
			->willReturn( 'Valid description revision' );

		$composerDeploymentInfo = new ComposerDeploymentInfo();
		$skipHelper = new ComposerSkipHelper( $dataLookup, $migrationConfig );

		$processor = new Pages(
			$builder,
			$dataLookup,
			$workspace,
			$this->makeOutput(),
			$this->tmpDir,
			$migrationConfig,
			$composerDeploymentInfo,
			$skipHelper
		);

		$spaceDescriptionRevisions = [
			[
				'revision_timestamp' => '20240101000000',
				'body_content_ids' => json_encode( [ 100 ] ),
			],
			[
				'revision_timestamp' => '20230101000000',
				'body_content_ids' => json_encode( [ 200 ] ),
			],
		];

		$method = new ReflectionMethod( Pages::class, 'addSpaceDescriptionToMainPage' );

		$result = $method->invoke(
			$processor,
			42,
			42,
			'20231201000000',
			$spaceDescriptionRevisions
		);

		$this->assertStringContainsString( 'Valid description revision', $result );
		$this->assertStringContainsString( 'space-description', $result );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\Pages::addContentPages
	 */
	public function testHomepageNewestRevisionGetsEmptyTimestamp() {
		$builder = $this->createMock( Builder::class );
		$dataLookup = $this->createMock( DBComposerDataLookup::class );
		$workspace = $this->createMock( Workspace::class );
		$migrationConfig = $this->createMock( MigrationConfig::class );

		$migrationConfig->method( 'getComposerPagePerXmlLimit' )->willReturn( 0 );
		$migrationConfig->method( 'getComposerSkipNamespaces' )->willReturn( [] );
		$migrationConfig->method( 'getComposerSkipTitles' )->willReturn( [] );
		$migrationConfig->method( 'getAddUserinfo' )->willReturn( false );
		$migrationConfig->method( 'getAddPageConstraints' )->willReturn( true );

		$dataLookup->method( 'isPageInvalid' )->willReturn( false );
		$dataLookup->method( 'getPageIdWikiPageTitleMap' )->willReturn( [ 1 => 'Homepage' ] );
		$dataLookup->method( 'getSpaceIdForPageId' )->willReturn( 10 );
		$dataLookup->method( 'getSpaceHomepageIdForSpaceId' )->willReturn( 1 );
		$dataLookup->method( 'getSpaceDescriptionRevisionsForSpaceId' )->willReturn( [] );
		$dataLookup->method( 'getPageRevisionsForPageId' )->willReturn( [
			[
				'revision_timestamp' => '20230101000000',
				'body_content_ids' => json_encode( [ 1 ] ),
				'last_modifier' => '',
			],
			[
				'revision_timestamp' => '20240101000000',
				'body_content_ids' => json_encode( [ 2 ] ),
				'last_modifier' => '',
			],
		] );

		$workspace->method( 'getConvertedContent' )->willReturn( 'content' );

		$builder->method( 'createCustomPageElement' )->willReturnCallback(
			static fn ( string $name ) => ( new DOMDocument() )->createElement( $name )
		);
		$constraintElements = [];
		$builder->method( 'addCustomPageElement' )->willReturnCallback(
			static function ( $title, $element ) use ( &$constraintElements ) {
				$constraintElements[$title] = $element;
			}
		);

		$recordedTimestamps = [];
		$builder->method( 'addRevision' )->willReturnCallback(
			static function ( $title, $text, $timestamp ) use ( &$recordedTimestamps ) {
				$recordedTimestamps[] = $timestamp;
			}
		);

		$composerDeploymentInfo = new ComposerDeploymentInfo();
		$skipHelper = new ComposerSkipHelper( $dataLookup, $migrationConfig );

		$processor = new Pages(
			$builder,
			$dataLookup,
			$workspace,
			$this->makeOutput(),
			$this->tmpDir,
			$migrationConfig,
			$composerDeploymentInfo,
			$skipHelper
		);

		$processor->execute();

		$this->assertSame( [ '20230101000000', '' ], $recordedTimestamps );
		// No stored constraints for the page: it must not become world-accessible
		$this->assertCount( 1, $constraintElements );
		$element = reset( $constraintElements );
		$this->assertSame( 'read_and_edit', $element->getAttribute( 'type' ) );
		$this->assertSame( '0', $element->getAttribute( 'inherit' ) );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::registerPageConstraints
	 */
	public function testNoConstraintsElementIfDisabled() {
		$builder = $this->createMock( Builder::class );
		$dataLookup = $this->createMock( DBComposerDataLookup::class );
		$workspace = $this->createMock( Workspace::class );
		$migrationConfig = $this->createMock( MigrationConfig::class );

		$migrationConfig->method( 'getComposerPagePerXmlLimit' )->willReturn( 0 );
		$migrationConfig->method( 'getComposerSkipNamespaces' )->willReturn( [] );
		$migrationConfig->method( 'getComposerSkipTitles' )->willReturn( [] );
		$migrationConfig->method( 'getAddUserinfo' )->willReturn( false );
		$migrationConfig->method( 'getAddPageConstraints' )->willReturn( false );

		$dataLookup->method( 'isPageInvalid' )->willReturn( false );
		$dataLookup->method( 'getPageIdWikiPageTitleMap' )->willReturn( [ 1 => 'Homepage' ] );
		$dataLookup->method( 'getSpaceIdForPageId' )->willReturn( 10 );
		$dataLookup->method( 'getSpaceHomepageIdForSpaceId' )->willReturn( 1 );
		$dataLookup->method( 'getSpaceDescriptionRevisionsForSpaceId' )->willReturn( [] );
		$dataLookup->method( 'getPageRevisionsForPageId' )->willReturn( [
			[
				'revision_timestamp' => '20230101000000',
				'body_content_ids' => json_encode( [ 1 ] ),
				'last_modifier' => '',
			],
			[
				'revision_timestamp' => '20240101000000',
				'body_content_ids' => json_encode( [ 2 ] ),
				'last_modifier' => '',
			],
		] );

		$workspace->method( 'getConvertedContent' )->willReturn( 'content' );

		$builder->method( 'createCustomPageElement' )->willReturnCallback(
			static fn ( string $name ) => ( new DOMDocument() )->createElement( $name )
		);
		$constraintElements = [];
		$builder->method( 'addCustomPageElement' )->willReturnCallback(
			static function ( $title, $element ) use ( &$constraintElements ) {
				$constraintElements[$title] = $element;
			}
		);

		$recordedTimestamps = [];
		$builder->method( 'addRevision' )->willReturnCallback(
			static function ( $title, $text, $timestamp ) use ( &$recordedTimestamps ) {
				$recordedTimestamps[] = $timestamp;
			}
		);

		$composerDeploymentInfo = new ComposerDeploymentInfo();
		$skipHelper = new ComposerSkipHelper( $dataLookup, $migrationConfig );

		$processor = new Pages(
			$builder,
			$dataLookup,
			$workspace,
			$this->makeOutput(),
			$this->tmpDir,
			$migrationConfig,
			$composerDeploymentInfo,
			$skipHelper
		);

		$processor->execute();

		$this->assertSame( [], $constraintElements );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\Pages::buildHierarchy
	 */
	public function testEmitsPageHierarchyBlocksForGalaxy() {
		$builder = new Builder();
		$dataLookup = $this->createMock( DBComposerDataLookup::class );
		$workspace = $this->createMock( Workspace::class );
		$migrationConfig = $this->createMock( MigrationConfig::class );

		$migrationConfig->method( 'getHierarchyMethod' )->willReturn( 'page-hierarchies' );
		$migrationConfig->method( 'getComposerSkipNamespaces' )->willReturn( [] );
		$migrationConfig->method( 'getComposerSkipTitles' )->willReturn( [] );
		$migrationConfig->method( 'getAddUserinfo' )->willReturn( false );

		$page = static fn ( int $id, string $title, int $parent, int $position ): array => [
			'page_id' => $id, 'wiki_title' => $title, 'confluence_title' => $title,
			'parent_page_id' => $parent, 'position' => $position,
		];
		$dataLookup->method( 'isPageInvalid' )->willReturn( false );
		$dataLookup->method( 'getPageIdWikiPageTitleMap' )
			->willReturn( [ 1 => 'Root', 2 => 'Child B', 3 => 'Child C' ] );
		$dataLookup->method( 'getPagesForSidebar' )->willReturn( [
			$page( 1, 'Root', -1, 0 ), $page( 2, 'Child B', 1, 5 ), $page( 3, 'Child C', 1, 2 ),
		] );
		$dataLookup->method( 'getSpaceIdForPageId' )->willReturn( 10 );
		$dataLookup->method( 'getSpaceHomepageIdForSpaceId' )->willReturn( null );
		$dataLookup->method( 'getSpaceDescriptionRevisionsForSpaceId' )->willReturn( [] );
		$dataLookup->method( 'getPageRevisionsForPageId' )->willReturn( [ [
			'revision_timestamp' => '20230101000000',
			'body_content_ids' => json_encode( [ 1 ] ),
			'last_modifier' => '',
		] ] );
		$workspace->method( 'getConvertedContent' )->willReturn( 'content' );

		$processor = new Pages(
			$builder, $dataLookup, $workspace, $this->makeOutput(), $this->tmpDir,
			$migrationConfig, new ComposerDeploymentInfo(),
			new ComposerSkipHelper( $dataLookup, $migrationConfig )
		);
		$processor->execute();

		$xml = simplexml_load_file( $this->tmpDir . '/result/pages.xml' );
		$blocks = [];
		foreach ( $xml->page as $pageEl ) {
			$block = $pageEl->pagehierarchy;
			$blocks[(string)$pageEl->title] = [
				(string)$block['order'], isset( $block->parent ) ? (string)$block->parent['title'] : null,
			];
			$this->assertSame( 'pagehierarchy', $pageEl->children()[1]->getName() );
		}

		$this->assertEquals( [
			'Root' => [ '0', null ],
			'Child C' => [ '0', 'Root' ],
			'Child B' => [ '1', 'Root' ],
		], $blocks );
	}

	/** @return Output */
	private function makeOutput(): Output {
		return new class extends Output {
			public function doWrite( string $message, bool $newline ): void {
			}
		};
	}

	/**
	 * @param string $dir
	 * @return void
	 */
	private function deleteDir( string $dir ): void {
		if ( $dir === '' || !is_dir( $dir ) ) {
			return;
		}

		$items = scandir( $dir );
		if ( $items === false ) {
			return;
		}

		foreach ( $items as $item ) {
			if ( $item === '.' || $item === '..' ) {
				continue;
			}

			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				$this->deleteDir( $path );
				continue;
			}

			unlink( $path );
		}

		rmdir( $dir );
	}
}
