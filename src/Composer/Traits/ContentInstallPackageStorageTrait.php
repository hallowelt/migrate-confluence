<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use RuntimeException;

trait ContentInstallPackageStorageTrait {

	/** Resolves the wiki import directory within the content-install package. */
	protected function getContentInstallPackageBasePath( string $dest, string $subDir ): string {
		$basePath = $dest . '/result/' . $this->getContentInstallPackageRoot( $subDir ) . '/';
		DirectoryHelper::ensure( $basePath );
		return $basePath;
	}

	/** Builds an import-compatible XML filename scoped to a namespace or wiki. */
	protected function getContentInstallPackageOutputName( string $outputName, string $subDir ): string {
		$suffix = $this->getContentInstallPackageSuffix( $subDir );

		if ( $outputName === 'default-pages' ) {
			return 'pages-default';
		}
		if ( $outputName === 'default-files' ) {
			return 'files-default';
		}

		return $outputName . '-' . $suffix;
	}

	/** Resolves the binary directory associated with a package file XML. */
	protected function getContentInstallPackageUploadPath( string $subDir ): string {
		return 'result/' . $this->getContentInstallPackageRoot( $subDir )
			. '/files-' . $this->getContentInstallPackageSuffix( $subDir );
	}

	/** Makes a binary path relative to its package XML file. */
	protected function getContentInstallPackageRelativeFilePath( string $filePath, string $subDir ): string {
		$prefix = 'result/' . $this->getContentInstallPackageRoot( $subDir ) . '/';
		$relativePath = ltrim( $filePath, '/' );
		if ( !str_starts_with( $relativePath, $prefix ) ) {
			throw new RuntimeException( "File path is outside the content-install package: $filePath" );
		}

		return './' . substr( $relativePath, strlen( $prefix ) );
	}

	/** Returns the package directory preceding its storage marker. */
	private function getContentInstallPackageRoot( string $subDir ): string {
		[ $root ] = $this->getContentInstallPackagePathParts( $subDir );
		return $root;
	}

	/** Returns the namespace or wiki suffix represented by a package path. */
	private function getContentInstallPackageSuffix( string $subDir ): string {
		[ , $marker, $suffix ] = $this->getContentInstallPackagePathParts( $subDir );
		if ( $marker === '_namespace' ) {
			return 'ns-' . $suffix;
		}
		if ( $marker === '_shared' ) {
			return 'default';
		}
		if ( $marker === '_wiki' ) {
			return 'wiki';
		}

		throw new RuntimeException( "Missing content-install package storage marker in: $subDir" );
	}

	/** Splits a package storage path into its root, marker, and optional suffix. */
	private function getContentInstallPackagePathParts( string $subDir ): array {
		$segments = explode( '/', trim( $subDir, '/' ) );
		$markerPosition = ( $segments[1] ?? '' ) === 'wikis' ? 3 : 1;
		$marker = $segments[$markerPosition] ?? '';
		if ( !in_array( $marker, [ '_namespace', '_shared', '_wiki' ], true ) ) {
			throw new RuntimeException( "Missing content-install package storage marker in: $subDir" );
		}

		$suffix = $segments[$markerPosition + 1] ?? '';
		if ( $marker === '_namespace' && $suffix === '' ) {
			throw new RuntimeException( "Missing namespace in content-install package path: $subDir" );
		}

		return [
			implode( '/', array_slice( $segments, 0, $markerPosition ) ),
			$marker,
			$suffix,
		];
	}
}
