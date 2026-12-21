<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class ImageTest extends ProcessorTestCase {
	/**
	 * @var DBConversionDataLookup
	 */
	private DBConversionDataLookup $dataLookup;

	/**
	 * @var string
	 */
	private $dir = '';

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image::process
	 * @return void
	 */
	public function testProcess() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$this->dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithExtNsFileRepoCompat() );

		/** SpaceId GENERAL */
		$this->doTest( 'image-attachment-input-1.xml', 'image-attachment-output-1-general.xml', 0, 'SomePage' );

		/** Random SpaceId */
		$this->doTest( 'image-attachment-input-1.xml', 'image-attachment-output-1.xml', 23, 'SomePage' );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image::process
	 * @return void
	 */
	public function testUrlImageInExternalLink() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$this->doTestWith(
			$dataLookup,
			'ExternalImage/image-url-external-link-input.xml',
			'ExternalImage/image-url-external-link-output.xml',
			42,
			'SomePage'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image::process
	 * @return void
	 */
	public function testMultipleImagesInOneExternalLink() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$this->doTestWith(
			$dataLookup,
			'ExternalImage/image-url-multiple-in-link-input.xml',
			'ExternalImage/image-url-multiple-in-link-output.xml',
			42,
			'SomePage'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image::process
	 * @return void
	 */
	public function testUrlImageInExternalLinkWithEmptyLink() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$this->doTestWith(
			$dataLookup,
			'ExternalImage/image-url-invalid-external-link-input.xml',
			'ExternalImage/image-url-invalid-external-link-output.xml',
			42,
			'SomePage'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image::doProcessImage
	 * @return void
	 */
	public function testUrlImagePlainIsReplacedByPlainTextUrl() {
		$this->dir = dirname( __DIR__, 4 ) . '/data';

		$dataLookup = new DBConversionDataLookup( ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat() );
		$this->doTestWith(
			$dataLookup,
			'ExternalImage/image-url-plain-input.xml',
			'ExternalImage/image-url-plain-output.xml',
			42,
			'SomePage'
		);
	}

	/**
	 * @param string $input
	 * @param string $output
	 * @param string $spaceId
	 * @param string $rawPageTitle
	 * @return void
	 */
	private function doTest( $input, $output, $spaceId, $rawPageTitle ): void {
		$this->doTestWith( $this->dataLookup, $input, $output, $spaceId, $rawPageTitle );
	}

	/**
	 * @param DBConversionDataLookup $dataLookup
	 * @param string $input
	 * @param string $output
	 * @param int $spaceId
	 * @param string $rawPageTitle
	 * @return void
	 */
	private function doTestWith( DBConversionDataLookup $dataLookup, $input, $output, $spaceId, $rawPageTitle ): void {
		$input = file_get_contents( "$this->dir/$input" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$placeholderManager = new PlaceholderManager();
		$processor = new Image( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			$dataLookup,
			$spaceId,
			$rawPageTitle,
			new MigrationConfig( [] ),
			$placeholderManager
		) );
		$processor->process( $dom );
		$this->resolvePlaceholders( $dom, $placeholderManager );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$this->dir/$output" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

}
