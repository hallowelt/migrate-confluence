<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\AC;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\Processor\LinkProcessorBase;

class AnchorLink extends LinkProcessorBase {

	/**
	 * @inheritDoc
	 */
	public function process( DOMDocument $dom ): void {
		$linkNodes = $dom->getElementsByTagName( 'link' );

		$linkNodeList = [];
		foreach ( $linkNodes as $linkNode ) {
			$linkNodeList[] = $linkNode;
		}

		foreach ( $linkNodeList as $linkNode ) {
			if ( !$linkNode instanceof DOMElement ) {
				continue;
			}
			$anchor = $linkNode->getAttribute( 'ac:anchor' );
			if ( $anchor === '' ) {
				continue;
			}
			$this->doProcessLink( $linkNode );
		}
	}

	/**
	 * Not used — process() is overridden to handle anchor-only links directly.
	 *
	 * @return string
	 */
	protected function getProcessableNodeName(): string {
		return 'anchor';
	}

	/**
	 * @param DOMElement $node The ac:link element carrying the ac:anchor attribute.
	 * @return void
	 */
	protected function doProcessLink( DOMElement $node ): void {
		$anchor = $node->getAttribute( 'ac:anchor' );
		// An anchored link may also target another page,
		// so check for a page element before treating it as local.
		// ri:content-id and ri:space-key are used to identify the target page.
		$pageLink = $node->getElementsByTagName( 'page' )->item( 0 );
		$isBrokenPageLink = false;
		if ( $pageLink instanceof DOMElement ) {
			$resolution = $this->context->linkResolver->resolvePage( $pageLink );
			$linkParts = [ $resolution['title'] . '#' . $anchor ];
			$isBrokenPageLink = $resolution['isBroken'];
		} else {
			$linkParts = [ '#' . $anchor ];
		}

		$linkBodys = $node->getElementsByTagName( 'link-body' );
		$linkBody = $linkBodys->item( 0 );

		if ( !$linkBody instanceof DOMElement ) {
			$linkBodys = $node->getElementsByTagName( 'plain-text-link-body' );
			$linkBody = $linkBodys->item( 0 );
		}

		if ( $linkBody instanceof DOMElement ) {
			$linkParts[] = trim( $linkBody->nodeValue );
		}

		$replacement = $this->makeLink( $linkParts );
		if ( $isBrokenPageLink ) {
			$replacement .= $this->getCategoryBroken( 'page_link' );
		}

		$node->parentNode->replaceChild(
			$this->createTextNode( $node->ownerDocument, $replacement, __METHOD__ ),
			$node
		);
	}

	/**
	 * @param array $linkParts
	 * @return string
	 */
	public function makeLink( array $linkParts ): string {
		$linkParts = array_map( 'trim', $linkParts );

		if ( count( $linkParts ) > 1 ) {
			return '[[' . implode( '|', $linkParts ) . ']]';
		}

		return '[[' . $linkParts[0] . ']]';
	}
}
