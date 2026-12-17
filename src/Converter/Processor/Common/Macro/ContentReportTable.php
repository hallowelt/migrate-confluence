<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * <ac:structured-macro ac:name="content-report-table" ac:schema-version="1" ac:macro-id="example-id">
 *   <ac:parameter ac:name="labels">ops-runbook</ac:parameter>
 *   <ac:parameter ac:name="spaces">OPS</ac:parameter>
 *   <ac:parameter ac:name="maxResults">20</ac:parameter>
 * </ac:structured-macro>
 */
class ContentReportTable extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'content-report-table';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;


	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
	}
}
