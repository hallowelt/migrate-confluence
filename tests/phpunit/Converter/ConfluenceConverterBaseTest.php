<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use DOMDocument;
use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy;
use HalloWelt\MigrateConfluence\Converter\ConversionContext;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TaskList;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\TocMacroUsage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

class ConfluenceConverterBaseTest extends TestCase {

	/**
	 * Passes the destination path to the configured data writer.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::setDestinationPath
	 */
	public function testDestinationPathIsPassedToDataWriter(): void {
		$converter = $this->newConverter();
		$writer = $this->createMock( IConverterDataWriter::class );
		$writer->expects( $this->once() )
			->method( 'setDestinationPath' )
			->with( '.tmp/converter-destination' );

		$converter->setDataWriter( $writer );
		$converter->setDestinationPath( '.tmp/converter-destination' );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::addFolderTemplateIfApplicable
	 */
	public function testAddsFolderTemplateToEmptyFolderPage(): void {
		$database = ( new WorkspaceDbMock() )->createEmpty();
		$database->addPage(
			1, 1, 'Folder', 'folder', 'Folder', 'current', '', '', '1', -1, -1, [], [], [ 'isFolder' => true ], []
		);

		$converter = $this->newConverter();
		$writer = $this->createMock( IConverterDataWriter::class );
		$writer->expects( $this->once() )
			->method( 'registerDefaultPage' )
			->with( 1, 'Folder' );
		$this->setConversionContext(
			$converter,
			new DBConversionDataLookup( $database ),
			$writer,
			1,
			1,
			'Folder',
			'page'
		);
		$this->setProperty( $converter, 'wikiText', '' );

		( new ReflectionMethod( ConfluenceConverterBase::class, 'addFolderTemplateIfApplicable' ) )
			->invoke( $converter );

		$this->assertSame( '{{Folder}}', $this->getProperty( $converter, 'wikiText' ) );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::addCoverBannerIfApplicable
	 * @dataProvider provideCoverBanners
	 */
	public function testAddsCoverBanner(
		string $contentType, ?string $coverJson, bool $withAttachment, string $expected, bool $registers
	): void {
		$database = ( new WorkspaceDbMock() )->createEmpty();
		$isBlogPost = $contentType === 'blogPost';
		$collection = [];
		if ( $coverJson !== null ) {
			$database->addContentProperty( 10, 'coverPicture', 'x', [ 'stringValue' => $coverJson ] );
			$collection = [ 'contentProperties' => [ 10 ] ];
		}
		if ( $isBlogPost ) {
			$database->addBlogPost( 1, 1, 'Post', 'post', 'Post', 'current', '', '', '1', -1, [], [], [], $collection );
		} else {
			$database->addPage(
				1, 1, 'Page', 'page', 'Page', 'current', '', '', '1', -1, -1, [], [], [], $collection
			);
		}
		if ( $withAttachment ) {
			$database->addContentProperty( 11, 'FILESTORE_ID', 'x', [ 'stringValue' => 'abc-123' ] );
			$database->addAttachment(
				5, 1, 'Cover pic.png', 'png', 1, 'current', '1', '', '', -1, '', [], [],
				[ 'contentProperties' => [ 11 ] ]
			);
			if ( $isBlogPost ) {
				$database->addBlogPostAttachment( 5, 1, 'Cover pic.png', 'Post-Cover_pic.png' );
			} else {
				$database->addPageAttachment( 5, 1, 'Cover pic.png', 'Page-Cover_pic.png' );
			}
		}

		$converter = $this->newConverter();
		$writer = $this->createMock( IConverterDataWriter::class );
		$writer->expects( $registers ? $this->once() : $this->never() )
			->method( 'registerDefaultPage' )
			->with( 1, 'Banner', 'Widget' );
		$this->setConversionContext(
			$converter,
			new DBConversionDataLookup( $database ),
			$writer,
			1,
			1,
			'Page',
			$contentType
		);
		$this->setProperty( $converter, 'wikiText', 'Body' );

		( new ReflectionMethod( ConfluenceConverterBase::class, 'addCoverBannerIfApplicable' ) )
			->invoke( $converter );

		$this->assertSame( $expected, $this->getProperty( $converter, 'wikiText' ) );
	}

	public static function provideCoverBanners(): array {
		// The export double-escapes the JSON string
		$attachment = '{\\"id\\":\\"abc-123\\",\\"position\\":50}';
		$external = '{\\"id\\":\\"https:\\/\\/example.org\\/a.jpg?x=1&y=2\\",\\"position\\":0.5}';
		return [
			'attachment' => [
				'page', $attachment, true,
				"{{#widget:Banner|url={{filepath:Page-Cover_pic.png}}|position=50}}\nBody", true
			],
			'external URL' => [
				'page', $external, false,
				"{{#widget:Banner|url=https://example.org/a.jpg?x=1&y=2|position=0.5}}\nBody", true
			],
			'no cover' => [ 'page', null, false, 'Body', false ],
			'missing attachment' => [ 'page', $attachment, false, "Body\n[[Category:Broken_banner]]", false ],
			'blog post' => [
				'blogPost', $attachment, true,
				"{{#widget:Banner|url={{filepath:Post-Cover_pic.png}}|position=50}}\nBody", true
			],
			'comment is ignored' => [ 'comment', $attachment, true, 'Body', false ],
		];
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::addAdditionalAttachments
	 */
	public function testAttachmentsListSkipsFilesOnlyUsedInHistoricalVersions(): void {
		$database = ( new WorkspaceDbMock() )->createEmpty();
		$database->addPage( 1, 1, 'Page', 'page', 'Page', 'current', '', '', '2', -1, -1, [ 10 ], [], [], [] );
		$database->addPage( 2, 1, 'Page', 'page', 'Page', 'historical', '', '', '1', 1, -1, [ 20 ], [], [], [] );
		$database->addBodyContentBody( 10, '<ri:attachment ri:filename="new.png" />' );
		$database->addBodyContentBody( 20, '<ri:attachment ri:filename="old &amp; gone.png" />' );
		$database->addPageAttachment( 100, 1, 'old & gone.png', 'Old_gone.png' );
		$database->addPageAttachment( 101, 1, 'unused.png', 'Unused.png' );

		$converter = $this->newConverter();
		$this->initMinimalPropertiesForProcessors( $converter );
		$this->setConversionContext(
			$converter,
			new DBConversionDataLookup( $database ),
			$this->getProperty( $converter, 'writer' ),
			1,
			1,
			'Page',
			'page',
			$this->getProperty( $converter, 'tocMacroUsage' )
		);
		$this->setProperty( $converter, 'wikiText', '' );

		$wikiText = ( new ReflectionMethod( ConfluenceConverterBase::class, 'addAdditionalAttachments' ) )
			->invoke( $converter );

		$this->assertStringContainsString( 'Unused.png', $wikiText );
		$this->assertStringNotContainsString( 'Old_gone.png', $wikiText );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::addAdditionalAttachments
	 */
	public function testCoverFileIsNotListedAsAdditionalAttachment(): void {
		$database = ( new WorkspaceDbMock() )->createEmpty();
		$database->addPage( 1, 1, 'Page', 'page', 'Page', 'current', '', '', '1', -1, -1, [], [], [], [] );
		$database->addPageAttachment( 5, 1, 'Cover pic.png', 'Page-Cover_pic.png' );
		$database->addPageAttachment( 6, 1, 'Other.png', 'Page-Other.png' );

		$converter = $this->newConverter();
		$this->setConversionContext(
			$converter,
			new DBConversionDataLookup( $database ),
			$this->createMock( IConverterDataWriter::class ),
			1,
			1,
			'Page',
			'page'
		);
		$this->setProperty( $converter, 'wikiText', 'Body' );
		$this->setProperty( $converter, 'coverFile', 'Page-Cover_pic.png' );

		$wikiText = ( new ReflectionMethod( ConfluenceConverterBase::class, 'addAdditionalAttachments' ) )
			->invoke( $converter );

		$this->assertStringContainsString( '[[Media:Page-Other.png]]', $wikiText );
		$this->assertStringNotContainsString( 'Cover_pic', $wikiText );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::matchesProfile
	 */
	public function testMatchesProfileIsFalseForBaseClass(): void {
		$converter = $this->newConverter( [ 'config' => [ 'profile' => 'mediawiki' ] ] );

		$this->assertFalse( $converter->matchesProfile() );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::processMacroNodesRecursively
	 */
	public function testMacroProcessorsRunChildFirstAndHandleEveryOccurrence(): void {
		$converter = $this->newConverter();
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="urn:ac">'
			. '<ac:structured-macro ac:name="outer"><ac:rich-text-body>'
			. '<ac:structured-macro ac:name="inner"/>'
			. '</ac:rich-text-body></ac:structured-macro>'
			. '<ac:structured-macro ac:name="inner"/>'
			. '</root>'
		);
		$state = (object)[ 'calls' => [], 'outerSawConvertedChild' => false ];
		$processors = [];
		foreach ( [ 'inner', 'outer' ] as $macroName ) {
			$processors[$macroName] = new class ( $macroName, $state ) implements IProcessor {
				public function __construct( private string $macroName, private object $state ) {
				}

				public function process( DOMDocument $dom ): void {
					$macros = [];
					foreach ( $dom->getElementsByTagName( 'structured-macro' ) as $macro ) {
						if ( $macro->getAttribute( 'ac:name' ) === $this->macroName ) {
							$macros[] = $macro;
						}
					}

					foreach ( $macros as $macro ) {
						$this->state->calls[] = $this->macroName;
						$replacementName = 'converted-' . $this->macroName;
						$replacement = $dom->createElement( $replacementName );
						if ( $this->macroName === 'outer' ) {
							$this->state->outerSawConvertedChild =
								$macro->getElementsByTagName( 'converted-inner' )->length > 0;
						}
						while ( $macro->firstChild !== null ) {
							$replacement->appendChild( $macro->firstChild );
						}
						$macro->parentNode->replaceChild( $replacement, $macro );
					}
				}
			};
		}

		( new ReflectionMethod( ConfluenceConverterBase::class, 'processMacroNodesRecursively' ) )
			->invoke( $converter, $dom, $processors );

		$this->assertSame( [ 'inner', 'outer', 'inner' ], $state->calls );
		$this->assertTrue( $state->outerSawConvertedChild );
		$this->assertSame( 1, $dom->getElementsByTagName( 'converted-outer' )->length );
		$this->assertSame( 2, $dom->getElementsByTagName( 'converted-inner' )->length );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::runMacroProcessors
	 */
	public function testRecursiveConversionHandlesLegacyAndStructuredMacros(): void {
		$converter = $this->newConverter();
		$this->initMinimalPropertiesForProcessors( $converter );
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="urn:ac">'
			. '<ac:macro ac:name="align"><ac:rich-text-body>Outer'
			. '<ac:macro ac:name="align"><ac:rich-text-body>Inner</ac:rich-text-body></ac:macro>'
			. '</ac:rich-text-body></ac:macro>'
			. '<ac:macro ac:name="align"><ac:rich-text-body>Sibling</ac:rich-text-body></ac:macro>'
			. '<ac:structured-macro ac:name="center"><ac:rich-text-body>Structured'
			. '<ac:macro ac:name="center"><ac:rich-text-body>Legacy</ac:rich-text-body></ac:macro>'
			. '</ac:rich-text-body></ac:structured-macro>'
			. '<ac:macro ac:name="center"><ac:rich-text-body>Last</ac:rich-text-body></ac:macro>'
			. '<ac:macro ac:name="align"><ac:rich-text-body>'
			. '<ac:structured-macro ac:name="align"><ac:rich-text-body>Unhandled</ac:rich-text-body>'
			. '</ac:structured-macro></ac:rich-text-body></ac:macro>'
			. '</root>'
		);

		( new ReflectionMethod( ConfluenceConverterBase::class, 'runMacroProcessors' ) )->invoke( $converter, $dom );

		$this->assertXmlStringEqualsXmlString(
			'<root xmlns:ac="urn:ac">'
			. '<div class="ac-macro-align">Outer<div class="ac-macro-align">Inner</div></div>'
			. '<div class="ac-macro-align">Sibling</div>'
			. '<div style="text-align: center;">Structured<div style="text-align: center;">Legacy</div></div>'
			. '<div style="text-align: center;">Last</div>'
			. '<div class="ac-macro-align"><ac:structured-macro ac:name="align">'
			. '<ac:rich-text-body>Unhandled</ac:rich-text-body></ac:structured-macro></div>'
			. '</root>',
			$dom->saveXML()
		);
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::runMacroProcessors
	 */
	public function testRecursiveExcerptsHaveUniquePageScopedNames(): void {
		$converter = new ConfluenceConverterBlueSpiceGalaxy( [], $this->createMock( Workspace::class ) );
		$this->initMinimalPropertiesForProcessors( $converter );
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="urn:ac">'
			. '<ac:structured-macro ac:name="excerpt"><ac:rich-text-body>'
			. '<ac:structured-macro ac:name="excerpt"><ac:rich-text-body>Inner</ac:rich-text-body>'
			. '</ac:structured-macro></ac:rich-text-body></ac:structured-macro>'
			. '<ac:structured-macro ac:name="table-excerpt"><ac:rich-text-body>Table</ac:rich-text-body>'
			. '</ac:structured-macro>'
			. '<ac:structured-macro ac:name="excerpt"><ac:parameter ac:name="name">excerpt-0</ac:parameter>'
			. '<ac:rich-text-body>Named</ac:rich-text-body></ac:structured-macro>'
			. '</root>'
		);

		$context = $this->getProperty( $converter, 'conversionContext' );
		$context->prepareExcerptNames( $dom );
		( new ReflectionMethod( ConfluenceConverterBase::class, 'runMacroProcessors' ) )->invoke( $converter, $dom );
		$placeholderManager = $this->getProperty( $converter, 'placeholderManager' );
		$output = $placeholderManager->replacePlaceholders( $dom->saveXML() );
		$this->assertStringContainsString(
			'<excerpt-block name="excerpt-1"><excerpt-block name="excerpt-2">Inner</excerpt-block></excerpt-block>',
			$output
		);
		$this->assertStringContainsString( '<excerpt-block name="excerpt-3">Table</excerpt-block>', $output );
		$this->assertStringContainsString( '<excerpt-block name="excerpt-0">Named</excerpt-block>', $output );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::runMacroProcessors
	 */
	public function testExcerptNamesSurviveTaskListCloning(): void {
		$converter = new ConfluenceConverterBlueSpiceGalaxy( [], $this->createMock( Workspace::class ) );
		$this->initMinimalPropertiesForProcessors( $converter );
		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="urn:ac" data-migrate-excerpt-id="existing">'
			. '<ac:task-list><ac:task><ac:task-status>incomplete</ac:task-status>'
			. '<ac:task-body><ac:structured-macro ac:name="excerpt">'
			. '<ac:rich-text-body>Task excerpt</ac:rich-text-body></ac:structured-macro></ac:task-body>'
			. '</ac:task></ac:task-list></root>'
		);
		$context = $this->getProperty( $converter, 'conversionContext' );
		$context->prepareExcerptNames( $dom );
		( new TaskList() )->process( $dom );
		( new ReflectionMethod( ConfluenceConverterBase::class, 'runMacroProcessors' ) )->invoke( $converter, $dom );

		$placeholderManager = $this->getProperty( $converter, 'placeholderManager' );
		$output = $placeholderManager->replacePlaceholders( $dom->saveXML() );
		$this->assertStringContainsString( '<excerpt-block name="excerpt-0">Task excerpt</excerpt-block>', $output );
		$this->assertStringContainsString( 'data-migrate-excerpt-id="existing"', $output );
		$this->assertStringNotContainsString( 'data-migrate-excerpt-id-1=', $output );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::runMacroProcessors
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBase::runHTMLProcessors
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForMacro
	 */
	public function testHTMLProcessorsRunAfterMacroConversion(): void {
		$macroProcessor = new class implements IProcessor {
			public const MACRO_NAME = 'fixture-time';

			public function process( DOMDocument $dom ): void {
				$macro = $dom->getElementsByTagName( 'structured-macro' )->item( 0 );
				$time = $dom->createElement( 'time', 'visible time' );
				$time->setAttribute( 'datetime', '2024-01-02T03:04:05Z' );
				$macro->parentNode->replaceChild( $time, $macro );
			}
		};

		$processorFactory = new class ( $macroProcessor ) extends ProcessorFactory {
			public function __construct( private IProcessor $macroProcessor ) {
			}

			protected function getProfileMacroProcessors( ConversionContext $context ): array {
				return [ $this->macroProcessor ];
			}
		};
		$converter = new class ( [], $this->createMock( Workspace::class ), $processorFactory )
			extends ConfluenceConverterBase {
			public function __construct(
				$config, Workspace $workspace, private ProcessorFactory $testProcessorFactory
			) {
				parent::__construct( $config, $workspace );
			}

			protected function createProcessorFactory(): ProcessorFactory {
				return $this->testProcessorFactory;
			}
		};
		$this->initMinimalPropertiesForProcessors( $converter );

		$dom = new DOMDocument();
		$dom->loadXML(
			'<root xmlns:ac="urn:ac"><ac:structured-macro ac:name="fixture-time"/></root>'
		);
		( new ReflectionMethod( ConfluenceConverterBase::class, 'runMacroProcessors' ) )->invoke( $converter, $dom );
		( new ReflectionMethod( ConfluenceConverterBase::class, 'runHTMLProcessors' ) )->invoke( $converter, $dom );

		$placeholderManager = $this->getProperty( $converter, 'placeholderManager' );
		$this->assertSame(
			'<datetime>2024-01-02T03:04:05Z</datetime> visible time',
			$placeholderManager->replacePlaceholders( $dom->textContent )
		);
	}

	/**
	 * ConfluenceConverterBase is abstract; use a minimal anonymous concrete subclass.
	 */
	private function newConverter( array $config = [] ): ConfluenceConverterBase {
		return new class ( $config, $this->createMock( Workspace::class ) ) extends ConfluenceConverterBase {
		};
	}

	/**
	 * Set properties required by processor-stage tests, which conversion initializes itself.
	 */
	private function initMinimalPropertiesForProcessors( ConfluenceConverterBase $converter ): void {
		$database = ( new WorkspaceDbMock() )->createEmpty();
		$this->setConversionContext(
			$converter,
			new DBConversionDataLookup( $database ),
			$this->createMock( IConverterDataWriter::class ),
			0,
			null,
			'Page',
			'page',
			new TocMacroUsage()
		);
	}

	private function setConversionContext(
		ConfluenceConverterBase $converter,
		DBConversionDataLookup $dataLookup,
		IConverterDataWriter $writer,
		?int $spaceId,
		?int $pageId,
		string $title,
		string $contentType,
		?TocMacroUsage $tocMacroUsage = null
	): void {
		$tocMacroUsage ??= new TocMacroUsage();
		$this->setProperty( $converter, 'dataLookup', $dataLookup );
		$this->setProperty( $converter, 'writer', $writer );
		$this->setProperty( $converter, 'tocMacroUsage', $tocMacroUsage );
		$this->setProperty(
			$converter,
			'conversionContext',
			ConversionContextTestFactory::fromProcessorArguments(
				$dataLookup,
				$writer,
				$this->getProperty( $converter, 'placeholderManager' ),
				$tocMacroUsage,
				$spaceId,
				$pageId,
				$title,
				$title,
				$contentType
			)
		);
	}

	private function setProperty( object $object, string $name, mixed $value ): void {
		$property = new ReflectionProperty( $object, $name );
		$property->setValue( $object, $value );
	}

	private function getProperty( object $object, string $name ): mixed {
		return ( new ReflectionProperty( $object, $name ) )->getValue( $object );
	}
}
