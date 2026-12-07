<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveEmptyTextFormatting;
use PHPUnit\Framework\TestCase;

class RemoveEmptyTextFormattingTest extends TestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveEmptyTextFormatting::postprocess
	 * @dataProvider provideCases
	 * @param string $input
	 * @param string $expected
	 * @return void
	 */
	public function testPostprocess( string $input, string $expected ): void {
		$postprocessor = new RemoveEmptyTextFormatting();
		$this->assertSame( $expected, $postprocessor->postprocess( $input ) );
	}

	public static function provideCases(): array {
		$macro = "<!-- <ac:structured-macro ac:name=\"x\">\n  <ac:parameter ac:name=\"a\">b</ac:parameter>\n"
			. "</ac:structured-macro> -->[[Category:Broken_macro/x]]";
		return [
			'italic around macro and category' => [
				"<span style=\"color: red;\">''{$macro}''</span>.",
				"<span style=\"color: red;\">{$macro}</span>."
			],
			'bold' => [ "'''[[Category:A]]'''", "[[Category:A]]" ],
			'bold italic' => [ "'''''<!-- c -->'''''", "<!-- c -->" ],
			'nested around br' => [ "''<span>'''<br />\n'''</span>''", "<span><br />\n</span>" ],
			'bold with text and br is kept' => [ "a '''text<br />\n'''", "a '''text<br />\n'''" ],
			'visible text is kept' => [ "''text [[Category:A]]''", "''text [[Category:A]]''" ],
			'closing and opening of separate spans' => [
				"''a'' [[Category:A]] ''b''",
				"''a'' [[Category:A]] ''b''"
			],
		];
	}
}
