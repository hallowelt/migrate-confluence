<?php

namespace HalloWelt\MigrateConfluence\Tests;

use DOMDocument;
use DOMXPath;
use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\DataBuckets;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Analyzer\ConfluenceAnalyzer;
use HalloWelt\MigrateConfluence\Analyzer\DataWriter\AnalyzerDirectDataWriter;
use HalloWelt\MigrateConfluence\Composer\ConfluenceComposer;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\ConfluenceExtractor;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\WikisConfig;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Yaml\Yaml;

class FullMigrationSingleSpaceTest extends TestCase {

	/** @var string */
	protected string $tempDir;

	/** @var string */
	protected string $dataDir;

	/** @var WorkspaceDB */
	protected WorkspaceDB $workspaceDB;

	/** @var MigrationConfig */
	protected MigrationConfig $migrationConfig;

	protected function setUp(): void {
		$this->dataDir = __DIR__ . '/data/FullMigration/SingleSource';

		$this->tempDir = dirname( __DIR__, 2 ) . '/.tmp/confluence-migration-test-' . uniqid();

		// Single source migration test
		mkdir( $this->tempDir, 0755, true );
		mkdir( $this->tempDir . '/single-source', 0755, true );
		mkdir( $this->tempDir . '/single-source/input', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace/content', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace/content/raw', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace/content/wikitext', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace/content/result', 0755, true );
		mkdir( $this->tempDir . '/single-source/workspace/content/result/images', 0755, true );

		$sourceFile = $this->dataDir . '/input/entities.xml';
		copy( $sourceFile, $this->tempDir . '/single-source/input/entities.xml' );
	}

	protected function tearDown(): void {
		$this->removeDirectory( $this->tempDir );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Analyzer\ConfluenceAnalyzer
	 * @covers \HalloWelt\MigrateConfluence\Extractor\ConfluenceExtractor
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy
	 * @covers \HalloWelt\MigrateConfluence\Composer\ConfluenceComposer
	 */
	public function testMigration(): void {
		$src = $this->tempDir . '/single-source/input';
		$dest = $this->tempDir . '/single-source/workspace';

		$workspace = new Workspace(
			new SplFileInfo( $this->tempDir . '/single-source/workspace' )
		);

		$output = new BufferedOutput();

		$configFile = $this->dataDir . '/config.yaml';
		$config = file_exists( $configFile ) ? Yaml::parseFile( $configFile ) : [];

		// Step 1: Analyze
		$this->runAnalyze(
			$src,
			$dest,
			$config,
			$output
		);

		$workspaceDB = WorkspaceDB::open( $dest, true );
		$pages = $workspaceDB->getPages();
		$this->assertCount( 7, $pages, "Analyze: Invalid number of pages found" );
		$blogPosts = $workspaceDB->getBlogPosts();
		$this->assertCount( 1, $blogPosts, "Analyze: Invalid number of blog_posts found" );

		$blogBodyContent = $workspaceDB->getBodyContentIdsForContentId( 10000001 );
		$this->assertCount( 1, $blogBodyContent, "Analyze: No bodyContent found for page id 20000003" );
		$blogBodyContentContent = $workspaceDB->getBodyContentIdsForContentId( 10000002 );
		$this->assertNotNull( $blogBodyContentContent, "Analyze: No bodyContent found for blog_post id 10000002" );

		// Step 2: Extract
		$this->runExtract(
			$src,
			$dest,
			$workspace,
			$config,
		);

		$pageTitle = $workspaceDB->getWikiPageTitleFromPageId( 10000030 );
		$this->assertEquals( 'CON:Create_Project_Page', $pageTitle );
		$blogPostTitle = $workspaceDB->getWikiBlogPostTitleFromBlogPostId( 10000002 );
		$this->assertEquals( 'Blog:CON/My_Blog_Post', $blogPostTitle );

		// Step 3: Convert
		$this->runConvert(
			$dest,
			$workspace,
			$config,
			$output
		);
		$conversionWarnings = $workspaceDB->getLogEntriesForStep( 'convert', 'warning' );
		$unconvertableWarnings = array_values( array_filter(
			$conversionWarnings,
			static fn ( array $entry ): bool => str_contains(
				$entry['text'],
				'Unconvertable RAW content for bodyContentId 20000030'
			)
		) );
		$this->assertSame(
			[],
			$unconvertableWarnings,
			implode( "\n", array_column( $unconvertableWarnings, 'text' ) )
		);

		$blogPostRevisions = $workspaceDB->getBlogPostRevisionsForBlogPostId( 10000002 );
		$this->assertEquals( '["20000003"]', $blogPostRevisions[0]['body_content_ids'] );

		// Step 4: Compose
		$this->runCompose(
			$dest,
			$workspace,
			$config,
			$output
		);

		// Step 5: Verify
		$expectedPagesFile = $this->dataDir . '/expected/result_pages.xml';
		$expectedPages = $this->extractPages( $expectedPagesFile );

		$resultRoot = $this->tempDir . '/single-source/workspace/result/full-migration-wiki/CON';
		$actualFile = $resultRoot . '/pages.xml';
		$this->assertFileExists( $actualFile );
		$actualPages = $this->extractPages( $actualFile );

		$this->assertSame(
			array_keys( $expectedPages ),
			array_keys( $actualPages ),
			'Page titles do not match'
		);

		foreach ( $expectedPages as $title => $expectedPageXml ) {
			$this->assertArrayHasKey( $title, $actualPages, "Missing page: $title" );
			$this->assertXmlStringEqualsXmlString(
				$expectedPageXml,
				$actualPages[$title],
				"Page content mismatch for: $title"
			);
		}

		// Verify default-pages.xml
		$expectedTemplatesFile = $this->dataDir . '/expected/result_default-pages.xml';
		$expectedTemplates = $this->extractPages( $expectedTemplatesFile );

		$actualTemplatesFile = $this->tempDir
			. '/single-source/workspace/result/full-migration-wiki/_shared/default-pages.xml';
		$this->assertFileExists( $actualTemplatesFile );
		$actualTemplates = $this->extractPages( $actualTemplatesFile );

		$this->assertSame(
			array_keys( $expectedTemplates ),
			array_keys( $actualTemplates ),
			'Template titles do not match'
		);

		// Verify templates.xml
		$expectedTemplatesFile = $this->dataDir . '/expected/result_templates.xml';
		$expectedTemplates = $this->extractPages( $expectedTemplatesFile );

		$actualTemplatesFile = $resultRoot . '/templates.xml';
		$this->assertFileExists( $actualTemplatesFile );
		$actualTemplates = $this->extractPages( $actualTemplatesFile );

		$this->assertSame(
			array_keys( $expectedTemplates ),
			array_keys( $actualTemplates ),
			'Template titles do not match'
		);

		foreach ( $expectedTemplates as $title => $expectedTemplateXml ) {
			$this->assertArrayHasKey( $title, $actualTemplates, "Missing template: $title" );
			$this->assertXmlStringEqualsXmlString(
				$expectedTemplateXml,
				$actualTemplates[$title],
				"Template content mismatch for: $title"
			);
		}

		// Verify page-talk.xml
		$expectedCommentsFile = $this->dataDir . '/expected/result_comments.xml';
		$expectedPageTalkPages = $this->extractPages( $expectedCommentsFile );

		$commentsDir = $resultRoot;
		$pageTalkFile = $commentsDir . '/page-talk.xml';
		$blogTalkFile = $commentsDir . '/blog-talk.xml';

		$this->assertFileExists( $pageTalkFile );
		$pageTalkPages = $this->extractPages( $pageTalkFile );

		$this->assertSame(
			array_keys( $expectedPageTalkPages ),
			array_keys( $pageTalkPages ),
			'Page talk titles do not match expected fixture'
		);

		foreach ( $expectedPageTalkPages as $title => $expectedCommentXml ) {
			$this->assertArrayHasKey( $title, $pageTalkPages, "Missing page talk page: $title" );
			$this->assertXmlStringEqualsXmlString(
				$expectedCommentXml,
				$pageTalkPages[$title],
				"Page talk content mismatch for: $title"
			);
		}

		// Verify blog-talk.xml
		$this->assertFileExists( $blogTalkFile );
		$blogTalkPages = $this->extractPages( $blogTalkFile );

		$this->assertCount( 1, $blogTalkPages, 'Expected exactly one blog talk page.' );
		$this->assertArrayHasKey(
			'Blog_Talk:CON/My_Blog_Post',
			$blogTalkPages,
			'Expected blog talk page was not generated.'
		);
		$this->assertStringContainsString(
			'cs-comments',
			$blogTalkPages['Blog_Talk:CON/My_Blog_Post'],
			'Expected cs-comments slot in blog talk page.'
		);

		// Verify manifest.json
		$manifestFile = $this->tempDir . '/single-source/workspace/result/manifest.json';
		$this->assertFileExists( $manifestFile );
		$manifest = json_decode( file_get_contents( $manifestFile ), true );
		$this->assertSame( 'confluence', $manifest['source_system'] );
		$this->assertCount( 1, $manifest['target']['wikis'] );
		$this->assertSame( 'full-migration-wiki', $manifest['target']['wikis'][0]['sfr'] );
		$this->assertFileExists( $this->tempDir . '/single-source/workspace/result/_config/users.xml' );
		$this->assertFileDoesNotExist( $this->tempDir . '/single-source/workspace/result/users.xml' );
		$this->assertContains(
			'php /app/bluespice/w/extensions/BlueSpiceNamespaceManager/maintenance/'
				. 'ImportNamespaces.php --json ./result/full-migration-wiki/_config/namespaces.json',
			$manifest['target']['wikis'][0]['scripts']
		);

		// THRD is mapped to NS_MAIN and must be
		// excluded; CON and SECOND get sequential IDs starting at 3000, each followed by
		// its corresponding talk namespace at ID + 1.
		$namespaceConfigFile = $this->tempDir
			. '/single-source/workspace/result/full-migration-wiki/_config/namespaces.json';
		$this->assertFileExists( $namespaceConfigFile );
		$namespaceConfig = json_decode( file_get_contents( $namespaceConfigFile ), true );
		$this->assertSame(
			[
				'3000' => [
					'name' => 'CON',
					'subpages' => true,
					'content' => true,
					'pagetemplates' => true,
					'visualeditor' => true,
					'smw' => true,
					'commentstreams' => true,
				],
				'3001' => [
					'name' => 'CON_talk',
					'subpages' => true,
					'content' => false,
					'pagetemplates' => false,
					'visualeditor' => false,
					'smw' => false,
					'commentstreams' => false,
				],
				'3002' => [
					'name' => 'SECOND',
					'subpages' => true,
					'content' => true,
					'pagetemplates' => true,
					'visualeditor' => true,
					'smw' => true,
					'commentstreams' => true,
				],
				'3003' => [
					'name' => 'SECOND_talk',
					'subpages' => true,
					'content' => false,
					'pagetemplates' => false,
					'visualeditor' => false,
					'smw' => false,
					'commentstreams' => false,
				],
			],
			$namespaceConfig
		);
	}

	/**
	 * @param string $src
	 * @param string $dest
	 * @param array $config
	 * @param BufferedOutput $output
	 *
	 * @return void
	 */
	protected function runAnalyze(
		string $src,
		string $dest,
		array $config,
		BufferedOutput $output,
	): void {
		$dbPath = $dest . '/workspace.sqlite';
		$workspaceDB = file_exists( $dbPath ) ? WorkspaceDB::open( $dest ) : WorkspaceDB::create( $dest );

		$writer = new AnalyzerDirectDataWriter( $workspaceDB );

		if ( isset( $config['config'] ) ) {
			$migrationConfig = new MigrationConfig( $config['config'] );
		} else {
			$migrationConfig = new MigrationConfig( [] );
		}

		$this->seedWikisConfigForTestSources( $workspaceDB, $config );

		$analyzer = new ConfluenceAnalyzer( $writer, $output, $migrationConfig, new WikisConfig( $workspaceDB ) );
		$analyzer->analyze( new SplFileInfo( $src . '/entities.xml' ) );

		$this->seedWikisConfigForAnalyzedSpaces( $workspaceDB, $config );
	}

	/**
	 * Seed the wiki configuration required while the analyzer creates spaces.
	 *
	 * @param WorkspaceDB $workspaceDB
	 * @param array $config
	 * @return void
	 */
	protected function seedWikisConfigForTestSources( WorkspaceDB $workspaceDB, array $config ): void {
		$spacePrefixes = [
			'CON' => 'CON',
			'SEC' => 'SECOND',
			'THRD' => '',
			'ALPHA' => 'ALPHA',
			'BETA' => 'BETA',
			'GAMMA' => 'GAMMA',
		];
		if ( isset( $config['config']['space-prefix'] ) && is_array( $config['config']['space-prefix'] ) ) {
			foreach ( $config['config']['space-prefix'] as $spaceKey => $prefix ) {
				$spacePrefixes[$spaceKey] = trim( (string)$prefix, ':' );
			}
		}

		foreach ( $spacePrefixes as $spaceKey => $namespace ) {
			$workspaceDB->addWikisConfig( $spaceKey, 'full-migration-wiki', $namespace, '' );
		}
	}

	/**
	 * Ensure WikisConfig is available for all analyzed spaces in full-migration tests.
	 * Namespace mapping comes from config.space-prefix (if present), otherwise space key.
	 * All spaces are assigned to one wiki to keep cross-space links as same-wiki links.
	 *
	 * @param WorkspaceDB $workspaceDB
	 * @param array $config
	 * @return void
	 */
	protected function seedWikisConfigForAnalyzedSpaces( WorkspaceDB $workspaceDB, array $config ): void {
		$spacePrefixMap = [];
		if ( isset( $config['config']['space-prefix'] ) && is_array( $config['config']['space-prefix'] ) ) {
			$spacePrefixMap = $config['config']['space-prefix'];
		}

		foreach ( $workspaceDB->getSpaces() as $space ) {
			$spaceKey = isset( $space['space_key'] ) ? (string)$space['space_key'] : '';
			if ( $spaceKey === '' ) {
				$namespace = '';
			} elseif ( isset( $spacePrefixMap[$spaceKey] ) ) {
				$namespace = trim( (string)$spacePrefixMap[$spaceKey], ':' );
			} else {
				$namespace = $spaceKey;
			}

			$workspaceDB->addWikisConfig( $spaceKey, 'full-migration-wiki', $namespace, '' );
		}
	}

	/**
	 * @param string $src
	 * @param string $dest
	 * @param Workspace $workspace
	 * @param array $config
	 *
	 * @return void
	 */
	protected function runExtract(
		string $src,
		string $dest,
		Workspace $workspace,
		array $config
	): void {
		$buckets = new DataBuckets( [] );

		$extractor = new ConfluenceExtractor( $config, $workspace, $buckets );
		$extractor->setDestinationPath( $dest );
		$extractor->extract( new SplFileInfo( $src . '/entities.xml' ) );
	}

	/**
	 * @param string $dest
	 * @param Workspace $workspace
	 * @param array $config
	 * @param BufferedOutput $output
	 *
	 * @return void
	 */
	protected function runConvert(
		string $dest,
		Workspace $workspace,
		array $config,
		BufferedOutput $output,
	): void {
		$dbPath = $dest . '/workspace.sqlite';

		$workspaceDB = file_exists( $dbPath )
			? WorkspaceDB::open( $dest )
			: WorkspaceDB::create( $dest );
		Log::setDatabaseHandler( $workspaceDB );
		Log::setStep( 'convert' );

		try {
			$writer = new ConverterDirectDataWriter( $workspaceDB );

			$rawFiles = glob( $dest . '/content/raw/*.mraw' );
			foreach ( $rawFiles as $rawFilePath ) {
				$converter = new ConfluenceConverterBlueSpiceGalaxy( $config, $workspace );
				$converter->setDataWriter( $writer );
				$converter->setDestinationPath( $dest );

				$wikiText = $converter->convert( new SplFileInfo( $rawFilePath ) );

				$id = basename( $rawFilePath, '.mraw' );
				file_put_contents( $dest . '/content/wikitext/' . $id . '.wiki', $wikiText );
			}

			$this->ensureAllReferencedBodyContentsHaveWikiFiles( $dest );
		} finally {
			Log::setDatabaseHandler( null );
			Log::setStep( '' );
		}
	}

	/**
	 * Ensure compose can load converted content for every referenced body content ID.
	 * Some fixtures contain references without extractable raw source; in tests we
	 * create empty placeholders so compose can proceed deterministically.
	 *
	 * @param string $dest
	 *
	 * @return void
	 */
	protected function ensureAllReferencedBodyContentsHaveWikiFiles( string $dest ): void {
		$workspaceDB = WorkspaceDB::open( $dest );

		$entities = array_merge(
			$workspaceDB->getPages(),
			$workspaceDB->getBlogPosts(),
			$workspaceDB->getSpaceDescriptions(),
			$workspaceDB->getPageTemplates(),
			$workspaceDB->getComments()
		);

		foreach ( $entities as $entity ) {
			if ( !isset( $entity['body_content_ids'] ) ) {
				continue;
			}

			$bodyContentIds = json_decode( (string)$entity['body_content_ids'], true );
			if ( !is_array( $bodyContentIds ) ) {
				continue;
			}

			foreach ( $bodyContentIds as $bodyContentId ) {
				if ( $bodyContentId === '' ) {
					continue;
				}

				$wikiFile = $dest . '/content/wikitext/' . $bodyContentId . '.wiki';
				if ( file_exists( $wikiFile ) ) {
					continue;
				}

				file_put_contents( $wikiFile, '' );
			}
		}
	}

	/**
	 * @param string $dest
	 * @param Workspace $workspace
	 * @param array $config
	 * @param BufferedOutput $output
	 *
	 * @return void
	 */
	protected function runCompose(
		string $dest,
		Workspace $workspace,
		array $config,
		BufferedOutput $output,
	): void {
		$buckets = new DataBuckets( [] );

		$composer = new ConfluenceComposer( $config, $workspace, $buckets );
		$composer->setOutput( $output );
		$composer->setDestinationPath( $dest );

		$builder = new Builder();
		$composer->buildXML( $builder );
	}

	/**
	 * @param string $xmlFile
	 *
	 * @return array title => page XML string, sorted by title
	 */
	protected function extractPages( string $xmlFile ): array {
		$dom = new DOMDocument();
		$dom->load( $xmlFile );
		$xpath = new DOMXPath( $dom );

		$pages = [];
		foreach ( $xpath->query( '//page' ) as $pageNode ) {
			$titleNodes = $xpath->query( 'title', $pageNode );
			$title = $titleNodes->item( 0 )->textContent;

			$pages[$title] = $dom->saveXML( $pageNode );
		}
		ksort( $pages );

		return $pages;
	}

	/**
	 * @param string $dir
	 */
	protected function removeDirectory( string $dir ): void {
		if ( !is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getRealPath() );
			} else {
				unlink( $item->getRealPath() );
			}
		}
		rmdir( $dir );
	}
}
