<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;

/**
 *
 */
class Placeholder implements IProcessor, IUsesPlaceholder {

	use ConversionHelper;

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	public function process( DOMDocument $dom ): void {
		$processorNodes = $dom->getElementsByTagName( 'placeholder' );

		$macroNodes = [];
		foreach ( $processorNodes as $processorNode ) {
			$macroNodes[] = $processorNode;
		}

		foreach ( $macroNodes as $macroNode ) {
			$macroNode->parentNode->replaceChild(
				$this->createTextNode(
					$macroNode->ownerDocument,
					$this->context->placeholderManager->getPlaceholder( "<!--$macroNode->textContent-->" ),
					__METHOD__
				),
				$macroNode
			);
		}
	}
}
