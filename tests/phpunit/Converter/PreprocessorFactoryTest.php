<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Converter\IDomPreprocessor;
use HalloWelt\MigrateConfluence\Converter\IHtmlPreprocessor;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\EscapeWikiMarkup;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\HoistMacroFromHeading;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\ProtectBareUrls;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\SanitizeLinkContent;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\DOM\Table;
use HalloWelt\MigrateConfluence\Converter\Preprocessor\HTML\CDATAClosingFixer;
use HalloWelt\MigrateConfluence\Converter\PreprocessorFactory;
use PHPUnit\Framework\TestCase;

class PreprocessorFactoryTest extends TestCase {

	/**
	 * Discovers HTML preprocessors in their established order.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\PreprocessorFactory::getHtmlPreprocessors
	 */
	public function testReturnsCommonHtmlPreprocessors(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$preprocessors = ( new PreprocessorFactory() )->getHtmlPreprocessors( $context );

		$this->assertSame( [ CDATAClosingFixer::class ], array_map( 'get_class', $preprocessors ) );
		$this->assertContainsOnlyInstancesOf( IHtmlPreprocessor::class, $preprocessors );
	}

	/**
	 * Discovers DOM preprocessors in their established order.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\PreprocessorFactory::getDomPreprocessors
	 */
	public function testReturnsCommonDomPreprocessorsInOrder(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$preprocessors = ( new PreprocessorFactory() )->getDomPreprocessors( $context );

		$this->assertSame(
			[
				EscapeWikiMarkup::class,
				ProtectBareUrls::class,
				SanitizeLinkContent::class,
				HoistMacroFromHeading::class,
				Table::class,
			],
			array_map( 'get_class', $preprocessors )
		);
		$this->assertContainsOnlyInstancesOf( IDomPreprocessor::class, $preprocessors );
	}
}
