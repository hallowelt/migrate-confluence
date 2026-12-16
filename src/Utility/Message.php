<?php

namespace HalloWelt\MigrateConfluence\Utility;

class Message {

	public function __construct(
		private readonly string $text,
		private readonly bool $valid,
		private readonly bool $fallback
	) {
	}

	public function isValid(): bool {
		return $this->valid;
	}

	public function isFallback(): bool {
		return $this->fallback;
	}

	public function plain(): string {
		return $this->text;
	}

	/**
	 * Returns the translated text with optional parameters applied.
	 * Uses keys of an indexed array to replace placeholders in the text.
	 * key = 0 will replace $1 in the text, key = 1 will replace $2, and so on.
	 *
	 * @param array $params Indexed array of parameters to replace in the text
	 * @return string
	 */
	public function text( array $params ): string {
		$text = $this->text;
		foreach ( $params as $key => $value ) {
			$text = str_replace( '$' . ( $key + 1 ), (string)$value, $text );
		}
		return $text;
	}
}
