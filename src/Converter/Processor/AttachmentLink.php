<?php

namespace HalloWelt\MigrateConfluence\Converter\Processor;

use DOMElement;
use HalloWelt\MigrateConfluence\Utility\FilenameResolver;

class AttachmentLink extends LinkProcessorBase {

	/**
	 *
	 * @return string
	 */
	protected function getProcessableNodeName(): string {
		return 'attachment';
	}

	/**
	 * @param DOMElement $node
	 * @return void
	 */
	protected function doProcessLink( DOMElement $node ): void {
		$filenameResolver = new FilenameResolver( $this->dataLookup, $this->migrationConfig );
		[ 'title' => $targetFilename, 'isBroken' => $isBrokenLink ] =
			$filenameResolver->resolveAttachment( $node, $this->currentSpaceId, $this->rawPageTitle );

		$linkParts = [ $targetFilename ];
		$this->getLinkBody( $node, $linkParts );

		$replacement = $this->getBrokenLinkReplacement();

		if ( !empty( $linkParts ) ) {
			$replacement = $this->makeLink( $linkParts );
		}

		if ( $isBrokenLink ) {
			$replacement .= $this->getCategoryBroken( 'attachment_link' );
		}

		$this->replaceLink( $node, $replacement );
	}

	/**
	 * @param array $linkParts
	 * @return string
	 */
	public function makeLink( array $linkParts ): string {
		/*
		* The converter only knows the context of the current page that
		* is being converted
		* So unfortunately we don't know the source in this context so we
		* need to delegate this to the main migration script that has
		* all the information from the original XML
		*/
		$linkParts = array_map( 'trim', $linkParts );

		return '[[Media:' . implode( '|', $linkParts ) . ']]';
	}
}
