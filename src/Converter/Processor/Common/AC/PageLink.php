<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\AC;

use DOMElement;
use HalloWelt\MigrateConfluence\Converter\Processor\LinkProcessorBase;

class PageLink extends LinkProcessorBase {

	/** @var string */
	private string $spaceKey = '';

	/**
	 *
	 * @return string
	 */
	protected function getProcessableNodeName(): string {
		return 'page';
	}

	/** @inheritDoc */
	protected function doProcessLink( DOMElement $node ): void {
		$resolution = $this->context->linkResolver->resolvePage( $node );

		$linkParts = [ $resolution['title'] ];
		$this->getLinkBody( $node, $linkParts );

		$replacement = $this->getBrokenLinkReplacement();

		if ( !empty( $linkParts ) ) {
			$replacement = $this->makeLink( $linkParts );
		}

		if ( $resolution['isBroken'] ) {
			$replacement .= $this->getCategoryBroken( 'page_link' );
		}

		$this->replaceLink( $node, $replacement );
	}

	/**
	 * @param array $linkParts
	 *
	 * @return string
	 */
	public function makeLink( array $linkParts ): string {
		$linkParts = array_map( 'trim', $linkParts );

		// Sometimes it could be that no label is set
		if ( count( $linkParts ) > 1 ) {
			$replacement = '[[' . implode( '|', $linkParts ) . ']]';
		} else {
			$titleParts = explode( ':', $linkParts[0] );
			$label = array_pop( $titleParts );
			$labelParts = explode( '/', $label );
			$label = array_pop( $labelParts );
			if ( !str_starts_with( $label, 'Confluence_page---' ) ) {
				$label = str_replace( '_', ' ', $label );
			}

			$replacement = '[[' . $linkParts[0] . '|' . $label . ']]';
		}

		return $replacement;
	}

}
