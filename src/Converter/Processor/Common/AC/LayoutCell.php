<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor\Common\AC;

class LayoutCell extends Layout {

	/**
	 * @return string
	 */
	protected function getTagName(): string {
		return 'layout-cell';
	}

	/**
	 * @return string
	 */
	protected function getClassName(): string {
		return 'pl-col';
	}
}
