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
use App\Services\DeliveryRhythmService;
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

    public function testGetProductsCountMode(): void
    {
        $this->setDummyRequest();
        $catalogService = new CatalogService();
        $this->assertSame(14, $catalogService->getProducts(Configure::read('app.categoryAllProducts'), countMode: true));
    }

    public function testGetProductsWithOrderedTotalAmount(): void
    {
        Configure::write('app.showOrderedProductsTotalAmountInCatalog', true);
        $this->setDummyRequest();
        $this->loginAsSuperadmin();

        // order details of artichoke and milk (attribute 10) are moved to the next pickup day
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetailsTable->updateAll(
            ['pickup_day' => (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb(), 'product_amount' => 3],
            ['id_order_detail IN' => [1, 3]],
        );

        $catalogService = new CatalogService();
        $products = $catalogService->getProducts(Configure::read('app.categoryAllProducts'));
        Configure::write('app.showOrderedProductsTotalAmountInCatalog', false);

        $this->assertIsArray($products);
        $orderedTotalAmounts = [];
        foreach ($products as $product) {
            if (empty($product->product_attributes)) {
                $orderedTotalAmounts[$product->id_product . '-0'] = $product->ordered_total_amount;
            }
            foreach ($product->product_attributes as $attribute) {
                $orderedTotalAmounts[$product->id_product . '-' . $attribute->id_product_attribute] = $attribute->ordered_total_amount;
            }
        }
        $this->assertEquals([
            ProductsFixture::ID_ARTICHOKE . '-0' => 3,
            ProductsFixture::ID_MILK . '-10' => 3,
        ], array_filter($orderedTotalAmounts));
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
