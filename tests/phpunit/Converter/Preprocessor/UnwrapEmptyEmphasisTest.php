<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Preprocessor;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\UnwrapEmptyEmphasis;
use PHPUnit\Framework\TestCase;

class UnwrapEmptyEmphasisTest extends TestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\UnwrapEmptyEmphasis::preprocess
	 * @dataProvider provideCases
	 * @param string $input
	 * @param string $expected
	 * @return void
	 */
	public function testPreprocess( string $input, string $expected ): void {
		$dom = new DOMDocument();
		$dom->loadXML( $input );

		( new UnwrapEmptyEmphasis() )->preprocess( $dom );

		$this->assertEquals( $expected, $dom->saveXML( $dom->documentElement ) );
	}

	/**
	 * @return array
	 */
	public static function provideCases(): array {
		return [
			'nested em/strong around br' => [
				'<p><em><span><strong><br/></strong></span></em></p>',
				'<p><span><br/></span></p>',
			],
			'strong with text unchanged' => [
				'<p><strong>text<br/></strong></p>',
				'<p><strong>text<br/></strong></p>',
			],
		];
	}
}
