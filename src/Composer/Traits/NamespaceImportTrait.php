<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use Exception;
use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\ComposerDeploymentInfo;

trait NamespaceImportTrait {

	/** First MediaWiki namespace ID assigned in a wiki's namespace import configuration. */
	private const NAMESPACE_IMPORT_ID_START = 3000;

	/**
	 * Step between consecutive namespace IDs in the namespace import configuration.
	 * Cant be < 2, because _talk namespace ids are namespaceId + 1
	 */
	private const NAMESPACE_IMPORT_ID_STEP = 2;

	/** Resolves the wiki directory for metadata that is not part of the import payload. */
	private function getWikiMetadataStorageSubDir( string $wikiName ): string {
		if ( !$this->migrationConfig->getUseContentInstallPackage() ) {
			return $wikiName;
		}

		return OutputPaths::WIKIS_DIRECTORY . '/' . $wikiName;
	}

	/**
	 * Writes the per-wiki namespace import configuration for non-main namespaces.
	 *
	 * @param ComposerDeploymentInfo $deploymentInfo
	 * @param string $wikiName
	 * @throws Exception
	 */
	private function writeNamespaceImportConfig( ComposerDeploymentInfo $deploymentInfo, string $wikiName ): void {
		if ( self::NAMESPACE_IMPORT_ID_STEP < 2 ) {
			throw new Exception( "Namespace import configuration error" );
		}

		$namespaces = array_values( array_filter(
			$deploymentInfo->getNamespaces(),
			static function ( string $namespace ): bool {
				return $namespace !== 'NS_MAIN';
			}
		) );

		if ( $namespaces === [] ) {
			return;
		}

		$config = [];
		$namespaceId = self::NAMESPACE_IMPORT_ID_START;
		foreach ( $namespaces as $namespace ) {
			$config[(string)( $namespaceId )] = [
				'name' => $namespace,
				'subpages' => true,
				'content' => true,
				'pagetemplates' => true,
				'visualeditor' => true,
				'smw' => true,
				'commentstreams' => true,
			];

			$config[(string)( $namespaceId + 1 )] = [
				'name' => $namespace . "_talk",
				'subpages' => true,
				'content' => false,
				'pagetemplates' => false,
				'visualeditor' => false,
				'smw' => false,
				'commentstreams' => false,
			];

			$namespaceId += self::NAMESPACE_IMPORT_ID_STEP;
		}

		$configDir = $this->ensureDeploymentInfoPath(
			$this->getWikiMetadataStorageSubDir( $wikiName ) . '/' . OutputPaths::CONFIG_DIRECTORY
		);
		file_put_contents(
			$configDir . '/' . OutputPaths::NAMESPACES_FILE,
			json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n"
		);
	}
}
