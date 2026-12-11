<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceDetails as BaseSpaceDetails;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

/**
 * Renders the details of the wiki with the StandardTags wikistats tag, without a wrapping template.
 */
class SpaceDetailsMacro extends BaseSpaceDetails implements IUsesPlaceholder {

	public const REQUIRED_EXTENSIONS = [ 'StandardTags' ];

	private readonly PlaceholderManager $placeholderManager;

	public function __construct( ConversionContext $context ) {
		$this->placeholderManager = $context->placeholderManager;
		parent::__construct( $context );
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$wikiText = '<wikistats />';
		$width = $this->readParams( $node )['width'];
		if ( $width !== '100%' ) {
			$wikiText .= '<!-- space-details macro parameters not migrated: width='
				. str_replace( '--', '- -', $width ) . ' -->';
		}

		$node->parentNode->replaceChild(
			$this->createTextNode(
				$node->ownerDocument,
				$this->placeholderManager->getPlaceholder( $wikiText ),
				__METHOD__
			),
			$node
		);
	}
}
