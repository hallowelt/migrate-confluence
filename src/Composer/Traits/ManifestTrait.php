<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Composer\OutputPaths;

/**
 * Writes the migration manifest. Namespace and file-extension configuration are handled
 * by their respective traits.
 */
trait ManifestTrait {

	/**
	 * Writes a "manifest.json" file to the result directory, describing the deployable
	 * wikis produced by a multi-wiki (wiki-based) migration run.
	 *
	 * @param array $fileExtensionsPerWiki Map of wiki name to the file extensions used in that wiki
	 */
	private function writeManifest( array $fileExtensionsPerWiki ): void {
		if ( $fileExtensionsPerWiki === [] ) {
			return;
		}

		$wikis = [];
		foreach ( $fileExtensionsPerWiki as $wikiName => $fileExtensions ) {
			$namespaceConfigPath = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/'
				. $this->getWikiMetadataStorageSubDir( $wikiName )
				. '/' . OutputPaths::CONFIG_DIRECTORY . '/' . OutputPaths::NAMESPACES_FILE;
			$hasNamespaceImportConfig = file_exists( $namespaceConfigPath );

			$scripts = [];
			if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
				foreach ( $this->getManifestScriptTemplates( $hasNamespaceImportConfig ) as $scriptTemplate ) {
					$scripts[] = str_replace( '<instance_id>', $wikiName, $scriptTemplate );
				}
			}

			$wikis[] = [
				'sfr' => $wikiName,
				'file_extensions' => $fileExtensions,
				'scripts' => $scripts,
			];
		}

		$manifest = [
			'source_system' => 'confluence',
			'package_id' => $this->makePackageId(),
			'target' => [
				'wikis' => $wikis,
			],
		];

		if ( $this->migrationConfig->getUseContentInstallPackage() ) {
			$manifest['package_import_script'] = './' . OutputPaths::RESULT_DIRECTORY . '/'
				. OutputPaths::PACKAGE_IMPORT_SCRIPT;
		}

		file_put_contents(
			$this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/' . OutputPaths::MANIFEST_FILE,
			json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
		);
	}

	/**
	 * @param bool $hasNamespaceImportConfig Whether the namespace configuration was
	 *   written for this wiki. It is only written when the wiki has namespaces besides
	 *   NS_MAIN, so wikis with only the main namespace must skip the import script.
	 * @return string[]
	 */
	private function getManifestScriptTemplates( bool $hasNamespaceImportConfig ): array {
		$scripts = [];
		if ( $hasNamespaceImportConfig ) {
			$scripts[] = 'php /app/bluespice/w/extensions/BlueSpiceNamespaceManager/maintenance/'
				. 'ImportNamespaces.php --json ./' . OutputPaths::RESULT_DIRECTORY . '/<instance_id>/'
				. OutputPaths::CONFIG_DIRECTORY . '/' . OutputPaths::NAMESPACES_FILE;
		}

		$scripts[] = './' . OutputPaths::RESULT_DIRECTORY . '/<instance_id>/' . OutputPaths::WIKI_IMPORT_SCRIPT
			. ' --sfr=<instance_id> --add-default';
		$scripts[] = 'php /app/bluespice/w/maintenance/rebuildall.php --sfr=<instance_id>';

		return $scripts;
	}

	/**
	 * Builds a package id from the name of the parent directory of the workspace
	 * (the migration project directory) and the current date. Falls back to "migration"
	 * if the parent directory name cannot be determined.
	 */
	private function makePackageId(): string {
		$parentDirName = basename( dirname( rtrim( $this->dest, '/' ) ) );
		if ( $parentDirName === '' || $parentDirName === '.' || $parentDirName === '/' || $parentDirName === false ) {
			$parentDirName = 'migration';
		}

		return $parentDirName . '-' . date( 'Y-m-d' );
	}
}
