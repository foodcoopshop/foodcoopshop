<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use App\Services\CatalogService;
use App\Test\Fixture\ProductsFixture;
use App\Test\TestCase\AppCakeTestCase;
use Cake\Core\Configure;

class CatalogServiceTest extends AppCakeTestCase
{

    public function testGetBarcodeWeight(): void
    {
        $this->setDummyRequest();
        $catalogService = new CatalogService();

        $barcode = '2712345000235';
        $this->assertEquals(0.023, $catalogService->getBarcodeWeight($barcode));

        $barcode = '2112345001234';
        $this->assertEquals(0.123, $catalogService->getBarcodeWeight($barcode));

    }

    public function testGetProductsWithShowOnlyProductsForNextWeekDisabled(): void
    {
        $this->setDummyRequest();
        $catalogService = new CatalogService();
        $products = $catalogService->getProducts(Configure::read('app.categoryAllProducts'));
        $this->assertCount(14, $products);
    }

    public function testGetProductsSearchesInAttributeNames(): void
    {
        $this->setDummyRequest();
        $catalogService = new CatalogService();
        $products = $catalogService->getProducts(Configure::read('app.categoryAllProducts'), false, '0,5l');
        $productIds = array_map(fn($product) => $product->id_product, $products);
        $this->assertEquals([ProductsFixture::ID_MILK], $productIds);
    }

    public function testGetProductsSearchesInAttributeNamesIgnoresNotAvailableAttributes(): void
    {
        $stockAvailablesTable = $this->getTableLocator()->get('StockAvailables');
        $stockAvailablesTable->updateAll(
            ['quantity' => 0],
            ['id_product' => ProductsFixture::ID_MILK, 'id_product_attribute' => 10],
        );
        $this->setDummyRequest();
        $catalogService = new CatalogService();
        $products = $catalogService->getProducts(Configure::read('app.categoryAllProducts'), false, '0,5l');
        $this->assertEmpty($products);
    }

    public function testGetProductsWithShowOnlyProductsForNextWeekEnabled(): void
    {

        $this->changeConfiguration('FCS_SHOW_ONLY_PRODUCTS_FOR_NEXT_WEEK_FILTER_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(60, '1-week', '2100-01-15');

        $this->setDummyRequest();
        $this->loginAsCustomer();
        $catalogService = new CatalogService();
        $products = $catalogService->getProducts(Configure::read('app.categoryAllProducts'));
        $this->assertCount(13, $products);
    }

}
