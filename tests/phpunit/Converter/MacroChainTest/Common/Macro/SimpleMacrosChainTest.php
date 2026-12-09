<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Bgcolor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Center;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ChangeHistory;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Cheese;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Clickable;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Colgroup;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Div;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\FancyBullets;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Highlight;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HtmlComment;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Iframe;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Img;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ImgHtml;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Li;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Lozenge;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Ol;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\P;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PageTreeSearch;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Pre;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PrivacyMark;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PrivacyPolicy;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Roundrect;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SearchBox;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Span;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Strike;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Style;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Table;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tbody;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Td;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Th;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Thead;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tr;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Ul;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\WelcomeMessage;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class SimpleMacrosChainTest extends MacroChainTestBase {

	/**
	 * @param IProcessor|IProcessor[] $processor
	 * @param string $macroXml
	 * @param string $expected
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase::process
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\ConvertMacroToTemplateBase::process
	 * @dataProvider provideCases
	 * @return void
	 */
	public function testMacroChain( $processor, string $macroXml, string $expected ): void {
		if ( $processor instanceof \Closure ) {
			$processor = $processor( $this->placeholderManager, $this->dataLookup, $this->createConverterDataWriter() );
		}
		$xml = '<xml xmlns:ac="sample_namespace" xmlns:ri="sample_second_namespace"><p>' . $macroXml . '</p></xml>';
		$actual = $this->runChainWithProcessor( $processor, $xml );
		$this->assertSame( $expected . "\n\n{{DISPLAYTITLE:SomeConfluenceTitle|noreplace}}", $actual );
	}

	/**
	 * @return array
	 */
	public function provideCases(): array {
		$w = $this->createConverterDataWriter();
		return [
			'bgcolor' => [
				new Bgcolor(),
				'<ac:structured-macro ac:name="bgcolor"><ac:parameter ac:name="color">red</ac:parameter>'
					. '<ac:rich-text-body><p>text</p></ac:rich-text-body></ac:structured-macro>',
				"<div style=\"background-color: red;\">\ntext\n\n</div>"
			],
			'bgcolor-default' => [
				new Bgcolor(),
				'<ac:structured-macro ac:name="bgcolor">'
					. '<ac:rich-text-body><p>text</p></ac:rich-text-body></ac:structured-macro>',
				"<div style=\"background-color: green;\">\ntext\n\n</div>"
			],
			'center' => [
				new Center(),
				'<ac:structured-macro ac:name="center">'
					. '<ac:rich-text-body><p>text</p></ac:rich-text-body></ac:structured-macro>',
				"<div style=\"text-align: center;\">\ntext\n\n</div>"
			],
			'highlight' => [
				new Highlight(),
				'a <ac:structured-macro ac:name="highlight"><ac:parameter ac:name="color">blue</ac:parameter>'
					. '<ac:rich-text-body>text</ac:rich-text-body></ac:structured-macro> b',
				'a <span style="background-color: blue;">text</span> b'
			],
			'div' => [
				new Div(),
				'<ac:structured-macro ac:name="div"><ac:parameter ac:name="class">box</ac:parameter>'
					. '<ac:parameter ac:name="style">color: red;</ac:parameter>'
					. '<ac:rich-text-body><p>text</p></ac:rich-text-body></ac:structured-macro>',
				"<div class=\"box\" style=\"color: red;\">\ntext\n\n</div>"
			],
			'span' => [
				new Span(),
				'a <ac:structured-macro ac:name="span"><ac:parameter ac:name="title">tip</ac:parameter>'
					. '<ac:rich-text-body>text</ac:rich-text-body></ac:structured-macro> b',
				'a <span title="tip">text</span> b'
			],
			'strike' => [
				new Strike(),
				'a <ac:structured-macro ac:name="strike">'
					. '<ac:rich-text-body>text</ac:rich-text-body></ac:structured-macro> b',
				'a <s>text</s> b'
			],
			'p' => [
				new P(),
				'<ac:structured-macro ac:name="p"><ac:parameter ac:name="class">lead</ac:parameter>'
					. '<ac:parameter ac:name="title">tip</ac:parameter>'
					. '<ac:rich-text-body>text</ac:rich-text-body></ac:structured-macro>',
				"<div class=\"lead\" title=\"tip\" role=\"paragraph\">\ntext\n</div>"
			],
			'img' => [
				static fn ( $pm, $lookup, $w ) => [
					new Img(),
					new ImgHtml(
						ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
					),
				],
				'<ac:structured-macro ac:name="img"><ac:parameter ac:name="src">http://example.org/a.png'
					. '</ac:parameter><ac:parameter ac:name="width">50</ac:parameter>'
					. '<ac:parameter ac:name="alt">Alt</ac:parameter></ac:structured-macro>',
				'{{ExternalImage|url=http://example.org/a.png|width=50|alt=Alt}}'
			],
			'change-history' => [
				static fn ( $pm, $lookup, $w ) => new ChangeHistory(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="change-history"><ac:parameter ac:name="limit">2</ac:parameter>'
					. '</ac:structured-macro>',
				"{{ChangeHistory\n|limit = 2\n}}\n"
			],
			'iframe' => [
				static fn ( $pm, $lookup, $w ) => new Iframe(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="iframe">'
					. '<ac:parameter ac:name="url">https://example.org/?a=1</ac:parameter>'
					. '<ac:parameter ac:name="width">50%</ac:parameter></ac:structured-macro>',
				"{{Iframe\n|url = https://example.org/?a=1\n|width = 50%\n}}\n"
			],
			'search-box' => [
				static fn ( $pm, $lookup, $w ) => new SearchBox(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="search-box"><ac:parameter ac:name="button">Go</ac:parameter>'
					. '</ac:structured-macro>',
				"{{SearchBox\n|button = Go\n}}\n"
			],
			'pagetreesearch' => [
				static fn ( $pm, $lookup, $w ) => new PageTreeSearch(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="pagetreesearch"><ac:parameter ac:name="root">Root page</ac:parameter>'
					. '</ac:structured-macro>',
				"{{PageTreeSearch\n|root = Root page\n}}\n"
			],
			'fancy-bullets' => [
				new FancyBullets(),
				'<ac:structured-macro ac:name="fancy-bullets"><ac:parameter ac:name="bullet">x</ac:parameter>'
					. '<ac:rich-text-body><ul><li>one</li></ul></ac:rich-text-body></ac:structured-macro>',
				"<div data-bullet=\"x\">\n* one\n\n</div>"
			],
			'style' => [
				static fn ( $pm, $lookup, $w ) => new Style(
					ConversionContextTestFactory::fromProcessorArguments( $pm, $w, 1 )
				),
				'<ac:structured-macro ac:name="style"><ac:parameter ac:name="media">print</ac:parameter>'
					. '<ac:plain-text-body><![CDATA[a[lang|=en] { content: "x"; } @media print { b { c: d }}]]>'
					. '</ac:plain-text-body></ac:structured-macro>',
				'{{Style|css=a[lang{{!}}{{=}}en] { content: "x"; } @media print { b { c: d } }' . "\n"
					. "|media=print\n}}"
			],
			'pre' => [
				static fn ( $pm, $lookup, $w ) => new Pre(
					ConversionContextTestFactory::fromProcessorArguments( $pm )
				),
				'<ac:structured-macro ac:name="pre"><ac:rich-text-body>line</ac:rich-text-body></ac:structured-macro>',
				'<pre>line</pre>'
			],
			'pre-whitespace-and-class' => [
				static fn ( $pm, $lookup, $w ) => new Pre(
					ConversionContextTestFactory::fromProcessorArguments( $pm )
				),
				'<ac:structured-macro ac:name="pre"><ac:parameter ac:name="class">c</ac:parameter>'
					. '<ac:plain-text-body><![CDATA[a <b> &' . "\n  c]]>"
					. '</ac:plain-text-body></ac:structured-macro>',
				"<pre class=\"c\">a &lt;b&gt; &amp;\n  c</pre>"
			],
			'pre-markup' => [
				static fn ( $pm, $lookup, $w ) => new Pre(
					ConversionContextTestFactory::fromProcessorArguments( $pm )
				),
				'<ac:structured-macro ac:name="pre"><ac:rich-text-body>a <strong>b</strong></ac:rich-text-body>'
					. '</ac:structured-macro>',
				"<pre>a '''b'''</pre>"
			],
			'clickable' => [
				new Clickable(),
				'<ac:structured-macro ac:name="clickable"><ac:parameter ac:name="link">http://example.org'
					. '</ac:parameter>'
					. '<ac:rich-text-body>click</ac:rich-text-body></ac:structured-macro>',
				'[http://example.org click]'
			],
			'htmlcomment' => [
				static fn ( $pm, $lookup, $w ) => new HtmlComment(
					ConversionContextTestFactory::fromProcessorArguments( $pm )
				),
				'a <ac:structured-macro ac:name="htmlcomment"><ac:rich-text-body>hidden -- text</ac:rich-text-body>'
					. '</ac:structured-macro> b',
				'a <!-- hidden - - text --> b'
			],
			'colgroup-keeps-cells' => [
				[ new Table(), new Colgroup(), new Tbody(), new Tr(), new Td() ],
				'<ac:structured-macro ac:name="table"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="colgroup"><ac:parameter ac:name="span">2</ac:parameter>'
					. '<ac:parameter ac:name="width">100</ac:parameter></ac:structured-macro>'
					. '<ac:structured-macro ac:name="tbody"><ac:rich-text-body><ac:structured-macro ac:name="tr">'
					. '<ac:rich-text-body><ac:structured-macro ac:name="td"><ac:rich-text-body>a</ac:rich-text-body>'
					. '</ac:structured-macro><ac:structured-macro ac:name="td"><ac:rich-text-body>b</ac:rich-text-body>'
					. '</ac:structured-macro></ac:rich-text-body></ac:structured-macro></ac:rich-text-body>'
					. '</ac:structured-macro></ac:rich-text-body></ac:structured-macro>',
				"{| class=\"wikitable\"\n|-\n| a\n| b\n|}"
			],
			'lists' => [
				[ new Ul(), new Ol(), new Li() ],
				'<ac:structured-macro ac:name="ul"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="li">'
						. '<ac:rich-text-body>one</ac:rich-text-body></ac:structured-macro>'
					. '<ac:structured-macro ac:name="li">'
						. '<ac:rich-text-body>two</ac:rich-text-body></ac:structured-macro>'
					. '</ac:rich-text-body></ac:structured-macro>',
				"* one\n* two"
			],
			'table' => [
				[
					new Table(), new Thead(), new Tbody(), new Tr(), new Th(), new Td()
				],
				'<ac:structured-macro ac:name="table"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="thead"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="tr"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="th"><ac:rich-text-body>H</ac:rich-text-body></ac:structured-macro>'
					. '</ac:rich-text-body></ac:structured-macro></ac:rich-text-body></ac:structured-macro>'
					. '<ac:structured-macro ac:name="tbody"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="tr"><ac:rich-text-body>'
					. '<ac:structured-macro ac:name="td"><ac:parameter ac:name="colspan">1</ac:parameter>'
					. '<ac:rich-text-body>C</ac:rich-text-body></ac:structured-macro>'
					. '</ac:rich-text-body></ac:structured-macro></ac:rich-text-body></ac:structured-macro>'
					. '</ac:rich-text-body></ac:structured-macro>',
				"{| class=\"wikitable\"\n|-\n! H\n|-\n| C\n|}"
			],
			'cheese' => [
				static fn ( $pm, $lookup, $w ) => new Cheese(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="cheese">'
					. '<ac:rich-text-body>Gouda!</ac:rich-text-body></ac:structured-macro>',
				'{{Cheese|body = Gouda!}}'
			],
			'lozenge' => [
				static fn ( $pm, $lookup, $w ) => new Lozenge(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="lozenge"><ac:parameter ac:name="title">Done</ac:parameter>'
					. '<ac:parameter ac:name="color">green</ac:parameter></ac:structured-macro>',
				'{{Lozenge|title = Done|color = green}}'
			],
			'roundrect' => [
				static fn ( $pm, $lookup, $w ) => new Roundrect(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="roundrect"><ac:parameter ac:name="title">T</ac:parameter>'
					. '<ac:rich-text-body><p>text</p></ac:rich-text-body></ac:structured-macro>',
				"{{RoundRect\n|title = T\n|body = \n\n\ntext\n\n}}\n"
			],
			'privacy-mark' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyMark(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="privacy-mark"><ac:parameter ac:name="title">PII</ac:parameter>'
					. '</ac:structured-macro>',
				'{{PrivacyMark|title = PII}}'
			],
			'privacy-policy' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyPolicy(
					ConversionContextTestFactory::fromProcessorArguments( $w, 42, $lookup, $pm )
				),
				'<ac:structured-macro ac:name="privacy-policy"></ac:structured-macro>',
				"{{PrivacyPolicy\n}}\n"
			],
			'privacy-policy-page-current-space' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyPolicy(
					ConversionContextTestFactory::fromProcessorArguments( $w, 42, $lookup, $pm )
				),
				'<ac:structured-macro ac:name="privacy-policy"><ac:parameter ac:name="page">Some page</ac:parameter>'
					. '<ac:rich-text-body><p>We log nothing.</p></ac:rich-text-body></ac:structured-macro>',
				"{{PrivacyPolicy\n|page = ABC:Some_page\n|body = \n\n\nWe log nothing.\n\n}}\n"
			],
			'privacy-policy-page-other-space' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyPolicy(
					ConversionContextTestFactory::fromProcessorArguments( $w, 42, $lookup, $pm )
				),
				'<ac:structured-macro ac:name="privacy-policy"><ac:parameter ac:name="page">MKT:Brand Assets'
					. '</ac:parameter>'
					. '<ac:rich-text-body><p>We log nothing.</p></ac:rich-text-body></ac:structured-macro>',
				"{{PrivacyPolicy\n|page = MKT:Brand_Assets\n|body = \n\n\nWe log nothing.\n\n}}\n"
			],
			'privacy-policy-page-unknown' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyPolicy(
					ConversionContextTestFactory::fromProcessorArguments( $w, 42, $lookup, $pm )
				),
				'<ac:structured-macro ac:name="privacy-policy"><ac:parameter ac:name="page">Missing</ac:parameter>'
					. '<ac:rich-text-body><p>We log nothing.</p></ac:rich-text-body></ac:structured-macro>',
				"[[Category:Broken_macro/privacy-policy]]{{PrivacyPolicy\n|page = Confluence_page---42---Missing\n"
					. "|body = \n\n\nWe log nothing.\n\n}}\n"
			],
			'privacy-policy-page-ri-page' => [
				static fn ( $pm, $lookup, $w ) => new PrivacyPolicy(
					ConversionContextTestFactory::fromProcessorArguments( $w, 42, $lookup, $pm )
				),
				'<ac:structured-macro ac:name="privacy-policy"><ac:parameter ac:name="page">'
					. '<ri:page ri:content-title="Brand Assets" ri:space-key="MKT"/></ac:parameter>'
					. '<ac:rich-text-body><p>We log nothing.</p></ac:rich-text-body></ac:structured-macro>',
				"{{PrivacyPolicy\n|page = MKT:Brand_Assets\n|body = \n\n\nWe log nothing.\n\n}}\n"
			],
			'welcome-message' => [
				static fn ( $pm, $lookup, $w ) => new WelcomeMessage(
					ConversionContextTestFactory::fromProcessorArguments( $w, 1, $pm )
				),
				'<ac:structured-macro ac:name="welcome-message"></ac:structured-macro>',
				'{{WelcomeMessage}}'
			],
		];
	}
}
