<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use App\Services\DeliveryRhythmService;
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use App\Test\Fixture\ProductsFixture;

class ProductsFrontendControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->changeConfiguration('FCS_SHOW_PRODUCTS_FOR_GUESTS', true);
    }

    public function testShoppingListButtonLoggedOut(): void
    {
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Artischocke'));
        $this->assertResponseNotContains('btn-shopping-list');
    }

    public function testShoppingListButtonAsCustomer(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Artischocke'));
        $this->assertResponseContains('class="pc-round btn-shopping-list hide"');
        $this->assertResponseContains('ModalShoppingList.init(');
    }

    public function testShoppingListButtonAsManufacturer(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Artischocke'));
        $this->assertResponseNotContains('btn-shopping-list');
    }

    public function testProductDetailOfflineManufacturerPublicLoggedOut(): void
    {
        $productId = 60;
        $this->changeProductStatus($productId, 0);
        $this->get($this->Slug->getProductDetail($productId, 'Demo Product'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailOfflineManufacturerPublicLoggedIn(): void
    {
        $this->loginAsCustomer();
        $productId = 60;
        $this->changeProductStatus($productId, 0);
        $this->get($this->Slug->getProductDetail($productId, 'Demo Product'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailOnlineManufacturerPublicLoggedOut(): void
    {
        $this->get($this->Slug->getProductDetail(60, 'Milch'));
        $this->assertResponseNotContains('0,62 €'); // price must not be shown
        $this->assertResponseCode(200);
    }

    public function testProductDetailOnlineManufacturerPublicLoggedOutShowProductPriceEnabled(): void
    {
        $this->changeConfiguration('FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS', 1);
        $this->get($this->Slug->getProductDetail(60, 'Milch'));
        $this->assertResponseContains('Steuersatz&lt;/span&gt;&lt;span class=&quot;pc-tt-value&quot;&gt;13%&lt;/span&gt;&lt;/div&gt;&lt;div class=&quot;pc-tt-row&quot;&gt;&lt;span class=&quot;pc-tt-label&quot;&gt;Verkaufspreis&lt;/span&gt;&lt;span class=&quot;pc-tt-value&quot;&gt;0,62 €&lt;/span&gt;&lt;/div&gt;&lt;/div&gt;">0,62 €</span></div><span class="pc-price-sub deposit">+ 0,50 € Pfand</span><span class="tax hide">0,07 €</span>');
        $this->assertResponseCode(200);
    }

    public function testProductDetailOnlineManufacturerPublicLoggedIn(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getProductDetail(60, 'Milch'));
        $this->assertResponseCode(200);
    }

    public function testProductDetailOnlineManufacturerPrivateLoggedOut(): void
    {
        $productId = 60;
        $manufacturerId = 15;
        $this->changeManufacturer($manufacturerId, 'is_private', 1);
        $this->get($this->Slug->getProductDetail($productId, 'Demo Product'));
        $this->assertAccessDeniedFlashMessage();
    }

    public function testProductDetailNonExistingLoggedOut(): void
    {
        $productId = 3;
        $this->get($this->Slug->getProductDetail($productId, 'Demo Product'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailIndividualDeliveryRhythmOrderPossibleUntilOver(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '31.08.2018', '28.08.2018');
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Demo Product'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailIndividualDeliveryRhythmOrderPossibleUntilNotOver(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', date('Y-m-d', strtotime('next friday')), date('Y-m-d'));
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Artischocke'));
        $this->assertResponseCode(200);
    }

    public function testProductDetailDeliveryBreakActive(): void
    {
        $this->loginAsSuperadmin();
        $manufacturerId = 5;
        $this->changeManufacturerNoDeliveryDays($manufacturerId, (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb());
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_ARTICHOKE, 'Artischocke'));
        $this->assertResponseContains('<i class="fas fa-fw fa-lg fa-times"></i> <span class="pc-cart-label">Lieferpause!</span>');
    }

    public function testProductDetailProductNoPurchasePricePerPiece(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_LUNG_STEW, 'Beuschl'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailProductNoPurchasePricePerUnit(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $unitsTable = $this->getTableLocator()->get('Units');
        $unitsTable->saveUnits(ProductsFixture::ID_LUNG_STEW, 0, true, 1, 'kg', 1, 0.4, 0);
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_LUNG_STEW, 'Beuschl'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailAttributeNoPurchasePricePerPiece(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getProductDetail(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES, 'Lagerprodukt-mit-Varianten'));
        $this->assertResponseNotContains('1 kg');
        $this->assertResponseContains('0,5 kg');
        $this->assertResponseContains('ca. 0,5 kg');
    }

    public function testProductDetailAttributeNoPurchasePricePerUnit(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $productId = 348;
        $this->get($this->Slug->getProductDetail($productId, 'Rindfleisch'));
        $this->assertResponseNotContains('ca. 0,5 kg');
        $this->assertResponseContains('ca. 300 g');
    }

    public function testProductDetailProductWithAllAttributesRemovedDueToNoPurchasePrice(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $productId = 348;
        $unitsTable = $this->getTableLocator()->get('Units');
        $unitsTable->saveUnits($productId, 12, false, 1, 'kg', 1, 0.4, 0);
        $this->get($this->Slug->getProductDetail($productId, 'Beuschl'));
        $this->assertResponseCode(404);
    }

    public function testProductDetailHtmlProductCatalogWeekly(): void
    {
        $this->loginAsCustomer();
        $productId = 60;
        $this->get($this->Slug->getProductDetail($productId, 'Milch'));
        $productsTable = $this->getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'id_product' => $productId,
            ],
        )->first();
        $nextDeliveryDay = (new DeliveryRhythmService())->getNextPickupDayForProduct($product);
        $pickupDay = Configure::read('app.timeHelper')->getDateFormattedWithWeekday(strtotime($nextDeliveryDay));
        $this->assertResponseContains('<span class="pickup-day">'.$pickupDay.'</span>');
    }

    public function testProductDetailHtmlProductCatalogShowOrderedProductsTotalAmountInCatalog(): void
    {
        Configure::write('app.showOrderedProductsTotalAmountInCatalog', true);
        $productsTable = $this->getTableLocator()->get('Products');
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');

        $productId = 60;
        $product = $productsTable->find('all',
            conditions: [
                'id_product' => $productId,
            ],
        )->first();
        $nextDeliveryDay = (new DeliveryRhythmService())->getNextPickupDayForProduct($product);

        $orderDetailsTable->updateAll(
            ['pickup_day' => $nextDeliveryDay],
            ['id_order_detail' => 3],
        );

        $this->loginAsCustomer();
        $this->get($this->Slug->getProductDetail($productId, 'Milch'));
        $formattedPickupDay = Configure::read('app.timeHelper')->getDateFormattedWithWeekday(strtotime($nextDeliveryDay));
        $this->assertResponseContains('&lt;b&gt;1&lt;/b&gt;x für Abholtag &lt;b&gt;'.$formattedPickupDay.'&lt;/b&gt; bestellt.&lt;/div&gt;&lt;/div&gt;"><i class="fas fa-fw fa-users"></i> <span>1×</span></span>');
    }

    public function testProductDetailHtmlProductCatalogInstantOrder(): void
    {
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $productId = 60;
        $this->get($this->Slug->getProductDetail($productId, 'Milch'));
        $nextDeliveryDay = Configure::read('app.timeHelper')->getCurrentDateForDatabase();
        $pickupDay = Configure::read('app.timeHelper')->getDateFormattedWithWeekday(strtotime($nextDeliveryDay));
        $this->assertResponseContains('<span class="pickup-day">'.$pickupDay.'</span>');
    }

    protected function changeProductStatus(int $productId, int $active): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        $productEntity = $productsTable->get($productId);
        $productEntity->active = $active;
        $productsTable->save($productEntity);
    }

}
