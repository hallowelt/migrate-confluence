<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\ConvertMacroToTemplateBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * <ac:structured-macro ac:name="status" ac:schema-version="1" ac:macro-id="1b880702-ef9e-4f6c-be5d-717c6e4cdaae">
 *   <ac:parameter ac:name="title">Good Status</ac:parameter>
 *   <ac:parameter ac:name="colour">Red</ac:parameter>
 * </ac:structured-macro>
 */
class Status extends ConvertMacroToTemplateBase {

	public const MACRO_NAME = 'status';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	/**
	 * @inheritDoc
	 */
	protected function getWikiTextTemplateName(): string {
		return 'Status';
	}

	/**
	 * @return bool
	 */
	protected function addLinebreakInsideTemplate(): bool {
		return false;
	}

	/**
	 * @return bool
	 */
	protected function addLinebreakAfterTemplate(): bool {
		return false;
	}
}
