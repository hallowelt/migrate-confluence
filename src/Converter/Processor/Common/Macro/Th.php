<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\LegacyTableMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Th extends LegacyTableMacroBase {

	public const MACRO_NAME = 'th';

	public const TAG = 'th';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;
}
