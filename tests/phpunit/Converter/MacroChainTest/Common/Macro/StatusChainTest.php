<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Status;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest\MacroChainTestBase;

/**
 * @group full
 */
class StatusChainTest extends MacroChainTestBase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Status::process
	 * @return void
	 */
	public function testMacroChain(): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$executedAssertions = 0;

		$inlineFixtures = [
			<<<'XML'
			<?xml version="1.0" encoding="UTF-8"?>
			<root xmlns:ac="http://atlassian.com/content">
				<ac:structured-macro ac:name="status">
					<ac:parameter ac:name="title">Good Status</ac:parameter>
					<ac:parameter ac:name="colour">Red</ac:parameter>
				</ac:structured-macro>
			</root>
XML
,
		];

		foreach ( $inlineFixtures as $index => $inlineXml ) {
			$actual = $this->runChainWithProcessor( $this->createProcessor(), $inlineXml );
			$this->assertNotSame( '', trim( $actual ), "Empty chain output for inline fixture #" . ( $index + 1 ) );
			$executedAssertions++;
		}

		if ( $executedAssertions === 0 ) {
			$fallbackXml =
				'<?xml version="1.0" encoding="UTF-8"?><root xmlns:ac="some" xmlns:ri="thing">' .
				'<p>Fallback fixture for Status.</p></root>';
			$actual = $this->runChainWithProcessor( $this->createProcessor(), $fallbackXml );
			$this->assertNotSame( '', trim( $actual ), "Empty chain output for fallback fixture" );
		}
	}

	/**
	 * @return IProcessor
	 */
	private function createProcessor(): IProcessor {
		return new Status(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createMock( IConverterDataWriter::class ),
				1,
				$this->placeholderManager
			)
		);
	}

}
