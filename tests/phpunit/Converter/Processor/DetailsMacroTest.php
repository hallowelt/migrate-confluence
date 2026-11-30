<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class DetailsMacroTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 2 ) . '/data';

		$input = file_get_contents( "$this->dir/details-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$placeholderManager = new PlaceholderManager();
		$processor = new DetailsMacro( $placeholderManager );
		$processor->process( $dom );

		$expectedDom = new DOMDocument();
		$expectedDom->load( "$this->dir/details-macro-output.xml" );
		$this->assertDomXmlEquals( $expectedDom, $dom );

		$this->assertSame(
			'<propertiestable id="Lorem" something="we have never seen before">',
			$placeholderManager->replacePlaceholders( 'convert:placeholder=0' )
		);
		$this->assertSame(
			'</propertiestable>',
			$placeholderManager->replacePlaceholders( 'convert:placeholder=1' )
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro::process
	 * @dataProvider provideParameters
	 * @param string $parametersXml
	 * @param string $expectedOpening
	 * @return void
	 */
	public function testParametersBecomeAttributes( string $parametersXml, string $expectedOpening ) {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="sample_namespace"><ac:structured-macro ac:name="details">'
			. $parametersXml
			. '<ac:rich-text-body><p>Body</p></ac:rich-text-body></ac:structured-macro></xml>'
		);

		$placeholderManager = new PlaceholderManager();
		( new DetailsMacro( $placeholderManager ) )->process( $dom );

		$this->assertSame(
			$expectedOpening,
			$placeholderManager->replacePlaceholders( 'convert:placeholder=0' )
		);
	}

	/**
	 * @return array<string, string[]>
	 */
	public static function provideParameters(): array {
		return [
			'id and hidden' => [
				'<ac:parameter ac:name="id">control</ac:parameter>'
					. '<ac:parameter ac:name="hidden">true</ac:parameter>',
				'<propertiestable id="control" hidden="true">'
			],
			'no parameters' => [
				'',
				'<propertiestable>'
			],
			'value is escaped' => [
				"<ac:parameter ac:name=\"id\">a &amp; &lt;b&gt; \"c\" 'd'\nnext line</ac:parameter>",
				'<propertiestable id="a &amp; &lt;b&gt; &quot;c&quot; &#039;d&#039;&#10;next line">'
			],
			'nested parameters are ignored' => [
				'<ac:parameter ac:name="id">outer</ac:parameter>'
					. '<ac:rich-text-body><ac:structured-macro ac:name="info">'
					. '<ac:parameter ac:name="title">inner</ac:parameter>'
					. '</ac:structured-macro></ac:rich-text-body>',
				// the nested macro may become inline content, so a line break follows
				"<propertiestable id=\"outer\">\n"
			],
			'invalid names are sanitized and recorded' => [
				'<ac:parameter ac:name="my param">x</ac:parameter>'
					. '<ac:parameter ac:name="">default value</ac:parameter>'
					. '<ac:parameter ac:name="-x">y</ac:parameter>',
				"<!--details macro parameter \"my param\" is stored in attribute \"my_param\"-->\n"
					. "<!--details macro parameter \"\" is stored in attribute \"unnamed\"-->\n"
					. "<!--details macro parameter \"-x\" is stored in attribute \"_-x\"-->\n"
					. '<propertiestable my_param="x" unnamed="default value" _-x="y">'
			],
			'colliding names are kept apart' => [
				'<ac:parameter ac:name="id">a</ac:parameter>'
					. '<ac:parameter ac:name="ID">b</ac:parameter>'
					. '<ac:parameter ac:name="i d">c</ac:parameter>'
					. '<ac:parameter ac:name="i_d">d</ac:parameter>',
				"<!--details macro parameter \"ID\" is stored in attribute \"ID_2\"-->\n"
					. "<!--details macro parameter \"i d\" is stored in attribute \"i_d\"-->\n"
					. "<!--details macro parameter \"i_d\" is stored in attribute \"i_d_2\"-->\n"
					. '<propertiestable id="a" ID_2="b" i_d="c" i_d_2="d">'
			],
		];
	}

}
