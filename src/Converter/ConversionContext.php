<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMDocument;
use DOMElement;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\Message;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;
use HalloWelt\MigrateConfluence\Utility\TranslatableString;
use SplFileInfo;

class ConversionContext {

	private ?ExcerptNames $excerptNames = null;

	public readonly LinkResolver $linkResolver;

	private TranslatableString $translatableString;

	/** Provides the shared state required to convert one Confluence page. */
	public function __construct(
		public readonly MigrationConfig $migrationConfig,
		public readonly DBConversionDataLookup $dataLookup,
		public readonly IConverterDataWriter $writer,
		public readonly PlaceholderManager $placeholderManager,
		public readonly TocMacroUsage $tocMacroUsage,
		public readonly SplFileInfo $file,
		public readonly ?int $spaceId,
		public readonly ?int $pageId,
		public readonly string $confluencePageTitle,
		public readonly string $wikiPageTitle,
		public readonly string $contentType
	) {
		$this->linkResolver = new LinkResolver( $this );
		$lang = $this->dataLookup->getTargetWikiLanguageForSpaceId( $spaceId );
		$this->translatableString = new TranslatableString( $lang );
	}

	/** Reserves excerpt names before recursive conversion changes the document. */
	public function prepareExcerptNames( DOMDocument $dom ): void {
		if ( $this->excerptNames === null ) {
			$this->excerptNames = new ExcerptNames( $dom );
		}
	}

	/** Returns the page-wide name assigned to an excerpt. */
	public function getExcerptName( DOMElement $macro ): string {
		if ( $this->excerptNames === null ) {
			$this->prepareExcerptNames( $macro->ownerDocument );
		}
		return $this->excerptNames->getName( $macro );
	}

	public function getMessage( string $key ): Message {
		return $this->translatableString->getMessage( $key );
	}
}
