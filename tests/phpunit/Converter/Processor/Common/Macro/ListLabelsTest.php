<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

class ListLabelsTest extends ProcessorTestCase {

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels::process */
	public function testRendersStructuredMacroWithCountAndExcludedLabels(): void {
		$dom = $this->processMarkup(
			'<xml xmlns:ac="some" xmlns:ri="thing"><p><ac:structured-macro ac:name="listlabels">'
			. '<ac:parameter ac:name="spaceKey"><ri:space ri:space-key="MKT"/></ac:parameter>'
			. '<ac:parameter ac:name="count">2</ac:parameter>'
			. '<ac:parameter ac:name="excludedLabels">alpha</ac:parameter>'
			. '</ac:structured-macro></p></xml>'
		);

		$this->assertSame(
			'[[:Category:Beta|Beta]], [[:Category:Zeta|Zeta]]',
			$dom->getElementsByTagName( 'p' )->item( 0 )?->textContent
		);
	}

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels::process */
	public function testRendersInlineAndLegacyMacroForms(): void {
		$dom = $this->processMarkup(
			'<xml xmlns:ac="some"><p>{listlabels:spaceKey=MKT|count=1}</p>'
			. '<p><ac:macro ac:name="listlabels"/></p></xml>'
		);

		$this->assertSame(
			'[[:Category:Alpha|Alpha]]',
			$dom->getElementsByTagName( 'p' )->item( 0 )?->textContent
		);
		$this->assertSame(
			'[[:Category:Current|Current]]',
			$dom->getElementsByTagName( 'p' )->item( 1 )?->textContent
		);
	}

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ListLabels::process */
	public function testMarksUnsupportedParametersAsBrokenMacro(): void {
		$dom = $this->processMarkup(
			'<xml xmlns:ac="some"><p><ac:structured-macro ac:name="listlabels">'
			. '<ac:parameter ac:name="unknown">value</ac:parameter>'
			. '</ac:structured-macro></p></xml>'
		);

		$this->assertSame(
			'[[Category:Broken_macro/listlabels]]',
			$dom->getElementsByTagName( 'p' )->item( 0 )?->textContent
		);
	}

	/** Converts input markup into the macro processor's wikitext output. */
	private function processMarkup( string $input ): DOMDocument {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$targetPage = $workspaceDB->getPageByWikiTitle( 'MKT:MyPage' );
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:SomePage' );
		$this->assertNotNull( $targetPage );
		$this->assertNotNull( $currentPage );
		$this->assertTrue(
			$workspaceDB->addPageMeta(
				(int)$targetPage['page_id'],
				[ 'categories' => [ 'alpha', 'beta', 'zeta' ] ]
			)
		);
		$this->assertTrue(
			$workspaceDB->addPageMeta(
				(int)$currentPage['page_id'],
				[ 'categories' => [ 'current' ] ]
			)
		);

		$dataLookup = new DBConversionDataLookup( $workspaceDB );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'SomePage',
			'ABC:SomePage'
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML( $input ) );
		( new ListLabels( $context ) )->process( $dom );

		return $dom;
	}
}
