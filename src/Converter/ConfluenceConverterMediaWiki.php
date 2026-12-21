<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\PostprocessorFactory\MediaWikiPostprocessorFactory;
use HalloWelt\MigrateConfluence\Converter\PreprocessorFactory\MediaWikiPreprocessorFactory;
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

	/** @inheritDoc */
	protected function createPreprocessorFactory(): PreprocessorFactory {
		return new MediaWikiPreprocessorFactory();
	}

	/** @inheritDoc */
	protected function createPostprocessorFactory(): PostprocessorFactory {
		return new MediaWikiPostprocessorFactory();
	}
}
