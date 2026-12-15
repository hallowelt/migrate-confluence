<?php

namespace HalloWelt\MigrateConfluence\Converter\Postprocessor;

use DOMDocument;
use DOMElement;
use DOMXPath;
use HalloWelt\MigrateConfluence\Converter\ExcerptNames;
use HalloWelt\MigrateConfluence\Converter\IPostprocessor;
use HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\Excerpt;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;

class RestoreExcerptInclude implements IPostprocessor {

	public function __construct( private readonly DBConversionDataLookup $dataLookup ) {
	}

	/**
	 * Escapes the raw attribute values of the placeholder and auto-detects excerpt names, if
	 * they are missing
	 */
	public function postprocess( string $wikiText ): string {
		$replace = function ( array $matches ): string {
			// Empty attributes are only dropped when a name had to be derived
			$dropEmpty = $matches[3] === '';
			$attributes = [
				'showpanel' => $matches[1],
				'page' => $matches[2],
				'excerpt' => $matches[3] !== '' ? $matches[3] : $this->createExcerptNameFallback( $matches[2] ),
			];

			$attrString = '';
			foreach ( $attributes as $name => $value ) {
				if ( !$dropEmpty || $value !== '' ) {
					$attrString .= sprintf(
						' %s="%s"', $name, htmlspecialchars( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' )
					);
				}
			}

			return "<excerpt-include$attrString/>";
		};

		return preg_replace_callback(
			'#<excerpt-include showpanel="(true|false)" page="(.*?)" excerpt="(.*?)"/>#',
			$replace,
			$wikiText
		);
	}

	/**
	 * If no fallback can be found, keep it empty
	 */
	private function createExcerptNameFallback( string $wikiTitle ): string {
		$page = $this->dataLookup->getPageByWikiTitle( $wikiTitle );
		if ( !$page ) {
			return "";
		}

		$bodyContent = $this->dataLookup->getConfluencePageBodyContent( $page['body_content_ids'] );
		if ( !$bodyContent ) {
			return "";
		}

		$excerptFallbackName = $this->findFirstExcerptName( $bodyContent );

		if ( !$excerptFallbackName ) {
			// If no given, use default fallback from Excerpt.php
			return Excerpt::EXCERPT_NAME_FALLBACK_PREFIX . "0";
		}

		return $excerptFallbackName;
	}

	private function findFirstExcerptName( string $content ): ?string {
		$content = str_replace( '&nbsp;', '&#160;', $content );

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' .
			'<root xmlns:ac="http://www.atlassian.com/schema/confluence/4/ac/" ' .
			'xmlns:ri="http://www.atlassian.com/schema/confluence/4/ri/">' .
			$content .
			'</root>';

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$ok = $doc->loadXML( $xml );
		libxml_clear_errors();
		if ( !$ok ) {
			return null;
		}

		$xpath = new DOMXPath( $doc );
		$xpath->registerNamespace( 'ac', 'http://www.atlassian.com/schema/confluence/4/ac/' );

		// First <ac:parameter ac:name="name"> that is a direct child of an excerpt macro
		$node = $xpath->query(
			'(//ac:structured-macro[@ac:name="excerpt"]/ac:parameter[@ac:name="name"])[1]'
		)->item( 0 );

		if ( $node && $node->textContent ) {
			return $node->textContent;
		}

		$firstExcerpt = $xpath->query( '(//ac:structured-macro[@ac:name="excerpt"])[1]' )->item( 0 );
		if ( $firstExcerpt instanceof DOMElement ) {
			return ( new ExcerptNames( $doc ) )->getName( $firstExcerpt );
		}
		return null;
	}

}
