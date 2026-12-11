<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro;

use HalloWelt\MigrateConfluence\Converter\Processor\HtmlTagMacroBase;
use HalloWelt\MigrateConfluence\Utility\MacroInfo;

class Bgcolor extends HtmlTagMacroBase {

	public const MACRO_NAME = 'bgcolor';

	public const TAG = 'div';

	public const SUPPORT_LEVEL = MacroInfo::SUPPORT_LEVEL_FULLY;

	/**
	 * @inheritDoc
	 */
	protected function mapParams( array $params ): array {
		// The color may also arrive as the unnamed (legacy) parameter.
		// Default "green" as documented at
		// https://docs.adaptavist.com/cfm4cs/latest/mosaic-macros/background-color/
		$color = $params['color'] ?? $params[''] ?? 'green';
		unset( $params['color'], $params[''] );
		return $this->addStyle( parent::mapParams( $params ), "background-color: $color;" );
	}
}
