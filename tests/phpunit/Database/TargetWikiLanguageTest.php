<?php

namespace HalloWelt\MigrateConfluence\Tests\Database;

use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use PHPUnit\Framework\TestCase;

/**
 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getTargetWikiLanguage
 * @covers \HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup::getTargetWikiLanguage
 */
class TargetWikiLanguageTest extends TestCase {

	public function testReturnsConfiguredLanguageForSpace(): void {
		$db = ( new WorkspaceDbMock() )->createEmpty();
		$db->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', -1, -1 );
		$db->addWikisConfig( 'ABC', 'target-wiki', 'ABC', '', 'de-formal' );

		$dataLookup = new DBConversionDataLookup( $db );

		$this->assertSame( 'de-formal', $db->getTargetWikiLanguage( 42 ) );
		$this->assertSame( 'de-formal', $dataLookup->getTargetWikiLanguage( 42 ) );
	}

	public function testDefaultsToEnglishWhenLanguageIsMissingOrEmpty(): void {
		$db = ( new WorkspaceDbMock() )->createEmpty();
		$db->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', -1, -1 );
		$db->addSpace( 23, 'DEVOPS', 'DevOps', 'DEVOPS', '', '', -1, -1 );
		$db->addWikisConfig( 'DEVOPS', 'target-wiki', 'DEVOPS', '' );

		$dataLookup = new DBConversionDataLookup( $db );

		$this->assertNull( $db->getTargetWikiLanguage( 42 ) );
		$this->assertNull( $db->getTargetWikiLanguage( 23 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguage( 42 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguage( 23 ) );
		$this->assertSame( 'en', $dataLookup->getTargetWikiLanguage( 999 ) );
	}
}
