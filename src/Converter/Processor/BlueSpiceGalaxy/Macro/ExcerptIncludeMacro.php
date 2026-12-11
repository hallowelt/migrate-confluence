<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro;

use DOMElement;
use Exception;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use LogicException;

class ExcerptIncludeMacro extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'excerpt-include';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'PageExcerpts' ];

	/** @var bool */
	private bool $isBroken;

	private readonly DBConversionDataLookup $dataLookup;

	private readonly int $currentSpaceId;

	private readonly PlaceholderManager $placeholderManager;

	/**
	 * Builds the processor from the current page conversion context.
	 *
	 * @throws LogicException If the context has no current space.
	 */
	public function __construct( ConversionContext $context ) {
		if ( $context->spaceId === null ) {
			throw new LogicException( 'The excerpt include processor requires a current space.' );
		}

		$this->dataLookup = $context->dataLookup;
		$this->currentSpaceId = $context->spaceId;
		$this->placeholderManager = $context->placeholderManager;
	}

	/**
	 * @inheritDoc
	 *
	 * Pandoc strips unknown HTML elements like <excerpt-include> when converting to MediaWiki
	 * format. To preserve the tag, we insert a text placeholder here and restore the actual
	 * <excerpt-include> tag in the RestoreExcerptIncludeMacro postprocessor.
	 * Placeholders use pipe-separated values to avoid HTML attribute quote encoding issues.
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$this->isBroken = false;

		$targetPage = $this->findPageParameter( $node );
		$options = $this->findOptionsParameters( $node );

		$page = htmlspecialchars( $targetPage ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$showpanel = ( $options['nopanel'] === "true" ) ? "false" : "true";
		$excerpt = $options['name'] ?? '';

		$parent = $node->parentNode;

		$placeholder = $this->createTextNode(
			$node->ownerDocument,
			$this->placeholderManager->getPlaceholder(
				"<excerpt-include showpanel=\"$showpanel\" page=\"$page\" excerpt=\"$excerpt\"/>" ),
			__METHOD__
		);
		$parent->insertBefore( $placeholder, $node );

		if ( $this->isBroken ) {
			$parent->insertBefore(
				$this->createTextNode(
					$node->ownerDocument,
					$this->getBrokenMacroCategory(),
					__METHOD__
				),
				$node
			);
			$this->isBroken = false;
		}

		$parent->removeChild( $node );
	}

	/**
	 * @param DOMElement $node
	 *
	 * @return array
	 */
	private function findOptionsParameters( DOMElement $node ): array {
		$options = [
			'nopanel' => true,
			'name' => null
		];

		foreach ( $node->getElementsByTagName( 'parameter' ) as $parameter ) {
			$parameterName = $parameter->getAttribute( 'ac:name' );
			$paramValue = $parameter->textContent;

			if ( ( $parameterName !== "nopanel" && $parameterName !== "name" ) || empty( $paramValue ) ) {
				continue;
			}

			$options[$parameterName] = trim( $paramValue );
		}

		return $options;
	}

	/**
	 * @param DOMElement $node
	 *
	 * Target page is in default parameter.
	 * Either ac:name="" or ac:default-parameter
	 *
	 * @return string|null
	 * @throws Exception
	 */
	private function findPageParameter( DOMElement $node ): ?string {
		$defaultParameterElement = $node->getElementsByTagName( 'default-parameter' )->item( 0 );
		if ( $defaultParameterElement ) {
			return $this->findPageValue( $defaultParameterElement );
		}

		foreach ( $node->getElementsByTagName( 'parameter' ) as $parameterElement ) {
			$nameParameter = $parameterElement->getAttribute( 'ac:name' );
			if ( $nameParameter === "" ) {
				return $this->findPageValue( $parameterElement );
			}
		}

		$this->isBroken = true;

		return null;
	}

	/**
	 * Resolve the referenced page title from an excerpt-include default parameter.
	 *
	 * The parameter either wraps an <ac:link><ri:page ri:content-title="…"/></ac:link>
	 * or holds the page title as plain text.
	 *
	 * @param DOMElement $pageElement
	 *
	 * @return string|null The wiki page title, or null if it can't be determined.
	 * @throws Exception
	 */
	private function findPageValue( DOMElement $pageElement ): ?string {
		$pageLinkElement = $pageElement->getElementsByTagName( 'link' )->item( 0 );
		if ( $pageLinkElement instanceof DOMElement ) {
			$pageLinkPageElement = $pageLinkElement->getElementsByTagName( 'page' )->item( 0 );
			if ( $pageLinkPageElement instanceof DOMElement ) {
				$confluenceTitle = $pageLinkPageElement->getAttribute( 'ri:content-title' );
				if ( empty( $confluenceTitle ) ) {
					$this->isBroken = true;

					return null;
				}

				return $this->getWikiPageTitle(
					$confluenceTitle,
					$pageLinkPageElement
				);
			}
		}

		$confluenceTitle = $pageElement->textContent;
		if ( empty( $confluenceTitle ) ) {
			$this->isBroken = true;

			return null;
		}

		return $this->getWikiPageTitle( $confluenceTitle, $pageElement );
	}

	/**
	 * @param string $confluenceTitle
	 * @param DOMElement $el
	 *
	 * @return string
	 * @throws Exception
	 */
	private function getWikiPageTitle( string $confluenceTitle, DOMElement $el ): string {
		$spaceId = null;
		$spaceKey = $el->getAttribute( 'ri:space-key' );

		if ( !empty( $spaceKey ) ) {
			$spaceId = $this->dataLookup->getSpaceIdFromSpaceKey( $spaceKey );
		}

		if ( !$spaceId ) {
			$spaceId = $this->currentSpaceId;
		}

		$wikiTitle = $this->dataLookup->getWikiPageTitleFromSpaceId( $spaceId, $confluenceTitle );
		if ( $wikiTitle ) {
			return $wikiTitle;
		}

		// Fallback to confluence page key
		$this->isBroken = true;
		if ( empty( $spaceKey ) ) {
			return $this->getConfluencePageKeyFromSpaceId( $spaceId, $confluenceTitle );
		}

		return $this->getConfluencePageKeyFromSpaceKey( $spaceKey, $confluenceTitle );
	}
}
