<?php

namespace HalloWelt\MigrateConfluence\Extractor\Preprocessor;

use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\ProcessorBase;
use HalloWelt\MigrateConfluence\Utility\WikisConfig;

/**
 * Safety net for workspaces whose wikis config is empty after analyze, e.g. because it was
 * cleared afterwards. Analyze normally creates these defaults itself.
 */
class CreateDefaultWikisConfig extends ProcessorBase {

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param IExtractorDataWriter $writer
	 * @param bool $wikiPerSpace Whether every space gets its own wiki, named after the space key,
	 *  instead of all sharing the wiki `w`. The namespace is taken from the analyzed space.
	 */
	public function __construct(
		WorkspaceDB $workspaceDB,
		IExtractorDataWriter $writer,
		private bool $wikiPerSpace = false
	) {
		parent::__construct( $workspaceDB, $writer );
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		( new WikisConfig( $this->workspaceDB, $this->wikiPerSpace ) )->createDefaults();
	}
}
