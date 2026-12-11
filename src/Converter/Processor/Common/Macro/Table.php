<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\LegacyTableMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Table extends LegacyTableMacroBase {

	public const MACRO_NAME = 'table';

	public const TAG = 'table';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;
}
