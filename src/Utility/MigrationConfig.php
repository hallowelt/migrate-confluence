<?php

namespace HalloWelt\MigrateConfluence\Utility;

class MigrationConfig {

	/** Key under which the commands pass the instance to the pipeline stages. */
	public const KEY = 'migration-config';

	/**
	 * @param array $config
	 * @param string|null $file Path of the config file the settings were read from
	 */
	public function __construct( private readonly array $config, private readonly ?string $file = null ) {
	}

	public function getFile(): ?string {
		return $this->file;
	}

	/**
	 * @param string $key
	 * @param mixed $default
	 * @return mixed
	 */
	private function get( string $key, mixed $default ): mixed {
		if ( !isset( $this->config[$key] ) ) {
			return $default;
		}
		return $this->config[$key];
	}

	/**
	 * @return array
	 */
	public function getCategories(): array {
		return $this->get( 'categories', [] );
	}

	/**
	 * @return bool
	 */
	public function getExtNsFileRepoCompat(): bool {
		return $this->get( 'ext-ns-file-repo-compat', false );
	}

	/**
	 * @return bool
	 */
	public function getIncludeHistory(): bool {
		return $this->get( 'include-history', false );
	}

	/**
	 * @return int
	 */
	public function getComposerPagePerXmlLimit(): int {
		return $this->get( 'composer-page-per-xml-limit', 0 );
	}

	/**
	 * Uses the BlueSpice content-install package layout for composed content.
	 */
	public function getUseContentInstallPackage(): bool {
		return $this->get( 'use-content-install-package', false );
	}

	/**
	 * @return array
	 */
	public function getComposerSkipNamespaces(): array {
		return $this->get( 'composer-skip-namespace', [] );
	}

	/**
	 * @return array
	 */
	public function getComposerSkipTitles(): array {
		return $this->get( 'composer-skip-titles', [] );
	}

	/**
	 * @return string
	 */
	public function getNsTalkPrefix(): string {
		return $this->get( 'ns-talk-prefix', 'Talk' );
	}

	/**
	 * @return bool
	 */
	public function getCreateSidebar(): bool {
		return $this->get( 'create-sidebar', true );
	}

	/**
	 * @return bool
	 */
	public function getAddUserinfo(): bool {
		return $this->get( 'add-userinfo', false );
	}

	/**
	 * @return bool
	 */
	public function getAddPageConstraints(): bool {
		return $this->get( 'add-page-constraints', true );
	}

	/**
	 * @return string
	 */
	public function getProfile(): string {
		return strtolower( $this->get( 'profile', 'bluespice-galaxy' ) );
	}

	/**
	 * Tells whether spaces without a wikis-config row each get their own wiki in NS_MAIN.
	 *
	 * @return bool
	 */
	public function isWikiPerSpaceByDefault(): bool {
		return $this->getProfile() === 'bluespice-galaxy';
	}

	/**
	 * @return string
	 */
	public function getCSVDelimiter(): string {
		return $this->get( 'csv-delimiter', ',' );
	}

	/**
	 * @return ?string
	 */
	public function getHookHandler(): ?string {
		return $this->get( 'hook-handler', null );
	}

	/**
	 * @return string Empty if not configured
	 */
	public function getSourceTimezone(): string {
		return (string)$this->get( 'source-timezone', '' );
	}

	/**
	 * Return a array of base urls to replace hard coded link
	 * targets
	 *
	 * @return array
	 */
	public function getConfluenceSelfLinkBaseUrls(): array {
		return $this->get( 'confluence-base-urls', [] );
	}
}
