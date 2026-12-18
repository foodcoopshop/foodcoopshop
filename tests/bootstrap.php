<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use Cake\Cache\Engine\ArrayEngine;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Schema\CachedCollection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;
use Cake\Utility\Security;
use Migrations\Migrations;
use Migrations\TestSuite\Migrator;

require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

// parallel test runs share the test database and break each other's fixtures
// keep the handle in $GLOBALS, phpunit includes this file in a method scope and would release the lock
$GLOBALS['testRunLock'] = fopen(TMP . 'phpunit.lock', 'c');
if ($GLOBALS['testRunLock'] === false || !flock($GLOBALS['testRunLock'], LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, 'Another test run is still active (e.g. an aborted docker exec). Wait for it or kill it: pkill -f vendor/bin/phpunit' . PHP_EOL);
    exit(1);
}

// 1) import structure
$migrator = new Migrator();
$migrator->runMany([
    ['plugin' => 'Queue', 'connection' => 'test'],
]);

// 2) run new migrations (located in main folder)
//$migrator->run([], false); // causes "Going to drop all tables in this source, and re-apply migrations."
$migrations = new Migrations();
$markAsMigratedMigrations = [
    '20240313184917_ManufacturerLoginFix',
    '20230612181632_AddConfigurationTextForHome',
    '20250209201857_AddConfigurationShowOnlyProductsForNextWeekFilterEnabled',
    '20260530113000_AddHomeHeaderPromo',
    '20260610160000_AddHomeBlocks',
    '20260612120000_AddConfigurationFontsForHomeTexts',
    '20261015120000_AddConfigurationHomeMetadata',
    '20261015140100_AddConfigurationInfoChannels',
    '20261019120000_AddConfigurationMemberTypesEnabled',
    '20261118120000_AddConfigurationPickupDayExceptions',
    '20261210120000_UpdateHomeBlocks',
    '20261217120000_AddConfigurationBlogPostsOnProductPages',
];
foreach($markAsMigratedMigrations as $markAsMigratedMigration) {
    $migrations->markMigrated($markAsMigratedMigration, ['connection' => 'test']);
}
$migrations->migrate(['connection' => 'test']);

// Cache::disable() (debug mode) also disables the _cake_model_ cache and the table locator is cleared after every test,
// so the schema of every table would be reflected again in every test. The schema does not change after the migrations
// above, so keep it in memory for the whole run.
$schemaCache = new ArrayEngine();
$schemaCache->init();
$testConnection = ConnectionManager::get('test');
assert($testConnection instanceof Connection);
$testConnection->setSchemaCollection(new CachedCollection(new Collection($testConnection), 'test', $schemaCache));

Configure::write('appDb.FCS_DEFAULT_LOCALE', 'de_DE'); // manually set locale as fixtures are not loaded yet
require dirname(__DIR__) . '/config/bootstrap_locale.php';

Security::setSalt(Configure::read('Security.salt_for_unit_tests'));

// always set to app.customerMainNamePart to firstname for unit tests even if different in custom_config.php
Configure::write('app.customerMainNamePart', 'firstname');
