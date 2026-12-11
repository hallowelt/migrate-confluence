<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Attachments;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class AttachmentsTest extends ProcessorTestCase {

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Attachments::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$input = file_get_contents( "$this->dir/attachments-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$placeholderManager = new PlaceholderManager();
		$processor = new Attachments(
			ConversionContextTestFactory::fromProcessorArguments(
				$dataLookup,
				1,
				'MyPage',
				$placeholderManager
			)
		);
		$processor->process( $dom );

		$actualOutput = $placeholderManager->replacePlaceholders( $dom->saveXML( $dom->documentElement ) );
		$expectedOutput = file_get_contents( "$this->dir/attachments-macro-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

}
