<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\Processor\ChildrenMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ExcerptMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PanelMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\RecentlyUpdatedMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\SpaceDetailsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\StatusMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TasksReportMacro;

class ConfluenceConverterMediaWiki extends ConfluenceConverterBase {
	protected const PROFILE_NAME = 'mediawiki';

	/**
	 * @inheritDoc
	 */
	protected function getProcessors(): array {
		$processors = $this->getDefaultProcessors();

		array_splice( $processors, ConfluenceConverterBase::PROFILE_AWARE_PROCESSORS_POSITION, 0, [
			new StatusMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new ExcerptMacro( $this->writer, $this->currentSpace ),
			new ExcerptIncludeMacro( $this->writer, $this->dataLookup, $this->currentSpace ),
			new PanelMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new SpaceDetailsMacro( $this->writer, $this->currentSpace ),
			new ChildrenMacro(
				$this->writer,
				$this->currentSpace,
				$this->wikiPageTitle,
				$this->dataLookup
			),
			new RecentlyUpdatedMacro( $this->writer, $this->currentSpace, $this->wikiPageTitle ),
			new TasksReportMacro( $this->dataLookup, $this->placeholderManager ),
		] );

		return $processors;
	}
}
