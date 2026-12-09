<?php

namespace HalloWelt\MigrateConfluence\Command\Traits;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Utility\ConfigOptionHelper;
use HalloWelt\MigrateConfluence\Utility\Hooks\HookHandler;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

trait SetupConfigTrait {

	/**
	 * Loads the file given by --config into a MigrationConfig stored under MigrationConfig::KEY,
	 * or exits on validation errors.
	 *
	 * @param array &$config
	 */
	private function readConfigFile( array &$config ): void {
		$filename = $this->input->getOption( 'config' );
		$settings = [];
		if ( !empty( $filename ) ) {
			$configOptionHelper = new ConfigOptionHelper( $filename );
			$validationError = $configOptionHelper->validateFile();
			if ( $validationError !== null ) {
				Log::to( 'console' )->error( $validationError );
				exit( 1 );
			}
			$settings = $configOptionHelper->getConfig();
			Log::to( 'console' )->debug( 'Config file loaded successfully' );
		}
		$config[MigrationConfig::KEY] = new MigrationConfig( $settings, $filename ?: null );
	}

	/**
	 * If given, load the configured PHP file relative to the config file to set up custom hooks
	 *
	 * @param MigrationConfig $config
	 * @throws \RuntimeException
	 * @throws \InvalidArgumentException
	 */
	private function installCustomerHooks( MigrationConfig $config ): void {
		$configFilePath = $config->getFile();
		if ( !$configFilePath || !is_file( $configFilePath ) ) {
			return;
		}

		$configPath = dirname( $configFilePath );
		$hookHandler = $config->getHookHandler();

		if ( is_string( $hookHandler ) && $hookHandler !== '' ) {
			if ( !str_starts_with( $hookHandler, '/' ) ) {
				$hookHandler = $configPath . DIRECTORY_SEPARATOR . $hookHandler;
			}
			$customHandlersFile = realpath( $hookHandler );
			if ( !is_file( $customHandlersFile ) ) {
				throw new \RuntimeException( 'Hook handler file not found: ' . $hookHandler );
			}
			$customHandlers = require_once $customHandlersFile;
			if ( !is_array( $customHandlers ) ) {
				throw new \RuntimeException(
					'Hook handler file ' . $hookHandler . ' must return an array' );
			}
			HookHandler::setUp( $customHandlers );
			$this->logImplementedHooks( $customHandlersFile, $customHandlers );
		}
	}

	/**
	 * Write a log entry listing the hook file path and all registered hooks.
	 *
	 * @param string $filePath absolute path to the loaded hook handler file
	 * @param array $handlers the handler array returned by the file
	 */
	private function logImplementedHooks( string $filePath, array $handlers ): void {
		Log::notice( json_encode( [
			'file'    => $filePath,
			'filters' => array_keys( $handlers['filters'] ?? [] ),
			'actions' => array_keys( $handlers['actions'] ?? [] ),
		] ) );
	}
}
