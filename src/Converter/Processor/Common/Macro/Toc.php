<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMNode;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Toc extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'toc';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_PARTIALLY;

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMNode $node ): void {
		$this->context->tocMacroUsage->tocIsUsed();

		$node->parentNode->replaceChild(
			$this->createTextNode( $node->ownerDocument, "\n__TOC__\n###BREAK###", __METHOD__ ),
			$node
		);
	}
}
