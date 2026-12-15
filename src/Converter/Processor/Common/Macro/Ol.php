<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Ol extends HtmlTagMacroBase {

	public const MACRO_NAME = 'ol';

	public const TAG = 'ol';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;
}
