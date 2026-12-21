<?php

namespace HalloWelt\MigrateConfluence\Tests\Composer\Processor;

use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Composer\Processor\FileProcessorBase;
use HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase;
use HalloWelt\MigrateConfluence\Composer\Processor\Users;
use HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageStorageTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\FileExtensionsImportTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\ManifestTrait;
use HalloWelt\MigrateConfluence\Composer\Traits\NamespaceImportTrait;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\Output;

class ContentInstallPackageStorageTest extends TestCase {

	private string $tempDir;

	protected function setUp(): void {
		parent::setUp();
		$this->tempDir = dirname( __DIR__, 4 ) . '/.tmp/content-install-storage-' . uniqid();
		mkdir( $this->tempDir, 0755, true );
	}

	protected function tearDown(): void {
		$this->removeDirectory( $this->tempDir );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Utility\MigrationConfig::getUseContentInstallPackage
	 */
	public function testContentInstallPackageIsDisabledByDefault(): void {
		$this->assertFalse( ( new MigrationConfig( [] ) )->getUseContentInstallPackage() );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::writeOutputFile
	 */
	public function testUnsplitPackageOutputHasNamespaceButNoNumericSuffix(): void {
		$paths = [];
		$builder = $this->createMock( Builder::class );
		$builder->expects( $this->once() )->method( 'addRevision' );
		$builder->method( 'buildAndSave' )->willReturnCallback(
			function ( string $path ) use ( &$paths ): void {
				$this->assertNotFalse( file_put_contents( $path, '' ) );
				$paths[] = $path;
			}
		);

		$processor = $this->createProcessor( $builder, 100 );
		$processor->execute( 1 );

		$this->assertSame(
			[ $this->tempDir . '/result/wikis/marketing/pages-Marketing.xml' ],
			$paths
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::addRevision
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::writeOutputFile
	 */
	public function testSplitPackageOutputUsesNumbersOnlyForSplitFiles(): void {
		$paths = [];
		$builder = $this->createMock( Builder::class );
		$builder->expects( $this->exactly( 2 ) )->method( 'addRevision' );
		$builder->method( 'buildAndSave' )->willReturnCallback(
			function ( string $path ) use ( &$paths ): void {
				$this->assertNotFalse( file_put_contents( $path, '' ) );
				$paths[] = $path;
			}
		);

		$processor = $this->createProcessor( $builder, 1 );
		$processor->execute( 2 );

		$this->assertSame( [
			$this->tempDir . '/result/wikis/marketing/pages-Marketing-00000001.xml',
			$this->tempDir . '/result/wikis/marketing/pages-Marketing-00000002.xml',
		], $paths );
		$this->assertSame( $paths, glob( $this->tempDir . '/result/wikis/marketing/*.xml' ) );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::writeOutputFile
	 */
	public function testInvalidPackageOutputIsStoredInTheInvalidDirectory(): void {
		$paths = [];
		$builder = $this->createMock( Builder::class );
		$builder->method( 'buildAndSave' )->willReturnCallback(
			static function ( string $path ) use ( &$paths ): void {
				$paths[] = $path;
			}
		);
		$config = new MigrationConfig( [ 'use-content-install-package' => true ] );

		$processor = new class(
			$builder, $this->makeOutput(), $this->tempDir, $config
		) extends ProcessorBase {
			/** @inheritDoc */
			public function execute(): void {
				$this->addRevision( 'Invalid page', 'Content' );
				$this->writeOutputFile();
			}

			/** @inheritDoc */
			protected function getOutputName(): string {
				return 'invalid-contents';
			}
		};
		$processor->setSubDir( 'wikis/marketing/_namespace/Marketing' );
		$processor->execute();

		$this->assertSame(
			[ $this->tempDir . '/result/wikis/marketing/_invalid/Marketing/invalid-contents-Marketing.xml' ],
			$paths
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\FileProcessorBase::getUploadPath
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\FileProcessorBase::getRelativeFilePath
	 */
	public function testPackageFilePathsAreRelativeToTheWikiImportRoot(): void {
		$config = new MigrationConfig( [ 'use-content-install-package' => true ] );
		$processor = new class(
			$this->createMock( DBComposerDataLookup::class ),
			$this->createMock( Workspace::class ),
			$this->makeOutput(),
			$this->tempDir,
			$config
		) extends FileProcessorBase {
			/** @inheritDoc */
			public function execute(): void {
			}

			/** Returns the configured upload path for assertions. */
			public function getUploadPathForTest(): string {
				return $this->getUploadPath();
			}

			/** Returns a package-relative binary path for assertions. */
			public function getRelativeFilePathForTest( string $filePath ): string {
				return $this->getRelativeFilePath( $filePath );
			}

			/** @inheritDoc */
			protected function getOutputName(): string {
				return 'files';
			}
		};
		$processor->setSubDir( 'wikis/marketing/_namespace/Marketing' );

		$this->assertSame(
			'result/wikis/marketing/images-Marketing',
			$processor->getUploadPathForTest()
		);
		$this->assertSame(
			'./images-Marketing/20240301000000-Roadmap.png',
			$processor->getRelativeFilePathForTest(
				'result/wikis/marketing/images-Marketing/20240301000000-Roadmap.png'
			)
		);
		$processor->setSubDir( 'wikis/marketing/_namespace/Finance' );
		$this->assertSame(
			'result/wikis/marketing/images-Finance',
			$processor->getUploadPathForTest()
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\NamespaceImportTrait::writeNamespaceImportConfig
	 */
	public function testPackageNamespaceConfigIsStoredUnderTheWikiDirectory(): void {
		$writer = new class( $this->tempDir ) {
			use NamespaceImportTrait;

			private string $dest;

			private MigrationConfig $migrationConfig;

			public function __construct( string $dest ) {
				$this->dest = $dest;
				$this->migrationConfig = new MigrationConfig( [ 'use-content-install-package' => true ] );
			}

			/** Writes a namespace import configuration for assertions. */
			public function write( ComposerDeploymentInfo $deploymentInfo, string $wikiName ): void {
				$this->writeNamespaceImportConfig( $deploymentInfo, $wikiName );
			}

			/** Creates the metadata directory for the requested wiki. */
			private function ensureDeploymentInfoPath( string $subDir ): string {
				$path = $this->dest . '/result/' . $subDir;
				mkdir( $path, 0755, true );
				return $path;
			}
		};
		$deploymentInfo = new ComposerDeploymentInfo();
		$deploymentInfo->addNamespace( 'Marketing' );

		$writer->write( $deploymentInfo, 'marketing' );

		$this->assertFileExists(
			$this->tempDir . '/result/wikis/marketing/_config/namespaces.json'
		);
		$this->assertFileDoesNotExist( $this->tempDir . '/result/wikis/marketing/_config_namespaces.json' );
	}

	/** @covers \HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageStorageTrait */
	public function testPackageInstanceMetadataIsWrittenForEachWiki(): void {
		$writer = new class( $this->tempDir ) {
			use ContentInstallPackageStorageTrait;

			private string $dest;

			public function __construct( string $dest ) {
				$this->dest = $dest;
			}

			/** Writes wiki metadata for assertions. */
			public function write( string $wikiName, string $wikiLang ): void {
				$this->writeContentInstallPackageWikiMetadata( $wikiName, $wikiLang );
			}
		};

		foreach ( [ 'w' => 'en', 'experimental' => 'de' ] as $wikiName => $wikiLang ) {
			$writer->write( $wikiName, $wikiLang );
			$wikiDir = $this->tempDir . '/result/wikis/' . $wikiName;
			$this->assertSame(
				$wikiName . "\n",
				file_get_contents( $wikiDir . '/' . OutputPaths::SITENAME_FILE )
			);
			$this->assertSame( '', file_get_contents( $wikiDir . '/' . OutputPaths::DESC_FILE ) );
			$this->assertSame(
				$wikiLang . "\n",
				file_get_contents( $wikiDir . '/' . OutputPaths::LANG_FILE )
			);
		}
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\Users::writeOutputFile
	 */
	public function testUsersAreWrittenToTheResultConfigDirectory(): void {
		$dataLookup = $this->createMock( DBComposerDataLookup::class );
		$dataLookup->expects( $this->once() )->method( 'getUsers' )->willReturn( [
			[ 'wiki_user_name' => 'Example', 'properties' => '{"email":"example@example.test"}' ],
		] );

		$processor = new Users( $dataLookup, $this->makeOutput(), $this->tempDir );
		$processor->execute();

		$path = $this->tempDir . '/result/_config/users.xml';
		$this->assertFileExists( $path );
		$this->assertFileDoesNotExist( $this->tempDir . '/result/users.xml' );
		$this->assertXmlStringEqualsXmlFile(
			$path,
			'<mediawiki><user><name>Example</name><email>example@example.test</email></user></mediawiki>'
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\FileExtensionsImportTrait::writeFileExtensionsImportConfigs
	 */
	public function testWikiExtensionsImportConfigIsWrittenToPackageMetadata(): void {
		$writer = new class( $this->tempDir ) {
			use FileExtensionsImportTrait;
			use NamespaceImportTrait;

			private string $dest;

			private MigrationConfig $migrationConfig;

			public function __construct( string $dest ) {
				$this->dest = $dest;
				$this->migrationConfig = new MigrationConfig( [ 'use-content-install-package' => true ] );
			}

			/** Writes per-wiki extension metadata for assertions. */
			public function writeForTest( array $fileExtensionsPerWiki ): void {
				$this->writeFileExtensionsImportConfigs( $fileExtensionsPerWiki );
			}
		};
		$writer->writeForTest( [ 'marketing' => [ 'pdf', 'png' ] ] );

		$path = $this->tempDir . '/result/wikis/marketing/_config/file_extensions.json';
		$this->assertFileExists( $path );
		$this->assertFileDoesNotExist( $this->tempDir . '/result/wikis/marketing/_config_file_extensions.json' );
		$json = file_get_contents( $path );
		$this->assertIsString( $json );
		$this->assertSame(
			[ 'file_extensions' => [ 'pdf', 'png' ] ],
			json_decode( $json, true )
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\FileExtensionsImportTrait::writeFileExtensionsImportConfigs
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\NamespaceImportTrait::writeNamespaceImportConfig
	 */
	public function testWikiImportConfigsAreWrittenToDefaultMetadataDirectory(): void {
		$writer = new class( $this->tempDir ) {
			use FileExtensionsImportTrait;
			use ManifestTrait;
			use NamespaceImportTrait;

			private string $dest;

			private MigrationConfig $migrationConfig;

			public function __construct( string $dest ) {
				$this->dest = $dest;
				$this->migrationConfig = new MigrationConfig( [] );
			}

			/** Writes per-wiki import metadata for assertions. */
			public function writeForTest( string $wikiName, ComposerDeploymentInfo $deploymentInfo ): void {
				$this->writeNamespaceImportConfig( $deploymentInfo, $wikiName );
				$this->writeFileExtensionsImportConfigs( [ $wikiName => [ 'pdf', 'png' ] ] );
			}

			public function writeManifestForTest(): void {
				$this->writeManifest( [ 'marketing' => [ 'pdf', 'png' ], 'main' => [] ] );
			}

			/** Creates the metadata directory for the requested wiki. */
			private function ensureDeploymentInfoPath( string $subDir ): string {
				$path = $this->dest . '/result/' . $subDir;
				mkdir( $path, 0755, true );
				return $path;
			}
		};
		$deploymentInfo = new ComposerDeploymentInfo();
		$deploymentInfo->addNamespace( 'Marketing' );
		$writer->writeForTest( 'marketing', $deploymentInfo );
		$mainDeploymentInfo = new ComposerDeploymentInfo();
		$mainDeploymentInfo->addNamespace( 'NS_MAIN' );
		$writer->writeForTest( 'main', $mainDeploymentInfo );
		$writer->writeManifestForTest();

		$this->assertFileExists(
			$this->tempDir . '/result/marketing/_config/namespaces.json'
		);
		$this->assertFileExists(
			$this->tempDir . '/result/marketing/_config/file_extensions.json'
		);
		$this->assertFileDoesNotExist( $this->tempDir . '/result/marketing/_config_namespaces.json' );
		$this->assertFileDoesNotExist( $this->tempDir . '/result/marketing/_config_file_extensions.json' );
		$this->assertFileDoesNotExist( $this->tempDir . '/result/main/_config/namespaces.json' );
		$manifest = json_decode( file_get_contents( $this->tempDir . '/result/manifest.json' ), true );
		$this->assertContains(
			'php /app/bluespice/w/extensions/BlueSpiceNamespaceManager/maintenance/'
				. 'ImportNamespaces.php --json ./result/marketing/_config/namespaces.json',
			$manifest['target']['wikis'][0]['scripts']
		);
		$this->assertCount( 2, $manifest['target']['wikis'][1]['scripts'] );
	}

	/** Creates a processor that writes test revisions to the package layout. */
	private function createProcessor( Builder $builder, int $limit ): ProcessorBase {
		$config = new MigrationConfig( [
			'use-content-install-package' => true,
			'composer-page-per-xml-limit' => $limit,
		] );

		$processor = new class( $builder, $this->makeOutput(), $this->tempDir, $config ) extends ProcessorBase {
			/** @inheritDoc */
			public function execute( int $revisionCount = 0 ): void {
				for ( $i = 1; $i <= $revisionCount; $i++ ) {
					$this->addRevision( "Page $i", "Content $i" );
				}
				$this->writeOutputFile();
			}

			/** @inheritDoc */
			protected function getOutputName(): string {
				return 'pages';
			}
		};
		$processor->setSubDir( 'wikis/marketing/_namespace/Marketing' );
		return $processor;
	}

	/** Creates an output instance that discards console writes. */
	private function makeOutput(): Output {
		return new class extends Output {
			public function doWrite( string $message, bool $newline ): void {
			}
		};
	}

	/** Removes temporary test directories created during output-path resolution. */
	private function removeDirectory( string $dir ): void {
		if ( !is_dir( $dir ) ) {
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
				$this->removeDirectory( $path );
			} else {
				unlink( $path );
			}
		}
		rmdir( $dir );
	}
}
