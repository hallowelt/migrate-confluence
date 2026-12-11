<?php

namespace HalloWelt\MigrateConfluence\Tests\Composer;

use HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageImportTrait;
use PHPUnit\Framework\TestCase;

class ContentInstallPackageImportTest extends TestCase {

	private string $tempDir;

	protected function setUp(): void {
		parent::setUp();
		$this->tempDir = dirname( __DIR__, 3 ) . '/.tmp/content-install-import-' . uniqid();
		mkdir( $this->tempDir . '/result', 0755, true );
	}

	protected function tearDown(): void {
		unlink( $this->tempDir . '/result/import-content-install-package.sh' );
		rmdir( $this->tempDir . '/result' );
		rmdir( $this->tempDir );
		parent::tearDown();
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageImportTrait
	 */
	public function testWikiNamesAreEncodedBeforeWritingTheImportScript(): void {
		$wikiName = 'marketing$(touch${IFS}pwned)';
		$writer = new class( $this->tempDir ) {
			use ContentInstallPackageImportTrait;

			private string $dest;

			public function __construct( string $dest ) {
				$this->dest = $dest;
			}

			/** Writes the package import script for assertions. */
			public function writeImportScript( array $wikiNames ): void {
				$this->writeContentInstallPackageImportScript( $wikiNames );
			}
		};

		$writer->writeImportScript( [ $wikiName ] );
		$script = file_get_contents( $this->tempDir . '/result/import-content-install-package.sh' );

		$this->assertIsString( $script );
		$this->assertStringNotContainsString( $wikiName, $script );
		$this->assertStringContainsString( base64_encode( $wikiName ), $script );
		$this->assertStringContainsString( '--wiki-root=*) wiki_root="${1#*=}"', $script );
		$this->assertStringContainsString( 'cd -- "$wiki_root"', $script );
		$this->assertStringContainsString(
			'php "$wiki_root/maintenance/rebuildall.php" --sfr="$wiki_name"',
			$script
		);
		$this->assertStringContainsString( 'wiki_exists "$wiki_name"', $script );
		$this->assertStringContainsString( '--path="$wiki_name" --display-name="$wiki_name"', $script );
		$this->assertStringContainsString(
			'ImportNamespaces.php" --json "$script_dir/wikis/${wiki_name}/_config_namespaces.json"'
				. ' --sfr="$wiki_name"',
			$script
		);
		$this->assertStringContainsString( 'import-contents "$script_dir"', $script );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageImportTrait
	 */
	public function testMainWikiImportsFromItsWikiDirectory(): void {
		$writer = new class( $this->tempDir ) {
			use ContentInstallPackageImportTrait;

			private string $dest;

			public function __construct( string $dest ) {
				$this->dest = $dest;
			}

			/** Writes the package import script for assertions. */
			public function writeImportScript( array $wikiNames ): void {
				$this->writeContentInstallPackageImportScript( $wikiNames );
			}
		};

		$writer->writeImportScript( [ 'w' ] );
		$script = file_get_contents( $this->tempDir . '/result/import-content-install-package.sh' );

		$this->assertIsString( $script );
		$this->assertStringContainsString( 'import-contents "$script_dir/wikis/w"', $script );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Composer\Traits\ContentInstallPackageImportTrait
	 */
	public function testDryRunExitsBeforeWikiChangesOrImports(): void {
		$writer = new class( $this->tempDir ) {
			use ContentInstallPackageImportTrait;

			private string $dest;

			public function __construct( string $dest ) {
				$this->dest = $dest;
			}

			/** Writes the package import script for assertions. */
			public function writeImportScript( array $wikiNames ): void {
				$this->writeContentInstallPackageImportScript( $wikiNames );
			}
		};

		$writer->writeImportScript( [ 'marketing' ] );
		$script = file_get_contents( $this->tempDir . '/result/import-content-install-package.sh' );

		$this->assertIsString( $script );
		$this->assertStringContainsString( '--dry-run) dry_run=true ;;', $script );
		$this->assertStringContainsString( 'Dry run: no changes will be made.', $script );

		$dryRunPosition = strpos( $script, 'if [ "$dry_run" = true ]; then' );
		$this->assertNotFalse( $dryRunPosition );
		$dryRunExitPosition = strpos( $script, "\texit 0", $dryRunPosition );
		$this->assertNotFalse( $dryRunExitPosition );
		foreach ( [
			'run-maintenance BlueSpiceWikiFarm:CreateInstance --sync',
			'ImportNamespaces.php',
			'import-contents "$script_dir"',
			'php "$wiki_root/maintenance/rebuildall.php"',
		] as $mutatingCommand ) {
			$commandPosition = strpos( $script, $mutatingCommand );
			$this->assertNotFalse( $commandPosition );
			$this->assertLessThan( $commandPosition, $dryRunExitPosition );
		}
	}
}
