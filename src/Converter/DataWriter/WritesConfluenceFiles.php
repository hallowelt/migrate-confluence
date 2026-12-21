<?php

namespace HalloWelt\MigrateConfluence\Converter\DataWriter;

use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use RuntimeException;

trait WritesConfluenceFiles {

	private ?string $dest = null;

	/** @inheritDoc */
	public function setDestinationPath( string $dest ): void {
		$this->dest = $dest;
	}

	/** @inheritDoc */
	public function replaceConfluenceFileContent( string $targetFileName, string $newFileContent ): void {
		if ( $this->dest === null ) {
			throw new RuntimeException( 'Destination path has not been set' );
		}

		DirectoryHelper::ensure( $this->dest . '/images' );
		if ( file_put_contents( $this->dest . "/images/$targetFileName", $newFileContent ) === false ) {
			throw new RuntimeException( "Failed to write file: {$this->dest}/images/$targetFileName" );
		}
	}
}
