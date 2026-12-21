<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\LegacyTableMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Td extends LegacyTableMacroBase {

	public const MACRO_NAME = 'td';

	public const TAG = 'td';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;
}
