<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Exception;
use HalloWelt\MediaWiki\Lib\Migration\Converter\PandocHTML;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\InvalidContentCategories;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AdfExtensionGeneric;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AttachmentLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\InlineCommentMarker;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ImgHtml;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TaskList;
use HalloWelt\MigrateConfluence\Converter\Trait\ConversionHelper;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\IDestinationPathAware;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\DirectoryHelper;
use HalloWelt\MigrateConfluence\Utility\Hooks\ConverterHooks;
use HalloWelt\MigrateConfluence\Utility\HtmlCommentMarkerResolver;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use HalloWelt\MigrateConfluence\Utility\Sanitizer;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;
use SplFileInfo;

abstract class ConfluenceConverterBase extends PandocHTML implements IDestinationPathAware {

	use ConversionHelper;

	/** Relative to the workspace; removed by the convert command when done. */
	public const PANDOC_CACHE_DIR = 'content/pandoc-cache';

	/** Returned by PandocHTML::doConvert on pandoc errors; must not be cached. */
	private const PANDOC_FAILED_OUTPUT = "<!-- html could not be converted to wikitext -->\n";

	protected const PROFILE_NAME = '.BASE_CLASS._DO_NOT_USE';

	/** @var MigrationConfig */
	protected MigrationConfig $migrationConfig;

	/** @var WorkspaceDB */
	protected WorkspaceDB $workspaceDB;

	/** @var PlaceholderManager */
	protected PlaceholderManager $placeholderManager;

	/** @var string */
	protected string $dest;

	/** @var SplFileInfo|null */
	protected ?SplFileInfo $rawFile = null;

	/** @var DBConversionDataLookup */
	protected DBConversionDataLookup $dataLookup;

	/** @var ConversionContext|null */
	protected ?ConversionContext $conversionContext = null;

	/** @var string */
	protected string $wikiText = '';

	/** @var SplFileInfo|null */
	protected ?SplFileInfo $preprocessedFile = null;

	/** @var ?string */
	protected ?string $coverFile = null;

	/** @var string|null */
	protected ?string $bodyLengthInvalidReason = null;

	/** @var TocMacroUsage */
	protected TocMacroUsage $tocMacroUsage;

	/** @var IConverterDataWriter */
	protected IConverterDataWriter $writer;

	private ?ProcessorFactory $processorFactory = null;

	private ?PreprocessorFactory $preprocessorFactory = null;

	private ?PostprocessorFactory $postprocessorFactory = null;

	/**
	 * @param array $config
	 * @param Workspace $workspace
	 */
	public function __construct( $config, Workspace $workspace ) {
		parent::__construct( $config, $workspace );
		$this->placeholderManager = new PlaceholderManager();
		$this->migrationConfig = $this->config[MigrationConfig::KEY]
			?? new MigrationConfig( $this->config['config'] ?? [] );
	}

	/**
	 */
	public function matchesProfile(): bool {
		return ( static::PROFILE_NAME === $this->migrationConfig->getProfile() );
	}

	/**
	 * @param IConverterDataWriter $dataWriter
	 *
	 * @return void
	 */
	public function setDataWriter( IConverterDataWriter $dataWriter ): void {
		$this->writer = $dataWriter;
		if ( isset( $this->dest ) ) {
			$this->writer->setDestinationPath( $this->dest );
		}
	}

	/**
	 * @param string $dest
	 * @return void
	 */
	public function setDestinationPath( string $dest ): void {
		$this->dest = $dest;
		if ( isset( $this->writer ) ) {
			$this->writer->setDestinationPath( $dest );
		}
	}

	/**
	 *
	 * @param SplFileInfo $file
	 * @return string
	 */
	public function convert( SplFileInfo $file ): string {
		$this->workspaceDB = WorkspaceDB::open( $this->dest, true );

		$this->dataLookup = new DBConversionDataLookup( $this->workspaceDB );

		// Indicates usage of toc-macro
		$this->tocMacroUsage = new TocMacroUsage();

		return parent::convert( $file );
	}

	/**
	 * @inheritDoc
	 * @throws Exception
	 */
	protected function doConvert( SplFileInfo $file ): string {
		Log::to( 'console' )->debug( "Converting file " . $file->getPathname() );

		$this->rawFile = $file;

		$this->bodyLengthInvalidReason = null;

		$isPageTemplate = str_starts_with( $file->getFilename(), 'pt_' );
		$bodyContentId = $isPageTemplate
			? $this->getBodyContentIdFromPageTemplateFilename( $file )
			: $this->getBodyContentIdFromFilename( $file );
		$conversionContextData = $isPageTemplate
			? $this->resolvePageTemplateContext( $bodyContentId )
			: $this->resolveContentContext( $bodyContentId );

		if ( $conversionContextData->failureMessage !== null ) {
			$this->addNonBlockingLogEntry( $conversionContextData->failureMessage, 'error' );
			return $conversionContextData->failureOutput;
		}

		if (
			$conversionContextData->contentType !== 'pageTemplate'
			&& $conversionContextData->pageId === null
		) {
			$this->addNonBlockingLogEntry(
				"No context content id found for bodyContentId $bodyContentId",
				'error'
			);

			return '<-- No context content id found -->';
		}

		if ( $conversionContextData->spaceId === null ) {
			$this->addNonBlockingLogEntry(
				"No context space id found for bodyContentId $bodyContentId",
				'error'
			);

			return '<-- No context space id found -->';
		}

		if ( $conversionContextData->confluencePageTitle === null ) {
			throw new Exception( "No Confluence page title found for bodyContentId $bodyContentId" );
		}

		if ( $conversionContextData->wikiPageTitle === null ) {
			throw new Exception( "No wiki title found for bodyContentId $bodyContentId" );
		}

		$this->conversionContext = $this->getConversionContext( $file, $conversionContextData );

		try {
			$dom = $this->preprocessFile();
		} catch ( Exception $e ) {
			$unconvertedContent = $this->getUnconvertedContent( $file );
			$this->addNonBlockingLogEntry(
				"Unconvertable RAW content for bodyContentId $bodyContentId: " . $e->getMessage()
			);
			return $unconvertedContent;
		}

		// Prepare excerpt names before processors run, so cloned excerpt nodes retain their assigned names.
		$this->conversionContext->prepareExcerptNames( $dom );

		// InlineCommentMarker has to run first to mark inline comments before other processors modify the DOM.
		$inlineCommentMarkerProcessor = new InlineCommentMarker( $this->conversionContext );
		$inlineCommentMarkerProcessor->process( $dom );

		// TaskList needs a whole-document pass before recursive macro conversion.
		$taskListProcessor = new TaskList();
		$taskListProcessor->process( $dom );

		$this->runMacroProcessors( $dom );
		$this->runAcProcessors( $dom );

		// ADF extension generic processor has to run after all macro processing to handle
		//any remaining ADF-specific transformations.
		$adfExtensionGeneric = new AdfExtensionGeneric( $this->conversionContext );
		$adfExtensionGeneric->process( $dom );

		// Run after macro conversion because macros such as Img can emit raw <img> tags.
		$imgHtmlProcessor = new ImgHtml( $this->conversionContext );
		$imgHtmlProcessor->process( $dom );

		$this->runHTMLProcessors( $dom );

		$unhandledMacroProcessor = new UnhandledMacroConverter( $this->placeholderManager );
		$unhandledMacroProcessor->process( $dom );

		$xpath = new DOMXPath( $dom );
		$xpath->registerNamespace( 'ac', 'some' );
		$xpath->registerNamespace( 'ri', 'thing' );

		$this->removeDivDataAttribsWithJson( $xpath );

		$dom->saveHTMLFile(
			$this->preprocessedFile->getPathname()
		);

		$this->wikiText = $this->convertWithPandocCache( $this->preprocessedFile );

		// Replace placeholders as soon as possible again,
		// so that postprocessors can work on the final wiki text
		$this->wikiText = $this->placeholderManager->replacePlaceholders( $this->wikiText );

		$this->runPostProcessors();

		$this->addFolderTemplateIfApplicable();
		$this->addCoverBannerIfApplicable();

		$this->postprocessWikiText();

		$this->wikiText = ConverterHooks::convertContentPost( $this->wikiText, [
			'pageId' => $this->conversionContext->pageId,
			'wikiPageTitle' => $this->conversionContext->wikiPageTitle,
			'confluencePageTitle' => $this->conversionContext->confluencePageTitle,
			'currentSpace' => $this->conversionContext->spaceId,
			'contentType' => $this->conversionContext->contentType,
		], $this->dataLookup );

		$this->checkContentLength( $bodyContentId );

		$invalidContentCategories = new InvalidContentCategories( $this->collectInvalidReasons( $bodyContentId ) );
		$this->wikiText = $invalidContentCategories->postprocess( $this->wikiText );

		return $this->wikiText;
	}

	/** Resolves context data for a page template. */
	private function resolvePageTemplateContext( int $bodyContentId ): ConversionContextData {
		$spaceId = $this->workspaceDB->getSpaceIdFromTemplateId( $bodyContentId );
		if ( $spaceId === null ) {
			return ConversionContextData::failure(
				"No context space id found for page template $bodyContentId",
				'<-- No context space id found -->'
			);
		}

		return ConversionContextData::resolved(
			$spaceId,
			null,
			$this->workspaceDB->getConfluencePageTemplateTitleFromPageTemplateId( $bodyContentId ) ?? '',
			$this->workspaceDB->getWikiPageTemplateTitleFromPageTemplateId( $bodyContentId )
				?? 'not_current_revision_for_page_template_' . $bodyContentId,
			'pageTemplate'
		);
	}

	/** Resolves regular content context data while preserving the original entity precedence. */
	private function resolveContentContext( int $bodyContentId ): ConversionContextData {
		$contentId = $this->getContentIdFromBodyContentId( $bodyContentId );
		if ( $contentId === null ) {
			return ConversionContextData::failure(
				"No content id found for bodyContentId $bodyContentId",
				"<-- No  content id found for body content id $bodyContentId -->"
			);
		}

		if ( $this->workspaceDB->spaceDescriptionIdExists( $contentId ) ) {
			return $this->resolveSpaceDescriptionContext( $bodyContentId, $contentId );
		}
		if ( $this->workspaceDB->pageIdExists( $contentId ) ) {
			return $this->resolvePageContext( $contentId );
		}
		if ( $this->workspaceDB->blogPostIdExists( $contentId ) ) {
			return $this->resolveBlogPostContext( $contentId );
		}
		if (
			$this->workspaceDB->pageCommentIdExists( $contentId ) ||
			$this->workspaceDB->blogPostCommentIdExists( $contentId )
		) {
			return $this->resolveCommentContext( $bodyContentId, $contentId );
		}

		return ConversionContextData::resolved( null, null, '', '', null );
	}

	/** Resolves context data for a Confluence space description. */
	private function resolveSpaceDescriptionContext(
		int $bodyContentId,
		int $contentId
	): ConversionContextData {
		$spaceId = $this->getSpaceIdFromSpaceDescriptionId( $contentId );
		if ( !$spaceId ) {
			return ConversionContextData::failure(
				"No matching space id found for bodyContentId $bodyContentId",
				"<-- No space id found for space description $contentId -->"
			);
		}

		$pageId = $this->getSpaceHomepageId( $spaceId );
		return ConversionContextData::resolved(
			$spaceId,
			$pageId,
			$this->workspaceDB->getConfluencePageTitleFromPageId( $pageId ) ?? '',
			$this->workspaceDB->getWikiPageTitleFromPageId( $pageId )
				?? 'not_current_revision_' . $pageId,
			'spaceDescription'
		);
	}

	/** Resolves context data for a Confluence page. */
	private function resolvePageContext( int $pageId ): ConversionContextData {
		return ConversionContextData::resolved(
			$this->getSpaceIdFromPageId( $pageId ),
			$pageId,
			$this->workspaceDB->getConfluencePageTitleFromPageId( $pageId ) ?? '',
			$this->workspaceDB->getWikiPageTitleFromPageId( $pageId )
				?? 'not_current_revision_' . $pageId,
			'page'
		);
	}

	/** Resolves context data for a Confluence blog post. */
	private function resolveBlogPostContext( int $blogPostId ): ConversionContextData {
		return ConversionContextData::resolved(
			$this->getSpaceIdFromBlogPostId( $blogPostId ),
			$blogPostId,
			$this->workspaceDB->getConfluenceBlogPostTitleFromBlogPostId( $blogPostId ) ?? '',
			$this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $blogPostId )
				?? 'not_current_revision_' . $blogPostId,
			'blogPost'
		);
	}

	/** Resolves context data for a page or blog post comment. */
	private function resolveCommentContext( int $bodyContentId, int $commentId ): ConversionContextData {
		return ConversionContextData::resolved(
			$this->dataLookup->getSpaceIdForBodyContentId( $bodyContentId ),
			$commentId,
			$this->dataLookup->getConfluenceTitleForBodyContentId( $bodyContentId ) ?? '',
			$this->dataLookup->getWikiTitleForBodyContentId( $bodyContentId ) ?? '',
			'comment'
		);
	}

	/**
	 * Runs pandoc, reusing the output of earlier runs with byte-identical input (e.g. unchanged page versions).
	 *
	 * Placeholders are substituted after this step, so sharing raw pandoc output between pages is safe.
	 * Workers share the cache through atomic renames.
	 *
	 * @param SplFileInfo $file
	 * @return string
	 */
	private function convertWithPandocCache( SplFileInfo $file ): string {
		$cacheDir = $this->dest . '/' . self::PANDOC_CACHE_DIR;
		$cacheFile = $cacheDir . '/' . md5_file( $file->getPathname() );
		if ( is_file( $cacheFile ) ) {
			return file_get_contents( $cacheFile );
		}

		$wikiText = parent::doConvert( $file );
		if ( $wikiText !== self::PANDOC_FAILED_OUTPUT ) {
			DirectoryHelper::ensure( $cacheDir );
			$tmp = $cacheFile . '.' . getmypid();
			if ( file_put_contents( $tmp, $wikiText ) === false || !rename( $tmp, $cacheFile ) ) {
				// Clean up the temporary file in case of failure
				// phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- unlink has no file, if file_put_contents failed
				@unlink( $tmp );
				throw new \RuntimeException( "Failed to write conversion cache file: $cacheFile" );
			}
		}
		return $wikiText;
	}

	/**
	 * Add the folder overview to empty folder pages before common output metadata is added.
	 *
	 * @return void
	 */
	protected function addFolderTemplateIfApplicable(): void {
		if (
			$this->conversionContext->contentType !== 'page' ||
			$this->conversionContext->pageId === null ||
			trim( $this->wikiText ) !== ''
		) {
			return;
		}

		$properties = $this->dataLookup->getPropertiesForPageId( $this->conversionContext->pageId );
		if ( !empty( $properties['isFolder'] ) ) {
			if ( $this->conversionContext->spaceId === null ) {
				return;
			}

			$this->wikiText = '{{Folder}}';
			$this->writer->registerDefaultPage( $this->conversionContext->spaceId, 'Folder' );
		}
	}

	/**
	 * Prepend the Confluence cover picture as Widget:Banner to pages and blog posts.
	 *
	 * @return void
	 */
	protected function addCoverBannerIfApplicable(): void {
		$this->coverFile = null;

		if (
			!in_array( $this->conversionContext->contentType, [ 'page', 'blogPost' ], true ) ||
			$this->conversionContext->pageId === null ||
			$this->conversionContext->spaceId === null
		) {
			return;
		}

		$cover = $this->dataLookup->getCoverPicture(
			$this->conversionContext->pageId,
			$this->conversionContext->contentType === 'blogPost'
		);
		if ( $cover === null ) {
			return;
		}

		if ( $cover['url'] !== null ) {
			// External images are hotlinked
			$url = $cover['url'];
		} elseif ( $cover['file'] !== null ) {
			$this->coverFile = $cover['file'];
			$url = '{{filepath:' . $cover['file'] . '}}';
		} else {
			$this->addNonBlockingLogEntry(
				sprintf(
					"Cover picture '%s' of content %s has no matching attachment",
					$cover['id'],
					$this->conversionContext->pageId
				)
			);
			$this->wikiText .= "\n" . $this->getCategoryBroken( 'banner' );
			return;
		}

		$widget = '{{#widget:Banner|url=' . $url;
		if ( $cover['position'] !== null ) {
			// The raw value is passed on; Confluence data contains both percent (50) and fraction (0.5) values
			$widget .= '|position=' . $cover['position'];
		}
		$widget .= '}}';

		$this->wikiText = $widget . "\n" . $this->wikiText;
		$this->writer->registerDefaultPage( $this->conversionContext->spaceId, 'Banner', 'Widget' );
	}

	/** Creates processor discovery for the active converter profile. */
	protected function createProcessorFactory(): ProcessorFactory {
		return new ProcessorFactory();
	}

	/** Returns the processor factory, creating it on first use. */
	private function getProcessorFactory(): ProcessorFactory {
		if ( $this->processorFactory === null ) {
			$this->processorFactory = $this->createProcessorFactory();
		}

		return $this->processorFactory;
	}

	/** Runs the AC processors in their established order. */
	protected function runAcProcessors( DOMDocument $dom ): void {
		foreach ( $this->getProcessorFactory()->getProcessorsForAC( $this->conversionContext ) as $processor ) {
			$processor->process( $dom );
		}
	}

	/** Runs page-level macro processors and recursively converts macros from their children upward. */
	protected function runMacroProcessors( DOMDocument $dom ): void {
		$macroProcessors = $this->getProcessorFactory()->getProcessorsForMacro( $this->conversionContext );
		$this->processMacroNodesRecursively( $dom, $macroProcessors );
		// Livesearch also rewrites inline markup document-wide, so run it once after recursive conversion.
		if ( isset( $macroProcessors['livesearch'] ) ) {
			$macroProcessors['livesearch']->process( $dom );
		}
		if ( isset( $macroProcessors['listlabels'] ) ) {
			$macroProcessors['listlabels']->process( $dom );
		}
		if ( isset( $macroProcessors['space-attachments'] ) ) {
			$macroProcessors['space-attachments']->process( $dom );
		}
	}

	/** Preserves selected HTML elements before Pandoc processes the document. */
	private function runHTMLProcessors( DOMDocument $dom ): void {
		$htmlProcessors = $this->getProcessorFactory()->getProcessorsForHTML( $this->conversionContext );
		foreach ( $htmlProcessors as $processor ) {
			$processor->process( $dom );
		}
	}

	/**
	 * Converts each macro after its nested macros have been processed.
	 *
	 * @param DOMNode $node The current DOM node being processed.
	 * @param array<string, IProcessor> $macroProcessors
	 */
	private function processMacroNodesRecursively( DOMNode $node, array $macroProcessors ): void {
		$children = [];
		foreach ( $node->childNodes as $child ) {
			$children[] = $child;
		}
		foreach ( $children as $child ) {
			if ( $child->parentNode !== null ) {
				$this->processMacroNodesRecursively( $child, $macroProcessors );
			}
		}

		if ( !( $node instanceof DOMElement )
			|| !in_array( $node->localName, [ 'macro', 'structured-macro' ], true )
		) {
			return;
		}

		$macroName = $node->getAttribute( 'ac:name' );
		if (
			$macroName === ''
			|| $macroName === 'livesearch'
			|| !isset( $macroProcessors[$macroName] )
			|| $node->parentNode === null
		) {
			return;
		}

		// Existing processors scan the whole DOM, so hide same-name siblings while handling one node.
		$hiddenMacros = [];
		$hiddenAncestorNames = [];
		$macroNodes = [];
		foreach ( [ 'macro', 'structured-macro' ] as $tagName ) {
			foreach ( $node->ownerDocument->getElementsByTagName( $tagName ) as $macroNode ) {
				$macroNodes[] = $macroNode;
			}
		}
		foreach ( $macroNodes as $macroNode ) {
			if (
				$macroNode === $node
				|| $macroNode->getAttribute( 'ac:name' ) !== $macroName
				|| $macroNode->parentNode === null
			) {
				continue;
			}

			// A processor may clone its body; hiding an unconverted child would lose it.
			// A child can remain unconverted if its processor doesn’t support that element type.
			// Replacing it temporarily with a comment is unsafe: a parent processor may clone the comment
			// and replace the parent. Restoring the original child would then affect only the detached
			// old tree, losing the child from the output.
			$ancestor = $macroNode->parentNode;
			while ( $ancestor !== null && $ancestor !== $node ) {
				$ancestor = $ancestor->parentNode;
			}
			if ( $ancestor !== null ) {
				continue;
			}

			$ancestor = $node->parentNode;
			while ( $ancestor !== null && $ancestor !== $macroNode ) {
				$ancestor = $ancestor->parentNode;
			}
			if ( $ancestor !== null ) {
				$macroNode->setAttribute( 'ac:name', '' );
				$hiddenAncestorNames[] = $macroNode;
				continue;
			}

			$placeholder = $node->ownerDocument->createComment( 'macro-placeholder' );
			$macroNode->parentNode->replaceChild( $placeholder, $macroNode );
			$hiddenMacros[] = [ $placeholder, $macroNode ];
		}

		try {
			$macroProcessors[$macroName]->process( $node->ownerDocument );
		} finally {
			foreach ( $hiddenAncestorNames as $ancestorMacro ) {
				$ancestorMacro->setAttribute( 'ac:name', $macroName );
			}
			foreach ( $hiddenMacros as [ $placeholder, $macroNode ] ) {
				if ( $placeholder->parentNode !== null ) {
					$placeholder->parentNode->replaceChild( $macroNode, $placeholder );
				}
			}
		}
	}

	protected function getPostProcessors(): array {
		return $this->getPostprocessorFactory()->getPostprocessors(
			$this->conversionContext,
			$this->dataLookup
		);
	}

	/**
	 * @return void
	 */
	protected function runPostProcessors(): void {
		$postProcessors = $this->getPostProcessors();

		/** @var IPostprocessor $postProcessor */
		foreach ( $postProcessors as $postProcessor ) {
			$this->wikiText = $postProcessor->postprocess( $this->wikiText );
		}
	}

	/**
	 *
	 * @return int
	 */
	protected function getBodyContentIdFromFilename( SplFileInfo $file ): int {
		// e.g. "67856345.mraw"
		$filename = $file->getFilename();
		$filenameParts = explode( '.', $filename, 2 );
		return (int)$filenameParts[0];
	}

	/**
	 *
	 * @return int
	 */
	protected function getBodyContentIdFromPageTemplateFilename( SplFileInfo $file ): int {
		// e.g. "pt_67856345.mraw"
		$filename = $file->getFilename();
		$filenameParts = explode( '.', $filename, 2 );
		return (int)substr( $filenameParts[0], 3 );
	}

	/**
	 *
	 * @param int $bodyContentId
	 *
	 * @return int|null
	 */
	protected function getContentIdFromBodyContentId( int $bodyContentId ): ?int {
		$map = $this->workspaceDB->getContentIdForBodyContentId( $bodyContentId );
		return $map;
	}

	/**
	 * @param int $spaceDescId
	 * @return int|null
	 */
	protected function getSpaceIdFromSpaceDescriptionId( int $spaceDescId ): ?int {
		return $this->workspaceDB->getSpaceIdForDescriptionId( $spaceDescId );
	}

	/**
	 * @param int $spaceId
	 * @return int|null
	 */
	protected function getSpaceHomepageId( int $spaceId ): ?int {
		return $this->workspaceDB->getSpaceHomepageIdForSpaceId( $spaceId );
	}

	/**
	 * @param int $pageId
	 * @return int|null
	 */
	protected function getSpaceIdFromPageId( int $pageId ): ?int {
		return $this->workspaceDB->getSpaceIdForPageId( $pageId );
	}

	/**
	 * @param int $blogPostId
	 * @return int|null
	 */
	protected function getSpaceIdFromBlogPostId( int $blogPostId ): ?int {
		return $this->workspaceDB->getSpaceIdForBlogPostId( $blogPostId );
	}

	/**
	 * @return DOMDocument
	 * @throws Exception
	 */
	protected function preprocessFile(): DOMDocument {
		$source = $this->preprocessHTMLSource( $this->conversionContext->file );
		$dom = new DOMDocument();
		$dom->recover = true;
		$dom->formatOutput = true;
		$dom->preserveWhiteSpace = true;
		$dom->validateOnParse = false;
		$previousErrorHandling = libxml_use_internal_errors( true );
		libxml_clear_errors();
		$validXML = $dom->loadXML( $source, LIBXML_PARSEHUGE );
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $previousErrorHandling );

		// With `recover` enabled loadXML() returns true even for broken markup,
		// so check for parse errors explicitly.
		$parseErrors = [];
		foreach ( $errors as $error ) {
			if ( $error->level >= LIBXML_ERR_ERROR ) {
				$parseErrors[] = sprintf(
					'%s (line %d, column %d)',
					trim( $error->message ),
					$error->line,
					$error->column
				);
			}
		}
		if ( $validXML === false || $parseErrors ) {
			$errorDetails = $parseErrors ? ': ' . implode( '; ', $parseErrors ) : '';
			throw new Exception( 'Unconvertable' . $errorDetails );
		}

		$this->preprocessDomSource( $dom );

		$preprocessedPathname = str_replace( '.mraw', '.mprep', $this->conversionContext->file->getPathname() );
		$dom->saveHTMLFile( $preprocessedPathname );
		$this->preprocessedFile = new SplFileInfo( $preprocessedPathname );

		return $dom;
	}

	/**
	 * @param SplFileInfo $oHTMLSourceFile
	 * @return string
	 */
	protected function preprocessHTMLSource( SplFileInfo $oHTMLSourceFile ): string {
		$sContent = file_get_contents( $oHTMLSourceFile->getPathname() );

		$sContent = ConverterHooks::convertContentPre( $sContent, [
			'pageId' => $this->conversionContext->pageId,
			'wikiPageTitle' => $this->conversionContext->wikiPageTitle,
			'confluencePageTitle' => $this->conversionContext->confluencePageTitle,
			'currentSpace' => $this->conversionContext->spaceId,
			'contentType' => $this->conversionContext->contentType,
		], $this->dataLookup );

		foreach (
			$this->getPreprocessorFactory()->getHtmlPreprocessors( $this->conversionContext )
			as $preprocessor
		) {
			$sContent = $preprocessor->preprocess( $sContent );
		}

		/**
		 * As this is a mixture of XML and HTML the XMLParser has trouble
		 * with entities from HTML. To circumvent this we replace all entites
		 * by their literal. A better solution would be to make the entities
		 * known to the XMLParser, e.g. by using a DTD.
		 * This is something for a future development...
		 */
		$aReplaces = array_flip( get_html_translation_table( HTML_ENTITIES ) );
		unset( $aReplaces['&amp;'] );
		unset( $aReplaces['&lt;'] );
		unset( $aReplaces['&gt;'] );
		unset( $aReplaces['&quot;'] );
		foreach ( $aReplaces as $sEntity => $replacement ) {
			$sContent = str_replace( $sEntity, $replacement, $sContent );
		}

		// Strip Confluence blueprint template declarations (not relevant for wiki output)
		$sContent = preg_replace( '/<at:declarations\s*\/>/', '', $sContent );
		$sContent = preg_replace( '/<at:declarations[^>]*>.*?<\/at:declarations>/s', '', $sContent );

		// phpcs:ignore Generic.Files.LineLength.TooLong
		$sContent = '<xml xmlns:ac="some" xmlns:ri="thing" xmlns:bs="bluespice" xmlns:at="atlassian-template">' . $sContent . '</xml>';

		return $sContent;
	}

	/**
	 * @return array
	 */
	protected function getMetaData(): array {
		$row = null;
		if ( $this->conversionContext->contentType === 'page' ) {
			$row = $this->workspaceDB->getPageMetaByPageId( $this->conversionContext->pageId );
		} elseif ( $this->conversionContext->contentType === 'blogPost' ) {
			$row = $this->workspaceDB->getBlogPostMetaByPageId( $this->conversionContext->pageId );
		}
		if ( $row === null ) {
			return [];
		}

		return json_decode( $row['meta'], true ) ?? [];
	}

	/**
	 * @param DOMDocument $dom
	 * @return void
	 */
	protected function preprocessDomSource( DOMDocument $dom ): void {
		foreach ( $this->getPreprocessorFactory()->getDomPreprocessors( $this->conversionContext ) as $preprocessor ) {
			$preprocessor->preprocess( $dom );
		}
	}

	/** Creates preprocessor discovery for the active converter profile. */
	protected function createPreprocessorFactory(): PreprocessorFactory {
		return new PreprocessorFactory();
	}

	/** Returns the preprocessor factory, creating it on first use. */
	private function getPreprocessorFactory(): PreprocessorFactory {
		if ( $this->preprocessorFactory === null ) {
			$this->preprocessorFactory = $this->createPreprocessorFactory();
		}

		return $this->preprocessorFactory;
	}

	/** Creates postprocessor discovery for the active converter profile. */
	protected function createPostprocessorFactory(): PostprocessorFactory {
		return new PostprocessorFactory();
	}

	/** Returns the postprocessor factory, creating it on first use. */
	private function getPostprocessorFactory(): PostprocessorFactory {
		if ( $this->postprocessorFactory === null ) {
			$this->postprocessorFactory = $this->createPostprocessorFactory();
		}

		return $this->postprocessorFactory;
	}

	/**
	 * BlueSpice VisualEditor breaks on <div>'s with data attributes
	 * containing JSON
	 *
	 * @param DOMXPath $xpath
	 *
	 * @return void
	 */
	public function removeDivDataAttribsWithJson( DOMXPath $xpath ): void {
		$elementsWithDataAttr = $xpath->query( '//*[@*[starts-with(name(), "data-")]]' );
		if ( $elementsWithDataAttr instanceof DOMNodeList ) {
			foreach ( $elementsWithDataAttr as $elementWithDataAttr ) {
				if ( $elementWithDataAttr instanceof DOMElement ) {
					foreach ( $elementWithDataAttr->attributes as $attribute ) {
						if ( $attribute->name === 'data-atlassian-layout' ) {
							$elementWithDataAttr->setAttribute( 'data-atlassian-layout', '' );
						}
					}
				}
			}
		}
	}

	/**
	 * Turns "- " list markers into wiki lists, leaving verbatim blocks untouched.
	 *
	 * @param string $wikiText
	 * @return string
	 */
	private function replaceListMarkersOutsideVerbatim( string $wikiText ): string {
		$parts = preg_split(
			'#(<(markdown|syntaxhighlight|pre|nowiki)\b[^>]*>.*?</\\2>)#s',
			$wikiText,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		$result = '';
		// Captures come in triples: text, verbatim block, tag name
		foreach ( $parts as $i => $part ) {
			$result .= match ( $i % 3 ) {
				0 => str_replace( "\n- ", "\n* ", $part ),
				1 => $part,
				default => ''
			};
		}
		return $result;
	}

	/**
	 *
	 * @return void
	 */
	protected function postprocessWikiText(): void {
		// On Windows the CR would be encoded as "&#xD;" in the MediaWiki-XML, which is ulgy and unnecessary
		$this->wikiText = str_replace( "\r", '', $this->wikiText );
		$this->wikiText = str_replace( "###BREAK###", "\n", $this->wikiText );
		$this->wikiText = HtmlCommentMarkerResolver::resolve( $this->wikiText );
		$this->wikiText = str_replace( "\n {{", "\n{{", $this->wikiText );
		$this->wikiText = str_replace( "\n }}", "\n}}", $this->wikiText );
		$this->wikiText = $this->replaceListMarkersOutsideVerbatim( $this->wikiText );
		$this->wikiText = preg_replace_callback(
			[
				"#&lt;img(.*?)/&gt;#s",
			],
			static function ( $aMatches ) {
				return html_entity_decode( $aMatches[0] );
			},
			$this->wikiText
		);

		$categories = [];
		foreach ( $this->getMetaData()['categories'] ?? [] as $category ) {
			$sanitizedName = Sanitizer::sanitizeCategory( $category );
			if ( $sanitizedName !== '' ) {
				$categories[] = "[[Category:$sanitizedName]]";
			}
		}
		if ( $categories ) {
			$this->wikiText .= "\n\n" . implode( ' ', $categories );
		}

		if (
			$this->conversionContext->contentType !== 'spaceDescription'
			&& $this->conversionContext->contentType !== 'pageTemplate'
		) {
			$this->wikiText .= $this->addAdditionalAttachments();
		}

		// If toc-macro is not explicitly used set __NOTOC__
		if (
			$this->tocMacroUsage->getStatus() === false
			&& $this->conversionContext->contentType !== 'spaceDescription'
			&& $this->conversionContext->contentType !== 'pageTemplate'
		) {
			$this->wikiText .= "\n__NOTOC__\n";
		}

		$this->wikiText .= "\n <!-- From bodyContent {$this->conversionContext->file->getBasename()} -->";
	}

	/**
	 * @return string
	 */
	protected function addAdditionalAttachments(): string {
		$wikiText = '';

		// Reuse its link formatter for supplemental attachment links. AttachmentLink has to run AC processing as well.
		$linkProcessor = new AttachmentLink( $this->conversionContext );

		$pageAttachments = $this->conversionContext->dataLookup->getPageAttachmentsForPageId(
			$this->conversionContext->pageId
		);
		if ( !empty( $pageAttachments ) ) {
			$mediaExludeList = $this->buildMediaExcludeList( $this->wikiText );
			if ( $this->coverFile !== null ) {
				$mediaExludeList[] = $this->coverFile;
			}

			$historicalBodies = implode(
				"\n",
				$this->conversionContext->dataLookup->getPagesHistoricalBodiesForPageId(
					$this->conversionContext->pageId
				)
			);

			$attachmentList = [];
			foreach ( $pageAttachments as $attachment ) {
				$mediaLink = $linkProcessor->makeLink( [ $attachment['target_attachment_filename'] ] );
				$matches = [];
				preg_match( "#\[\[\s*(Media):(.*?)\s*[\|*|\]\]]#im", $mediaLink, $matches );

				if ( in_array( $matches[2], $mediaExludeList ) ) {
					continue;
				}

				if ( str_ends_with( $matches[2], '.unknown' ) ) {
					continue;
				}

				// Files only used in past versions are migrated, but not listed on the current page
				$needle = 'ri:filename="'
					. htmlspecialchars( $attachment['original_attachment_filename'], ENT_COMPAT | ENT_XML1 ) . '"';
				if ( str_contains( $historicalBodies, $needle ) ) {
					continue;
				}

				$attachmentList[] = $mediaLink;
			}

			// Avoid duplicates in attachment list
			$attachmentList = array_unique( $attachmentList );
			if ( !empty( $attachmentList ) ) {
				$attachmentsTitle = $this->conversionContext
					->getMessage( 'common-processor-attachments-list-title' )->plain();
				$wikiText .= sprintf(
					"\n<attachments hideversion=\"1\" hideeditor=\"1\" title=\"%s\">\n",
					htmlspecialchars( $attachmentsTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
				);
				foreach ( $attachmentList as $attachment ) {
					$wikiText .= "* $attachment\n";
				}
				$wikiText .= "\n</attachments>\n";
			}
		}

		return $wikiText;
	}

	/**
	 * @param string $wikiText
	 *
	 * @return array
	 */
	protected function buildMediaExcludeList( string $wikiText ): array {
		$excludes = [ 'File', 'Media' ];
		$exclude = implode( '|', $excludes );

		$matches = [];
		preg_match_all( "#\[\[\s*($exclude):(.*?)\s*[\|*|\]\]]#im", $wikiText, $matches );
		$exludeList = [];
		foreach ( $matches[2] as $match ) {
			$exludeList[] = $match;
		}

		return $exludeList;
	}

	/**
	 * Content size sometimes breakes import
	 *
	 * @param int $bodyContentId
	 * @return void
	 */
	protected function checkContentLength( int $bodyContentId ): void {
		$exceed = null;

		$wikiTextLength = strlen( $this->wikiText ) / 1000;
		if ( $wikiTextLength >= 512 ) {
			$exceed = '512';
		} elseif ( $wikiTextLength >= 256 ) {
			$exceed = '256';
		} elseif ( $wikiTextLength >= 100 ) {
			$exceed = '100';
		}

		if ( !$exceed ) {
			return;
		}

		if ( $exceed >= 512 ) {
			$this->bodyLengthInvalidReason = InvalidContentCategories::REASON_BODY_TOO_LONG;
			if ( str_starts_with( $this->conversionContext->file->getFilename(), 'pt_' ) ) {
				$this->writer->addInvalidPageTemplateContent(
					$bodyContentId,
					InvalidContentCategories::REASON_BODY_TOO_LONG
				);
			} else {
				$this->writer->addInvalidBodyContent(
					$bodyContentId,
					InvalidContentCategories::REASON_BODY_TOO_LONG
				);
			}
		}

		$message = "bodyContentId $bodyContentId contains large content (>$exceed KB)";
		if ( $this->bodyLengthInvalidReason !== null ) {
			Log::warning( $message );
		} else {
			Log::notice( $message );
		}
	}

	/**
	 * Gathers the invalid reason texts (body content length, invalid wiki title) that apply
	 * to the content currently being converted, so {@see InvalidContentCategories} can
	 * translate them into category tags.
	 *
	 * @param int $bodyContentId
	 * @return string
	 */
	protected function collectInvalidReasons( int $bodyContentId ): string {
		$reasons = [];

		if ( $this->bodyLengthInvalidReason !== null ) {
			$reasons[] = $this->bodyLengthInvalidReason;
		}

		// For page templates the pageId is never set; the template is identified by
		// its bodyContentId (== templateId) instead.
		$titleReason = match ( $this->conversionContext->contentType ) {
			'page' => $this->conversionContext->pageId !== null
				? $this->dataLookup->getInvalidPageWikiTitleReason( $this->conversionContext->pageId )
				: null,
			'blogPost' => $this->conversionContext->pageId !== null
				? $this->dataLookup->getInvalidBlogPostWikiTitleReason( $this->conversionContext->pageId )
				: null,
			'pageTemplate' => $this->dataLookup->getInvalidPageTemplateTitleReason( $bodyContentId ),
			default => null,
		};
		if ( $titleReason !== null ) {
			$reasons[] = $titleReason;
		}

		return implode( "\n", $reasons );
	}

	private function getConversionContext(
		SplFileInfo $file, ConversionContextData $conversonContextData
	): ConversionContext {
		return new ConversionContext(
			$this->migrationConfig,
			$this->dataLookup,
			$this->writer,
			$this->placeholderManager,
			$this->tocMacroUsage,
			$file,
			$conversonContextData->spaceId,
			$conversonContextData->pageId,
			$conversonContextData->confluencePageTitle,
			$conversonContextData->wikiPageTitle,
			$conversonContextData->contentType
		);
	}

	private function getUnconvertedContent( SplFileInfo $file ): string {
		$rawContent = file_get_contents( $file->getPathname() );
		$unconvertedContent = "<-- Unconvertable RAW start-->\n";
		$unconvertedContent .= $rawContent;
		$unconvertedContent .= "\n<-- Unconvertable RAW end-->\n[[Category:Unconvertable]]";

		return $unconvertedContent;
	}

	/**
	 * @param string $message
	 * @param string $type
	 *
	 * @return void
	 */
	protected function addNonBlockingLogEntry( string $message, string $type = 'warning' ): void {
		Log::to( 'db' )->log( $type, $message );
	}
}
