<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MigrateConfluence\Converter\IProcessor;
use HalloWelt\MigrateConfluence\Converter\ISkipAutoloadProcessor;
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
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ConfluenceLink;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\ImgHtml;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\PreservePStyleTag;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\HTML\PreserveTimeTag;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Align;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Code;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\CreateFromTemplateMacro;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\TaskList;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class ProcessorFactoryTest extends TestCase {

	/**
	 * Creates common macro processors by name and excludes processors reserved for manual execution.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForMacro
	 */
	public function testReturnsCommonMacroClassesKeyedByName(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$processors = ( new ProcessorFactory() )->getProcessorsForMacro( $context );

		$this->assertInstanceOf( Code::class, $processors['code'] );
		$this->assertInstanceOf( Align::class, $processors['align'] );
		$this->assertInstanceOf( CreateFromTemplateMacro::class, $processors['create-from-template'] );
		$this->assertArrayNotHasKey( 'task-list', $processors );
		$this->assertInstanceOf( ISkipAutoloadProcessor::class, new TaskList() );
		foreach ( $processors as $macroName => $processor ) {
			$this->assertInstanceOf( IProcessor::class, $processor );
			$this->assertSame(
				$macroName,
				( new ReflectionClass( get_class( $processor ) ) )->getConstant( 'MACRO_NAME' )
			);
		}
	}

	/**
	 * Discovers full-document HTML preservation processors independently of macro names.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForHTML
	 */
	public function testReturnsCommonHTMLProcessors(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$processors = ( new ProcessorFactory() )->getProcessorsForHTML( $context );

		$this->assertSame(
			[ ConfluenceLink::class, PreservePStyleTag::class, PreserveTimeTag::class ],
			array_map( 'get_class', $processors )
		);
		$this->assertInstanceOf(
			ISkipAutoloadProcessor::class,
			new ImgHtml( $context )
		);
	}

	/**
	 * Discovers AC processors in their established order and skips manually placed processors.
	 *
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForAC
	 */
	public function testReturnsCommonACProcessorsInOrder(): void {
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$processors = ( new ProcessorFactory() )->getProcessorsForAC( $context );

		$this->assertSame(
			[
				Layout::class,
				LayoutSection::class,
				LayoutCell::class,
				Placeholder::class,
				Emoticon::class,
				Image::class,
				AttachmentLink::class,
				AnchorLink::class,
				PageLink::class,
				UserLink::class,
			],
			array_map( 'get_class', $processors )
		);
		$this->assertInstanceOf( ISkipAutoloadProcessor::class, new InlineCommentMarker( $context ) );
		$this->assertInstanceOf( ISkipAutoloadProcessor::class, new AdfExtensionGeneric( $context ) );
	}

}
