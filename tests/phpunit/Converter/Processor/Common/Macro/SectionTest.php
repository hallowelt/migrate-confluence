<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Section;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\StructuredMacroProcessorTestBase;

class SectionTest extends StructuredMacroProcessorTestBase {

	protected function getInput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/section-macro-input.xml' );
	}

	protected function getExpectedOutput(): string {
		return file_get_contents( dirname( __DIR__, 4 ) . '/data/section-macro-output.xml' );
	}

	protected function getProcessorToTest(): IProcessor {
		return new Section();
	}
}
