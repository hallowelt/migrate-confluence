<?php

namespace HalloWelt\MigrateConfluence\Converter\DataWriter;

use HalloWelt\MigrateConfluence\Database\DataWriter\IDataWriter;

interface IConverterDataWriter extends IDataWriter {

	/** Sets the destination used for generated files. */
	public function setDestinationPath( string $dest ): void;

	/** Writes generated content to a Confluence attachment file. */
	public function replaceConfluenceFileContent( string $targetFileName, string $newFileContent ): void;

	/**
	 * @param int|null $spaceId
	 * @param string $confluenceTitle
	 * @param string $confluenceLowerTitle
	 * @param string $originalAttachmentFilename
	 * @param string $targetAttachmentFilename
	 *
	 * @return bool
	 */
	public function addGliffy(
		?int $spaceId,
		string $confluenceTitle,
		string $confluenceLowerTitle,
		string $originalAttachmentFilename,
		string $targetAttachmentFilename
	): bool;

	/**
	 * @param int|null $spaceId
	 * @param string $confluenceTitle
	 * @param string $confluenceLowerTitle
	 * @param string $svgFilename
	 *
	 * @return bool
	 */
	public function addRoadmapSvg(
		?int $spaceId,
		string $confluenceTitle,
		string $confluenceLowerTitle,
		string $svgFilename
	): bool;

	/**
	 * @param int $spaceId
	 * @param string $defaultPageName
	 * @param string $defaultPageNamespace
	 * @return bool
	 */
	public function registerDefaultPage(
		int $spaceId, string $defaultPageName, string $defaultPageNamespace = 'Template'
	): bool;

	/**
	 * @param int $bodyContentId
	 * @param string $text
	 *
	 * @return void
	 */
	public function addInvalidBodyContent( int $bodyContentId, string $text ): void;

	/**
	 * @param int $templateId
	 * @param string $text
	 *
	 * @return void
	 */
	public function addInvalidPageTemplateContent( int $templateId, string $text ): void;
}
