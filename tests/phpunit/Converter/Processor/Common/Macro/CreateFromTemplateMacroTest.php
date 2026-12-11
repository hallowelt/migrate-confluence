<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CreateFromTemplateMacro;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class CreateFromTemplateMacroTest extends ProcessorTestCase {

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CreateFromTemplateMacro::process
	 * @return void
	 */
	public function testProcess() {
		$this->doTest(
			'create-from-template-macro-input.xml',
			'create-from-template-macro-output.xml'
		);
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CreateFromTemplateMacro::process
	 * @return void
	 */
	public function testProcessWithSpacePrefix() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/create-from-template-macro-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();

		$dataLookup = new DBConversionDataLookup( $workspaceDB );

		$processor = new CreateFromTemplateMacro( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			$dataLookup,
			new PlaceholderManager(),
			1
		) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );

		$this->assertStringContainsString( 'Template:ABC/SomePage', $actualOutput );
		$this->assertStringContainsString( 'Template:DEVOPS/SomeOtherPage', $actualOutput );
	}

	/**
	 * @param string $input
	 * @param string $output
	 * @return void
	 */
	private function doTest( $input, $output ): void {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/$input" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();

		$dataLookup = new DBConversionDataLookup( $workspaceDB );

		$processor = new CreateFromTemplateMacro( ConversionContextTestFactory::fromProcessorArguments(
			$this->createConverterDataWriter(),
			$dataLookup,
			new PlaceholderManager(),
			1
		) );
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$dir/$output" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @return IConverterDataWriter
	 */
	protected function createConverterDataWriter(): IConverterDataWriter {
		return $this->createMock( IConverterDataWriter::class );
	}
}
