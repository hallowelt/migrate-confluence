<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\ChildrenMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\ExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\ExcerptMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\PanelMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\RecentlyUpdatedMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\SpaceDetailsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\StatusMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TableExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\TableExcerptMacro;

class ConfluenceConverterBlueSpiceGalaxy extends ConfluenceConverterBase {
	protected const PROFILE_NAME = 'bluespice-galaxy';

	/**
	 * @inheritDoc
	 */
	protected function getProcessors(): array {
		$processors = $this->getDefaultProcessors();

		array_splice( $processors, ConfluenceConverterBase::PROFILE_AWARE_PROCESSORS_POSITION, 0, [
			new StatusMacro( $this->placeholderManager ),
			new ExcerptMacro( $this->placeholderManager ),
			new ExcerptIncludeMacro(
				$this->conversionContext->dataLookup,
				$this->conversionContext->spaceId,
				$this->conversionContext->placeholderManager
			),
			new TableExcerptMacro( $this->placeholderManager ),
			new TableExcerptIncludeMacro(
				$this->conversionContext->dataLookup,
				$this->conversionContext->spaceId,
				$this->conversionContext->placeholderManager,
				$this->conversionContext->confluencePageTitle
			),
			new PanelMacro( $this->conversionContext->placeholderManager ),
			new SpaceDetailsMacro( $this->conversionContext ),
			new RecentlyUpdatedMacro( $this->conversionContext ),
			new ChildrenMacro( $this->conversionContext ),
		] );

		return $processors;
	}
}
