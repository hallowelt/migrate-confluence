<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use DOMNode;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class HtmlComment extends HtmlTagMacroBase {

	public const MACRO_NAME = 'htmlcomment';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;

	public function __construct( protected ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function replacement( DOMElement $macro, array $params ): DOMNode {
		$holder = $macro->ownerDocument->createElement( 'span' );
		$this->appendBody( $macro, $holder );
		// "--" would end the comment early; markup inside the body is reduced to its text.
		// Pandoc drops HTML comments, hence the placeholder.
		$text = str_replace( '--', '- -', $holder->textContent );
		return $macro->ownerDocument->createTextNode(
			$this->context->placeholderManager->getPlaceholder( "<!--$text-->" )
		);
	}
}
