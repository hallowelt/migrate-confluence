<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\MacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 *
 * <ac:macro ac:name="localtabgroup">
 * <ac:rich-text-body>
 * <ac:macro ac:name="localtab">
 * <ac:parameter ac:name="title">...</ac:parameter>
 * <ac:rich-text-body>...</ac:rich-text-body>
 * </ac:macro>
 * </ac:rich-text-body>
 * </ac:macro>
 */
class LocalTabGroup extends MacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'localtabgroup';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'Header_Tabs' ];

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$macroReplacement = $node->ownerDocument->createElement( 'div' );
		$macroReplacement->setAttribute( 'class', "ac-localtabgroup" );

		$this->macroParams( $node, $macroReplacement );
		$this->macroBody( $node, $macroReplacement );
		// Append the "<headertabs />" tag
		$macroReplacement->appendChild(
			$this->createTextNode(
				$node->ownerDocument,
				$this->context->placeholderManager->getPlaceholder( '<headertabs />' ),
				__METHOD__ )
		);

		$node->parentNode->replaceChild( $macroReplacement, $node );
	}
}
