<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\MacroChainTest;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\DataWriter\IConverterDataWriter;
use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\AddDisplayTitle;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixEmptyListItemWrapper;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixLineBreakInHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTable;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTemplate;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixTableCellValign;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\NestedHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveMultipleLinebreaks;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RestoreExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\HoistMacroFromHeading;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\SanitizeLinkContent;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\Table;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\HtmlCommentMarkerResolver;
use HalloWelt\MigrateConfluence\Utility\PlaceholderManager;
use PHPUnit\Framework\TestCase;

abstract class MacroChainTestBase extends TestCase {

	/** @var DBConversionDataLookup */
	protected DBConversionDataLookup $dataLookup;

	/** @var PlaceholderManager */
	protected PlaceholderManager $placeholderManager;

	protected PlaceholderManager $verbatimPlaceholderManager;

	/**
	 * @return IConverterDataWriter
	 */
	protected function createConverterDataWriter(): IConverterDataWriter {
		return $this->createMock( IConverterDataWriter::class );
	}

	protected function setUp(): void {
		$workspaceDb = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$this->dataLookup = new DBConversionDataLookup( $workspaceDb );
		$this->placeholderManager = new PlaceholderManager();
		$this->verbatimPlaceholderManager = new PlaceholderManager( 'verbatim' );
	}

	/**
	 * @param IProcessor|IProcessor[] $processor one processor, or several to run in sequence
	 * @param string $inputXml
	 * @return string
	 */
	protected function runChainWithProcessor( $processor, string $inputXml ): string {
		$inputXml = ltrim( $inputXml );
		$dom = new DOMDocument();
		$dom->loadXML( $inputXml );

		$preprocessors = [
			new SanitizeLinkContent(),
			new HoistMacroFromHeading(),
			new Table(),
		];
		foreach ( $preprocessors as $preprocessor ) {
			$preprocessor->preprocess( $dom );
		}

		foreach ( is_array( $processor ) ? $processor : [ $processor ] as $singleProcessor ) {
			$singleProcessor->process( $dom );
		}

		$this->runUnhandledMacroProcessor( $dom );

		$wikiText = $this->runPandoc( $dom->saveHTML() );
		$wikiText = $this->placeholderManager->replacePlaceholders( $wikiText );

		$postprocessors = [
			new RestoreExcerptIncludeMacro( $this->dataLookup ),
			new FixLineBreakInHeadings(),
			new NestedHeadings(),
			new FixEmptyListItemWrapper(),
			new FixMultilineTemplate(),
			new EscapePipesInTemplateBody(),
			new FixTableCellValign(),
			new FixMultilineTable(),
			new RemoveMultipleLinebreaks(),
			new AddDisplayTitle(
				ConversionContextTestFactory::fromProcessorArguments( 'SomeConfluenceTitle', 'SomePage' )
			),
		];
		foreach ( $postprocessors as $postprocessor ) {
			$wikiText = $postprocessor->postprocess( $wikiText );
		}

		$wikiText = $this->placeholderManager->replacePlaceholders( $wikiText );

		$wikiText = $this->applyConfluenceFinalReplacements( $wikiText );

		return $this->verbatimPlaceholderManager->replacePlaceholders( $wikiText );
	}

	/**
	 * Mirrors ConfluenceConverter::postprocessWikiText() replacement steps.
	 *
	 * @param string $wikiText
	 * @return string
	 */
	protected function applyConfluenceFinalReplacements( string $wikiText ): string {
		$wikiText = str_replace( "\r", '', $wikiText );
		$wikiText = str_replace( '###BREAK###', "\n", $wikiText );
		$wikiText = HtmlCommentMarkerResolver::resolve( $wikiText );
		$wikiText = str_replace( "\n {{", "\n{{", $wikiText );
		$wikiText = str_replace( "\n }}", "\n}}", $wikiText );
		$parts = preg_split(
			'#(<(markdown|syntaxhighlight|pre|nowiki)\b[^>]*>.*?</\\2>)#s',
			$wikiText,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		$wikiText = '';
		foreach ( $parts as $i => $part ) {
			$wikiText .= match ( $i % 3 ) {
				0 => str_replace( "\n- ", "\n* ", $part ),
				1 => $part,
				default => ''
			};
		}
		$wikiText = str_replace( ' preserve-attr-data-', ' data-', $wikiText );

		$wikiText = preg_replace_callback(
			[
				"#&lt;img(.*?)/&gt;#s"
			],
			static function ( $matches ) {
				return html_entity_decode( $matches[0] );
			},
			$wikiText
		);

		return $wikiText;
	}

	/**
	 * @param string $html
	 * @return string
	 */
	protected function runPandoc( string $html ): string {
		$descriptors = [
			0 => [ 'pipe', 'r' ],
			1 => [ 'pipe', 'w' ],
			2 => [ 'pipe', 'w' ],
		];

		$command = [ 'pandoc', '-f', 'html', '-t', 'mediawiki' ];
		// phpcs:ignore MediaWiki.Usage.ForbiddenFunctions.proc_open
		$proc = proc_open( $command, $descriptors, $pipes );
		$this->assertIsResource( $proc, 'Failed to start pandoc process.' );

		fwrite( $pipes[0], $html );
		fclose( $pipes[0] );

		$output = stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );

		$errorOutput = stream_get_contents( $pipes[2] );
		fclose( $pipes[2] );

		$exitCode = proc_close( $proc );
		$this->assertSame(
			0,
			$exitCode,
			'pandoc conversion failed. ' . trim( (string)$errorOutput )
		);

		return (string)$output;
	}

	/**
	 * @param DOMDocument $dom
	 * @return void
	 */
	protected function runUnhandledMacroProcessor( DOMDocument $dom ): void {
	}
}
