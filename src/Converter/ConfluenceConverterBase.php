<?php

namespace HalloWelt\MigrateConfluence\Converter;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Exception;
use HalloWelt\MediaWiki\Lib\Migration\Converter\PandocHTML;
use HalloWelt\MediaWiki\Lib\Migration\Logging\Log;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\AddDisplayTitle;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixEmptyListItemWrapper;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixLineBreakInHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTable;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTemplate;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixTableCellValign;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\InvalidContentCategories;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\NestedHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveEmptyTextFormatting;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveMultipleLinebreaks;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RestoreExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\EscapeWikiMarkup;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\HoistMacroFromHeading;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\ProtectBareUrls;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\SanitizeLinkContent;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\Table as DOMTable;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\HTML\CDATAClosingFixer;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AdfExtensionGeneric;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AnchorLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AttachmentLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Emoticon;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Image;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\InlineCommentMarker;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Layout;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\LayoutCell;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\LayoutSection;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\PageLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\Placeholder;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\UserLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\PreservePStyleTag;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\PreserveTimeTag;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Anchor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Attachments;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Bgcolor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Center;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ChangeHistory;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Chart;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Cheese;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Clickable;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Code;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Colgroup;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Column;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ContentByLabel;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Copyright;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CsvTable;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Details;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DetailsSummary;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Div;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Drawio;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\DrawioSketch;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Expand;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\FancyBullets;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Gallery;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Gliffy;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Highlight;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\HtmlComment;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Iframe;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Img;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ImgHtml;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\IncDrawio;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\IncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Info;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Jira;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\JsonFromTable;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Li;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Livesearch;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LocalTab;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LocalTabGroup;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\LoremIpsum;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Lozenge;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Markdown;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Multimedia;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\NoFormat;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Note;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\OfficeViewFile;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Ol;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\P;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PageTree;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PageTreeSearch;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Pre;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PrivacyMark;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\PrivacyPolicy;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Profile;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ProfilePicture;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\RegTm;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Roadmap;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Roundrect;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SearchBox;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Section;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Sm;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Span;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Strike;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Style;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Table;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TableChart;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TableFilter;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TaskList;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TasksReport;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tbody;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Td;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Th;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Thead;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tip;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tm;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Toc;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Tr;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Ul;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewDoc;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewFile;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewPdf;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewPpt;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ViewXls;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Warning;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\WelcomeMessage;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Widget;
use HalloWelt\MigrateConfluence\Converter\Processor\CreateFromTemplateMacro;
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
use HalloWelt\MigrateConfluence\Utility\TranslatableString;
use SplFileInfo;

abstract class ConfluenceConverterBase extends PandocHTML implements IDestinationPathAware {

	use ConversionHelper;

	/** Relative to the workspace; removed by the convert command when done. */
	public const PANDOC_CACHE_DIR = 'content/pandoc-cache';

	/** Returned by PandocHTML::doConvert on pandoc errors; must not be cached. */
	private const PANDOC_FAILED_OUTPUT = "<!-- html could not be converted to wikitext -->\n";

	protected const PROFILE_NAME = '.BASE_CLASS._DO_NOT_USE';

	/**
	 * Determines position of execution of profile processors.
	 * Default = 4, which currently means between LayoutCell and AnchorMacro
	 */
	protected const PROFILE_AWARE_PROCESSORS_POSITION = 4;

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

	/**
	 * @param array $config
	 * @param Workspace $workspace
	 */
	public function __construct( $config, Workspace $workspace ) {
		parent::__construct( $config, $workspace );
		$this->placeholderManager = new PlaceholderManager();
		if ( isset( $this->config['config'] ) ) {
			$this->migrationConfig = new MigrationConfig( $this->config['config'] );
		} else {
			$this->migrationConfig = new MigrationConfig( [] );
		}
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

		$spaceId = null;
		$pageId = null;
		$confluencePageTitle = '';
		$wikiPageTitle = '';
		$contentType = null;

		$this->bodyLengthInvalidReason = null;

		if ( str_starts_with( $file->getFilename(), 'pt_' ) ) {
			// This is the content of a page template
			$bodyContentId = $this->getBodyContentIdFromPageTemplateFilename( $file );
			$contentType = 'pageTemplate';
			$spaceId = $this->workspaceDB->getSpaceIdFromTemplateId( $bodyContentId );

			$confluencePageTitle = $this->workspaceDB->getConfluencePageTemplateTitleFromPageTemplateId(
				$bodyContentId
			) ?? '';
			$wikiPageTitle = $this->workspaceDB->getWikiPageTemplateTitleFromPageTemplateId( $bodyContentId )
				?? 'not_current_revision_for_page_template_' . $bodyContentId;

			if ( $spaceId === null ) {
				$this->addNonBlockingLogEntry(
					"No context space id found for page template $bodyContentId",
					'error'
				);

				return '<-- No context space id found -->';
			}
		} else {
			$bodyContentId = $this->getBodyContentIdFromFilename( $file );
			$contentId = $this->getContentIdFromBodyContentId( $bodyContentId );
			if ( $contentId === null ) {
				$this->addNonBlockingLogEntry(
					"No content id found for bodyContentId $bodyContentId",
					'error'
				);

				return "<-- No  content id found for body content id $bodyContentId -->";
			}

			// Test to which type of content the contentId belongs
			if ( $this->workspaceDB->spaceDescriptionIdExists( $contentId ) ) {
				$contentType = 'spaceDescription';
				$spaceId = $this->getSpaceIdFromSpaceDescriptionId( $contentId );
				if ( !$spaceId ) {
					$this->addNonBlockingLogEntry(
						"No matching space id found for bodyContentId $bodyContentId",
						'error'
					);

					return "<-- No space id found for space description $contentId -->";
				}
				$pageId = $this->getSpaceHomepageId( $spaceId );

				$confluencePageTitle = $this->workspaceDB->getConfluencePageTitleFromPageId( $pageId )
					?? '';
				$wikiPageTitle = $this->workspaceDB->getWikiPageTitleFromPageId( $pageId )
					?? 'not_current_revision_' . $pageId;
			} elseif ( $this->workspaceDB->pageIdExists( $contentId ) ) {
				$contentType = 'page';
				$spaceId = $this->getSpaceIdFromPageId( $contentId );
				$pageId = $contentId;

				$confluencePageTitle = $this->workspaceDB->getConfluencePageTitleFromPageId( $pageId )
					?? '';
				$wikiPageTitle = $this->workspaceDB->getWikiPageTitleFromPageId( $pageId )
					?? 'not_current_revision_' . $pageId;
			} elseif ( $this->workspaceDB->blogPostIdExists( $contentId ) ) {
				$contentType = 'blogPost';
				$spaceId = $this->getSpaceIdFromBlogPostId( $contentId );
				$pageId = $contentId;

				$confluencePageTitle = $this->workspaceDB->getConfluenceBlogPostTitleFromBlogPostId(
					$pageId
				) ?? '';
				$wikiPageTitle = $this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $pageId )
					?? 'not_current_revision_' . $pageId;
			} elseif (
				$this->workspaceDB->pageCommentIdExists( $contentId ) ||
				$this->workspaceDB->blogPostCommentIdExists( $contentId )
			) {
				$contentType = 'comment';
				$pageId = $contentId;
				$spaceId = $this->dataLookup->getSpaceIdForBodyContentId( $bodyContentId );
				$wikiPageTitle = $this->dataLookup->getWikiTitleForBodyContentId( $bodyContentId ) ?? '';
				$confluencePageTitle = $this->dataLookup->getConfluenceTitleForBodyContentId(
					$bodyContentId
				) ?? '';
			}

			if ( $contentType !== 'pageTemplate' && $pageId === null ) {
				$this->addNonBlockingLogEntry(
					"No context content id found for bodyContentId $bodyContentId",
					'error'
				);

				return '<-- No context content id found -->';
			}

			if ( $spaceId === null ) {
				$this->addNonBlockingLogEntry(
					"No context space id found for bodyContentId $bodyContentId",
					'error'
				);

				return '<-- No context space id found -->';
			}
		}

		if ( $confluencePageTitle === null ) {
			throw new Exception( "No Confluence page title found for bodyContentId $bodyContentId" );
		}

		if ( $wikiPageTitle === null ) {
			throw new Exception( "No wiki title found for bodyContentId $bodyContentId" );
		}

		$this->conversionContext = new ConversionContext(
			$this->migrationConfig,
			$this->dataLookup,
			$this->writer,
			$this->placeholderManager,
			$this->tocMacroUsage,
			$file,
			$spaceId,
			$pageId,
			$confluencePageTitle,
			$wikiPageTitle,
			$contentType
		);

		try {
			$dom = $this->preprocessFile();
		} catch ( Exception $e ) {
			$rawContent = file_get_contents( $file->getPathname() );
			$unconvertedContent = "<-- Unconvertable RAW start-->\n";
			$unconvertedContent .= $rawContent;
			$unconvertedContent .= "\n<-- Unconvertable RAW end-->\n[[Category:Unconvertable]]";

			$this->addNonBlockingLogEntry(
				"Unconvertable RAW content for bodyContentId $bodyContentId: " . $e->getMessage()
			);

			return $unconvertedContent;
		}

		$this->runProcessors( $dom );

		$unhandledMacroProcessor = new UnhandledMacroConverter( $this->placeholderManager );
		$unhandledMacroProcessor->process( $dom );

		$xpath = new DOMXPath( $dom );
		$xpath->registerNamespace( 'ac', 'some' );
		$xpath->registerNamespace( 'ri', 'thing' );

		$this->postProcessDOM( $xpath );

		$dom->saveHTMLFile(
			$this->preprocessedFile->getPathname()
		);

		$this->wikiText = $this->convertWithPandocCache( $this->preprocessedFile );

		/* replace placeholders as soon as possible again, so that postprocessors can work on the final wiki text */
		$this->wikiText = $this->placeholderManager->replacePlaceholders( $this->wikiText );

		$this->runPostProcessors();

		$this->addFolderTemplateIfApplicable();
		$this->addCoverBannerIfApplicable();

		$this->postprocessWikiText();

		$this->wikiText = ConverterHooks::convertContentPost( $this->wikiText, [
			'pageId' => $pageId,
			'wikiPageTitle' => $wikiPageTitle,
			'confluencePageTitle' => $confluencePageTitle,
			'currentSpace' => $spaceId,
			'contentType' => $contentType,
		], $this->dataLookup );

		$this->checkContentLength( $bodyContentId );

		$invalidContentCategories = new InvalidContentCategories( $this->collectInvalidReasons( $bodyContentId ) );
		$this->wikiText = $invalidContentCategories->postprocess( $this->wikiText );

		return $this->wikiText;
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
			file_put_contents( $tmp, $wikiText );
			rename( $tmp, $cacheFile );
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

	/**
	 * @return array
	 */
	protected function getDefaultProcessors(): array {
		return [
			// Inline comment marker has to be the first processor.
			new InlineCommentMarker( $this->conversionContext ),
			new Layout(),
			new LayoutSection(),
			new LayoutCell(),
			new Anchor(),
			new Placeholder( $this->conversionContext ),
			new PreserveTimeTag( $this->conversionContext ),
			new Tip( $this->conversionContext ),
			new Info( $this->conversionContext ),
			new Note( $this->conversionContext ),
			new Warning( $this->conversionContext ),
			new Toc( $this->conversionContext ),
			new Column( $this->conversionContext ),
			new Section(),
			new PageTree( $this->conversionContext ),
			new IncludeMacro( $this->conversionContext ),
			new Emoticon( $this->conversionContext ),
			new TasksReport( $this->conversionContext ),
			new Profile( $this->conversionContext ),
			new ProfilePicture( $this->conversionContext ),
			new Image( $this->conversionContext ),
			new Img(),
			new ImgHtml( $this->conversionContext ),
			new AttachmentLink( $this->conversionContext ),
			new AnchorLink( $this->conversionContext ),
			new PageLink( $this->conversionContext ),
			new UserLink( $this->conversionContext ),
			new Code( $this->conversionContext ),
			new NoFormat(),
			new TaskList(),
			new Drawio( $this->conversionContext ),
			new DrawioSketch( $this->conversionContext ),
			new IncDrawio( $this->conversionContext ),
			new Gliffy( $this->conversionContext ),
			new Roadmap( $this->conversionContext ),
			new ContentByLabel( $this->conversionContext ),
			new Attachments( $this->conversionContext ),
			new Gallery( $this->conversionContext ),
			new Expand( $this->conversionContext ),
			new Details( $this->conversionContext ),
			new DetailsSummary(),
			new Align(),
			new Tm( $this->conversionContext ),
			new RegTm( $this->conversionContext ),
			new Copyright( $this->conversionContext ),
			new Sm( $this->conversionContext ),
			new Cheese( $this->conversionContext ),
			new Lozenge( $this->conversionContext ),
			new Roundrect( $this->conversionContext ),
			new PrivacyMark( $this->conversionContext ),
			new PrivacyPolicy( $this->conversionContext ),
			new WelcomeMessage( $this->conversionContext ),
			new Bgcolor(),
			new Center(),
			new Clickable(),
			new Colgroup(),
			new Div(),
			new Highlight(),
			new HtmlComment( $this->conversionContext ),
			new Li(),
			new Ol(),
			new P(),
			new ChangeHistory( $this->conversionContext ),
			new SearchBox( $this->conversionContext ),
			new PageTreeSearch( $this->conversionContext ),
			new Iframe( $this->conversionContext ),
			new FancyBullets(),
			new Style( $this->conversionContext ),
			new Pre( $this->conversionContext ),
			new Span(),
			new Strike(),
			new Table(),
			new Tbody(),
			new Td(),
			new Th(),
			new Thead(),
			new Tr(),
			new Ul(),
			new Jira( $this->conversionContext ),
			new Markdown( $this->conversionContext ),
			new ViewFile( $this->conversionContext ),
			new OfficeViewFile( $this->conversionContext ),
			new ViewDoc( $this->conversionContext ),
			new ViewXls( $this->conversionContext ),
			new ViewPpt( $this->conversionContext ),
			new ViewPdf( $this->conversionContext ),
			new Multimedia( $this->conversionContext ),
			new Widget( $this->conversionContext ),
			new PreservePStyleTag( $this->conversionContext ),
			new TableFilter( $this->conversionContext ),
			new LocalTab(),
			new LocalTabGroup( $this->conversionContext ),
			new LoremIpsum( $this->conversionContext ),
			new CreateFromTemplateMacro( $this->conversionContext ),
			new Livesearch( $this->conversionContext ),
			// Must run before TableChartMacro, as they are used as its data source
			new CsvTable( $this->conversionContext ),
			new JsonFromTable( $this->conversionContext ),
			new Chart( $this->conversionContext ),
			new TableChart( $this->conversionContext ),
			new AdfExtensionGeneric( $this->conversionContext ),
		];
	}

	/**
	 * get a list of processors
	 *
	 * This method is meant to be overridden in subclasses.
	 */
	protected function getProcessors(): array {
		return $this->getDefaultProcessors();
	}

	/**
	 * @param DOMDocument $dom
	 *
	 * @return void
	 */
	protected function runProcessors( DOMDocument $dom ): void {
		$processors = $this->getProcessors();

		/** @var IProcessor $processor */
		foreach ( $processors as $processor ) {
			$processor->process( $dom );
		}
	}

	/**
	 */
	protected function getDefaultPostProcessors(): array {
		return [
			new RestoreExcerptIncludeMacro( $this->dataLookup ),
			new FixLineBreakInHeadings(),
			new NestedHeadings(),
			new FixEmptyListItemWrapper(),
			new FixMultilineTemplate(),
			new EscapePipesInTemplateBody(),
			new FixTableCellValign(),
			new FixMultilineTable(),
			new RemoveEmptyTextFormatting(),
			new RemoveMultipleLinebreaks(),
			new AddDisplayTitle( $this->conversionContext ),
		];
	}

	/**
	 */
	protected function getPostProcessors(): array {
		return $this->getDefaultPostProcessors();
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

		$preprocessors = [
			new CDATAClosingFixer()
		];

		/** @var IHtmlPreprocessor $preprocessor */
		foreach ( $preprocessors as $preprocessor ) {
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
		$preprocessors = [
			// Has to be first: must only see the original Confluence text
			new EscapeWikiMarkup( $this->conversionContext ),
			new ProtectBareUrls( $this->conversionContext ),
			new SanitizeLinkContent(),
			new HoistMacroFromHeading(),
			new DOMTable()
		];

		/** @var IDomPreprocessor $preprocessor */
		foreach ( $preprocessors as $preprocessor ) {
			$preprocessor->preprocess( $dom );
		}
	}

	/**
	 * BlueSpice VisualEditor breaks on <div>'s with data attributes
	 * containing JSON
	 *
	 * @param DOMXPath $xpath
	 *
	 * @return void
	 */
	public function postProcessDOM( DOMXPath $xpath ): void {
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
				$wikiText .= sprintf(
					"\n<attachments hideversion=\"1\" hideeditor=\"1\" title=\"%s\">\n",
					new TranslatableString( 'Attachments' )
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
