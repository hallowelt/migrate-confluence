<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Preprocessor;

use HalloWelt\MigrateConfluence\Extractor\Preprocessor\UncollideAttachmentFilenames;
use HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class UpdatePageAttachmentTableTest extends TestCase {
	use PreprocessorTestHelper;

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithEmptyMigrationConfig(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);
		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount( 1, $pageAttachments, 'empty-config: expected exactly one page attachment entry.' );
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'File.txt';
		$message = "empty-config: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testKeepsBaseFilenamesBeforeCollisionFinalization(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);
		$workspaceDB->addAttachment(
			602, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/b', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount( 2, $pageAttachments );
		$this->assertSame(
			$pageAttachments[0]['target_attachment_filename'],
			$pageAttachments[1]['target_attachment_filename']
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testHistoryVersionsGetNoTitleAndHeadKeepsPlainName(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		// Head has the highest ID, the old version points to it
		$workspaceDB->addAttachment(
			602, 1000, 'file.txt', 'txt', 600, 'current', '2', '', '', -1, '/tmp/b', [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', 602, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();
		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount( 1, $pageAttachments );
		$this->assertSame( 602, (int)$pageAttachments[0]['attachment_id'] );
		$this->assertSame( 'File.txt', $pageAttachments[0]['target_attachment_filename'] );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testAllCollidingAttachmentsGetAnAttachmentIdSuffix(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '20230907081424', '', -1, '/tmp/a', [], [], []
		);
		$workspaceDB->addAttachment(
			602, 1000, 'file.txt', 'txt', 600, 'current', '1', '20230803172749', '', -1, '/tmp/b', [], [], []
		);
		$workspaceDB->addAttachment(
			603, 1000, 'file.txt', 'txt', 600, 'current', '1', '20231218095726', '', -1, '/tmp/c', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();
		( new UncollideAttachmentFilenames( $workspaceDB, $writer, new MigrationConfig( [] ) ) )->execute();

		$titles = [];
		foreach ( $workspaceDB->getPageAttachments() as $row ) {
			$titles[(int)$row['attachment_id']] = $row['target_attachment_filename'];
		}
		$this->assertSame(
			[
				603 => 'File_(603).txt',
				601 => 'File_(601).txt',
				602 => 'File_(602).txt',
			],
			$titles
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testAddsMissingFileExtensionToBaseFilename(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);
		$workspaceDB->addAttachment(
			602, 1000, 'file', 'txt', 600, 'current', '1', '', '', -1, '/tmp/b', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();

		$targetFilenames = array_column( $workspaceDB->getPageAttachments(), 'target_attachment_filename' );
		$this->assertSame( [ 'File.txt', 'File.txt' ], $targetFilenames );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithExtNsFileRepo(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [
			'ext-ns-file-repo-compat' => true
		] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount(
			1,
			$pageAttachments,
			'ext-ns-file-repo-compat: expected exactly one page attachment entry.'
		);
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'TEST:file.txt';
		$message = "ext-ns-file-repo-compat: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithSpaceMapping(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'TEST', 'test-wiki', 'MYTEST', '' );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount( 1, $pageAttachments, 'space-prefix mapping: expected exactly one page attachment entry.' );
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'File.txt';
		$message = "space-prefix mapping: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithExtNsFileRepoAndSpaceMapping(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'TEST', 'test-wiki', 'MYTEST', '' );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [
			'ext-ns-file-repo-compat' => true
		] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount(
			1,
			$pageAttachments,
			'ext-ns-file-repo-compat + space-prefix mapping: expected exactly one page attachment entry.'
		);
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'MYTEST:file.txt';
		$message = "ext-ns-file-repo-compat + space-prefix mapping: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithSpaceMappingAndRootpages(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'TEST', 'test-wiki', 'MYTEST', 'Root' );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount(
			1,
			$pageAttachments,
			'space-prefix mapping: expected exactly one page attachment entry.'
		);
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'File.txt';
		$message = "space-prefix mapping: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testCreatesTargetAttachmentFilenameWithExtNsFileRepoAndSpaceMappingAndRootpages(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		$workspaceDB->addSpace( 1000, 'TEST', 'Test Space', 'TEST', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'TEST', 'test-wiki', 'MYTEST', 'Root' );
		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'TEST:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [
			'ext-ns-file-repo-compat' => true
		] ) );
		$processor->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$this->assertCount(
			1,
			$pageAttachments,
			'ext-ns-file-repo-compat + space-prefix mapping: expected exactly one page attachment entry.'
		);
		$actualTargetFilename = (string)$pageAttachments[0]['target_attachment_filename'];
		$expectedTargetFilename = 'MYTEST:file.txt';
		$message = "ext-ns-file-repo-compat + space-prefix mapping: unexpected target_attachment_filename.";
		$this->assertSame(
			$expectedTargetFilename,
			$actualTargetFilename,
			"$message Expected '$expectedTargetFilename', got '$actualTargetFilename'."
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Preprocessor\UpdatePageAttachmentTable::execute
	 */
	public function testEachWikiKeepsItsOwnAttachmentTitleWhenMigratingMultipleWikis(): void {
		$workspaceDB = $this->createWorkspaceDB();
		$writer = $this->createWriter( $workspaceDB );

		// Two spaces mapped (via --wikis) to two different output wikis, each with an
		// identically named page and attachment, so both would naturally want the
		// same target_attachment_filename.
		$workspaceDB->addSpace( 1000, 'ONE', 'Space One', 'ONE', '', '', -1, -1 );
		$workspaceDB->addSpace( 2000, 'TWO', 'Space Two', 'TWO', '', '', -1, -1 );
		$workspaceDB->addWikisConfig( 'ONE', 'wiki-one', 'ONE', '' );
		$workspaceDB->addWikisConfig( 'TWO', 'wiki-two', 'TWO', '' );

		$workspaceDB->addPage(
			600, 1000, 'Page', 'page', 'ONE:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addPage(
			700, 2000, 'Page', 'page', 'TWO:Page', 'current', '', '', '1', -1, -1, [], [], [], []
		);
		$workspaceDB->addAttachment(
			601, 1000, 'file.txt', 'txt', 600, 'current', '1', '', '', -1, '/tmp/a', [], [], []
		);
		$workspaceDB->addAttachment(
			701, 2000, 'file.txt', 'txt', 700, 'current', '1', '', '', -1, '/tmp/b', [], [], []
		);

		$processor = new UpdatePageAttachmentTable( $workspaceDB, $writer, new MigrationConfig( [] ) );
		$processor->execute();
		( new UncollideAttachmentFilenames( $workspaceDB, $writer, new MigrationConfig( [] ) ) )->execute();

		$pageAttachments = $workspaceDB->getPageAttachments();
		$attachmentOne = $this->findRowById( $pageAttachments, 'attachment_id', 601 );
		$attachmentTwo = $this->findRowById( $pageAttachments, 'attachment_id', 701 );

		$this->assertSame( 'File.txt', $attachmentOne['target_attachment_filename'] );
		$this->assertSame(
			'File.txt',
			$attachmentTwo['target_attachment_filename'],
			'Expected second wiki attachment to keep its own title instead of being ' .
			'uncollided against the other wiki.'
		);
	}

	// Note: attachments without their own space_id (older Confluence export format) are
	// backfilled upstream by UpdateAttachmentsTableWithSpaceIdFallback, which runs before
	// this preprocessor in the pipeline. See UpdateAttachmentsTableWithSpaceIdFallbackTest.

}
