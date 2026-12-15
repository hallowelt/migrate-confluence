<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;

/** Writes per-wiki file-extension import configuration. */
trait FileExtensionsImportTrait {

	/**
	 * Writes the file extensions used by each wiki to its metadata directory.
	 *
	 * @param array<string, string[]> $fileExtensionsPerWiki
	 */
	private function writeFileExtensionsImportConfigs( array $fileExtensionsPerWiki ): void {
		foreach ( $fileExtensionsPerWiki as $wikiName => $fileExtensions ) {
			$configDirectory = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/'
				. $this->getWikiMetadataStorageSubDir( $wikiName )
				. '/' . OutputPaths::CONFIG_DIRECTORY;
			DirectoryHelper::ensure( $configDirectory );
			$path = $configDirectory . '/' . OutputPaths::FILE_EXTENSIONS_FILE;
			$json = json_encode(
				[ 'file_extensions' => $fileExtensions ],
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			);
			if ( $json === false ) {
				throw new \RuntimeException(
					"Failed to encode file extensions for wiki '$wikiName': " . json_last_error_msg()
				);
			}
			if ( file_put_contents( $path, $json . "\n" ) === false ) {
				throw new \RuntimeException( "Failed to write wiki file extensions: $path" );
			}
		}
	}
}
