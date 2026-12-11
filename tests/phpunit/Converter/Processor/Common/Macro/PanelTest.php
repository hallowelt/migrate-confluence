<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Panel;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\StructuredMacroProcessorTestBase;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class PanelTest extends StructuredMacroProcessorTestBase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/panel-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/panel-macro-output.xml' );
	}

	protected function getProcessorToTest(): IProcessor {
		return new Panel(
			ConversionContextTestFactory::fromProcessorArguments(
				$this->createConverterDataWriter(),
				1,
				new PlaceholderManager()
			)
		);
	}
}
