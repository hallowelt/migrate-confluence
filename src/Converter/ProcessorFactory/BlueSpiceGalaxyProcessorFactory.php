<?php

namespace HalloWelt\MigrateConfluence\Converter\ProcessorFactory;

use HalloWelt\MigrateConfluence\Converter\ProcessorFactory;

class BlueSpiceGalaxyProcessorFactory extends ProcessorFactory {

	/**
	 * @inheritDoc
	 */
	protected function getProfileMacroProcessorDirectory(): ?string {
		return 'BlueSpiceGalaxy/Macro';
	}

	/** @inheritDoc */
	protected function getProfileAcProcessorDirectory(): ?string {
		return 'BlueSpiceGalaxy/AC';
	}

	/** @inheritDoc */
	protected function getProfileHtmlProcessorDirectory(): ?string {
		return 'BlueSpiceGalaxy/HTML';
	}
}
