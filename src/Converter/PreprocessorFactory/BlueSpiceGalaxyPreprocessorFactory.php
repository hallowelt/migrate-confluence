<?php

namespace HalloWelt\MigrateConfluence\Converter\PreprocessorFactory;

use HalloWelt\MigrateConfluence\Converter\PreprocessorFactory;

class BlueSpiceGalaxyPreprocessorFactory extends PreprocessorFactory {

	/** @inheritDoc */
	protected function getProfileHtmlPreprocessorDirectory(): ?string {
		return 'BlueSpiceGalaxy/HTML';
	}

	/** @inheritDoc */
	protected function getProfileDomPreprocessorDirectory(): ?string {
		return 'BlueSpiceGalaxy/DOM';
	}
}
