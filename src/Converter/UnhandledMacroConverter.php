<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMDocument;
use DOMXPath;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

class UnhandledMacroConverter implements IProcessor, IUsesPlaceholder {

	use ConversionHelper;

	public function __construct(
		private readonly PlaceholderManager $placeholderManager
	) {
	}

	public function process( DOMDocument $dom ): void {
		$xpath = new DOMXPath( $dom );
		$macros = $xpath->query( '//*[local-name()="macro" or local-name()="structured-macro"]' );

		$nonLiveList = [];
		foreach ( $macros as $macro ) {
			$nonLiveList[] = $macro;
		}

		foreach ( $nonLiveList as $macro ) {
			$macroName = $macro->getAttribute( 'ac:name' );
			$fragment = $dom->createDocumentFragment();

			$fragment->appendChild(
				$this->createTextNode(
					$dom,
					$this->placeholderManager->getPlaceholder(
						"<!--" . $dom->saveXML( $macro ) . "-->" ),
					__METHOD__
				)
			);

			$fragment->appendChild(
				$this->createTextNode(
					$dom,
					$this->getCategoryBrokenMacro( $macroName ),
					__METHOD__
				)
			);

			$macro->parentNode->replaceChild( $fragment, $macro );
		}
	}
}
