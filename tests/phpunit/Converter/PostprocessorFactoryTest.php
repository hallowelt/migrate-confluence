<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Converter\IPostprocessor;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\AddDisplayTitle;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\EscapePipesInTemplateBody;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixEmptyListItemWrapper;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixLineBreakInHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTable;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixMultilineTemplate;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\FixTableCellValign;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\NestedHeadings;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveEmptyTextFormatting;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RemoveMultipleLinebreaks;
use HalloWelt\MigrateConfluence\Converter\Postprocessor\RestoreExcerptIncludeMacro;
use HalloWelt\MigrateConfluence\Converter\PostprocessorFactory;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use PHPUnit\Framework\TestCase;

class PostprocessorFactoryTest extends TestCase {

	/**
	 * Discovers postprocessors in their established order and excludes manually invoked processors.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\PostprocessorFactory::getPostprocessors
	 */
	public function testReturnsCommonPostprocessorsInOrder(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$dataLookup = $this->createMock( DBConversionDataLookup::class );
		$postprocessors = ( new PostprocessorFactory() )->getPostprocessors( $context, $dataLookup );

		$this->assertSame(
			[
				RestoreExcerptIncludeMacro::class,
				FixLineBreakInHeadings::class,
				NestedHeadings::class,
				FixEmptyListItemWrapper::class,
				FixMultilineTemplate::class,
				EscapePipesInTemplateBody::class,
				FixTableCellValign::class,
				FixMultilineTable::class,
				RemoveEmptyTextFormatting::class,
				RemoveMultipleLinebreaks::class,
				AddDisplayTitle::class,
			],
			array_map( 'get_class', $postprocessors )
		);
		$this->assertContainsOnlyInstancesOf( IPostprocessor::class, $postprocessors );
	}
}
