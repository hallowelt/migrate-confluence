<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Decision;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;

class DecisionTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Decision::process
	 */
	public function testRendersDecisionFieldsAndBodyAsStaticTable(): void {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="http://atlassian.com/content"'
			. ' xmlns:ri="http://atlassian.com/resource/identifier">'
			. '<ac:structured-macro ac:name="decision">'
			. '<ac:parameter ac:name="title">Adopt Rust</ac:parameter>'
			. '<ac:parameter ac:name="status">decided</ac:parameter>'
			. '<ac:parameter ac:name="owner"><ri:user ri:account-id="12345"/></ac:parameter>'
			. '<ac:parameter ac:name="date">2024-01-10</ac:parameter>'
			. '<ac:parameter ac:name="due-date">2024-02-01</ac:parameter>'
			. '<ac:parameter ac:name="outcome">Approved</ac:parameter>'
			. '<ac:parameter ac:name="custom-field">Preserved</ac:parameter>'
			. '<ac:rich-text-body><p>Decision details</p></ac:rich-text-body>'
			. '</ac:structured-macro></root>'
		);

		( new Decision() )->process( $dom );

		$table = $dom->getElementsByTagName( 'table' )->item( 0 );
		$this->assertNotNull( $table );
		$this->assertSame( 'confluence-decision', $table->getAttribute( 'class' ) );
		$this->assertSame( 8, $dom->getElementsByTagName( 'tr' )->length );
		$this->assertSame(
			0,
			$dom->getElementsByTagNameNS( 'http://atlassian.com/content', 'structured-macro' )->length
		);
		$this->assertStringContainsString( 'Due date', $dom->textContent );
		$this->assertStringContainsString( 'custom-field', $dom->textContent );
		$this->assertStringContainsString( 'Preserved', $dom->textContent );
		$this->assertStringContainsString( 'Decision details', $dom->textContent );
		$this->assertSame(
			1,
			$dom->getElementsByTagNameNS( 'http://atlassian.com/resource/identifier', 'user' )->length
		);
	}
}
