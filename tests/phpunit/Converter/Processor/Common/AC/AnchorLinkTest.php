<?php

namespace HalloWelt\MigrateConfluence\Tests\Converter\Processor\Common\AC;

use DOMDocument;
use HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AnchorLink;
use HalloWelt\MigrateConfluence\Database\WorkspaceDB;
use HalloWelt\MigrateConfluence\Tests\Converter\ConversionContextTestFactory;
use HalloWelt\MigrateConfluence\Tests\Converter\Processor\ProcessorTestCase;
use HalloWelt\MigrateConfluence\Tests\Database\WorkspaceDbMock;
use HalloWelt\MigrateConfluence\Utility\DBConversionDataLookup;
use HalloWelt\MigrateConfluence\Utility\MigrationConfig;

class AnchorLinkTest extends ProcessorTestCase {
	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AnchorLink::process
	 * @return void
	 */
	public function testProcess() {
		$dir = dirname( __DIR__, 4 ) . '/data';
		$input = file_get_contents( "$dir/anchorlinktest-input.xml" );

		$dom = new DOMDocument();
		$dom->loadXML( $input );

		$dataLookup = new DBConversionDataLookup(
			( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat()
		);

		$processor = new AnchorLink(
			ConversionContextTestFactory::fromProcessorArguments(
				$dataLookup,
				42,
				'SomePage',
				new MigrationConfig( [] )
			)
		);
		$processor->process( $dom );

		$actualOutput = $dom->saveXML( $dom->documentElement );
		$expectedOutput = file_get_contents( "$dir/anchorlinktest-output.xml" );

		$this->assertEquals( $expectedOutput, $actualOutput );
	}

	/**
	 * @covers \HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AnchorLink::process
	 * @covers \HalloWelt\MigrateConfluence\Converter\LinkResolver::resolvePage
	 */
	public function testProcessResolvesPageAndAnchorTogether(): void {
		$workspaceDB = ( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat();
		$pageId = $this->findPageId( $workspaceDB, 23, 'Page Title3' );
		$dom = new DOMDocument();
		$dom->loadXML(
			'<xml xmlns:ac="sample_namespace" xmlns:ri="sample_second_namespace">'
			. '<div><ac:link ac:anchor="installation"><ri:page ri:content-id="' . $pageId . '"/>'
			. '<ac:plain-text-link-body><![CDATA[Jump to installation]]></ac:plain-text-link-body>'
			. '</ac:link></div></xml>'
		);
		$processor = new AnchorLink( ConversionContextTestFactory::fromProcessorArguments(
			new DBConversionDataLookup( $workspaceDB ),
			42,
			'SomePage',
			new MigrationConfig( [] )
		) );

		$processor->process( $dom );

		$actual = trim( $dom->getElementsByTagName( 'div' )->item( 0 )->textContent );
		$this->assertSame( '[[DEVOPS:Page_Title3#installation|Jump to installation]]', $actual );
	}

	/**
	 * @covers HalloWelt\MigrateConfluence\Converter\Processor\Common\AC\AnchorLink::makeLink
	 * @dataProvider provideMakeLinkCases
	 * @return void
	 */
	public function testMakeLink( array $linkParts, string $expected ) {
		$dataLookup = new DBConversionDataLookup(
			( new WorkspaceDbMock() )->createWithoutExtNsFileRepoCompat()
		);
		$processor = new AnchorLink(
			ConversionContextTestFactory::fromProcessorArguments(
				$dataLookup,
				42,
				'SomePage',
				new MigrationConfig( [] )
			)
		);
		$this->assertSame( $expected, $processor->makeLink( $linkParts ) );
	}

	/**
	 * @return array
	 */
	public static function provideMakeLinkCases(): array {
		return [
			'anchor only' => [
				[ '#LoremIpsumAnker' ],
				'[[#LoremIpsumAnker]]',
			],
			'anchor with label' => [
				[ '#Section Heading', 'Click here' ],
				'[[#Section Heading|Click here]]',
			],
		];
	}

	/**
	 * @param WorkspaceDB $workspaceDB
	 * @param int $spaceId
	 * @param string $confluenceTitle
	 * @return int
	 */
	private function findPageId( $workspaceDB, int $spaceId, string $confluenceTitle ): int {
		foreach ( $workspaceDB->getPages() as $page ) {
			if ( (int)$page['space_id'] === $spaceId && $page['confluence_title'] === $confluenceTitle ) {
				return (int)$page['page_id'];
			}
		}

		$this->fail( "Could not find page '$confluenceTitle' in space $spaceId" );
	}
}
