<?php

namespace HalloWelt\MigrateConfluence\Converter\Trait;

use DOMDocument;
use DOMException;
use DOMNode;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;

trait ConversionHelper {

	/**
	 * @param string $macroName
	 * @return string
	 */
	public function getCategoryBrokenMacro( string $macroName ): string {
		return $this->getCategoryBroken( "macro/$macroName" );
	}

	/**
	 * @param string $name
	 * @return string
	 */
	public function getCategoryBroken( string $name ): string {
		$name = str_replace( ' ', '_', $name );
		return "[[Category:Broken_$name]]";
	}

	/**
	 * @param DOMDocument $dom
	 * @param string $text
	 * @param string $caller
	 *
	 * @return DOMNode
	 * @throws DOMException
	 */
	protected function createTextNode(
		DOMDocument $dom, string $text, string $caller
	): DOMNode {
		$textNode = $dom->createTextNode( $text );
		if ( $textNode instanceof DOMNode === false ) {
			throw new DOMException(
				"createTextNode does not return DOMNode in " . $caller
			);
		}
		return $textNode;
	}

	/**
	 * Hides values containing a URL from pandoc, which would wrap them in <nowiki> and thereby
	 * swallow the rest of the template call.
	 *
	 * @param string $value
	 * @param PlaceholderManager $placeholderManager
	 * @return string
	 */
	protected function hideUrls( string $value, PlaceholderManager $placeholderManager ): string {
		if ( !str_contains( $value, '://' ) ) {
			return $value;
		}
		// Pandoc escapes these characters in wikitext, too
		return $placeholderManager->getPlaceholder( htmlspecialchars( $value, ENT_NOQUOTES ) );
	}

	/**
	 * @param int|null $spaceId
	 * @param string $confluenceTitle
	 *
	 * @return string
	 */
	public function getConfluencePageKeyFromSpaceId(
		?int $spaceId, string $confluenceTitle
	): string {
		$space = $this->getSpaceStringFromSpaceId( $spaceId );
		return $this->getConfluencePageKey( $space, $confluenceTitle );
	}

	/**
	 * @param string|null $spaceKey
	 * @param string $confluenceTitle
	 * @return string
	 */
	public function getConfluencePageKeyFromSpaceKey(
		?string $spaceKey, string $confluenceTitle
	): string {
		$space = $this->getSpaceStringFromSpaceKey( $spaceKey );
		return $this->getConfluencePageKey( $space, $confluenceTitle );
	}

	/**
	 * @param string $spaceKey
	 * @param string $confluenceTitle
	 * @return string
	 */
	private function getConfluencePageKey( string $spaceKey, string $confluenceTitle ): string {
		return str_replace( ' ', '_', "Confluence_page---$spaceKey---$confluenceTitle" );
	}

	/**
	 * @param int|null $spaceId
	 * @return string
	 */
	private function getSpaceStringFromSpaceId( ?int $spaceId ): string {
		$space = '';
		if ( !empty( $spaceId ) ) {
			$space = (string)$spaceId;
		}
		return $space;
	}

	/**
	 * @param string|null $spaceKey
	 * @return string
	 */
	private function getSpaceStringFromSpaceKey( ?string $spaceKey ): string {
		$space = '';
		if ( !empty( $spaceKey ) ) {
			$space = $spaceKey;
		}
		return $space;
	}
}
