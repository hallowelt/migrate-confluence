<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;

trait DefaultStorageTrait {

	/** Resolves the output directory for the existing composer layout. */
	protected function getDefaultStorageBasePath( string $dest, string $subDir ): string {
		$basePath = $dest . '/result/';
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
		$directory = $outputName === 'default-files' ? 'default-images' : 'images';
		return 'result/' . $subDir . '/' . $directory;
	}

	/** Makes a binary path relative to its existing XML file directory. */
	protected function getDefaultStorageRelativeFilePath( string $filePath, string $subDir ): string {
		return str_replace( 'result/' . $subDir . '/', './', ltrim( $filePath, '/' ) );
	}
}
