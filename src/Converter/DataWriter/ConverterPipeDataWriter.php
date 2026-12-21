<?php

namespace HalloWelt\MigrateConfluence\Converter\DataWriter;

use HalloWelt\MigrateConfluence\Database\DataWriter\AbstractPipeDataWriter;

class ConverterPipeDataWriter extends AbstractPipeDataWriter implements IConverterDataWriter {

	use WritesConfluenceFiles;

	/**
	 * @param int $bodyContentId
	 * @param string $text
	 *
	 * @return void
	 */
	public function addInvalidBodyContent( int $bodyContentId, string $text ): void {
		$this->send( __FUNCTION__, $bodyContentId, $text );
	}

	/**
	 * @param int $templateId
	 * @param string $text
	 *
	 * @return void
	 */
	public function addInvalidPageTemplateContent( int $templateId, string $text ): void {
		$this->send( __FUNCTION__, $templateId, $text );
	}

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
	): bool {
		$this->send(
			__FUNCTION__,
			$spaceId,
			$confluenceTitle,
			$confluenceLowerTitle,
			$originalAttachmentFilename,
			$targetAttachmentFilename
		);
		return true;
	}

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
	): bool {
		$this->send( __FUNCTION__, $spaceId, $confluenceTitle, $confluenceLowerTitle, $svgFilename );
		return true;
	}

	/**
	 * @param int $spaceId
	 * @param string $defaultPageName
	 * @param string $defaultPageNamespace
	 * @return bool
	 */
	public function registerDefaultPage(
		int $spaceId, string $defaultPageName, string $defaultPageNamespace = 'Template'
	): bool {
		$this->send( __FUNCTION__, $spaceId, $defaultPageName, $defaultPageNamespace );
		return true;
	}

	/**
	 * @param int $spaceId
	 * @param string $defaultFileName
	 * @return bool
	 */
	public function registerDefaultFile(
		int $spaceId, string $defaultFileName
	): bool {
		$this->send( __FUNCTION__, $spaceId, $defaultFileName );
		return true;
	}
}
