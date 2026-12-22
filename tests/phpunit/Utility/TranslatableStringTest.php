<?php

namespace HalloWelt\MigrateConfluence\Tests\Utility;

use HalloWelt\MigrateConfluence\Utility\TranslatableString;
use PHPUnit\Framework\TestCase;

/**
 * @covers \HalloWelt\MigrateConfluence\Utility\TranslatableString
 */
class TranslatableStringTest extends TestCase {

	private const KEY = 'common-processor-roadmap-month-jan';

	/**
	 * @dataProvider provideLanguages
	 */
	public function testLanguageSelection( string $lang, string $expectedLang ): void {
		$expected = ( new TranslatableString( $expectedLang ) )->getMessage( self::KEY );
		$actual = ( new TranslatableString( $lang ) )->getMessage( self::KEY );

		$this->assertTrue( $actual->isValid() );
		$this->assertSame( $expected->plain(), $actual->plain() );
	}

	public static function provideLanguages(): array {
		return [
			'exact' => [ 'de', 'de' ],
			'case-insensitive' => [ 'DE', 'de' ],
			'strips one part' => [ 'de-formal', 'de' ],
			'strips several parts' => [ 'De-AT-x-foo', 'de' ],
			'unknown' => [ 'xx-yy', 'en' ],
			'malformed' => [ 'de/../en', 'en' ],
			'empty' => [ '', 'en' ],
		];
	}
}
