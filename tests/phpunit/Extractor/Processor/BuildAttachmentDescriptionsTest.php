<?php

namespace HalloWelt\MigrateConfluence\Tests\Extractor\Processor;

use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\ExtractorDirectDataWriter;
use HalloWelt\MigrateConfluence\Extractor\Processor\BuildAttachmentDescriptions;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;

class BuildAttachmentDescriptionsTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Extractor\Processor\BuildAttachmentDescriptions::execute
	 */
	public function testKeepsCategoriesWhenFilenameIsPreservedInTitle(): void {
		$workspaceDB = $this->createMock( WorkspaceDB::class );
		$workspaceDB->method( 'getPageAttachments' )->willReturn( [
			[
				'attachment_id' => 50,
				'target_attachment_filename' => 'Space:attachments-A_Poem.docx',
				'original_attachment_filename' => 'A Poem.docx',
			],
			[
				'attachment_id' => 51,
				'target_attachment_filename' => 'Space:attachments-Plain.docx',
				'original_attachment_filename' => 'Plain.docx',
			],
		] );
		$workspaceDB->method( 'getBlogPostAttachments' )->willReturn( [] );
		$workspaceDB->method( 'getAdditionalAttachments' )->willReturn( [] );
		$workspaceDB->method( 'getAttachmentMetaById' )->willReturnMap( [
			[ 50, [ 'categories' => [ 'ai' ] ] ],
			[ 51, [] ],
		] );

		$writer = $this->createMock( ExtractorDirectDataWriter::class );
		$writer->expects( $this->once() )
			->method( 'addAttachmentDescription' )
			->with( 50, '[[Category:Ai]]' );

		$processor = new BuildAttachmentDescriptions(
			$workspaceDB, $writer, $this->createMock( MigrationConfig::class )
		);
		$processor->execute();
	}
}
