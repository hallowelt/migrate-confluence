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
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\Table;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\HTML\CDATAClosingFixer;
use HalloWelt\MigrateConfluence\Converter\Processor\AcAdfExtensionGeneric;
use HalloWelt\MigrateConfluence\Converter\Processor\AlignMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\AnchorLink;
use HalloWelt\MigrateConfluence\Converter\Processor\AnchorMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\AttachmentLink;
use HalloWelt\MigrateConfluence\Converter\Processor\AttachmentsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\BgcolorMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CenterMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ChangeHistoryMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ChartMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CheeseMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ClickableMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CodeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ColgroupMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ColumnMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ContentByLabelMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CopyrightMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CreateFromTemplateMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\CsvTableMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\DetailsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\DetailsSummaryMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\DivMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\DrawioMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\DrawioSketchMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Emoticon;
use HalloWelt\MigrateConfluence\Converter\Processor\ExpandMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\FancyBulletsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\GalleryMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\GliffyMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\HighlightMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\HtmlcommentMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\IframeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Image;
use HalloWelt\MigrateConfluence\Converter\Processor\ImgHtml;
use HalloWelt\MigrateConfluence\Converter\Processor\ImgMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\IncDrawioMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\IncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\InfoMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\InlineCommentMarker;
use HalloWelt\MigrateConfluence\Converter\Processor\JiraMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\JsonFromTableMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Layout;
use HalloWelt\MigrateConfluence\Converter\Processor\LayoutCell;
use HalloWelt\MigrateConfluence\Converter\Processor\LayoutSection;
use HalloWelt\MigrateConfluence\Converter\Processor\LiMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\LivesearchMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\LocalTabGroupMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\LocalTabMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\LoremIpsumMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\LozengeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\MarkdownMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\MultimediaMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\NoFormatMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\NoteMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\OfficeViewfileMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\OlMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PageLink;
use HalloWelt\MigrateConfluence\Converter\Processor\PageTreeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PageTreeSearchMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Placeholder;
use HalloWelt\MigrateConfluence\Converter\Processor\PMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PreMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PreservePStyleTag;
use HalloWelt\MigrateConfluence\Converter\Processor\PreserveTimeTag;
use HalloWelt\MigrateConfluence\Converter\Processor\PrivacyMarkMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\PrivacyPolicyMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ProfileMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ProfilePictureMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\RegTmMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\RoadmapMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\RoundrectMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\SearchBoxMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\SectionMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\SmMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\SpanMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\StrikeMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\StyleMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TableChartMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TableFilterMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TableMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TaskListMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TasksReportMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TbodyMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TdMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TheadMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ThMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TipMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TmMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TocMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\TrMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\UlMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\UserLink;
use HalloWelt\MigrateConfluence\Converter\Processor\ViewDocMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ViewFileMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ViewPdfMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ViewPptMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\ViewXlsMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\WarningMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\WelcomeMessageMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\WidgetMacro;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\IDestinationPathAware;
use HalloWelt\MigrateConfluence\Utility\ConversionDataWriter;
use HalloWelt\MigrateConfluence\Utility\ConversionHelper;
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

	/** @var DBConversionDataLookup */
	protected DBConversionDataLookup $dataLookup;

	/** @var ConversionDataWriter|null */
	protected ?ConversionDataWriter $conversionDataWriter = null;

	/** @var SplFileInfo|null */
	protected ?SplFileInfo $rawFile = null;

	/** @var int|null */
	protected ?int $pageId = null;

	/** @var string */
	protected string $wikiText = '';

	/** @var string|null */
	protected ?string $wikiPageTitle;

	/** @var string|null */
	protected ?string $confluencePageTitle;

	/** @var int|null */
	protected ?int $currentSpace = null;

	/** @var SplFileInfo|null */
	protected ?SplFileInfo $preprocessedFile = null;

	/** @var string */
	protected string $contentType = '';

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
	}

	/**
	 * @param string $dest
	 * @return void
	 */
	public function setDestinationPath( string $dest ): void {
		$this->dest = $dest;
	}

	/**
	 *
	 * @param SplFileInfo $file
	 * @return string
	 */
	public function convert( SplFileInfo $file ): string {
		$this->workspaceDB = WorkspaceDB::open( $this->dest, true );

		$this->dataLookup = new DBConversionDataLookup( $this->workspaceDB );
		$this->conversionDataWriter = new ConversionDataWriter( $this->dest );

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

		$this->pageId = null;
		$this->bodyLengthInvalidReason = null;

		if ( str_starts_with( $this->rawFile->getFilename(), 'pt_' ) ) {
			// This is the content of a page template
			$bodyContentId = $this->getBodyContentIdFromPageTemplateFilename();
			$this->contentType = 'pageTemplate';
			$this->currentSpace = $this->workspaceDB->getSpaceIdFromTemplateId( $bodyContentId );

			$this->confluencePageTitle = $this->workspaceDB->getConfluencePageTemplateTitleFromPageTemplateId(
				$bodyContentId
			) ?? '';
			$this->wikiPageTitle = $this->workspaceDB->getWikiPageTemplateTitleFromPageTemplateId( $bodyContentId )
				?? 'not_current_revision_for_page_template_' . $bodyContentId;

			if ( $this->currentSpace === null ) {
				$this->addNonBlockingLogEntry(
					"No context space id found for page template $bodyContentId",
					'error'
				);

				return '<-- No context space id found -->';
			}
		} else {
			$bodyContentId = $this->getBodyContentIdFromFilename();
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
				$this->contentType = 'spaceDescription';
				$this->currentSpace = $this->getSpaceIdFromSpaceDescriptionId( $contentId );
				if ( !$this->currentSpace ) {
					$this->addNonBlockingLogEntry(
						"No matching space id found for bodyContentId $bodyContentId",
						'error'
					);

					return "<-- No space id found for space description $contentId -->";
				}
				$this->pageId = $this->getSpaceHomepageId( $this->currentSpace );

				$this->confluencePageTitle = $this->workspaceDB->getConfluencePageTitleFromPageId( $this->pageId )
					?? '';
				$this->wikiPageTitle = $this->workspaceDB->getWikiPageTitleFromPageId( $this->pageId )
					?? 'not_current_revision_' . $this->pageId;
			} elseif ( $this->workspaceDB->pageIdExists( $contentId ) ) {
				$this->contentType = 'page';
				$this->currentSpace = $this->getSpaceIdFromPageId( $contentId );
				$this->pageId = $contentId;

				$this->confluencePageTitle = $this->workspaceDB->getConfluencePageTitleFromPageId( $this->pageId )
					?? '';
				$this->wikiPageTitle = $this->workspaceDB->getWikiPageTitleFromPageId( $this->pageId )
					?? 'not_current_revision_' . $this->pageId;
			} elseif ( $this->workspaceDB->blogPostIdExists( $contentId ) ) {
				$this->contentType = 'blogPost';
				$this->currentSpace = $this->getSpaceIdFromBlogPostId( $contentId );
				$this->pageId = $contentId;

				$this->confluencePageTitle = $this->workspaceDB->getConfluenceBlogPostTitleFromBlogPostId(
					$this->pageId
				) ?? '';
				$this->wikiPageTitle = $this->workspaceDB->getWikiBlogPostTitleFromBlogPostId( $this->pageId )
					?? 'not_current_revision_' . $this->pageId;
			} elseif (
				$this->workspaceDB->pageCommentIdExists( $contentId ) ||
				$this->workspaceDB->blogPostCommentIdExists( $contentId )
			) {
				$this->contentType = 'comment';
				$this->pageId = $contentId;
				$this->currentSpace = $this->dataLookup->getSpaceIdForBodyContentId( $bodyContentId );
				$this->wikiPageTitle = $this->dataLookup->getWikiTitleForBodyContentId( $bodyContentId ) ?? '';
				$this->confluencePageTitle = $this->dataLookup->getConfluenceTitleForBodyContentId(
					$bodyContentId
				) ?? '';
			}

			if ( $this->contentType !== 'pageTemplate' && $this->pageId === null ) {
				$this->addNonBlockingLogEntry(
					"No context content id found for bodyContentId $bodyContentId",
					'error'
				);

				return '<-- No context content id found -->';
			}

			if ( $this->currentSpace === null ) {
				$this->addNonBlockingLogEntry(
					"No context space id found for bodyContentId $bodyContentId",
					'error'
				);

				return '<-- No context space id found -->';
			}
		}

		try {
			$dom = $this->preprocessFile();
		} catch ( Exception $e ) {
			$rawContent = file_get_contents( $this->rawFile->getPathname() );
			$unconvertedContent = "<-- Unconvertable RAW start-->\n";
			$unconvertedContent .= $rawContent;
			$unconvertedContent .= "\n<-- Unconvertable RAW end-->\n[[Category:Unconvertable]]";

			$this->addNonBlockingLogEntry( "Unconvertable RAW content for bodyContentId $bodyContentId" );

			return $unconvertedContent;
		}

		if ( $this->confluencePageTitle === null ) {
			throw new Exception( "No Confluence page title found for bodyContentId $bodyContentId" );
		}

		if ( $this->wikiPageTitle === null ) {
			throw new Exception( "No wiki title found for bodyContentId $bodyContentId" );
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
			'pageId' => $this->pageId,
			'wikiPageTitle' => $this->wikiPageTitle,
			'confluencePageTitle' => $this->confluencePageTitle,
			'currentSpace' => $this->currentSpace,
			'contentType' => $this->contentType,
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
			$this->contentType !== 'page' ||
			$this->pageId === null ||
			trim( $this->wikiText ) !== ''
		) {
			return;
		}

		$properties = $this->dataLookup->getPropertiesForPageId( $this->pageId );
		if ( !empty( $properties['isFolder'] ) ) {
			if ( $this->currentSpace === null ) {
				return;
			}

			$this->wikiText = '{{Folder}}';
			$this->writer->registerDefaultPage( $this->currentSpace, 'Folder' );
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
			!in_array( $this->contentType, [ 'page', 'blogPost' ], true ) ||
			$this->pageId === null ||
			$this->currentSpace === null
		) {
			return;
		}

		$cover = $this->dataLookup->getCoverPicture( $this->pageId, $this->contentType === 'blogPost' );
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
				"Cover picture '{$cover['id']}' of content {$this->pageId} has no matching attachment"
			);
			$this->wikiText .= "\n" . ( new ConversionHelper() )->getCategoryBroken( 'banner' );
			return;
		}

		$widget = '{{#widget:Banner|url=' . $url;
		if ( $cover['position'] !== null ) {
			// The raw value is passed on; Confluence data contains both percent (50) and fraction (0.5) values
			$widget .= '|position=' . $cover['position'];
		}
		$widget .= '}}';

		$this->wikiText = $widget . "\n" . $this->wikiText;
		$this->writer->registerDefaultPage( $this->currentSpace, 'Banner', 'Widget' );
	}

	/**
	 * @return array
	 */
	protected function getDefaultProcessors(): array {
		return [
			// Inline comment marker has to be the first processor.
			new InlineCommentMarker(
				$this->writer,
				$this->currentSpace,
				$this->dataLookup
			),
			new Layout(),
			new LayoutSection(),
			new LayoutCell(),
			new AnchorMacro(),
			new Placeholder(
				$this->placeholderManager
			),
			new PreserveTimeTag(
				$this->placeholderManager
			),
			new TipMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new InfoMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new NoteMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new WarningMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new TocMacro( $this->tocMacroUsage ),
			new ColumnMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new SectionMacro(),
			new PageTreeMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->wikiPageTitle
			),
			new IncludeMacro(
				$this->dataLookup,
				$this->currentSpace
			),
			new Emoticon(
				$this->writer,
				$this->currentSpace
			),
			new TasksReportMacro(
				$this->dataLookup,
				$this->placeholderManager
			),
			new ProfileMacro(
				$this->dataLookup,
				$this->placeholderManager
			),
			new ProfilePictureMacro(
				$this->dataLookup,
				$this->placeholderManager
			),
			new Image(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig,
				$this->placeholderManager
			),
			new ImgMacro(),
			new ImgHtml(
				$this->writer,
				$this->currentSpace,
				$this->placeholderManager
			),
			new AttachmentLink(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new AnchorLink(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new PageLink(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new UserLink(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new CodeMacro(
				$this->placeholderManager
			),
			new NoFormatMacro(),
			new TaskListMacro(),
			new DrawioMacro(
				$this->writer,
				$this->dataLookup,
				$this->conversionDataWriter,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->placeholderManager
			),
			new DrawioSketchMacro(
				$this->writer,
				$this->dataLookup,
				$this->conversionDataWriter,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->placeholderManager
			),
			new IncDrawioMacro(
				$this->writer,
				$this->dataLookup,
				$this->conversionDataWriter,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->placeholderManager
			),
			new GliffyMacro(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->writer
			),
			new RoadmapMacro(
				$this->dataLookup,
				$this->conversionDataWriter,
				$this->writer,
				$this->currentSpace,
				$this->confluencePageTitle
			),
			new ContentByLabelMacro(
				 $this->writer,
				 $this->currentSpace,
				 $this->wikiPageTitle
			),
			new AttachmentsMacro(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->placeholderManager
			),
			new GalleryMacro(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig,
				$this->placeholderManager
			),
			new ExpandMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new DetailsMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new DetailsSummaryMacro(),
			new AlignMacro(),
			new TmMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new RegTmMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new CopyrightMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new SmMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new CheeseMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new LozengeMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new RoundrectMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new PrivacyMarkMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new PrivacyPolicyMacro( $this->writer, $this->currentSpace, $this->dataLookup, $this->placeholderManager ),
			new WelcomeMessageMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new BgcolorMacro(),
			new CenterMacro(),
			new ClickableMacro(),
			new ColgroupMacro(),
			new DivMacro(),
			new HighlightMacro(),
			new HtmlcommentMacro( $this->placeholderManager ),
			new LiMacro(),
			new OlMacro(),
			new PMacro(),
			new ChangeHistoryMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new SearchBoxMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new PageTreeSearchMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new IframeMacro( $this->writer, $this->currentSpace, $this->placeholderManager ),
			new FancyBulletsMacro(),
			new StyleMacro( $this->placeholderManager, $this->writer, $this->currentSpace ),
			new PreMacro( $this->placeholderManager ),
			new SpanMacro(),
			new StrikeMacro(),
			new TableMacro(),
			new TbodyMacro(),
			new TdMacro(),
			new ThMacro(),
			new TheadMacro(),
			new TrMacro(),
			new UlMacro(),
			new JiraMacro(
				$this->writer,
				$this->currentSpace,
				$this->placeholderManager
			),
			new MarkdownMacro( $this->placeholderManager ),
			new ViewFileMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new OfficeViewfileMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new ViewDocMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new ViewXlsMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new ViewPptMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new ViewPdfMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new MultimediaMacro(
				$this->writer,
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new WidgetMacro( $this->placeholderManager ),
			new PreservePStyleTag(
				$this->placeholderManager
			),
			new TableFilterMacro( $this->writer, $this->currentSpace ),
			new LocalTabMacro(),
			new LocalTabGroupMacro(
				$this->placeholderManager
			),
			new LoremIpsumMacro( $this->writer, $this->currentSpace ),
			new CreateFromTemplateMacro(
				$this->writer,
				$this->dataLookup,
				$this->placeholderManager,
				$this->currentSpace
			),
			new LivesearchMacro( $this->writer, $this->currentSpace ),
			// Must run before TableChartMacro, as they are used as its data source
			new CsvTableMacro(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new JsonFromTableMacro(
				$this->dataLookup,
				$this->currentSpace,
				$this->confluencePageTitle,
				$this->migrationConfig
			),
			new ChartMacro( $this->placeholderManager ),
			new TableChartMacro( $this->placeholderManager ),
			new AcAdfExtensionGeneric( $this->placeholderManager ),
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
			new AddDisplayTitle( $this->confluencePageTitle, $this->wikiPageTitle ),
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
	protected function getBodyContentIdFromFilename(): int {
		// e.g. "67856345.mraw"
		$filename = $this->rawFile->getFilename();
		$filenameParts = explode( '.', $filename, 2 );
		return (int)$filenameParts[0];
	}

	/**
	 *
	 * @return int
	 */
	protected function getBodyContentIdFromPageTemplateFilename(): int {
		// e.g. "pt_67856345.mraw"
		$filename = $this->rawFile->getFilename();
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
		$source = $this->preprocessHTMLSource( $this->rawFile );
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
		$hasParseError = false;
		foreach ( $errors as $error ) {
			if ( $error->level >= LIBXML_ERR_ERROR ) {
				$hasParseError = true;
				break;
			}
		}
		if ( $validXML === false || $hasParseError ) {
			throw new Exception( 'Unconvertable' );
		}

		$this->preprocessDomSource( $dom );

		$preprocessedPathname = str_replace( '.mraw', '.mprep', $this->rawFile->getPathname() );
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
			'pageId' => $this->pageId,
			'wikiPageTitle' => $this->wikiPageTitle,
			'confluencePageTitle' => $this->confluencePageTitle,
			'currentSpace' => $this->currentSpace,
			'contentType' => $this->contentType,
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
		if ( $this->contentType === 'page' ) {
			$row = $this->workspaceDB->getPageMetaByPageId( $this->pageId );
		} elseif ( $this->contentType === 'blogPost' ) {
			$row = $this->workspaceDB->getBlogPostMetaByPageId( $this->pageId );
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
			new EscapeWikiMarkup( $this->placeholderManager ),
			new ProtectBareUrls( $this->placeholderManager ),
			new SanitizeLinkContent(),
			new HoistMacroFromHeading(),
			new Table()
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

		if ( $this->contentType !== 'spaceDescription' && $this->contentType !== 'pageTemplate' ) {
			$this->wikiText .= $this->addAdditionalAttachments();
		}

		// If toc-macro is not explicitly used set __NOTOC__
		if (
			$this->tocMacroUsage->getStatus() === false
			&& $this->contentType !== 'spaceDescription'
			&& $this->contentType !== 'pageTemplate'
		) {
			$this->wikiText .= "\n__NOTOC__\n";
		}

		$this->wikiText .= "\n <!-- From bodyContent {$this->rawFile->getBasename()} -->";
	}

	/**
	 * @return string
	 */
	protected function addAdditionalAttachments(): string {
		$wikiText = '';

		$linkProcessor = new AttachmentLink(
			$this->dataLookup,
			$this->currentSpace,
			$this->confluencePageTitle,
			$this->migrationConfig
		);

		$pageAttachments = $this->dataLookup->getPageAttachmentsForPageId( $this->pageId );
		if ( !empty( $pageAttachments ) ) {
			$mediaExludeList = $this->buildMediaExcludeList( $this->wikiText );
			if ( $this->coverFile !== null ) {
				$mediaExludeList[] = $this->coverFile;
			}

			$historicalBodies = implode( "\n", $this->dataLookup->getPagesHistoricalBodiesForPageId( $this->pageId ) );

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
			if ( str_starts_with( $this->rawFile->getFilename(), 'pt_' ) ) {
				$this->writer->addInvalidPageTemplateContent(
					$bodyContentId,
					InvalidContentCategories::REASON_BODY_TOO_LONG
				);
			} elseif (
				in_array( $this->contentType, [ 'page', 'blogPost' ], true )
				&& $this->pageId !== null
				&& $this->workspaceDB->isRootContentNonCurrent( $this->contentType, $this->pageId )
			) {
				// Drafts and trashed content are never composed, so they must not show up as invalid
				return;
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
		$titleReason = match ( $this->contentType ) {
			'page' => $this->pageId !== null
				? $this->dataLookup->getInvalidPageWikiTitleReason( $this->pageId )
				: null,
			'blogPost' => $this->pageId !== null
				? $this->dataLookup->getInvalidBlogPostWikiTitleReason( $this->pageId )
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
