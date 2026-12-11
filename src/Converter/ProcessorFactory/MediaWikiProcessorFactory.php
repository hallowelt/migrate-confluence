<?php

namespace HalloWelt\MigrateConfluence\Converter\ProcessorFactory;

use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory;

class MediaWikiProcessorFactory extends ProcessorFactory {

	/**
	 * @inheritDoc
	 */
	protected function getProfileMacroProcessors( ConversionContext $context ): array {
		return [];
	}
}
