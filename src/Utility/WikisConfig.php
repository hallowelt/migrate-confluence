<?php

namespace HalloWelt\MigrateConfluence\Utility;

use HalloWelt\MigrateConfluence\Database\WorkspaceDB;

class WikisConfig {

	/** @var WorkspaceDB */
	private WorkspaceDB $workspaceDB;

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param bool $wikiPerSpace Whether spaces without a config row default to NS_MAIN
	 *  instead of a namespace named after the space key
	 */
	public function __construct( WorkspaceDB $workspaceDB, private bool $wikiPerSpace = false ) {
		$this->workspaceDB = $workspaceDB;
	}

	/**
	 * @return string|null
	 */
	public function getWikiNameForSpaceKey( string $spaceKey ): ?string {
		$name = $this->workspaceDB->getWikisConfigWikiNameForSpaceKey( $spaceKey );
		return $name;
	}

	/**
	 * @return string
	 */
	public function getNamespaceForSpaceKey( string $spaceKey ): string {
		$namespace = $this->workspaceDB->getWikisConfigNamespaceForSpaceKey( $spaceKey );
		if ( $namespace === null ) {
			return $this->wikiPerSpace ? '' : $spaceKey;
		}
		return rtrim( $namespace, ':' );
	}

	/**
	 * @return string
	 */
	public function getRootPageForSpaceKey( string $spaceKey ): string {
		$root = $this->workspaceDB->getWikisConfigRootPageForSpaceKey( $spaceKey );
		if ( $root === null ) {
			return '';
		}
		return $root;
	}

	/**
	 * @param string $spaceKey
	 * @return string
	 */
	public function getInterwikiPrefixForSpaceKey( string $spaceKey ): string {
		$prefix = $this->getWikiNameForSpaceKey( $spaceKey );
		if ( $prefix === null ) {
			return strtolower( "wiki-$spaceKey" );
		}
		return strtolower( "wiki-$prefix" );
	}

	/**
	 * Creates a row for every space, unless any row exists already.
	 *
	 * With wiki-per-space each space gets its own wiki, named after the lower-cased space key,
	 * otherwise all spaces share the wiki `w`. Namespace and root page are taken from the space.
	 *
	 * @return void
	 */
	public function createDefaults(): void {
		if ( !$this->workspaceDB->isWikisConfigEmpty() ) {
			return;
		}

		foreach ( $this->workspaceDB->getSpaces() as $space ) {
			if ( empty( $space['space_key'] ) ) {
				continue;
			}

			$spaceKey = (string)$space['space_key'];
			$this->workspaceDB->addWikisConfig(
				$spaceKey,
				$this->wikiPerSpace ? strtolower( $spaceKey ) : 'w',
				(string)( $space['namespace_prefix'] ?? $spaceKey ),
				(string)( $space['root_page'] ?? '' )
			);
		}
	}
}
