<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HTML;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

class HTMLTest extends ProcessorTestCase {

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HTML::process */
	public function testRendersPlainAndRichTextBodiesThroughTemplate(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:SomePage' );
		$this->assertNotNull( $currentPage );
		$writer = $this->createMock( IConverterDataWriter::class );
		$expectedSpaceId = (int)$currentPage['space_id'];
		$writer->expects( $this->exactly( 4 ) )
			->method( 'registerDefaultPage' )
			->willReturnCallback(
				function (
					int $spaceId,
					string $pageName,
					string $namespace = 'Template'
				) use ( $expectedSpaceId ): bool {
					$this->assertSame( $expectedSpaceId, $spaceId );
					$this->assertContains(
						[ $pageName, $namespace ],
						[ [ 'HTML', 'Widget' ], [ 'HTML', 'Template' ] ]
					);
					return true;
				}
			);
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$writer,
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'SomePage',
			'ABC:SomePage'
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML(
			'<xml xmlns:ac="some">'
			. '<ac:structured-macro ac:name="html"><ac:plain-text-body><![CDATA['
			. '<div>left|right=value {{template}}</div>'
			. ']]></ac:plain-text-body></ac:structured-macro>'
			. '<ac:macro ac:name="html"><ac:rich-text-body><strong>rich|body</strong>'
			. '</ac:rich-text-body></ac:macro></xml>'
		) );

		( new HTML( $context ) )->process( $dom );

		$this->assertSame(
			'{{HTML|html=<div>left{{!}}right{{=}}value { {template} }</div>}}'
				. "\n\n"
				. '{{HTML|html=<strong>rich{{!}}body</strong>}}',
			$context->placeholderManager->replacePlaceholders( $dom->documentElement->textContent )
		);
	}

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HTML::process */
	public function testMarksMacroWithoutBodyAsBroken(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:SomePage' );
		$this->assertNotNull( $currentPage );
		$writer = $this->createMock( IConverterDataWriter::class );
		$writer->expects( $this->never() )->method( 'registerDefaultPage' );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$writer,
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'SomePage',
			'ABC:SomePage'
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML(
			'<xml xmlns:ac="some"><ac:structured-macro ac:name="html"/></xml>'
		) );

		( new HTML( $context ) )->process( $dom );

		$this->assertSame(
			'[[Category:Broken_macro/html]]',
			$dom->documentElement->textContent
		);
	}
}
