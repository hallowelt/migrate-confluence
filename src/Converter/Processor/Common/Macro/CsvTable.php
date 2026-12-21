<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\SpreadsheetTableMacroBase;

/**
 * <ac:structured-macro ac:name="csv-table">
 *	<ac:parameter ac:name="attachment">Data.csv</ac:parameter>
 *	<ac:parameter ac:name="source">attachment</ac:parameter>
 * </ac:structured-macro>
 */
class CsvTable extends SpreadsheetTableMacroBase {

	public const MACRO_NAME = 'csv-table';
}
