<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Processor;

use HalloWelt\MigrateConfluence\Extractor\Processor\UncollideAttachmentFilenames;
use HalloWelt\MigrateConfluence\Tests\Extractor\Preprocessor\PreprocessorTestHelper;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class UncollideAttachmentFilenamesTest extends TestCase {
	use PreprocessorTestHelper;

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\UncollideAttachmentFilenames::execute
	 */
	public function testUncollidesAcrossAttachmentTablesAndPreservesNamespace(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage( 600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], [] );
		$workspaceDB->addBlogPost( 700, 1000, 'Blog', 'blog', 'TEST:Blog', 'current', '', '', '1', -1, [], [], [], [] );

		$workspaceDB->addAttachment(
			601, 1000, 'report.pdf', 'pdf', 600, 'current', '1', '20231218095726', '', -1, '/a', [], [], []
		);
		$workspaceDB->addAttachment(
			602, 1000, 'report.pdf', 'pdf', 700, 'current', '1', '20231118095726', '', -1, '/b', [], [], []
		);
		$workspaceDB->addAttachment(
			603, 1000, 'report_602.pdf', 'pdf', 700, 'current', '1', '20231018095726', '', -1, '/c', [], [], []
		);
		$workspaceDB->addAttachment(
			604, 1000, 'report.pdf', 'pdf', 700, 'current', '1', '20230918095726', '', -1, '/d', [], [], []
		);

		$workspaceDB->addPageAttachment( 601, 600, 'report.pdf', 'TEST:report.pdf' );
		$workspaceDB->addBlogPostAttachment( 602, 700, 'report.pdf', 'TEST:report.pdf' );
		$workspaceDB->addAdditionalAttachment( 603, 'report_602.pdf', 'TEST:report_602.pdf' );
		$workspaceDB->addAdditionalAttachment( 604, 'report.pdf', 'TEST:report.pdf' );

		$processor = new UncollideAttachmentFilenames(
			$workspaceDB,
			$writer,
			new MigrationConfig( [ 'ext-ns-file-repo-compat' => true ] )
		);
		$processor->execute();

		$actualTitles = [];
		foreach ( [
			$workspaceDB->getPageAttachments(),
			$workspaceDB->getBlogPostAttachments(),
			$workspaceDB->getAdditionalAttachments(),
		] as $rows ) {
			foreach ( $rows as $row ) {
				$actualTitles[(int)$row['attachment_id']] = $row['target_attachment_filename'];
			}
		}

		$this->assertSame(
			[
				601 => 'TEST:report_(601).pdf',
				602 => 'TEST:report_(602).pdf',
				603 => 'TEST:report_602_(603).pdf',
				604 => 'TEST:report_(604).pdf',
			],
			$actualTitles
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\UncollideAttachmentFilenames::execute
	 */
	public function testSameFilenameInDifferentNamespacesDoesNotCollide(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'ONE', 'Space One', 'ONE', '', '', -1, -1 );
		$workspaceDB->addSpace( 2000, 'TWO', 'Space Two', 'TWO', '', '', -1, -1 );
		$workspaceDB->addSpace( 3000, 'THREE', 'Space Three', 'THREE', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'ONE', 'shared-wiki', 'NS_ONE', '' );
		$workspaceDB->addWikisConfig( 'TWO', 'shared-wiki', 'NS_TWO', '' );
		$workspaceDB->addWikisConfig( 'THREE', 'shared-wiki', 'NS_ONE', '' );
		$workspaceDB->addPage( 600, 1000, 'Page', 'page', 'ONE:Page', 'current', '', '', '1', -1, -1, [], [], [], [] );
		$workspaceDB->addPage( 700, 2000, 'Page', 'page', 'TWO:Page', 'current', '', '', '1', -1, -1, [], [], [], [] );
		$workspaceDB->addPage(
			800, 3000, 'Page', 'page', 'THREE:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);

		$workspaceDB->addAttachment(
			601, 1000, 'report.pdf', 'pdf', 600, 'current', '1', '20231218095726', '', -1, '/a', [], [], []
		);
		$workspaceDB->addAttachment(
			701, 2000, 'report.pdf', 'pdf', 700, 'current', '1', '20231118095726', '', -1, '/b', [], [], []
		);
		$workspaceDB->addAttachment(
			702, 3000, 'report.pdf', 'pdf', 800, 'current', '1', '20231018095726', '', -1, '/c', [], [], []
		);
		$workspaceDB->addPageAttachment( 601, 600, 'report.pdf', 'NS_ONE:report.pdf' );
		$workspaceDB->addPageAttachment( 701, 700, 'report.pdf', 'NS_TWO:report.pdf' );
		$workspaceDB->addPageAttachment( 702, 800, 'report.pdf', 'NS_ONE:report.pdf' );

		$processor = new UncollideAttachmentFilenames(
			$workspaceDB,
			$writer,
			new MigrationConfig( [ 'ext-ns-file-repo-compat' => true ] )
		);
		$processor->execute();

		$actualTitles = [];
		foreach ( $workspaceDB->getPageAttachments() as $row ) {
			$actualTitles[(int)$row['attachment_id']] = $row['target_attachment_filename'];
		}

		$this->assertSame(
			[
				601 => 'NS_ONE:report_(601).pdf',
				701 => 'NS_TWO:report.pdf',
				702 => 'NS_ONE:report_(702).pdf',
			],
			$actualTitles
		);
	}
}
