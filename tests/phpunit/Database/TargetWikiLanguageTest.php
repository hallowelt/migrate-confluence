<?php

namespace HalloWelt\MigrateConfluence\Tests\Database;

use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use PHPUnit\Framework\TestCase;

/**
 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getTargetWikiLanguageForSpaceId
 * @covers \HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup::getTargetWikiLanguageForSpaceId
 */
class TargetWikiLanguageTest extends TestCase {

	public function testReturnsConfiguredLanguageForSpace(): void {
		$db = ( new WorkspaceDbMock() )->createEmpty();
		$db->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', -1, -1 );
		$db->addWikisConfig( 'ABC', 'target-wiki', 'ABC', '', 'de-formal' );

		$dataLookup = new DBConversionDataLookup( $db );

		$this->assertSame( 'de-formal', $db->getTargetWikiLanguageForSpaceId( 42 ) );
		$this->assertSame( 'de-formal', $dataLookup->getTargetWikiLanguageForSpaceId( 42 ) );

		$this->assertSame( 'de-formal', $db->getTargetWikiLanguageForWikiName( 'target-wiki' ) );
	}

	public function testDefaultsToEnglishWhenLanguageIsMissingOrEmpty(): void {
		$db = ( new WorkspaceDbMock() )->createEmpty();
		$db->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', -1, -1 );
		$db->addSpace( 23, 'DEVOPS', 'DevOps', 'DEVOPS', '', '', -1, -1 );
		$db->addWikisConfig( 'DEVOPS', 'target-wiki', 'DEVOPS', '' );

		$dataLookup = new DBConversionDataLookup( $db );

		$this->assertNull( $db->getTargetWikiLanguageForSpaceId( 42 ) );
		$this->assertNull( $db->getTargetWikiLanguageForSpaceId( 23 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguageForSpaceId( 42 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguageForSpaceId( 23 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguageForSpaceId( 999 ) );

		$this->assertSame( 'en', $db->getTargetWikiLanguageForWikiName( 'target-wiki' ) );
		$this->assertSame( 'en', $db->getTargetWikiLanguageForWikiName( '' ) );
		$this->assertSame( 'en', $db->getTargetWikiLanguageForWikiName( 'unknown-wiki' ) );
	}
}
