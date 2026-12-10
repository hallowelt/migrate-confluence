<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Preprocessor;

use HalloWelt\MigrateConfluence\Extractor\Preprocessor\CreateDefaultWikisConfig;
use PHPUnit\Framework\TestCase;

class CreateDefaultWikisConfigTest extends TestCase {
	use PreprocessorTestHelper;

	/**
	 * @covers \\HalloWelt\\MigrateConfluence\\Extractor\\Preprocessor\\CreateDefaultWikisConfig::execute
	 */
	public function testCreatesDefaultWikiConfigForEverySpaceWhenConfigIsEmpty(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$workspaceDB->addSpace( 1, 'FIRST', 'First space', 'FIRST', '', '', -1, -1 );
		$workspaceDB->addSpace( 2, 'SECOND', 'Second space', 'Custom', '', 'Root', -1, -1 );

		$processor = new CreateDefaultWikisConfig(
			$workspaceDB,
			$this->createWriter( $workspaceDB )
		);
		$processor->execute();

		$this->assertSame( 'w', $workspaceDB->getWikisConfigWikiNameForSpaceKey( 'FIRST' ) );
		$this->assertSame( 'FIRST', $workspaceDB->getWikisConfigNamespaceForSpaceKey( 'FIRST' ) );
		$this->assertSame( 'w', $workspaceDB->getWikisConfigWikiNameForSpaceKey( 'SECOND' ) );
		$this->assertSame( 'Custom', $workspaceDB->getWikisConfigNamespaceForSpaceKey( 'SECOND' ) );
		$this->assertSame( 'Root', $workspaceDB->getWikisConfigRootPageForSpaceKey( 'SECOND' ) );
	}

	/**
	 * @covers \\HalloWelt\\MigrateConfluence\\Extractor\\Preprocessor\\CreateDefaultWikisConfig::execute
	 */
	public function testDoesNotReplaceExistingWikiConfig(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$workspaceDB->addSpace( 1, 'FIRST', 'First space', 'FIRST', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'FIRST', 'configured', 'Namespace', 'Root' );

		$processor = new CreateDefaultWikisConfig(
			$workspaceDB,
			$this->createWriter( $workspaceDB )
		);
		$processor->execute();

		$this->assertSame( 'configured', $workspaceDB->getWikisConfigWikiNameForSpaceKey( 'FIRST' ) );
		$this->assertSame( 'Namespace', $workspaceDB->getWikisConfigNamespaceForSpaceKey( 'FIRST' ) );
		$this->assertSame( 'Root', $workspaceDB->getWikisConfigRootPageForSpaceKey( 'FIRST' ) );
	}

	/**
	 * @covers \\HalloWelt\\MigrateConfluence\\Extractor\\Preprocessor\\CreateDefaultWikisConfig::execute
	 */
	public function testCreatesOneWikiPerSpaceInMainNamespaceWhenRequested(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$workspaceDB->addSpace( 1, 'FOO', 'Foo', '', '', '', -1, -1 );
		$workspaceDB->addSpace( 2, 'BAR', 'Bar', '', '', '', -1, -1 );

		$processor = new CreateDefaultWikisConfig(
			$workspaceDB,
			$this->createWriter( $workspaceDB ),
			true
		);
		$processor->execute();

		$this->assertSame( 'foo', $workspaceDB->getWikisConfigWikiNameForSpaceKey( 'FOO' ) );
		$this->assertSame( 'bar', $workspaceDB->getWikisConfigWikiNameForSpaceKey( 'BAR' ) );
		$this->assertSame( '', $workspaceDB->getWikisConfigNamespaceForSpaceKey( 'FOO' ) );
	}
}
