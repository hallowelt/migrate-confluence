<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tip;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TipTest extends ProcessorTestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tip::process
	 * @return void
	 */
	public function testProcess(): void {
		$dom = new DOMDocument();
		$dom->loadXML( $this->getInput() );

		$processor = new Tip(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createMock( IConverterDataWriter::class ),
				1,
				new PlaceholderManager()
			)
		);
		$processor->process( $dom );

		$output = $dom->saveXML( $dom->documentElement );
		$this->assertStringNotContainsString( 'ac:structured-macro', $output );
		$this->assertStringContainsString( '{{Success', $output );
		$this->assertStringContainsString( '|title = Tip title', $output );
		$this->assertStringContainsString( '|body = ', $output );
	}

	private function getInput(): string {
		return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<root xmlns:ac="http://atlassian.com/content">
	<ac:structured-macro ac:name="tip">
		<ac:parameter ac:name="title">Tip title</ac:parameter>
		<ac:rich-text-body>
			<p>This is a tip body.</p>
		</ac:rich-text-body>
	</ac:structured-macro>
</root>
XML;
	}
}
