<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

/**
 * Converts the tasks report into the UnifiedTaskOverview <mytasks> tag.
 *
 * The tag lists the open tasks of the viewing user only and has no filters, so all
 * parameters of the macro are intentionally not migrated.
 */
class TasksReport extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'tasks-report-macro';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_SKETCHY;

	public const REQUIRED_EXTENSIONS = [ 'UnifiedTaskOverview' ];

	private readonly PlaceholderManager $placeholderManager;

	public function __construct( ConversionContext $context ) {
		$this->placeholderManager = $context->placeholderManager;
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$node->parentNode->replaceChild(
			$this->createTextNode(
				$node->ownerDocument,
				$this->placeholderManager->getPlaceholder( '<mytasks type="task" />' ),
				__METHOD__
			),
			$node
		);
	}
}
