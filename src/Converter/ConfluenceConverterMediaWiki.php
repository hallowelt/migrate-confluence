<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Children;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Excerpt;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ExcerptInclude;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Panel;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\RecentlyUpdated;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceDetails;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Status;

class ConfluenceConverterMediaWiki extends ConfluenceConverterBase {
	protected const PROFILE_NAME = 'mediawiki';

	/**
	 * @inheritDoc
	 */
	protected function getProcessors(): array {
		$processors = $this->getDefaultProcessors();

		array_splice( $processors, ConfluenceConverterBase::PROFILE_AWARE_PROCESSORS_POSITION, 0, [
			new Status( $this->conversionContext ),
			new Excerpt( $this->conversionContext ),
			new ExcerptInclude( $this->conversionContext ),
			new Panel( $this->conversionContext ),
			new SpaceDetails( $this->conversionContext ),
			new Children( $this->conversionContext ),
			new RecentlyUpdated( $this->conversionContext ),
		] );

		return $processors;
	}
}
