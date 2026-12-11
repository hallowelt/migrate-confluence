<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\PostprocessorFactory\BlueSpiceGalaxyPostprocessorFactory;
use HalloWelt\MigrateConfluence\Converter\PreprocessorFactory\BlueSpiceGalaxyPreprocessorFactory;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory\BlueSpiceGalaxyProcessorFactory;

class ConfluenceConverterBlueSpiceGalaxy extends ConfluenceConverterBase {
	protected const PROFILE_NAME = 'bluespice-galaxy';

	/**
	 * @inheritDoc
	 */

	/** @inheritDoc */
	protected function createProcessorFactory(): ProcessorFactory {
		return new BlueSpiceGalaxyProcessorFactory();
	}

	/** @inheritDoc */
	protected function createPreprocessorFactory(): PreprocessorFactory {
		return new BlueSpiceGalaxyPreprocessorFactory();
	}

	/** @inheritDoc */
	protected function createPostprocessorFactory(): PostprocessorFactory {
		return new BlueSpiceGalaxyPostprocessorFactory();
	}
}
