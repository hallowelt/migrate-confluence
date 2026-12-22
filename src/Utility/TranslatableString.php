<?php

namespace HalloWelt\MigrateConfluence\Utility;

class TranslatableString {

	private array $qqqMessages;

	/**
	 * @param string $lang The wiki language code for the translatable string from wikis configuration
	 */
	public function __construct( private readonly string $lang ) {
		$this->qqqMessages = $this->loadMessages( 'qqq' ) ?: [];
	}

	/**
	 * Returns a documented message in the requested language, falling back to English.
	 *
	 * @param string $key Message key from the i18n files
	 */
	public function getMessage( string $key ): Message {
		if ( !isset( $this->qqqMessages[$key] ) ) {
			return new Message( $key, false, false );
		}

		// Search message for the requested language first
		$messages = $this->loadMessages( $this->lang );
		$msg = $messages[$key] ?? null;
		if ( is_string( $msg ) && trim( $msg ) !== '' ) {
			return new Message( $msg, true, false );
		}

		// Search english as fallback
		if ( $this->lang !== 'en' ) {
			$messages = $this->loadMessages( 'en' );
			$msg = $messages[$key] ?? null;
			if ( is_string( $msg ) && trim( $msg ) !== '' ) {
				return new Message( $msg, true, true );
			}
		}

		return new Message( $key, false, false );
	}

	/**
	 * Loads one language catalogue from the repository's i18n directory. A code like `de-formal`
	 * falls back to `de` by stripping trailing `-` parts; matching is case-insensitive.
	 */
	private function loadMessages( string $language ): array|false {
		if ( !preg_match( '/^[A-Za-z0-9_-]+$/D', $language ) ) {
			return false;
		}

		$files = [];
		foreach ( glob( dirname( __DIR__, 2 ) . '/i18n/*.json' ) ?: [] as $file ) {
			$files[strtolower( basename( $file, '.json' ) )] = $file;
		}

		$language = strtolower( $language );
		while ( !isset( $files[$language] ) ) {
			$pos = strrpos( $language, '-' );
			if ( $pos === false ) {
				return false;
			}
			$language = substr( $language, 0, $pos );
		}

		$json = file_get_contents( $files[$language] );
		if ( $json === false ) {
			return false;
		}

		$messages = json_decode( $json, true );
		return is_array( $messages ) ? $messages : false;
	}
}
