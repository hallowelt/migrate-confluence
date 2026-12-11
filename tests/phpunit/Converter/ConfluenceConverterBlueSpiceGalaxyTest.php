<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Code;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory\BlueSpiceGalaxyProcessorFactory;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ConfluenceConverterBlueSpiceGalaxyTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy::matchesProfile
	 */
	public function testMatchesProfileOnlyForBlueSpiceGalaxy(): void {
		$converter = new ConfluenceConverterBlueSpiceGalaxy(
			[ 'config' => [ 'profile' => 'bluespice-galaxy' ] ], $this->createMock( Workspace::class )
		);
		$this->assertTrue( $converter->matchesProfile() );

		$otherProfile = new ConfluenceConverterBlueSpiceGalaxy(
			[ 'config' => [ 'profile' => 'mediawiki' ] ], $this->createMock( Workspace::class )
		);
		$this->assertFalse( $otherProfile->matchesProfile() );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterBlueSpiceGalaxy::createProcessorFactory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForMacro
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProfileMacroProcessors
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory\BlueSpiceGalaxyProcessorFactory::getProfileMacroProcessorDirectory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForAC
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProfileAcProcessorDirectory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForHTML
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProfileHtmlProcessorDirectory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory\BlueSpiceGalaxyProcessorFactory::getProfileAcProcessorDirectory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory\BlueSpiceGalaxyProcessorFactory::getProfileHtmlProcessorDirectory
	 */
	public function testProfileFactoryAddsAndOverridesMacroProcessors(): void {
		$converter = new ConfluenceConverterBlueSpiceGalaxy( [], $this->createMock( Workspace::class ) );
		$factory = ( new ReflectionMethod( $converter, 'createProcessorFactory' ) )->invoke( $converter );
		$this->assertInstanceOf( BlueSpiceGalaxyProcessorFactory::class, $factory );
		$context = ConversionContextTestFactory::fromProcessorArguments( 1 );
		$processors = $factory->getProcessorsForMacro( $context );

		$expectedProfileProcessors = [
			'children' => \HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\ChildrenMacro::class,
			'excerpt' => \HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\ExcerptMacro::class,
			'excerpt-include' =>
				\HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\ExcerptIncludeMacro::class,
			'panel' => \HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\PanelMacro::class,
			'recently-updated' =>
				\HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\RecentlyUpdatedMacro::class,
			'space-details' =>
				\HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\SpaceDetailsMacro::class,
			'status' => \HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\StatusMacro::class,
			'table-excerpt' =>
				\HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TableExcerptMacro::class,
			'table-excerpt-include' =>
				\HalloWelt\MigrateConfluence\Converter\Processor\BlueSpiceGalaxy\Macro\TableExcerptIncludeMacro::class,
		];
		$actualProfileProcessors = [];
		foreach ( $expectedProfileProcessors as $macroName => $expectedClass ) {
			$this->assertArrayHasKey( $macroName, $processors );
			$actualProfileProcessors[$macroName] = get_class( $processors[$macroName] );
		}

		$this->assertSame( $expectedProfileProcessors, $actualProfileProcessors );
		$this->assertInstanceOf( Code::class, $processors['code'] );

		$commonFactory = new ProcessorFactory();
		$this->assertSame(
			array_map( 'get_class', $commonFactory->getProcessorsForAC( $context ) ),
			array_map( 'get_class', $factory->getProcessorsForAC( $context ) )
		);
		$this->assertSame(
			array_map( 'get_class', $commonFactory->getProcessorsForHTML( $context ) ),
			array_map( 'get_class', $factory->getProcessorsForHTML( $context ) )
		);
	}
}
