<?php

namespace HalloWelt\MigrateConfluence\Converter;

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
}
