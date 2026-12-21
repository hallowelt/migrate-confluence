<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter;

use HalloWelt\MediaWiki\Lib\Migration\Workspace;
use HalloWelt\MigrateConfluence\Converter\ConfluenceConverterMediaWiki;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Code;
use HalloWelt\MigrateConfluence\Converter\ProcessorFactory\MediaWikiProcessorFactory;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ConfluenceConverterMediaWikiTest extends TestCase {

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterMediaWiki::matchesProfile
	 */
	public function testMatchesProfileOnlyForMediaWiki(): void {
		$converter = new ConfluenceConverterMediaWiki(
			[ 'config' => [ 'profile' => 'mediawiki' ] ], $this->createMock( Workspace::class )
		);
		$this->assertTrue( $converter->matchesProfile() );

		$otherProfile = new ConfluenceConverterMediaWiki(
			[ 'config' => [ 'profile' => 'bluespice-galaxy' ] ], $this->createMock( Workspace::class )
		);
		$this->assertFalse( $otherProfile->matchesProfile() );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\ConfluenceConverterMediaWiki::createProcessorFactory
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory::getProcessorsForMacro
	 * @covers \HalloWelt\MigrateConfluence\Converter\ProcessorFactory\MediaWikiProcessorFactory::getProfileMacroProcessors
	 */
	public function testProfileFactoryUsesCommonMacroProcessors(): void {
		$converter = new ConfluenceConverterMediaWiki( [], $this->createMock( Workspace::class ) );
		$factory = ( new ReflectionMethod( $converter, 'createProcessorFactory' ) )->invoke( $converter );
		$this->assertInstanceOf( MediaWikiProcessorFactory::class, $factory );
		$processors = $factory->getProcessorsForMacro( ConversionContextTestFactory::fromProcessorArguments( 1 ) );

		$expectedProcessors = [
			'children' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Children::class,
			'excerpt' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Excerpt::class,
			'excerpt-include' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\ExcerptInclude::class,
			'panel' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Panel::class,
			'recently-updated' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\RecentlyUpdated::class,
			'space-details' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\SpaceDetails::class,
			'status' => \HalloWelt\MigrateConfluence\Converter\Processor\Common\Macro\Status::class,
		];
		$actualProcessors = [];
		foreach ( $expectedProcessors as $macroName => $expectedClass ) {
			$this->assertArrayHasKey( $macroName, $processors );
			$actualProcessors[$macroName] = get_class( $processors[$macroName] );
		}

		$this->assertSame( $expectedProcessors, $actualProcessors );
		$this->assertInstanceOf( Code::class, $processors['code'] );
	}
}
