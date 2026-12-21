<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\LegacyTableMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Tr extends LegacyTableMacroBase {

	public const MACRO_NAME = 'tr';

	public const TAG = 'tr';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;
}
