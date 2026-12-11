<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\ProcessorFactory\MediaWikiProcessorFactory;

class ConfluenceConverterMediaWiki extends ConfluenceConverterBase {
	protected const PROFILE_NAME = 'mediawiki';

	/**
	 * @inheritDoc
	 */

	/** @inheritDoc */
	protected function createProcessorFactory(): ProcessorFactory {
		return new MediaWikiProcessorFactory();
	}
}
