<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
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
class LocalTab extends MacroProcessorBase {

	public const MACRO_NAME = 'localtab';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'Header_Tabs' ];

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$params = $this->getMacroParams( $node );

		$macroReplacement = $node->ownerDocument->createElement( 'div' );
		$macroReplacement->setAttribute( 'class', "ac-localtab" );

		if ( isset( $params['title'] ) ) {
			$titleText = $this->createTextNode( $node->ownerDocument, $params['title'], __METHOD__ );
			$h1 = $node->ownerDocument->createElement( 'h1' );
			$h1->appendChild( $titleText );
			$macroReplacement->appendChild( $h1 );
		}

		$this->macroParams( $node, $macroReplacement );
		$this->macroBody( $node, $macroReplacement );

		$node->parentNode->replaceChild( $macroReplacement, $node );
	}
}
