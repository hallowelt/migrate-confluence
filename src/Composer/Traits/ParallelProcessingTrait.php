<?php

namespace HalloWelt\MigrateConfluence\Composer\Traits;

use HalloWelt\MigrateConfluence\Database\DataWriter\PipeChannel;

trait ParallelProcessingTrait {

	/** @var int Total number of parallel compose worker processes (1 = no parallelism) */
	private int $workerCount = 1;

	/** @var int Zero-based index of this worker process among $workerCount */
	private int $workerIndex = 0;

	/** @var int Round-robin index across all namespaces processed by this instance */
	private int $namespaceShardIndex = 0;

	/** @var PipeChannel|null Lazily opened; only used when a worker sends data. */
	private ?PipeChannel $pipeChannel = null;

	/**
	 * @var bool Set on the single, non-parallel pass that runs after all compose workers have
	 * finished, to aggregate wiki-level artifacts.
	 */
	private bool $finalizeOnly = false;

	/**
	 * Initializes parallel worker context from composer configuration.
	 *
	 * @param array $config
	 */
	private function initializeParallelProcessing( array $config ): void {
		$this->workerCount = (int)( $config['worker-count'] ?? 1 );
		$this->workerIndex = (int)( $config['worker-index'] ?? 0 );
		$this->finalizeOnly = (bool)( $config['compose-finalize-only'] ?? false );
	}

	/**
	 * Whether this instance is a spawned worker process.
	 *
	 * @return bool
	 */
	private function isWorker(): bool {
		return $this->workerCount > 1 && !$this->finalizeOnly;
	}

	/**
	 * Whether this is the single non-parallel pass after all compose workers have finished.
	 *
	 * @return bool
	 */
	private function isFinalizeOnly(): bool {
		return $this->finalizeOnly;
	}

	/**
	 * Whether the next item in the round-robin sequence belongs to this worker.
	 *
	 * @return bool
	 */
	private function isMyNextShare(): bool {
		$index = $this->namespaceShardIndex++;
		if ( $this->workerCount <= 1 ) {
			return true;
		}
		return $index % $this->workerCount === $this->workerIndex;
	}

	/**
	 * @return PipeChannel
	 */
	private function getPipeChannel(): PipeChannel {
		if ( $this->pipeChannel === null ) {
			$this->pipeChannel = new PipeChannel();
		}
		return $this->pipeChannel;
	}
}
