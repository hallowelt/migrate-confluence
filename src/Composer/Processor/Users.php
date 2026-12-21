<?php

namespace HalloWelt\MigrateConfluence\Composer\Processor;

use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MigrateConfluence\Composer\IConfluenceComposerProcessor;
use HalloWelt\MigrateConfluence\Composer\ISubDirAware;
use HalloWelt\MigrateConfluence\Composer\OutputPaths;
use HalloWelt\MigrateConfluence\Utility\DBComposerDataLookup;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use HalloWelt\MigrateConfluence\Utility\WikiUserXmlBuilder;
use Symfony\Component\Console\Output\Output;

class Users implements IConfluenceComposerProcessor, ISubDirAware {

	/** @var WikiUserXmlBuilder */
	private WikiUserXmlBuilder $builder;

	/** @var DBComposerDataLookup */
	private DBComposerDataLookup $dataLookup;

	/** @var Output */
	private Output $output;

	/** @var string */
	private string $dest = '';

	/**
	 * @var string
	 */
	private string $subDir = '';

	/**
	 * @param DBComposerDataLookup $dataLookup
	 * @param Output $output
	 * @param string $dest
	 */
	public function __construct(
		DBComposerDataLookup $dataLookup, Output $output, string $dest
	) {
		$this->builder = new WikiUserXmlBuilder();
		$this->dataLookup = $dataLookup;
		$this->output = $output;
		$this->dest = $dest;
	}

	/**
	 * @param string $name
	 * @return void
	 */
	public function setSubDir( string $name ): void {
		$this->subDir = $name;
	}

	/**
	 * @return void
	 */
	public function execute(): void {
		$users = $this->dataLookup->getUsers();

		foreach ( $users as $user ) {
			$wikiUsername = $user['wiki_user_name'];
			$propertiesJson = $user['properties'];
			$properties = json_decode( $propertiesJson, true );
			if ( !is_array( $properties ) ) {
				$properties = [];
			}

			$this->builder->addUser( $wikiUsername, $properties );
		}

		$this->writeOutputFile();
	}

	/** Writes the user export to the configuration directory. */
	private function writeOutputFile(): void {
		$name = $this->getOutputName();
		$name .= OutputPaths::XML_EXTENSION;

		$basePath = $this->dest . '/' . OutputPaths::RESULT_DIRECTORY . '/';
		if ( $this->subDir !== '' ) {
			$basePath .= $this->subDir . '/';
		}
		$basePath .= OutputPaths::CONFIG_DIRECTORY . '/';
		DirectoryHelper::ensure( $basePath );

		if ( !$this->builder->buildAndSave( $basePath . $name ) ) {
			throw new \RuntimeException( 'Failed to write users: ' . $basePath . $name );
		}
		$this->builder->reset();

		Log::to( 'console' )->debug( 'Write ' . $name );
	}

	private function getOutputName(): string {
		return OutputPaths::USERS_NAME;
	}
}
