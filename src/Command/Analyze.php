<?php

namespace HalloWelt\MigrateConfluence\Command;

use HalloWelt\MediaWiki\Lib\CommandLineTools\Commands\BatchFileProcessorBase;
use HalloWelt\MediaWiki\Lib\Migration\DataBuckets;
use HalloWelt\MediaWiki\Lib\Migration\ExecutionTime;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Analyzer\ConfluenceAnalyzer;
use HalloWelt\MigrateConfluence\Analyzer\DataWriter\AnalyzerDirectDataWriter;
use HalloWelt\MigrateConfluence\Analyzer\DataWriter\AnalyzerPipeDataWriter;
use HalloWelt\MigrateConfluence\Analyzer\DataWriter\IAnalyzeDataWriter;
use HalloWelt\MigrateConfluence\Command\Traits\ParallelCommandTrait;
use HalloWelt\MigrateConfluence\Command\Traits\SetupHooks;
use HalloWelt\MigrateConfluence\Database\DataWriter\PipeChannel;
use HalloWelt\MigrateConfluence\Database\DataWriter\PipeLogEntryWriter;
use HalloWelt\MigrateConfluence\Database\DataWriter\WorkerPool;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Utility\ConfigOptionHelper;
use HalloWelt\MigrateConfluence\Utility\CSVParser;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\Sanitizer;
use HalloWelt\MigrateConfluence\Utility\TitleValidityChecker;
use HalloWelt\MigrateConfluence\Utility\Version;
use HalloWelt\MigrateConfluence\Utility\WikisConfig;
use SplFileInfo;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class Analyze extends BatchFileProcessorBase {

	use ParallelCommandTrait;
	use SetupHooks;

	/** @var IAnalyzeDataWriter|null */
	private ?IAnalyzeDataWriter $dataWriter;

	/**
	 * @var WikisConfig
	 */
	private ?WikisConfig $wikisConfig = null;

	private ?MigrationConfig $migrationConfig = null;

	private ?WorkspaceDB $workspaceDB = null;

	private bool $migrationConfigStored = false;

	/**
	 * @param array $config
	 */
	public function __construct( private readonly array $config ) {
		parent::__construct();
	}

	/**
	 * @return void
	 */
	protected function configure(): void {
		$this->setName( 'analyze' );

		parent::configure();

		$definition = $this->getDefinition();
		$definition->addOption(
			new InputOption(
				'config', null, InputOption::VALUE_REQUIRED, 'Specifies the path to the config yaml file'
			)
		);
		$definition->addOption(
			new InputOption(
				'wikis',
				null,
				InputOption::VALUE_REQUIRED,
				'Specifies the path to the csv file containing interwiki configuration'
			)
		);
		$definition->addOption(
			new InputOption(
				'usermap',
				null,
				InputOption::VALUE_REQUIRED,
				'Specifies the path to the csv file mapping Confluence usernames to MediaWiki usernames'
			)
		);
		$definition->addOption(
			new InputOption(
				'groupmap',
				null,
				InputOption::VALUE_REQUIRED,
				'Specifies the path to the csv file mapping Confluence group names to MediaWiki group names'
			)
		);
		$this->configureParallelOptions();
	}

	/**
	 * @param array $config
	 *
	 * @return Analyze
	 */
	public static function factory( array $config ): Analyze {
		return new static( $config );
	}

	/**
	 * @param InputInterface $input
	 * @param OutputInterface $output
	 *
	 * @return int
	 */
	protected function execute( InputInterface $input, OutputInterface $output ): int {
		$this->input = $input;
		$this->output = $output;

		$workers = (int)$input->getOption( 'workers' );
		$isChildProcess = $input->hasParameterOption( '--worker' );

		$this->dest = realpath( $input->getOption( 'dest' ) );
		if ( !is_dir( $this->dest ) ) {
			Log::to( 'console' )->error( "Destination does not exist" );
			return Command::FAILURE;
		}

		if ( $isChildProcess ) {
			$this->workspaceDB = WorkspaceDB::open( $this->dest );
			$this->installCustomerHooks(
				$this->getMigrationConfig(),
				$this->input->getOption( 'config' )
			);
			$channel = new PipeChannel();
			Log::setDatabaseHandler( new PipeLogEntryWriter( $channel ) );
			$this->dataWriter = new AnalyzerPipeDataWriter( $channel );

			try {
				return parent::execute( $input, $output );
			} finally {
				$this->dataWriter = null;
			}
		}

		$migrationConfigData = $this->readMigrationConfig();
		$this->workspaceDB = WorkspaceDB::create( $this->dest );
		$this->persistMigrationConfig( $this->workspaceDB, $migrationConfigData );
		$wikiConfigData = $this->readWikisConfigFile();
		$this->persistWikiConfig( $this->workspaceDB, $wikiConfigData );
		Log::setDatabaseHandler( $this->workspaceDB );

		$this->installCustomerHooks(
			$this->getMigrationConfig(),
			$this->input->getOption( 'config' )
		);
		if ( $this->getMigrationConfig()->getAddUserinfo() ) {
			$this->readUsermapFile( $this->workspaceDB );
		}
		$this->readGroupmapFile( $this->workspaceDB );

		Log::to( 'db' )->info( sprintf( '[%s] use version %s', date( 'c' ), Version::getVersion() ) );

		if ( $workers > 1 ) {
			$pool = new WorkerPool( $output, new AnalyzerDirectDataWriter( $this->workspaceDB ) );

			$this->executionTime = new ExecutionTime();
			$result = $pool->run( WorkerPool::baseCommandFromArgv(), $workers );
			$this->logExecutionTime( $output, $this->dest );

			return $this->finishAnalysis( $result );
		}

		$this->dataWriter = new AnalyzerDirectDataWriter( $this->workspaceDB );

		$this->executionTime = new ExecutionTime();
		try {
			$result = parent::execute( $input, $output );
			$this->logExecutionTime( $output, $this->dest );
			return $this->finishAnalysis( $result );
		} finally {
			$this->dataWriter = null;
		}
	}

	/**
	 * Creates the default wikis config if no CSV was given, then validates the target names.
	 *
	 * Doing this here lets users review and change the defaults between analyze and extract.
	 *
	 * @param int $result
	 * @return int
	 */
	private function finishAnalysis( int $result ): int {
		if ( $result !== Command::SUCCESS ) {
			return $result;
		}

		$this->getWikisConfig()->createDefaults();
		return $this->validateTargetNames( $this->workspaceDB );
	}

	/**
	 * Fails if any space maps to a namespace or wiki name that cannot be imported.
	 *
	 * @param WorkspaceDB $workspaceDB
	 * @return int
	 */
	private function validateTargetNames( WorkspaceDB $workspaceDB ): int {
		$checker = new TitleValidityChecker();
		$invalid = [];
		foreach ( $workspaceDB->getSpacesWikiNamespaces() as $row ) {
			$namespace = rtrim( (string)$row['namespace_prefix'], ':' );
			// Empty namespace means NS_MAIN
			if ( $namespace !== '' && !$checker->hasValidNamespace( $namespace ) ) {
				$invalid[] = "space '{$row['space_key']}': namespace '$namespace'";
			}
			$wikiName = $row['wiki_name'];
			if ( $wikiName !== null && $wikiName !== '' && !$checker->hasValidWikiName( $wikiName ) ) {
				$invalid[] = "space '{$row['space_key']}': wiki name '$wikiName'";
			}
		}
		if ( !$invalid ) {
			return Command::SUCCESS;
		}

		Log::to( 'console' )->critical(
			"Invalid target names found. Pages in them could not be imported:\n  "
			. implode( "\n  ", $invalid )
			. "\nFix 'wiki-namespace'/'wiki-name' in the wikis CSV and re-run 'analyze'. For huge"
			. " inputs you can instead update the columns 'wiki_namespace'/'wiki_name' (table"
			. " 'wikis_config') or 'namespace_prefix' (table 'spaces') directly in workspace.sqlite."
		);
		return Command::FAILURE;
	}

	/**
	 * @param SplFileInfo $file
	 *
	 * @return bool
	 * @throws Throwable
	 */
	protected function processFile( SplFileInfo $file ): bool {
		Log::to( 'console' )->debug( "Analyzing file '{$this->currentFile->getFilename()}'" );

		$analyzer = new ConfluenceAnalyzer(
			$this->dataWriter,
			$this->output,
			$this->getMigrationConfig(),
			$this->getWikisConfig()
		);

		$analyzer->analyze( $file );

		return true;
	}

	/**
	 * @param OutputInterface $output
	 * @param string|null $dest
	 *
	 * @return void
	 */
	private function logExecutionTime( OutputInterface $output, ?string $dest = null ): void {
		$time = $this->executionTime->getHumanReadableTime();
		Log::to( 'console' )->info( "Execution time: {$time}" );

		$dest = $dest ?? $this->dest;
		$workspace = new Workspace( new SplFileInfo( $dest ) );
		$buckets = new DataBuckets( [ 'execution-time' ] );
		$buckets->loadFromWorkspace( $workspace );
		$buckets->addData( 'execution-time', $this->getName(), $time, false, true );
		$buckets->saveToWorkspace( $workspace );
	}

	/**
	 * @return MigrationConfig
	 */
	private function getMigrationConfig(): MigrationConfig {
		if ( !$this->migrationConfig ) {
			if ( $this->workspaceDB === null ) {
				throw new \LogicException( 'Workspace database is not initialized' );
			}
			$this->migrationConfig = new MigrationConfig(
				$this->workspaceDB->getMigrationConfig()
			);
		}

		return $this->migrationConfig;
	}

	private function readMigrationConfig(): array {
		if ( $this->migrationConfigStored ) {
			return [];
		}

		$filename = $this->input->getOption( 'config' );
		$config = [];
		if ( !empty( $filename ) ) {
			$configOptionHelper = new ConfigOptionHelper( $filename );
			$validationError = $configOptionHelper->validateFile();
			if ( $validationError !== null ) {
				Log::to( 'console' )->error( $validationError );
				exit( 1 );
			}
			$config = $configOptionHelper->getConfig();
			Log::to( 'console' )->debug( 'Config file loaded successfully' );
		}

		return $config;
	}

	private function persistMigrationConfig( WorkspaceDB $workspaceDB, array $migrationConfigData ): void {
		if ( !empty( $migrationConfigData ) ) {
			$workspaceDB->setMigrationConfig( $migrationConfigData );
			$this->migrationConfigStored = true;
		}
	}

	private function getWikisConfig(): WikisConfig {
		if ( $this->wikisConfig === null ) {
			if ( $this->workspaceDB === null ) {
				throw new \LogicException( 'Workspace database is not initialized' );
			}
			$this->wikisConfig = new WikisConfig(
				$this->workspaceDB,
				$this->getMigrationConfig()->isWikiPerSpaceByDefault()
			);
		}

		return $this->wikisConfig;
	}

	/**
	 * Reads and normalizes wiki mappings for later database persistence.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function readWikisConfigFile(): array {
		$filename = $this->input->getOption( 'wikis' );
		if ( empty( $filename ) ) {
			return [];
		}
		$csvParser = new CSVParser(
			$filename,
			static function ( array $data, int $rowNumber ): ?array {
				if ( $rowNumber === 0 && preg_match( '/^confluence.space.key$/i', $data[0] ?? '' ) ) {
					// Skip the header line
					return null;
				}

				if ( !array_key_exists( 1, $data ) ) {
					throw new \Exception(
						"Wiki name column is missing in row $rowNumber; check the configured CSV delimiter."
					);
				}

				$record = [
					'space-key' => trim( $data[0] ?? '' ),
					'wiki-name' => Sanitizer::sanitizeWikiName( $data[1] ?? '' ),
					'wiki-namespace' => Sanitizer::sanitizeNamespace( $data[2] ?? '' ),
					'wiki-root-page' => trim( $data[3] ?? '' ),
				];
				if ( $record['space-key'] === '' ) {
					throw new \Exception( "Space key must not be empty (row $rowNumber)" );
				}
				if ( $record['wiki-namespace'] !== ''
					&& preg_match( '#^\d#', $record['wiki-namespace'] ) ) {
					throw new \Exception(
						"Wiki namespace must not start with a digit: "
						. "'{$record['wiki-namespace']}' (row $rowNumber)"
					);
				}
				return $record;
			},
			$this->getMigrationConfig()
		);
		$error = '';
		$isValid = $csvParser->validateFile( $error );
		if ( !$isValid ) {
			Log::to( 'console' )->error( $error );
			exit( 1 );
		}
		return $csvParser->getRecords();
	}

	private function persistWikiConfig( WorkspaceDB $workspaceDB, array $wikiConfigData ): void {
		if ( !empty( $wikiConfigData ) ) {
			foreach ( $wikiConfigData as $wikiConfig ) {
				$workspaceDB->addWikisConfig(
					$wikiConfig['space-key'],
					$wikiConfig['wiki-name'],
					$wikiConfig['wiki-namespace'],
					$wikiConfig['wiki-root-page']
				);
			}
		}
	}

	/**
	 * @param WorkspaceDB $workspaceDB
	 *
	 * @return void
	 */
	private function readUsermapFile( WorkspaceDB $workspaceDB ): void {
		$filename = $this->input->getOption( 'usermap' );
		if ( !empty( $filename ) ) {
			$csvParser = new CSVParser(
				$filename,
				static function ( array $data, int $rowNumber ): ?array {
					$confluenceUserkey = trim( $data[0] ?? '' );
					if ( $rowNumber === 0 && preg_match( '/^confluence.userkey$/i', $confluenceUserkey ) ) {
						// Skip the header line
						return null;
					}

					return [
						'confluence-userkey' => $confluenceUserkey,
						// Confluence usernames are matched case-insensitively against
						// the `lowerName` property from entities.xml.
						'confluence-username' => strtolower( trim( $data[1] ?? '' ) ),
						'wiki-username' => trim( $data[2] ?? '' ),
					];
				},
				$this->getMigrationConfig()
			);
			$error = '';
			$isValid = $csvParser->validateFile( $error );
			if ( !$isValid ) {
				Log::to( 'console' )->error( $error );
				exit( 1 );
			}

			foreach ( $csvParser->getRecords() as $record ) {
				$workspaceDB->addUser(
					$record['confluence-userkey'],
					$record['wiki-username'],
					'',
					[],
					$record['confluence-username']
				);
			}
		}
	}

	/**
	 * @param WorkspaceDB $workspaceDB
	 *
	 * @return void
	 */
	private function readGroupmapFile( WorkspaceDB $workspaceDB ): void {
		$filename = $this->input->getOption( 'groupmap' );
		if ( empty( $filename ) ) {
			return;
		}

		$csvParser = new CSVParser(
			$filename,
			static function ( array $data, int $rowNumber ): ?array {
				$confluenceGroup = trim( $data[0] ?? '' );
				if ( $rowNumber === 0 && preg_match( '/^confluence.group$/i', $confluenceGroup ) ) {
					// Skip the header line
					return null;
				}
				if ( $confluenceGroup === '' ) {
					throw new \Exception( "Confluence group name must not be empty (row $rowNumber)" );
				}

				return [
					'confluence-group' => $confluenceGroup,
					'wiki-group' => trim( $data[1] ?? '' ),
				];
			},
			$this->getMigrationConfig()
		);
		$error = '';
		if ( !$csvParser->validateFile( $error ) ) {
			$this->output->writeln( $error );
			exit( 1 );
		}

		foreach ( $csvParser->getRecords() as $record ) {
			$workspaceDB->addGroupMapping( $record['confluence-group'], $record['wiki-group'] );
		}
	}

	/**
	 * Filter to entities.xml files only, then slice to this worker's subset.
	 */
	protected function makeFileList(): void {
		parent::makeFileList();

		$this->files = array_filter(
			$this->files,
			static function ( $file ) {
				return $file->getFilename() === 'entities.xml';
			}
		);

		if ( !$this->input->hasParameterOption( '--worker' ) ) {
			return;
		}

		$workers = (int)$this->input->getOption( 'workers' );
		$worker = (int)$this->input->getOption( 'worker' );

		$index = 0;
		$filtered = [];
		foreach ( $this->files as $path => $file ) {
			if ( $index % $workers === $worker ) {
				$filtered[$path] = $file;
			}
			$index++;
		}
		$this->files = $filtered;
	}

	/**
	 * @return array
	 */
	protected function makeExtensionWhitelist(): array {
		if ( isset( $this->config['file-extension-whitelist'] ) ) {
			return $this->config['file-extension-whitelist'];
		}

		return [];
	}
}
