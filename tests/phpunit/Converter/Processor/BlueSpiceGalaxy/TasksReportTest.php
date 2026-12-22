<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\BlueSpiceGalaxy;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class TasksReportTest extends ProcessorTestCase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 3 ) . '/data/task-report-macro-preserve-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents(
			dirname( __DIR__, 3 ) . '/data/BlueSpiceGalaxy/task-report-macro-output.xml'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport::process
	 * @return void
	 */
	public function testProcess() {
		$dom = new DOMDocument();
		$dom->loadXML( $this->getInput() );

		$processor = new TasksReport(
			ConversionContextTestFactory::fromProcessorArguments( new PlaceholderManager() )
		);
		$processor->process( $dom );

		$this->assertEquals( $this->getExpectedOutput(), $dom->saveXML() );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TasksReport::doProcessMacro
	 * @dataProvider provideParameterCases
	 * @param string $params
	 * @param string $expected
	 * @param int|null $spaceId
	 * @return void
	 */
	public function testParameters( string $params, string $expected, ?int $spaceId = null ): void {
		$workspaceDb = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$placeholderManager = new PlaceholderManager();

		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="a" xmlns:ri="b"><ac:structured-macro ac:name="tasks-report-macro">'
			. $params . '</ac:structured-macro></xml>'
		);
		( new TasksReport( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDb ), $placeholderManager, $spaceId
		) ) )->process( $dom );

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
			'no parameters' => [ '', '<galaxy_tasks />' ],
			'empty and editor-internal parameters are dropped' => [
				'<ac:parameter ac:name="creators" /><ac:parameter ac:name="isMissingRequiredParameters">true'
				. '</ac:parameter>',
				'<galaxy_tasks />'
			],
			'incomplete status' => [
				'<ac:parameter ac:name="status">incomplete</ac:parameter>',
				'<galaxy_tasks status="open" />'
			],
			'both states' => [
				'<ac:parameter ac:name="status">complete,incomplete</ac:parameter>',
				'<galaxy_tasks status="all" />'
			],
			'known and unknown assignee, creator' => [
				'<ac:parameter ac:name="assignees"><ri:user ri:userkey="123456"/><ri:user ri:userkey="unknownkey"/>'
				. '</ac:parameter><ac:parameter ac:name="creators"><ri:user ri:userkey="789456"/></ac:parameter>',
				'<galaxy_tasks assignees="TheFirstUser,unknownkey" creators="TheSecondUser" />'
			],
			'space keys are not supported' => [
				'<ac:parameter ac:name="spaces">ABC,MKT</ac:parameter>',
				'<galaxy_tasks /><!-- tasks-report-macro parameters not fully migrated: spaces=ABC, spaces=MKT -->',
				42
			],
			'current space' => [
				'<ac:parameter ac:name="spaces">@self</ac:parameter>',
				'<galaxy_tasks namespaces="ABC" wikis="local" />',
				42
			],
			'all spaces' => [
				'<ac:parameter ac:name="spaces">@all</ac:parameter>',
				'<galaxy_tasks />',
				42
			],
			'unsupported space selector' => [
				'<ac:parameter ac:name="spaces">@favourite</ac:parameter>',
				'<galaxy_tasks /><!-- tasks-report-macro parameters not fully migrated: spaces=@favourite -->'
			],
			'pages and labels' => [
				'<ac:parameter ac:name="pages"><ri:page ri:content-title="SomePage" ri:space-key="ABC"/>'
				. '<ri:page ri:content-title="Unknown page"/></ac:parameter>'
				. '<ac:parameter ac:name="labels">todo,Team Plan</ac:parameter>',
				'<galaxy_tasks pages="ABC:SomePage" categories="Todo|Team Plan" />'
				. '<!-- tasks-report-macro parameters not fully migrated: pages=Unknown page -->'
			],
			'dates, page size and unsupported parameters' => [
				'<ac:parameter ac:name="duedateFrom">2024-01-31</ac:parameter>'
				. '<ac:parameter ac:name="createddateTo">31 Jan 2024</ac:parameter>'
				. '<ac:parameter ac:name="pageSize">5</ac:parameter>'
				. '<ac:parameter ac:name="sortBy">assignee</ac:parameter>',
				'<galaxy_tasks duefrom="2024-01-31" limit="5" />'
				. '<!-- tasks-report-macro parameters not fully migrated: '
				. 'createddateTo=31 Jan 2024, sortBy=assignee -->'
			],
		];
	}
}
