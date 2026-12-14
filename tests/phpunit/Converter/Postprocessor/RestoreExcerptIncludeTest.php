<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Postprocessor;

use HalloWelt\MigrateConfluence\Converter\Postprocessor\RestoreExcerptInclude;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SQLite3;

/**
 * @covers \HalloWelt\MigrateConfluence\Converter\Postprocessor\RestoreExcerptInclude
 */
class RestoreExcerptIncludeTest extends TestCase {

	public function testUnnamedIncludeUsesTheTargetExcerptAssignedName(): void {
		$lookup = $this->createMock( DBConversionDataLookup::class );
		$lookup->method( 'getPageByWikiTitle' )->willReturn( [ 'body_content_ids' => [ 1 ] ] );
		$lookup->method( 'getConfluencePageBodyContent' )->willReturn(
			'<ac:structured-macro ac:name="table-excerpt">'
			. '<ac:parameter ac:name="name">excerpt-0</ac:parameter></ac:structured-macro>'
			. '<ac:structured-macro ac:name="table-excerpt"/>'
			. '<ac:structured-macro ac:name="excerpt"><ac:rich-text-body>Content</ac:rich-text-body>'
			. '</ac:structured-macro>'
		);
		$processor = new RestoreExcerptInclude( $lookup );
		$this->assertSame(
			'<excerpt-include showpanel="true" page="Target" excerpt="excerpt-2"/>',
			$processor->postprocess( '<excerpt-include showpanel="true" page="Target" excerpt=""/>' )
		);
	}

	public function testFallbackNameForTitleWithQuotesAndMultipleBodies(): void {
		$reflection = new ReflectionClass( WorkspaceDB::class );
		$db = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty( 'db' )->setValue( $db, new SQLite3( ':memory:' ) );
		$reflection->getMethod( 'createTables' )->invoke( $db );

		$db->addSpace( 42, 'ABC', 'Some space', 'ABC', '', '', -1, -1 );
		$db->addBodyContent( 1, 10, 'Page', [] );
		$db->addBodyContentBody( 1,
			'<ac:structured-macro ac:name="excerpt">' .
			'<ac:parameter ac:name="name">Named</ac:parameter></ac:structured-macro>'
		);
		$db->addBodyContent( 2, 10, 'Page', [] );
		$db->addBodyContentBody( 2, '<p>No excerpt here</p>' );
		$db->addPage(
			10, 42, "It's a \"Page\"", "it's a \"page\"", "ABC:It's_a_\"Page\"",
			'current', '20240101000000', '', '1', -1, -1, [ 1, 2 ], [], [], []
		);

		$processor = new RestoreExcerptInclude( new DBConversionDataLookup( $db ) );
		$page = 'ABC:It\'s_a_"Page"';
		$escaped = 'ABC:It&apos;s_a_&quot;Page&quot;';
		$actual = $processor->postprocess(
			"<excerpt-include showpanel=\"true\" page=\"$page\" excerpt=\"\"/>"
		);

		$this->assertSame(
			"<excerpt-include showpanel=\"true\" page=\"$escaped\" excerpt=\"Named\"/>",
			$actual
		);
	}
}
