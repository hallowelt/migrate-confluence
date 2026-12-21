<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use DOMElement;
use DOMNode;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

/**
 * Turns the CSS body into a `{{Style}}` template call. The call is kept away from Pandoc by a placeholder.
 * The CSS is masked for template syntax: `|` becomes `{{!}}`, `=` becomes `{{=}}`, and brace pairs are
 * separated by a space (e.g. at the end of nested `@media` rules), which CSS ignores.
 */
class Style extends HtmlTagMacroBase {

	public const MACRO_NAME = 'style';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_ALMOST_FULLY;

	public const REQUIRED_EXTENSIONS = [ 'Widgets' ];

	public function __construct( private ConversionContext $context ) {
	}

	/**
	 * @inheritDoc
	 */
	protected function replacement( DOMElement $macro, array $params ): DOMNode {
		$holder = $macro->ownerDocument->createElement( 'span' );
		$this->appendBody( $macro, $holder );

		$wikitext = '{{Style|css=' . $this->mask( trim( $holder->textContent ) ) . "\n";
		foreach ( [ 'media', 'import' ] as $name ) {
			if ( ( $params[$name] ?? '' ) !== '' ) {
				$wikitext .= "|$name=" . $this->mask( trim( $params[$name] ) ) . "\n";
				unset( $params[$name] );
			}
		}
		// Other parameters are not known for this macro; keep them visible in the template call
		foreach ( $params as $name => $value ) {
			$wikitext .= '|' . $this->mask( (string)$name ) . '=' . $this->mask( $value ) . "\n";
		}
		$wikitext .= '}}';

		$this->context->writer->registerDefaultPage( $this->context->spaceId, 'Style' );
		$this->context->writer->registerDefaultPage( $this->context->spaceId, 'Style', 'Widget' );

		return $macro->ownerDocument->createTextNode( $this->context->placeholderManager->getPlaceholder( $wikitext ) );
	}

	/**
	 * @param string $css
	 * @return string
	 */
	private function mask( string $css ): string {
		$css = preg_replace( '/([{}])(?=\1)/', '$1 ', $css );
		return str_replace( [ '|', '=' ], [ '{{!}}', '{{=}}' ], $css );
	}
}
