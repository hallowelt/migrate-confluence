<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use RuntimeException;

trait ContentInstallPackageStorageTrait {

	/** Resolves the wiki import directory within the package. */
	protected function getContentInstallPackageBasePath( string $dest, string $subDir ): string {
		$basePath = $dest . '/' . OutputPaths::RESULT_DIRECTORY . '/'
			. $this->getContentInstallPackageRoot( $subDir ) . '/';
		DirectoryHelper::ensure( $basePath );
		return $basePath;
	}

	/** Writes the default instance metadata consumed by import-contents.sh. */
	protected function writeContentInstallPackageWikiMetadata( string $wikiName ): void {
		$wikiDir = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/'
			. OutputPaths::WIKIS_DIRECTORY . '/' . $wikiName;
		DirectoryHelper::ensure( $wikiDir );

		$metadata = [
			OutputPaths::SITENAME_FILE => $wikiName . "\n",
			OutputPaths::DESC_FILE => '',
			OutputPaths::LANG_FILE => OutputPaths::CONTENT_INSTALL_PACKAGE_DEFAULT_LANGUAGE . "\n",
		];
		foreach ( $metadata as $filename => $contents ) {
			$path = $wikiDir . '/' . $filename;
			if ( file_put_contents( $path, $contents ) === false ) {
				throw new RuntimeException( "Failed to write content-install wiki metadata: $path" );
			}
		}
	}

	/** Resolves the package directory reserved for invalid content output. */
	protected function getContentInstallPackageInvalidBasePath( string $dest, string $subDir ): string {
		[ $root, $marker, $namespace ] = $this->getContentInstallPackagePathParts( $subDir );
		if ( $marker !== OutputPaths::NAMESPACE_MARKER ) {
			throw new RuntimeException( "Invalid content output requires a namespace package path: $subDir" );
		}

		$basePath = $dest . '/' . OutputPaths::RESULT_DIRECTORY . '/' . $root
			. '/' . OutputPaths::INVALID_DIRECTORY . '/' . $namespace . '/';
		DirectoryHelper::ensure( $basePath );
		return $basePath;
	}

	/** Builds an import-compatible XML filename scoped to a namespace or wiki. */
	protected function getContentInstallPackageOutputName( string $outputName, string $subDir ): string {
		$suffix = $this->getContentInstallPackageSuffix( $subDir );

		if ( $outputName === OutputPaths::DEFAULT_PAGES_NAME ) {
			return OutputPaths::PAGES_NAME . '-' . OutputPaths::DEFAULT_SUFFIX;
		}
		if ( $outputName === OutputPaths::DEFAULT_FILES_NAME ) {
			return OutputPaths::FILES_NAME . '-' . OutputPaths::DEFAULT_SUFFIX;
		}

		return $outputName . '-' . $suffix;
	}

	/** Resolves the binary directory associated with a package file XML. */
	protected function getContentInstallPackageUploadPath( string $subDir ): string {
		[ , $marker, $suffix ] = $this->getContentInstallPackagePathParts( $subDir );
		$directory = $marker === OutputPaths::SHARED_DIRECTORY
			? OutputPaths::DEFAULT_IMAGES_DIRECTORY : OutputPaths::IMAGES_DIRECTORY . '-' . $suffix;
		return OutputPaths::RESULT_DIRECTORY . '/' . $this->getContentInstallPackageRoot( $subDir )
			. '/' . $directory;
	}

	/** Makes a binary path relative to its package XML file. */
	protected function getContentInstallPackageRelativeFilePath( string $filePath, string $subDir ): string {
		$prefix = OutputPaths::RESULT_DIRECTORY . '/' . $this->getContentInstallPackageRoot( $subDir ) . '/';
		$relativePath = ltrim( $filePath, '/' );
		if ( !str_starts_with( $relativePath, $prefix ) ) {
			throw new RuntimeException( "File path is outside the package: $filePath" );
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
		if ( $marker === OutputPaths::NAMESPACE_MARKER ) {
			return $suffix;
		}
		if ( $marker === OutputPaths::SHARED_DIRECTORY ) {
			return OutputPaths::DEFAULT_SUFFIX;
		}
		if ( $marker === OutputPaths::WIKI_MARKER ) {
			return OutputPaths::WIKI_SUFFIX;
		}

		throw new RuntimeException( "Missing content-install package storage marker in: $subDir" );
	}

	/** Splits a package storage path into its root, marker, and optional suffix. */
	private function getContentInstallPackagePathParts( string $subDir ): array {
		$segments = explode( '/', trim( $subDir, '/' ) );
		$markerPosition = ( $segments[0] ?? '' ) === OutputPaths::WIKIS_DIRECTORY ? 2 : 1;
		$marker = $segments[$markerPosition] ?? '';
		if ( !in_array(
			$marker, [ OutputPaths::NAMESPACE_MARKER, OutputPaths::SHARED_DIRECTORY, OutputPaths::WIKI_MARKER ], true
		) ) {
			throw new RuntimeException( "Missing content-install package storage marker in: $subDir" );
		}

		$suffix = $segments[$markerPosition + 1] ?? '';
		if ( $marker === OutputPaths::NAMESPACE_MARKER && $suffix === '' ) {
			throw new RuntimeException( "Missing namespace in content-install package path: $subDir" );
		}

		return [
			implode( '/', array_slice( $segments, 0, $markerPosition ) ),
			$marker,
			$suffix,
		];
	}
}
