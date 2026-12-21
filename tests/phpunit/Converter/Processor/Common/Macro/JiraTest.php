<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class JiraTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcess() {
		$placeholderManager = new PlaceholderManager();
		$jiraMacroProcessor = new Jira(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createConverterDataWriter(),
				1,
				$placeholderManager
			)
		);
		$dom = new \DOMDocument();
		$dom->load(
			dirname( __DIR__, 4 ) . '/data/jira-macro-input.xml'
		);
		$expectedDOM = new \DOMDocument();
		$expectedDOM->load(
			dirname( __DIR__, 4 ) . '/data/jira-macro-output.xml'
		);

		$jiraMacroProcessor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );

		$this->assertDomXmlEquals( $expectedDOM, $dom );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessJql() {
		$this->doTest( 'jira-macro-jql-input.xml', 'jira-macro-jql-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessBrokenMacro() {
		$this->doTest( 'jira-macro-broken-input.xml', 'jira-macro-broken-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessKeyWinsOverJql() {
		$this->doTest( 'jira-macro-key-wins-input.xml', 'jira-macro-key-wins-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessJqlBoard() {
		$this->doTest( 'jira-macro-jql-board-input.xml', 'jira-macro-jql-board-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessJqlTimeline() {
		$this->doTest( 'jira-macro-jql-timeline-input.xml', 'jira-macro-jql-timeline-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessJqlCalendar() {
		$this->doTest( 'jira-macro-jql-calendar-input.xml', 'jira-macro-jql-calendar-output.xml' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira::process
	 * @return void
	 */
	public function testProcessJqlSummary() {
		$this->doTest( 'jira-macro-jql-summary-input.xml', 'jira-macro-jql-summary-output.xml' );
	}

	/**
	 * @param string $inputFile
	 * @param string $outputFile
	 */
	private function doTest( string $inputFile, string $outputFile ): void {
		$placeholderManager = new PlaceholderManager();
		$processor = new Jira(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createConverterDataWriter(),
				1,
				$placeholderManager
			)
		);
		$dom = new \DOMDocument();
		$dom->load( dirname( __DIR__, 4 ) . '/data/' . $inputFile );
		$expectedDom = new \DOMDocument();
		$expectedDom->load( dirname( __DIR__, 4 ) . '/data/' . $outputFile );
		$processor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );
		$this->assertDomXmlEquals( $expectedDom, $dom );
	}

	/**
	 * @return IConverterDataWriter
	 */
	protected function createConverterDataWriter(): IConverterDataWriter {
		return $this->createMock( IConverterDataWriter::class );
	}
}
