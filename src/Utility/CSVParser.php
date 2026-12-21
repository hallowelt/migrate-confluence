<?php

namespace HalloWelt\MigrateConfluence\Utility;

class CSVParser {

	private array $records = [];

	public function __construct(
		private string $csvFilePath,
		private \Closure $recordHandler,
		private MigrationConfig $migrationConfig ) {
	}

	public function validateFile( string &$error ): bool {
		$filename = $this->csvFilePath;

		$resolvedFilename = realpath( $filename );
		if ( $resolvedFilename === false || !is_file( $resolvedFilename ) ) {
			$error = "CSV file '$filename' does not exist.";
			return false;
		}

		try {
			$this->parseCSV( $resolvedFilename );
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
		}
		if ( !empty( $error ) ) {
			/* $recordHandler filled the $error variable */
			return false;
		}
		if ( !count( $this->records ) ) {
			$error = "CSV file '$filename' is empty or could not be read.";
			return false;
		}

		return true;
	}

	public function getRecords(): array {
		return $this->records;
	}

	/**
	 * @param string $resolvedFilename
	 */
	private function parseCSV( string $resolvedFilename ): void {
		$file = fopen( $resolvedFilename, 'r' );
		if ( $file === false ) {
			throw new \RuntimeException( "CSV file '$resolvedFilename' could not be opened." );
		}

		$rowNumber = -1;
		try {
			// empty escape string is recommended by <https://www.php.net/fgetcsv>
			$delimiter = $this->migrationConfig->getCSVDelimiter();
			while ( !feof( $file ) ) {
				$data = fgetcsv( $file, null, $delimiter, '"', '' );
				if ( $data === false ) {
					break;
				}
				$rowNumber++;
				if ( $data === [ null ] || str_starts_with( trim( $data[0] ?? '' ), '#' ) ) {
					// Skip empty lines and comments
					continue;
				}
				$mapping = ( $this->recordHandler )( $data, $rowNumber );
				if ( $mapping === null ) {
					continue;
				}
				$this->records[] = $mapping;
			}
		} finally {
			fclose( $file );
		}
	}
}
