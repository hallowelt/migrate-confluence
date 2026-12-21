<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\ConvertMacroToTemplateWithBodyBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Column extends ConvertMacroToTemplateWithBodyBase {

	public const MACRO_NAME = 'column';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	/**
	 *
	 * @inheritDoc
	 */
	protected function getWikiTextTemplateStartName(): string {
		return 'ColumnStart';
	}

	/**
	 *
	 * @inheritDoc
	 */
	protected function getWikiTextTemplateEndName(): string {
		return 'ColumnEnd';
	}
}
