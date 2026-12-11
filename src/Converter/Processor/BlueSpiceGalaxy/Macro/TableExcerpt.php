<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro;

/**
 * Converts the Confluence table excerpt macro to a BlueSpice <excerpt-block> or <excerpt-inline> element.
 */
class TableExcerpt extends Excerpt {

	public const MACRO_NAME = 'table-excerpt';
}
