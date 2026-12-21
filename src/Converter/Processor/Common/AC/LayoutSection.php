<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\AC;

class LayoutSection extends Layout {

	/**
	 * @return string
	 */
	protected function getTagName(): string {
		return 'layout-section';
	}

	/**
	 * @return string
	 */
	protected function getClassName(): string {
		return 'pl-container';
	}
}
