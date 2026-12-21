<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;

class ConfluenceLink implements IProcessor {

	use ConversionHelper;

	public function __construct( private readonly ConversionContext $context ) {
	}

	/**
	 * Rewrites Confluence self-links while leaving unrelated external links intact.
	 */
	public function process( DOMDocument $dom ): void {
		$links = [];
		foreach ( $dom->getElementsByTagName( 'a' ) as $link ) {
			$links[] = $link;
		}

		foreach ( $links as $link ) {
			if ( !$link instanceof DOMElement || !$link->hasAttribute( 'href' ) ) {
				continue;
			}

			$href = $link->getAttribute( 'href' );
			if ( !$this->context->linkResolver->isSelfLinkUrl( $href ) ) {
				continue;
			}

			$target = $this->context->linkResolver->resolveUrl( $href );
			if ( $target !== null ) {
				$replacement = $this->createTextNode(
					$dom,
					$this->makeWikiLink( $dom, $link, $target ),
					__METHOD__
				);
				$link->parentNode->replaceChild( $replacement, $link );
				continue;
			}

			$brokenCategory = $this->createTextNode(
				$dom,
				$this->getCategoryBroken( 'link' ),
				__METHOD__
			);
			$link->parentNode->insertBefore( $brokenCategory, $link->nextSibling );
		}
	}

	/**
	 * Protects a generated wikitext link from Pandoc while retaining its HTML label formatting.
	 */
	private function makeWikiLink( DOMDocument $dom, DOMElement $link, string $target ): string {
		$label = '';
		foreach ( $link->childNodes as $child ) {
			$html = $dom->saveHTML( $child );
			if ( $html === false ) {
				throw new \RuntimeException( 'Could not serialize Confluence link label.' );
			}
			$label .= $html;
		}

		if ( $label === '' ) {
			$wikiLink = '[[' . $target . ']]';
		} else {
			$label = str_replace( [ '|', ']]' ], [ '&#124;', '&#93;&#93;' ], $label );
			$wikiLink = '[[' . $target . '|' . $label . ']]';
		}

		return $this->context->placeholderManager->getPlaceholder( $wikiLink );
	}
}
