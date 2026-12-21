<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;

trait DefaultStorageTrait {

	/** Resolves the output directory for the existing composer layout. */
	protected function getDefaultStorageBasePath( string $dest, string $subDir ): string {
		$basePath = $dest . '/' . OutputPaths::RESULT_DIRECTORY . '/';
		if ( $subDir !== '' ) {
			$basePath .= $subDir . '/';
		}
		DirectoryHelper::ensure( $basePath );
		return $basePath;
	}

	/** Keeps the existing output filename unchanged. */
	protected function getDefaultStorageOutputName( string $outputName ): string {
		return $outputName;
	}

	/** Resolves the existing binary upload directory. */
	protected function getDefaultStorageUploadPath( string $subDir, string $outputName ): string {
		$directory = $outputName === OutputPaths::DEFAULT_FILES_NAME
			? OutputPaths::DEFAULT_IMAGES_DIRECTORY : OutputPaths::IMAGES_DIRECTORY;
		return OutputPaths::RESULT_DIRECTORY . '/' . $subDir . '/' . $directory;
	}

	/** Makes a binary path relative to its existing XML file directory. */
	protected function getDefaultStorageRelativeFilePath( string $filePath, string $subDir ): string {
		return str_replace( OutputPaths::RESULT_DIRECTORY . '/' . $subDir . '/', './', ltrim( $filePath, '/' ) );
	}
}
