<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\InlineCommentMarker;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

class InlineCommentMarkerTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\InlineCommentMarker::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$input = file_get_contents( "$this->dir/inline-comment-marker-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$processor = new InlineCommentMarker( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			1,
			$this->createDataLookup()
		) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$this->dir/inline-comment-marker-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @return DBConversionDataLookup
	 */
	private function createDataLookup(): DBConversionDataLookup {
		$dataLookup = $this->createMock( DBConversionDataLookup::class );
		$dataLookup->method( 'getInlineCommentsForMarkerRef' )->willReturn( [
			'original_text' => 'with inline comment marker',
			'comment_text' => 'Some comment',
			'status' => 'resolved',
			'children' => [],
		] );

		return $dataLookup;
	}

}
