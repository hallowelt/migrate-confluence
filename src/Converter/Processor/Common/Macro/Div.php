<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * <ac:structured-macro ac:name="div"><ac:parameter ac:name="class">x</ac:parameter>
 *   <ac:rich-text-body>...</ac:rich-text-body></ac:structured-macro>
 */
class Div extends HtmlTagMacroBase {

	public const MACRO_NAME = 'div';

	public const TAG = 'div';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;
}
