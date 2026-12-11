<?php

namespace HalloWelt\MigrateConfluence\Converter;

/**
 * Holds the IDs and titles required to create a conversion context.
 */
final class ConversionContextData {

	private function __construct(
		public readonly ?int $spaceId,
		public readonly ?int $pageId,
		public readonly ?string $confluencePageTitle,
		public readonly ?string $wikiPageTitle,
		public readonly ?string $contentType,
		public readonly ?string $failureMessage,
		public readonly string $failureOutput
	) {
	}

	/**
	 * Creates resolved conversion context data.
	 */
	public static function resolved(
		?int $spaceId,
		?int $pageId,
		?string $confluencePageTitle,
		?string $wikiPageTitle,
		?string $contentType
	): self {
		return new self(
			$spaceId,
			$pageId,
			$confluencePageTitle,
			$wikiPageTitle,
			$contentType,
			null,
			''
		);
	}

	/**
	 * Creates a recoverable context-resolution failure.
	 */
	public static function failure( string $message, string $output ): self {
		return new self( null, null, null, null, null, $message, $output );
	}
}
