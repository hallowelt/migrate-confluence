<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TasksReport;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TasksReportTest extends ProcessorTestCase {
	/**
	 * @var mixed
	 */
	private $dataLookup;

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TasksReport::preprocess
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );

		$input = $this->getInput();

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new TasksReport(
			ConversionContextTestFactory::fromProcessorArguments( $this->dataLookup, new PlaceholderManager() )
		);
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$expectedOutput = $this->getExpectedOutput();

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TasksReport::doProcessMacro
	 * @dataProvider provideParameterCases
	 * @param string $params
	 * @param string $expected
	 * @return void
	 */
	public function testParameters( string $params, string $expected ): void {
		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$placeholderManager = new PlaceholderManager();

		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="a" xmlns:ri="b"><ac:structured-macro ac:name="tasks-report-macro">'
			. $params . '</ac:structured-macro></xml>'
		);
		( new TasksReport(
			ConversionContextTestFactory::fromProcessorArguments( $dataLookup, $placeholderManager )
		) )->process( $dom );

		$this->assertSame(
			$expected,
			$placeholderManager->replacePlaceholders( $dom->documentElement->textContent )
		);
	}

	/**
	 * @return array
	 */
	public function provideParameterCases(): array {
		return [
			'no parameters' => [
				'',
				'<taskreport status="unchecked"/>'
			],
			'incomplete status' => [
				'<ac:parameter ac:name="status">incomplete</ac:parameter>',
				'<taskreport status="unchecked"/>'
			],
			'complete status' => [
				'<ac:parameter ac:name="status">complete</ac:parameter>',
				'<taskreport status="checked"/>'
			],
			'known and unknown assignee' => [
				'<ac:parameter ac:name="assignees"><ri:user ri:userkey="123456"/>'
				. '<ri:user ri:userkey="unknownkey"/></ac:parameter>',
				'<taskreport status="unchecked" user="TheFirstUser|unknownkey"/>'
			],
			'several spaces' => [
				'<ac:parameter ac:name="spaces">MT,AB,CD</ac:parameter>',
				'<taskreport status="unchecked" namespaces="MT|AB|CD"/>'
			],
		];
	}

	protected function getInput(): string {
		return file_get_contents( $this->dir . '/task-report-macro-preserve-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( $this->dir . '/task-report-macro-preserve-output.xml' );
	}
}
