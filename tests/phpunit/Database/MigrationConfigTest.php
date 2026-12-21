<?php

namespace HalloWelt\MigrateConfluence\Tests\Database;

use PHPUnit\Framework\TestCase;

/**
 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::setMigrationConfig
 * @covers \HalloWelt\MigrateConfluence\Database\WorkspaceDB::getMigrationConfig
 */
class MigrationConfigTest extends TestCase {

	public function testConfigurationValuesRetainTheirTypes(): void {
		$db = ( new WorkspaceDbMock() )->createEmpty();
		$config = [
			'string-option' => 'value',
			'enabled-option' => true,
			'disabled-option' => false,
			'limit-option' => 0,
			'array-option' => [ 'first', 'second', 'nested' => [ 'enabled' => false ] ],
		];

		$db->setMigrationConfig( $config );

		$this->assertSame( $config, $db->getMigrationConfig() );
	}
}
