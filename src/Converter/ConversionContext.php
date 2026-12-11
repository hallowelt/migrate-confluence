<?php

namespace HalloWelt\MigrateConfluence\Converter;

use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;
use SplFileInfo;

class ConversionContext {

	/** Provides the shared state required to convert one Confluence page. */
	public function __construct(
		public readonly MigrationConfig $migrationConfig,
		public readonly DBConversionDataLookup $dataLookup,
		public readonly IConverterDataWriter $writer,
		public readonly PlaceholderManager $placeholderManager,
		public readonly TocMacroUsage $tocMacroUsage,
		public readonly SplFileInfo $file,
		public readonly ?int $spaceId,
		public readonly ?int $pageId,
		public readonly string $confluencePageTitle,
		public readonly string $wikiPageTitle,
		public readonly string $contentType
	) {
	}
}
