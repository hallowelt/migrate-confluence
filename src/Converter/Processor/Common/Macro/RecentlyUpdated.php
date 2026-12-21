<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class RecentlyUpdated extends StructuredMacroProcessorBase {

	public const MACRO_NAME = 'recently-updated';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'Arrays', 'ParserFunctions', 'Semantic_MediaWiki', 'TemplateStyles' ];

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$namespace = '';
		$titleParts = explode( ':', $this->context->wikiPageTitle, 2 );
		if ( count( $titleParts ) === 2 ) {
			$namespace = $titleParts[0];
		}

		$node->parentNode->replaceChild(
			$this->createTextNode(
				$node->ownerDocument,
				"{{RecentlyUpdated|namespace=$namespace}}",
				__METHOD__
			),
			$node
		);

		$this->context->writer->registerDefaultPage(
			$this->context->spaceId,
			'RecentlyUpdated'
		);
		$this->context->writer->registerDefaultPage(
			$this->context->spaceId,
			'RecentlyUpdatedRow'
		);
	}
}
