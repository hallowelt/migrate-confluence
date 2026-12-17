<?php

namespace HalloWelt\MigrateConfluence\Command\Traits;

use HalloWelt\MediaWiki\Lib\Migration\ExecutionTime;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;

/**
 * Logs the run time of a command to the log instead of the upstream "execution-time" bucket.
 */
trait ExecutionTimeTrait {

	/**
	 * Keeps a timer that the orchestrator already started, so that the total time is logged.
	 */
	protected function initExecutionTime(): void {
		$this->executionTime ??= new ExecutionTime();
	}

	/**
	 * Logs the run time once, from the orchestrator only (workers have no complete timing).
	 */
	protected function logExecutionTime(): void {
		if ( $this->input->hasParameterOption( '--worker' ) ) {
			return;
		}
		$time = $this->executionTime->getHumanReadableTime();
		Log::to( 'db', 'console' )->info( "Execution time: {$time}" );
	}
}
