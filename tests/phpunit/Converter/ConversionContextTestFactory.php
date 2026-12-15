<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\DataWriter\ConverterDirectDataWriter;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;
use InvalidArgumentException;
use SplFileInfo;

class ConversionContextTestFactory {

	/**
	 * Builds a page context from the dependencies used by processor tests.
	 *
	 * @param mixed ...$arguments
	 */
	public static function fromProcessorArguments( mixed ...$arguments ): ConversionContext {
		$context = null;
		$migrationConfig = null;
		$dataLookup = null;
		$writer = null;
		$placeholderManager = null;
		$tocMacroUsage = null;
		$file = null;
		$ids = [];
		$titles = [];
		$contentType = 'page';

		foreach ( $arguments as $argument ) {
			if ( $argument instanceof ConversionContext ) {
				$context = $argument;
			} elseif ( $argument instanceof MigrationConfig ) {
				$migrationConfig = $argument;
			} elseif ( $argument instanceof DBConversionDataLookup ) {
				$dataLookup = $argument;
			} elseif ( $argument instanceof IConverterDataWriter ) {
				$writer = $argument;
			} elseif ( $argument instanceof PlaceholderManager ) {
				$placeholderManager = $argument;
			} elseif ( $argument instanceof TocMacroUsage ) {
				$tocMacroUsage = $argument;
			} elseif ( $argument instanceof SplFileInfo ) {
				$file = $argument;
			} elseif ( is_int( $argument ) ) {
				$ids[] = $argument;
			} elseif ( is_string( $argument ) ) {
				if ( in_array( $argument, [ 'page', 'blogPost', 'comment' ], true ) ) {
					$contentType = $argument;
				} else {
					$titles[] = $argument;
				}
			} elseif ( $argument !== null ) {
				throw new InvalidArgumentException(
					'Cannot map processor test argument of type ' . get_debug_type( $argument )
					. ' to a conversion context.'
				);
			}
		}

		if ( $context !== null ) {
			return $context;
		}

		if ( count( $ids ) > 2 || count( $titles ) > 2 ) {
			throw new InvalidArgumentException(
				'Too many processor arguments to map to a conversion context.'
			);
		}

		$workspaceDb = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();

		return new ConversionContext(
			$migrationConfig ?? new MigrationConfig( [] ),
			$dataLookup ?? new DBConversionDataLookup( $workspaceDb ),
			$writer ?? new ConverterDirectDataWriter( $workspaceDb ),
			$placeholderManager ?? new PlaceholderManager(),
			$tocMacroUsage ?? new TocMacroUsage(),
			$file ?? new SplFileInfo( __FILE__ ),
			$ids[0] ?? null,
			$ids[1] ?? null,
			$titles[0] ?? '',
			$titles[1] ?? $titles[0] ?? '',
			$contentType
		);
	}
}
