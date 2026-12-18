<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentReportTable;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class ContentReportTableTest extends ProcessorTestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentReportTable::process
	 */
	public function testRendersMatchingPagesAndBlogPostsWithCollapsedOverflow(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addSpace( $workspaceDB, 1, 'OPS' );
		$this->addSpace( $workspaceDB, 2, 'DEV' );
		$workspaceDB->addUser( 'creator-a', 'Alice', '', [] );
		$workspaceDB->addUser( 'creator-b', 'Bob', '', [] );

		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			1,
			'Procedure Page',
			'OPS:Procedure_Page',
			'20240101000000',
			'creator-a'
		);
		$workspaceDB->addPageMeta( 100, [ 'categories' => [ 'ops-runbook' ] ] );
		$this->addBlogPostVersion(
			$workspaceDB,
			200,
			-1,
			1,
			'Release Notes',
			'Blog:OPS/Release_Notes',
			'20240301000000',
			'creator-b'
		);
		$workspaceDB->addBlogPostMeta( 200, [ 'categories' => [ 'deploy' ] ] );
		$this->addPageVersion(
			$workspaceDB,
			300,
			-1,
			2,
			'Development Page',
			'DEV:Development_Page',
			'20240601000000',
			'creator-a'
		);
		$workspaceDB->addPageMeta( 300, [ 'categories' => [ 'deploy' ] ] );

		$dom = $this->createReportDocument( 'ops-runbook, deploy', 'OPS', 1 );
		$this->createProcessor( $workspaceDB, 1, 900 )->process( $dom );

		$output = $dom->textContent;
		$this->assertStringContainsString( '{{ContentReportTable', $output );
		$this->assertStringContainsString( '|maxResults=1', $output );
		$this->assertStringContainsString( '[[Blog:OPS/Release_Notes{{!}}Release Notes]]', $output );
		$this->assertStringContainsString( 'Bob', $output );
		$this->assertStringContainsString( '2024-03-01', $output );
		$this->assertStringContainsString( 'mw-collapsible mw-collapsed', $output );
		$this->assertStringContainsString( '[[OPS:Procedure_Page{{!}}Procedure Page]]', $output );
		$this->assertStringNotContainsString( 'Development Page', $output );
		$this->assertSame(
			[ 'ContentReportTable' ],
			$workspaceDB->getRegisteredDefaultPagesForSpaceId( 1, 'Template' )['Template'] ?? []
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentReportTable::process
	 */
	public function testHistoricalBlogReportUsesAsOfPageAndBlogVersionsAndIgnoresLabels(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createEmpty();
		$this->addSpace( $workspaceDB, 1, 'OPS' );
		$this->addSpace( $workspaceDB, 2, 'REPORTS' );

		$this->addPageVersion(
			$workspaceDB,
			100,
			-1,
			1,
			'Current Procedure',
			'OPS:Procedure',
			'20240101000000',
			'author'
		);
		$this->addPageVersion(
			$workspaceDB,
			101,
			100,
			1,
			'Historical Procedure',
			'',
			'20220101000000',
			'author'
		);
		$workspaceDB->addPageMeta( 100, [ 'categories' => [ 'other-label' ] ] );
		$workspaceDB->addPageMeta( 101, [ 'categories' => [ 'other-label' ] ] );

		$this->addBlogPostVersion(
			$workspaceDB,
			200,
			-1,
			1,
			'Current Blog',
			'Blog:OPS/Current',
			'20240101000000',
			'author'
		);
		$this->addBlogPostVersion(
			$workspaceDB,
			201,
			200,
			1,
			'Historical Blog',
			'',
			'20230101000000',
			'author'
		);
		$workspaceDB->addBlogPostMeta( 200, [ 'categories' => [ 'other-label' ] ] );
		$workspaceDB->addBlogPostMeta( 201, [ 'categories' => [ 'other-label' ] ] );

		$this->addBlogPostVersion(
			$workspaceDB,
			900,
			-1,
			2,
			'Report',
			'Blog:REPORTS/Report',
			'20240101000000',
			'author'
		);
		$this->addBlogPostVersion(
			$workspaceDB,
			901,
			900,
			2,
			'Report',
			'',
			'20230101000000',
			'author'
		);

		$dom = $this->createReportDocument( 'no-such-label', 'OPS', 20 );
		$this->createProcessor( $workspaceDB, 2, 901, true, 'blogPost' )->process( $dom );

		$output = $dom->textContent;
		$this->assertStringContainsString( 'Historical Blog', $output );
		$this->assertStringContainsString( 'Historical Procedure', $output );
		$this->assertStringNotContainsString( 'Current Blog', $output );
		$this->assertStringNotContainsString( 'Current Procedure', $output );
		$this->assertLessThan(
			strpos( $output, 'Historical Procedure' ),
			strpos( $output, 'Historical Blog' )
		);
	}

	private function addSpace( WorkspaceDB $workspaceDB, int $spaceId, string $spaceKey ): void {
		$workspaceDB->addSpace( $spaceId, $spaceKey, $spaceKey, $spaceKey, '', '', 0, 0 );
	}

	private function addPageVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		int $originalVersionId,
		int $spaceId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		string $creator
	): void {
		$workspaceDB->addPage(
			$pageId,
			$spaceId,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			$originalVersionId === -1 ? 'current' : 'historical',
			$timestamp,
			$creator,
			$originalVersionId === -1 ? '2' : '1',
			$originalVersionId,
			-1,
			[],
			[],
			[ 'creator' => $creator ],
			[]
		);
	}

	private function addBlogPostVersion(
		WorkspaceDB $workspaceDB,
		int $pageId,
		int $originalVersionId,
		int $spaceId,
		string $title,
		string $wikiTitle,
		string $timestamp,
		string $creator
	): void {
		$workspaceDB->addBlogPost(
			$pageId,
			$spaceId,
			$title,
			mb_strtolower( $title ),
			$wikiTitle,
			$originalVersionId === -1 ? 'current' : 'draft',
			$timestamp,
			$creator,
			$originalVersionId === -1 ? '2' : '1',
			$originalVersionId,
			[],
			[],
			[ 'creator' => $creator ],
			[]
		);
	}

	private function createReportDocument( string $labels, string $spaces, int $maxResults ): DOMDocument {
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="http://atlassian.com/content">'
			. '<ac:structured-macro ac:name="content-report-table">'
			. '<ac:parameter ac:name="labels">' . htmlspecialchars( $labels, ENT_XML1 ) . '</ac:parameter>'
			. '<ac:parameter ac:name="spaces">' . htmlspecialchars( $spaces, ENT_XML1 ) . '</ac:parameter>'
			. '<ac:parameter ac:name="maxResults">' . $maxResults . '</ac:parameter>'
			. '</ac:structured-macro></root>'
		);
		return $dom;
	}

	private function createProcessor(
		WorkspaceDB $workspaceDB,
		int $spaceId,
		int $pageId,
		bool $includeHistory = false,
		string $contentType = 'page'
	): ContentReportTable {
		return new ContentReportTable(
			ConversionContextTestFactory::fromProcessorArguments(
				new DBConversionDataLookup( $workspaceDB ),
				new MigrationConfig( [ 'include-history' => $includeHistory ] ),
				new ConverterDirectDataWriter( $workspaceDB ),
				$spaceId,
				$pageId,
				'Report',
				'Report',
				$contentType
			)
		);
	}
}
