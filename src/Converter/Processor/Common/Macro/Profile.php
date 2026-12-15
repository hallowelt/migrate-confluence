<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\IUsesPlaceholder;
use HalloWelt\MigrateConfluence\Converter\Processor\StructuredMacroProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Converts the Confluence (user) profile macro
 *
 * @see https://support.atlassian.com/confluence-cloud/docs/insert-the-user-profile-macro/
 */
class Profile extends StructuredMacroProcessorBase implements IUsesPlaceholder {

	public const MACRO_NAME = 'profile';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'UserProfile' ];

	public function __construct( private ConversionContext $context ) {
	}

	public function process( DOMDocument $dom ): void {
		parent::process( $dom );
	}

	/**
	 * @inheritDoc
	 */
	protected function doProcessMacro( DOMElement $node ): void {
		$username = '';

		foreach ( $node->childNodes as $childNode ) {
			if ( $childNode instanceof DOMElement === false ) {
				continue;
			}

			if ( $childNode->nodeName !== 'ac:parameter' ) {
				continue;
			}

			$name = mb_strtolower( $childNode->getAttribute( 'ac:name' ) );
			if ( $name === 'user' ) {
				foreach ( $childNode->childNodes as $subChildNode ) {
					if ( $subChildNode instanceof DOMElement && $subChildNode->nodeName === 'ri:user' ) {
						$userNode = $subChildNode;
						$userkey = $userNode->getAttribute( 'ri:userkey' );
						$username = $this->context->dataLookup->getUsernameFromUserKey( $userkey ) ?? $userkey;
						if ( $username ) {
							break 2;
						}
					}
				}
			}
		}

		if ( !$username ) {
			/* let UnknownMacro processor handle ones where we cannot determine the username */
			return;
		}

		$parent = $node->parentNode;

		$placeholder = $this->createTextNode(
			$node->ownerDocument,
			$this->context->placeholderManager->getPlaceholder(
				sprintf(
					'<user-profile user="%s" framed="false" orientation="horizontal" />',
					htmlspecialchars( $username, ENT_QUOTES, 'UTF-8' ) ) ),
			__METHOD__
		);
		$parent->insertBefore( $placeholder, $node );
		$parent->removeChild( $node );
	}

}
