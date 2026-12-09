<?php

namespace HalloWelt\MigrateConfluence\Tests\Composer\Processor;

use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Composer\Processor\FileProcessorBase;
use HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase;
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
			static function ( string $path ) use ( &$paths ): void {
				$paths[] = $path;
			}
		);

		$processor = $this->createProcessor( $builder, 100 );
		$processor->execute( 1 );

		$this->assertSame(
			[ $this->tempDir . '/result/content-install/wikis/marketing/pages-ns-Marketing.xml' ],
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
			static function ( string $path ) use ( &$paths ): void {
				$paths[] = $path;
			}
		);

		$processor = $this->createProcessor( $builder, 1 );
		$processor->execute( 2 );

		$this->assertSame( [
			$this->tempDir . '/result/content-install/wikis/marketing/pages-ns-Marketing-00000001.xml',
			$this->tempDir . '/result/content-install/wikis/marketing/pages-ns-Marketing-00000002.xml',
		], $paths );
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
		$processor->setSubDir( 'content-install/wikis/marketing/_namespace/Marketing' );

		$this->assertSame(
			'result/content-install/wikis/marketing/files-ns-Marketing',
			$processor->getUploadPathForTest()
		);
		$this->assertSame(
			'./files-ns-Marketing/20240301000000-Roadmap.png',
			$processor->getRelativeFilePathForTest(
				'result/content-install/wikis/marketing/files-ns-Marketing/20240301000000-Roadmap.png'
			)
		);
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
		$processor->setSubDir( 'content-install/wikis/marketing/_namespace/Marketing' );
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
