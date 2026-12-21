<?php

namespace HalloWelt\MigrateConfluence\Extractor\Processor;

use Exception;
use HalloWelt\MediaWiki\Lib\Migration\ApplyCompressedTitle;
use HalloWelt\MediaWiki\Lib\Migration\TitleCompressor;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Extractor\DataWriter\IExtractorDataWriter;
use HalloWelt\MigrateConfluence\Extractor\ProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\TitleValidityChecker;

/**
 * Resolves attachment filename collisions after all attachment tables are populated.
 */
class UncollideAttachmentFilenames extends ProcessorBase {

	/** Initializes the attachment filename finalizer. */
	public function __construct(
		WorkspaceDB $workspaceDB,
		IExtractorDataWriter $writer,
		private MigrationConfig $migrationConfig
	) {
		parent::__construct( $workspaceDB, $writer );
	}

	/**
	 * Resolves collisions and validates finalized attachment filenames.
	 * @throws Exception
	 */
	public function execute(): void {
		$attachments = $this->getAttachmentRows();
		if ( $attachments === [] ) {
			return;
		}

		$spaceIdToWikiGroup = $this->workspaceDB->getSpaceIdToWikiGroupMap();
		$attachmentIdsInOrder = [];
		$baseTitleCounts = [];
		foreach ( $this->workspaceDB->getAttachments() as $attachment ) {
			$attachmentId = (int)$attachment['attachment_id'];
			if ( !isset( $attachments[$attachmentId] ) ) {
				continue;
			}

			$spaceId = (int)( $attachment['space_id'] ?? 0 );
			$groupSpaceIds = $spaceIdToWikiGroup[$spaceId] ?? [ $spaceId ];
			sort( $groupSpaceIds );
			$attachments[$attachmentId]['groupSpaceIds'] = $groupSpaceIds;
			$attachmentIdsInOrder[] = $attachmentId;

			$baseTitle = $attachments[$attachmentId]['targetFilename'];
			$baseTitleKey = $this->getCollisionKey( $groupSpaceIds, $baseTitle );
			$baseTitleCounts[$baseTitleKey] = ( $baseTitleCounts[$baseTitleKey] ?? 0 ) + 1;
		}

		// Simulate legacy naming: legacyUsedTitles detects collisions with earlier derived names, while
		// legacyCollisionTitles reserves renamed titles in the new pass; baseTitleCounts only sees originals.
		$legacyCollisionTitles = [];
		$legacyUsedTitles = [];
		foreach ( $attachmentIdsInOrder as $attachmentId ) {
			$groupSpaceIds = $attachments[$attachmentId]['groupSpaceIds'];
			$baseTitle = $attachments[$attachmentId]['targetFilename'];
			$title = $baseTitle;
			$collisionAttempt = 0;
			$collisionKey = $this->getCollisionKey( $groupSpaceIds, $title );

			while ( isset( $legacyUsedTitles[$collisionKey] ) ) {
				$title = $this->appendAttachmentId( $baseTitle, $attachmentId, $collisionAttempt, false );
				$collisionAttempt++;
				if ( $collisionAttempt > count( $attachments ) ) {
					throw new Exception( "Could not resolve filename collision for attachment $attachmentId." );
				}
				$collisionKey = $this->getCollisionKey( $groupSpaceIds, $title );
			}

			if ( $collisionAttempt > 0 ) {
				$legacyCollisionTitles[$attachmentId] = $title;
			}
			$legacyUsedTitles[$collisionKey] = true;
		}

		$usedTitles = [];
		$processedIds = [];

		foreach ( $attachmentIdsInOrder as $attachmentId ) {
			$groupSpaceIds = $attachments[$attachmentId]['groupSpaceIds'];
			$baseTitle = $attachments[$attachmentId]['targetFilename'];
			$title = $baseTitle;
			$collisionAttempt = 0;
			$collisionKey = $this->getCollisionKey( $groupSpaceIds, $title );

			if ( $baseTitleCounts[$collisionKey] > 1 ) {
				$title = $this->appendAttachmentId( $baseTitle, $attachmentId, 0, true );
				$collisionAttempt = 1;
				$collisionKey = $this->getCollisionKey( $groupSpaceIds, $title );
			}

			while ( isset( $usedTitles[$collisionKey] ) ) {
				$title = $this->appendAttachmentId( $baseTitle, $attachmentId, $collisionAttempt, true );
				$collisionAttempt++;
				if ( $collisionAttempt > count( $attachments ) ) {
					throw new Exception( "Could not resolve filename collision for attachment $attachmentId." );
				}
				$collisionKey = $this->getCollisionKey( $groupSpaceIds, $title );
			}

			$usedTitles[$collisionKey] = true;
			if ( isset( $legacyCollisionTitles[$attachmentId] ) ) {
				$legacyCollisionKey = $this->getCollisionKey(
					$groupSpaceIds,
					$legacyCollisionTitles[$attachmentId]
				);
				$usedTitles[$legacyCollisionKey] = true;
			}
			$attachments[$attachmentId]['targetFilename'] = $title;
			$processedIds[$attachmentId] = true;
		}

		if ( count( $processedIds ) !== count( $attachments ) ) {
			throw new Exception( 'Could not resolve the source attachment for every attachment table entry.' );
		}

		$attachmentIdToTitleMap = [];
		foreach ( $attachments as $attachmentId => $attachment ) {
			$attachmentIdToTitleMap[$attachmentId] = $attachment['targetFilename'];
		}

		$titleCompressor = new TitleCompressor();
		$compressedTitles = $titleCompressor->execute( $attachmentIdToTitleMap );
		$applyCompressedTitles = new ApplyCompressedTitle( $compressedTitles );
		$attachmentIdToTitleMap = $applyCompressedTitles->toMapValues( $attachmentIdToTitleMap );

		$validityChecker = new TitleValidityChecker();
		$finalTitles = [];
		foreach ( $attachments as $attachmentId => $attachment ) {
			$targetFilename = $attachmentIdToTitleMap[$attachmentId];
			$collisionKey = $this->getCollisionKey( $attachment['groupSpaceIds'], $targetFilename );
			if ( isset( $finalTitles[$collisionKey] ) ) {
				throw new Exception( "Title compression caused an attachment filename collision: $targetFilename." );
			}
			$finalTitles[$collisionKey] = true;

			if ( $targetFilename !== $attachment['originalTargetFilename'] ) {
				$this->updateTargetFilename(
					$attachment['table'],
					$attachmentId,
					$targetFilename
				);
			}

			if ( !$validityChecker->hasValidLength( $targetFilename ) ) {
				$this->writer->addInvalidAttachmentTitle(
					$attachmentId,
					$targetFilename,
					'Attachment title contains too many characters (>255)'
				);
			}
		}
	}

	/**
	 * Collects provisional filenames from the page, blog post, and additional attachment tables.
	 *
	 * @return array<int,array{table:string,originalTargetFilename:string,targetFilename:string}>
	 * @throws Exception
	 */
	private function getAttachmentRows(): array {
		$attachments = [];
		$tableRows = [
			'page' => $this->workspaceDB->getPageAttachments(),
			'blogPost' => $this->workspaceDB->getBlogPostAttachments(),
			'additional' => $this->workspaceDB->getAdditionalAttachments(),
		];

		foreach ( $tableRows as $table => $rows ) {
			foreach ( $rows as $row ) {
				if ( !isset( $row['attachment_id'] ) || !isset( $row['target_attachment_filename'] ) ) {
					throw new Exception( "Invalid attachment row in $table table." );
				}

				$attachmentId = (int)$row['attachment_id'];
				if ( isset( $attachments[$attachmentId] ) ) {
					throw new Exception( "Attachment $attachmentId exists in more than one attachment table." );
				}

				$targetFilename = (string)$row['target_attachment_filename'];
				if ( $targetFilename === '' ) {
					throw new Exception( "Attachment $attachmentId has an empty target filename." );
				}

				$attachments[$attachmentId] = [
					'table' => $table,
					'originalTargetFilename' => $targetFilename,
					'targetFilename' => $targetFilename,
				];
			}
		}

		return $attachments;
	}

	/**
	 * Builds a collision key for a title in its destination wiki and file namespace.
	 *
	 * @param int[] $groupSpaceIds
	 */
	private function getCollisionKey( array $groupSpaceIds, string $title ): string {
		$namespace = '';
		$localTitle = $title;

		if ( $this->migrationConfig->getExtNsFileRepoCompat() ) {
			// TODO: Remove namespace-aware collision handling if ext-ns-file-repo-compat is removed.
			$namespaceSeparator = strpos( $title, ':' );
			if ( $namespaceSeparator !== false ) {
				$namespace = substr( $title, 0, $namespaceSeparator );
				$localTitle = substr( $title, $namespaceSeparator + 1 );
			}
		}

		return implode( ',', $groupSpaceIds ) . "\0" . $namespace . "\0" . $localTitle;
	}

	/**
	 * Adds the attachment ID before the file extension, preserving a compatibility namespace.
	 */
	private function appendAttachmentId(
		string $title,
		int $attachmentId,
		int $collisionAttempt,
		bool $useBrackets
	): string {
		$namespacePrefix = '';
		$localTitle = $title;

		if ( $this->migrationConfig->getExtNsFileRepoCompat() ) {
			// TODO: Remove namespace handling if ext-ns-file-repo-compat is removed.
			$namespaceSeparator = strpos( $title, ':' );
			if ( $namespaceSeparator !== false ) {
				$namespacePrefix = substr( $title, 0, $namespaceSeparator + 1 );
				$localTitle = substr( $title, $namespaceSeparator + 1 );
			}
		}

		$suffix = $useBrackets ? '_(' . $attachmentId . ')' : '_' . $attachmentId;
		if ( $collisionAttempt > 0 ) {
			$suffix .= '_' . $collisionAttempt;
		}

		$extensionSeparator = strrpos( $localTitle, '.' );
		if ( $extensionSeparator === false || $extensionSeparator === 0 ) {
			return $namespacePrefix . $localTitle . $suffix;
		}

		return $namespacePrefix
			. substr( $localTitle, 0, $extensionSeparator )
			. $suffix
			. substr( $localTitle, $extensionSeparator );
	}

	/**
	 * Persists a finalized filename in the attachment table it belongs to.
	 *
	 * @throws Exception
	 */
	private function updateTargetFilename( string $table, int $attachmentId, string $targetFilename ): void {
		$updated = match ( $table ) {
			'page' => $this->writer->updatePageAttachmentTargetFilename( $attachmentId, $targetFilename ),
			'blogPost' => $this->writer->updateBlogPostAttachmentTargetFilename( $attachmentId, $targetFilename ),
			'additional' => $this->writer->updateAdditionalAttachmentTargetFilename( $attachmentId, $targetFilename ),
			default => throw new Exception( "Unknown attachment table: $table" ),
		};

		if ( !$updated ) {
			throw new Exception( "Could not update target filename for attachment $attachmentId." );
		}
	}
}
