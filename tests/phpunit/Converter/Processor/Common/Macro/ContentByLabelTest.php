<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentByLabel;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\StructuredMacroProcessorTestBase;

class ContentByLabelTest extends StructuredMacroProcessorTestBase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/contentbylabel-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/contentbylabel-macro-output.xml' );
	}

	protected function getProcessorToTest(): IProcessor {
		return new ContentByLabel(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createConverterDataWriter(),
				1,
				'SomePage'
			)
		);
	}
}
