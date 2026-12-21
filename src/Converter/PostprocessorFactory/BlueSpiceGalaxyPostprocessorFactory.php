<?php

namespace HalloWelt\MigrateConfluence\Converter\PostprocessorFactory;

use HalloWelt\MigrateConfluence\Converter\PostprocessorFactory;

class BlueSpiceGalaxyPostprocessorFactory extends PostprocessorFactory {

	/** @inheritDoc */
	protected function getProfilePostprocessorDirectory(): ?string {
		return 'BlueSpiceGalaxy';
	}
}
