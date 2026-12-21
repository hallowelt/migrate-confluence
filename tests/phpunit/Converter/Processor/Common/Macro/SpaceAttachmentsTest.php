<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

class SpaceAttachmentsTest extends ProcessorTestCase {

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments::process */
	public function testRendersSpaceAndCurrentSpaceAttachments(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$targetPage = $workspaceDB->getPageByWikiTitle( 'MKT:MyPage' );
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:Main Page' );
		$this->assertNotNull( $targetPage );
		$this->assertNotNull( $currentPage );
		$this->addAttachment( $workspaceDB, $targetPage, 91001, 'report|final.pdf', 'MKT_MyPage-report.pdf' );
		$this->addAttachment(
			$workspaceDB,
			$currentPage,
			91002,
			'diagram.png',
			'ABC_SomePage-diagram.png'
		);

		$dataLookup = new DBConversionDataLookup( $workspaceDB );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'Main Page',
			'ABC:Main Page'
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML(
			'<xml xmlns:ac="some" xmlns:ri="thing">'
			. '<p><ac:structured-macro ac:name="space-attachments">'
			. '<ac:parameter ac:name="space"><ri:space ri:space-key="MKT"/></ac:parameter>'
			. '<ac:parameter ac:name="showFilter">false</ac:parameter>'
			. '</ac:structured-macro></p>'
			. '<p>{space-attachments:showFilter=false}</p></xml>'
		) );

		( new SpaceAttachments( $context ) )->process( $dom );

		$paragraphs = $dom->getElementsByTagName( 'p' );
		$spaceAttachmentsText = $context->placeholderManager->replacePlaceholders(
			$paragraphs->item( 0 )?->textContent ?? ''
		);
		$inlineSpaceAttachmentsText = $context->placeholderManager->replacePlaceholders(
			$paragraphs->item( 1 )?->textContent ?? ''
		);
		$this->assertStringContainsString( '{{SpaceAttachments|', $spaceAttachmentsText );
		$this->assertStringContainsString(
			'[[Media:MKT_MyPage-report.pdf|report&#124;final.pdf]]',
			$spaceAttachmentsText
		);
		$this->assertStringNotContainsString(
			'ABC_SomePage-diagram.png',
			$spaceAttachmentsText
		);
		$this->assertStringContainsString( '{{SpaceAttachments|', $inlineSpaceAttachmentsText );
		$this->assertStringContainsString(
			'[[Media:ABC_SomePage-diagram.png|diagram.png]]',
			$inlineSpaceAttachmentsText
		);
		$this->assertStringNotContainsString(
			'MKT_MyPage-report.pdf',
			$inlineSpaceAttachmentsText
		);
	}

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments::process */
	public function testMarksUnsupportedParametersAndInvalidSpacesAsBrokenMacro(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:Main Page' );
		$this->assertNotNull( $currentPage );
		$dataLookup = new DBConversionDataLookup( $workspaceDB );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			$dataLookup,
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			(int)$currentPage['page_id'],
			'Main Page',
			'ABC:Main Page'
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML(
			'<xml xmlns:ac="some">'
			. '<p><ac:structured-macro ac:name="space-attachments">'
			. '<ac:parameter ac:name="unknown">value</ac:parameter>'
			. '</ac:structured-macro></p>'
			. '<p>{space-attachments:space=UNKNOWN}</p></xml>'
		) );

		( new SpaceAttachments( $context ) )->process( $dom );

		$this->assertSame(
			'[[Category:Broken_macro/space-attachments]]',
			$dom->getElementsByTagName( 'p' )->item( 0 )?->textContent
		);
		$this->assertSame(
			'[[Category:Broken_macro/space-attachments]]',
			$dom->getElementsByTagName( 'p' )->item( 1 )?->textContent
		);
	}

	/** @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceAttachments::process */
	public function testDoesNotConvertMacroOnHistoricalHomepageVersion(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$currentPage = $workspaceDB->getPageByWikiTitle( 'ABC:Main Page' );
		$this->assertNotNull( $currentPage );
		$historicalPageId = 91003;
		$this->assertTrue( $workspaceDB->addPage(
			$historicalPageId,
			(int)$currentPage['space_id'],
			'Main Page',
			'main page',
			'',
			'historical',
			'20230101000000',
			'',
			'1',
			(int)$currentPage['page_id'],
			-1,
			[],
			[],
			[],
			[]
		) );
		$context = ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			$this->createConverterDataWriter(),
			(int)$currentPage['space_id'],
			$historicalPageId,
			'Main Page',
			'not_current_revision_' . $historicalPageId
		);
		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML(
			'<xml xmlns:ac="some">'
			. '<p><ac:structured-macro ac:name="space-attachments">'
			. '</ac:structured-macro></p>'
			. '<p>{space-attachments:showFilter=false}</p></xml>'
		) );

		( new SpaceAttachments( $context ) )->process( $dom );

		$this->assertSame(
			'',
			$dom->getElementsByTagName( 'p' )->item( 0 )?->textContent
		);
		$this->assertSame(
			'{space-attachments:showFilter=false}',
			$dom->getElementsByTagName( 'p' )->item( 1 )?->textContent
		);
		$this->assertSame(
			1,
			$dom->getElementsByTagNameNS( 'some', 'structured-macro' )->length
		);
	}

	/** Stores a synthetic attachment for one current page. */
	private function addAttachment(
		WorkspaceDB $workspaceDB,
		array $page,
		int $attachmentId,
		string $originalFilename,
		string $targetFilename
	): void {
		$this->assertTrue( $workspaceDB->addAttachment(
			$attachmentId,
			(int)$page['space_id'],
			$originalFilename,
			pathinfo( $originalFilename, PATHINFO_EXTENSION ),
			(int)$page['page_id'],
			'current',
			'1',
			'2024-01-01T00:00:00.000Z',
			'',
			-1,
			'',
			[],
			[],
			[]
		) );
		$this->assertTrue( $workspaceDB->addPageAttachment(
			$attachmentId,
			(int)$page['page_id'],
			$originalFilename,
			$targetFilename
		) );
	}
}
