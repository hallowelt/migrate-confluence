<?php

namespace HalloWelt\MigrateConfluence\Tests\Composer\Processor;

use HalloWelt\MediaWiki\Lib\MediaWikiXML\Builder;
use HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\Output;

/**
 * @covers \HalloWelt\MigrateConfluence\Composer\Processor\ProcessorBase::addRevision
 */
class ProcessorBaseTest extends TestCase {

	/**
	 * @return array{0: string, 1: string} Model and format of the single revision
	 */
	private function modelAndFormat( string $title, bool $guess, string $model = '' ): array {
		$builder = new Builder();
		$processor = new class( $builder, $this->createMock( Output::class ), '', new MigrationConfig( [] ) )
			extends ProcessorBase {
			public bool $guess = false;

			public function add( string $title, string $model ): void {
				$this->guessModelFromTitle = $this->guess;
				$this->addRevision( $title, 'text', '', '', $model );
			}

			public function execute(): void {
			}
		};
		$processor->guess = $guess;
		$processor->add( $title, $model );

		$builder->buildAndSave( $path = tempnam( dirname( __DIR__, 4 ) . '/.tmp', 'pb' ) );
		$xml = simplexml_load_file( $path );
		unlink( $path );

		return [ (string)$xml->page->revision->model, (string)$xml->page->revision->format ];
	}

	public function testExtensionInTitleDoesNotChangeModel(): void {
		$this->assertSame( [ 'wikitext', 'text/x-wiki' ], $this->modelAndFormat( 'Page.json', false ) );
		$this->assertSame( [ 'wikitext', 'text/x-wiki' ], $this->modelAndFormat( 'Template:X.css', false ) );
		$this->assertSame( [ 'wikitext', 'text/x-wiki' ], $this->modelAndFormat( 'Blog:S/a.js', false ) );
	}

	public function testExplicitModelKeepsDefaultFormat(): void {
		$this->assertSame(
			[ 'blog_post', 'text/x-wiki' ], $this->modelAndFormat( 'Blog:S/post.json', false, 'blog_post' )
		);
	}

	public function testOptInGuessesFromExtension(): void {
		$this->assertSame(
			[ 'sanitized-css', 'text/css' ], $this->modelAndFormat( 'Template:Folder/Style.css', true )
		);
	}
}
