<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Preprocessor;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\UnwrapEmptyEmphasis;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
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

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\UnwrapEmptyEmphasis::preprocess
	 * @dataProvider provideBrokenMacroCases
	 * @param string $input
	 * @param string $expected
	 * @return void
	 */
	public function testPreprocessBrokenMacro( string $input, string $expected ): void {
		$placeholders = new PlaceholderManager();
		$comment = $placeholders->getPlaceholder( '<!-- <ac:structured-macro/> -->' );
		$url = $placeholders->getPlaceholder( 'https://example.org' );
		$input = str_replace( [ 'COMMENT', 'URL' ], [ $comment, $url ], $input );
		$expected = str_replace( [ 'COMMENT', 'URL' ], [ $comment, $url ], $expected );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		( new UnwrapEmptyEmphasis( $placeholders ) )->preprocess( $dom );

		$this->assertEquals( $expected, $dom->saveXML( $dom->documentElement ) );
	}

	/**
	 * @return array
	 */
	public static function provideBrokenMacroCases(): array {
		return [
			'em around broken macro' => [
				'<p><span><em>COMMENT[[Category:Broken_macro/x]]</em></span></p>',
				'<p><span>COMMENT[[Category:Broken_macro/x]]</span></p>',
			],
			'em around broken macro and text unchanged' => [
				'<p><em>a COMMENT[[Category:Broken_macro/x]]</em></p>',
				'<p><em>a COMMENT[[Category:Broken_macro/x]]</em></p>',
			],
			'em around non-comment placeholder unchanged' => [
				'<p><em>URL</em></p>',
				'<p><em>URL</em></p>',
			],
		];
	}
}
