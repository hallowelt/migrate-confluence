<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody;
use PHPUnit\Framework\TestCase;

/**
 * @covers HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody
 */
class EscapePipesInTemplateBodyTest extends TestCase {

	/** @var EscapePipesInTemplateBody */
	private $postprocessor;

	protected function setUp(): void {
		$this->postprocessor = new EscapePipesInTemplateBody();
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody::postprocess
	 * @dataProvider provideTestCases
	 * @param string $inputPath
	 * @param string $expectedPath
	 */
	public function testPostprocess( string $inputPath, string $expectedPath ): void {
		$input = file_get_contents( $inputPath );
		$expected = file_get_contents( $expectedPath );
		$this->assertIsString( $input );
		$this->assertIsString( $expected );
		$this->assertEquals( $expected, $this->postprocessor->postprocess( $input ) );
	}

	/**
	 * @return array
	 */
	public static function provideTestCases(): array {
		$fixtureDir = __DIR__ . '/EscapePipesInTemplateBody';
		return [
			'template with body attrib and with linebreak has escaped table (1)' => [
				"$fixtureDir/template_with_body_with_linebreak-input.wikitext",
				"$fixtureDir/template_with_body_with_linebreak-output.wikitext",
			],
			'template with body attrib and without linebreak has escaped table (2)' => [
				"$fixtureDir/template_with_body_without_linebreak-input.wikitext",
				"$fixtureDir/template_with_body_without_linebreak-output.wikitext",
			],
			'template without body attrib and with linebreak has escaped table (3)' => [
				"$fixtureDir/template_without_body_with_linebreak-input.wikitext",
				"$fixtureDir/template_without_body_with_linebreak-output.wikitext",
			],
			'template without body attrib and without linebreak has escaped table (4)' => [
				"$fixtureDir/template_without_body_without_linebreak-input.wikitext",
				"$fixtureDir/template_without_body_without_linebreak-output.wikitext",
			],
			'template without table stays unchanged (5)' => [
				"$fixtureDir/template_without_table-input.wikitext",
				"$fixtureDir/template_without_table-output.wikitext",
			],
			'table outside template stays unchanged (6)' => [
				"$fixtureDir/wikitable_outside_template-input.wikitext",
				"$fixtureDir/wikitable_outside_template-output.wikitext",
			],
		];
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody::postprocess
	 * @dataProvider provideTableOpenCases
	 * @param string $input
	 * @param string $expected
	 */
	public function testTableOpen( string $input, string $expected ): void {
		$this->assertEquals( $expected, $this->postprocessor->postprocess( $input ) );
	}

	/**
	 * @return array
	 */
	public static function provideTableOpenCases(): array {
		return [
			'nested template in table attributes' => [
				"{{Info|body = ###BREAK###\n{| class=\"{{Cls|a}}\"\n|-\n| x\n|}\n}}",
				"{{Info|body = ###BREAK###\n{{{!}} class=\"{{Cls|a}}\"\n{{!}}-\n{{!}} x\n{{!}}}\n}}",
			],
			'cell attribute separator, link and nested template pipes' => [
				"{{Info|body = ###BREAK###\n{| class=\"w\"\n|-\n| style=\"a\"| [[P|x]] {{Jira|key = K}}\n|}\n}}",
				"{{Info|body = ###BREAK###\n{{{!}} class=\"w\"\n{{!}}-\n" .
					"{{!}} style=\"a\"{{!}} [[P|x]] {{Jira|key = K}}\n{{!}}}\n}}",
			],
			'nested table after cell marker moves to own line' => [
				"{{Info|body = ###BREAK###\n{| class=\"o\"\n|-\n| {| class=\"i\"\n|-\n| x\n|}\n| y\n|}\n}}",
				"{{Info|body = ###BREAK###\n{{{!}} class=\"o\"\n{{!}}-\n{{!}}\n{{{!}} class=\"i\"\n" .
					"{{!}}-\n{{!}} x\n{{!}}}\n{{!}} y\n{{!}}}\n}}",
			],
			'brace directly after table open is separated' => [
				"{{Info|body = ###BREAK###\n{|}\n}}",
				"{{Info|body = ###BREAK###\n{{{!}} }\n}}",
			],
		];
	}
}
