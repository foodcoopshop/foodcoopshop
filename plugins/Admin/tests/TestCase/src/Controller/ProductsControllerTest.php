<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.4.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use Cake\TestSuite\EmailTrait;
use App\Model\Entity\OrderDetail;
use App\Model\Entity\Cronjob;
use Cake\ORM\TableRegistry;
use App\Model\Entity\Product;
use App\Test\Fixture\ProductsFixture;

class ProductsControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use EmailTrait;
    use LoginTrait;

    public function testExportProductsOnlyStockProductsEnabled(): void
    {
        $unitsTable = $this->getTableLocator()->get('Units');
        $unitEntityA = $unitsTable->get(8);
        $unitEntityA->use_weight_as_amount = 1;
        $unitsTable->save($unitEntityA);

        $this->loginAsSuperadmin();
        $this->post('/admin/products/export', [
            'productIds' => join(',', ['351', ProductsFixture::ID_FRANKFURTERS]),
            'onlyStockProducts' => 1,
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Id;Produkt;Hersteller;Status;Menge;Mindestlagerstand;Einheit;"Verkaufspreis brutto";"Preis pro";"Verkaufspreis pro Einheit";Barcode;Lagerwert');
        $this->assertResponseContains('351;"Lagerprodukt 2";"Demo Gemüse-Hersteller";1;999;;kg;15,000000;"1 kg";15,00;;14.985,00');
        $this->assertResponseNotContains('102;Frankfurter;');
        $this->assertResponseContains(';;;;;;;;;;14.985,00');
    }

    public function testExportProductsOnlyStockProductsDisabled(): void
    {
        $unitsTable = $this->getTableLocator()->get('Units');
        $unitEntityA = $unitsTable->get(8);
        $unitEntityA->use_weight_as_amount = 1;
        $unitsTable->save($unitEntityA);

        $this->loginAsSuperadmin();
        $this->post('/admin/products/export', [
            'productIds' => join(',', ['351', ProductsFixture::ID_FRANKFURTERS]),
            'onlyStockProducts' => 0,
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('Id;Produkt;Hersteller;Status;Menge;Mindestlagerstand;Einheit;"Verkaufspreis brutto";"Preis pro";"Verkaufspreis pro Einheit";Barcode;Lagerwert');
        $this->assertResponseContains('351;"Lagerprodukt 2";"Demo Gemüse-Hersteller";1;999;;kg;15,000000;"1 kg";15,00;;14.985,00');
        $this->assertResponseContains('102;Frankfurter;"Demo Fleisch-Hersteller";1;2.996;;;0,000000;;0,00;;0,00');
        $this->assertResponseContains(';;;;;;;;;;;14.985,00');
    }

    public function testAddWithWrongBarcode(): void
    {
        $this->loginAsSuperadmin();

        $productName = 'Test product invalid barcode';
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $productCountBefore = $productsTable->find('all',
            conditions: [
                'Products.name' => $productName,
            ],
        )->count();
        $actionLogCountBefore = $actionLogsTable->find('all',
            conditions: [
                'ActionLogs.type' => 'product_added',
                'ActionLogs.text LIKE' => '%' . $productName . '%',
            ],
        )->count();

        $this->addProduct([
            'manufacturerId' => 5,
            'name' => $productName,
            'descriptionShort' => 'short description',
            'description' => 'full description',
            'unity' => 'piece',
            'isDeclarationOk' => 1,
            'idStorageLocation' => 1,
            'barcode' => '12345',
        ]);

        $this->assertResponseCode(500);
        $this->assertSessionNotHasKey('highlightedRowId');

        $productCountAfter = $productsTable->find('all',
            conditions: [
                'Products.name' => $productName,
            ],
        )->count();
        $actionLogCountAfter = $actionLogsTable->find('all',
            conditions: [
                'ActionLogs.type' => 'product_added',
                'ActionLogs.text LIKE' => '%' . $productName . '%',
            ],
        )->count();
        $this->assertSame($productCountBefore, $productCountAfter);
        $this->assertSame($actionLogCountBefore, $actionLogCountAfter);
    }

    public function testAddOk(): void
    {
        $this->loginAsSuperadmin();

        $productName = 'Test product added';

        $this->addProduct([
            'manufacturerId' => 5,
            'name' => $productName,
            'descriptionShort' => 'short description',
            'description' => 'full description',
            'unity' => 'piece',
            'isDeclarationOk' => 1,
            'idStorageLocation' => 1,
            'barcode' => '123456789012',
        ]);

        $this->assertJsonOk();
        $this->assertFlashMessage('Das Produkt <b>' . $productName . '</b> wurde erfolgreich für <b>Demo Gemüse-Hersteller</b> erstellt.');

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.name' => $productName,
                'Products.id_manufacturer' => 5,
            ],
            contain: [
                'BarcodeProducts',
            ],
        )->first();

        $this->assertNotEmpty($product);
        $this->assertEquals('short description', $product->description_short);
        $this->assertEquals('full description', $product->description);
        $this->assertEquals('piece', $product->unity);
        $this->assertEquals(1, $product->is_declaration_ok);
        $this->assertEquals(1, $product->id_storage_location);
        $this->assertEquals('123456789012', $product->barcode_product->barcode);
        $this->assertSession($product->id_product, 'highlightedRowId');

        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $actionLog = $actionLogsTable->find('all',
            conditions: [
                'ActionLogs.type' => 'product_added',
                'ActionLogs.object_id' => $product->id_product,
                'ActionLogs.object_type' => 'products',
            ],
        )->first();

        $this->assertNotEmpty($actionLog);
        $this->assertEquals('Das Produkt <b>' . $productName . '</b> wurde erfolgreich für <b>Demo Gemüse-Hersteller</b> erstellt.', $actionLog->text);
    }

    public function testEditProductNewStatusOnBulk(): void
    {
        $this->loginAsSuperadmin();
        $productIds = [ProductsFixture::ID_MILK, ProductsFixture::ID_FRANKFURTERS];
        $status = APP_ON;
        $this->ajaxPost('/admin/products/ajaxEditNewStatusBulk', [
            'productIds' => $productIds,
            'status' => $status,
        ]);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $products = $productsTable->find('all',
            conditions: [
                'Products.id_product IN' => $productIds,
            ]
        )->toArray();
        foreach ($products as $product) {
            $this->assertTrue($product->new->isToday());
        }
    }

    public function testEditProductNewStatusOn(): void
    {
        $this->loginAsSuperadmin();
        $productId = 60;
        $status = APP_ON;
        $this->post('/admin/products/editNewStatus/' . $productId . '/' . $status, []);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ]
        )->first();
        $this->assertTrue($product->new->isToday());
    }

    public function testEditProductNewStatusOff(): void
    {
        $this->loginAsSuperadmin();
        $productId = 60;
        $status = APP_OFF;
        $this->post('/admin/products/editNewStatus/' . $productId . '/' . $status, []);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ]
        )->first();
        $this->assertTrue($product->new->addDays((int)Configure::read('appDb.FCS_DAYS_SHOW_PRODUCT_AS_NEW') + 1)->isToday());
    }

    public function testEditProductStatusWithGetIsNotAllowed(): void
    {
        $this->loginAsSuperadmin();
        $productId = 60;
        $this->get('/admin/products/editStatus/' . $productId . '/0/' . APP_OFF);
        $this->assertResponseCode(405);
        $product = TableRegistry::getTableLocator()->get('Products')->get($productId);
        $this->assertEquals(APP_ON, $product->active);
    }

    public function testEditProductStatus(): void
    {
        $this->loginAsSuperadmin();
        $productId = 60;
        $status = APP_OFF;
        $this->post('/admin/products/editStatus/' . $productId . '/0/' . $status, []);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ]
        )->first();
        $this->assertEquals($product->active, $status);
    }

    public function testEditProductStatusBulkAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $productIds = [ProductsFixture::ID_MILK, ProductsFixture::ID_FRANKFURTERS, ProductsFixture::ID_BRATWURST];
        $status = APP_OFF;
        $this->ajaxPost('/admin/products/ajaxEditStatusBulk', [
            'productIds' => $productIds,
            'status' => APP_OFF,
        ]);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $products = $productsTable->find('all',
            conditions: [
                'Products.id_product IN' => $productIds,
            ]
        );
        foreach ($products as $product) {
            $this->assertEquals($product->active, $status);
        }
    }

    public function testEditProductStatusBulkAsManufacturerPermisionsNotOk(): void
    {
        $this->loginAsMeatManufacturer();
        $productIds = [ProductsFixture::ID_MILK, ProductsFixture::ID_FRANKFURTERS, ProductsFixture::ID_BRATWURST];
        $status = APP_OFF;
        $this->ajaxPost('/admin/products/ajaxEditStatusBulk', [
            'productIds' => $productIds,
            'status' => $status,
        ]);
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditProductStatusBulkAsManufacturersPermissionsOk(): void
    {
        $this->loginAsMilkManufacturer();
        $productIds = [60];
        $status = APP_OFF;
        $this->ajaxPost('/admin/products/ajaxEditStatusBulk', [
            'productIds' => $productIds,
            'status' => $status,
        ]);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $products = $productsTable->find('all',
            conditions: [
                'Products.id_product IN' => $productIds,
            ]
        );
        foreach ($products as $product) {
            $this->assertEquals($product->active, $status);
        }
    }

    public function testEditProductCategoriesOk(): void
    {
        $this->loginAsSuperadmin();
        $productId = 60;
        $categories = [16];
        $this->ajaxPost('/admin/products/ajaxEditCategories', [
            'productId' => $productId,
            'selectedCategories' => $categories,
        ]);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ],
            contain: [
                'CategoryProducts',
            ],
        )->first();;
        $this->assertCount(2, $product->category_products);
        $this->assertEquals(16, $product->category_products[0]->id_category);
        $this->assertEquals(Configure::read('app.categoryAllProducts'), $product->category_products[1]->id_category);
    }

    public function testEditSellingPriceWithInvalidPriceAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $price = 'invalid-price';
        $this->changeProductPrice(ProductsFixture::ID_ARTICHOKE, $price);
        $response = $this->getJsonDecodedResponse();
        $this->assertRegExpWithUnquotedString('input format not correct: ' . $price, $response->msg);
        $this->assertJsonError();
    }

    public function testEditSellingPriceOfNonExistingProductAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $productId = 1000;
        $this->changeProductPrice($productId, '0,15');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditSellingPriceOfMeatManufactuerProductAsVegatableManufacturer(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->changeProductPrice(ProductsFixture::ID_FRANKFURTERS, '0,15');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditForeignAttributeWithOwnProductIdIsForbidden(): void
    {
        $productAttributesTable = $this->getTableLocator()->get('ProductAttributes');
        $depositsTable = $this->getTableLocator()->get('DepositProducts');
        $unitsTable = $this->getTableLocator()->get('Units');
        $getState = fn() => [
            $productAttributesTable->find()->where(['id_product_attribute' => 10])->disableHydration()->toArray(),
            $depositsTable->find()->where(['id_product_attribute' => 10])->disableHydration()->toArray(),
            $unitsTable->find()->where(['id_product_attribute' => 10])->disableHydration()->toArray(),
        ];
        $oldState = $getState();
        $productId = ProductsFixture::ID_ARTICHOKE . '-10';

        foreach (['loginAsVegetableManufacturer', 'loginAsSuperadmin'] as $login) {
            $this->$login();
            $this->changeProductPrice($productId, '66', true, 66, 'kg', 1, 1);
            $this->assertAccessDeniedFlashMessage();
            $this->ajaxPost('/admin/products/ajaxEditDeposit', ['productId' => $productId, 'deposit' => '66']);
            $this->assertAccessDeniedFlashMessage();
            $this->assertEquals($oldState, $getState());
        }
    }

    public function testEditOwnAttributeAsManufacturerIsAllowed(): void
    {
        $this->loginAsMilkManufacturer();
        $this->ajaxPost('/admin/products/ajaxEditDeposit', ['productId' => ProductsFixture::ID_MILK_0_5L, 'deposit' => '0,7']);
        $this->assertJsonOk();
        $deposit = $this->getTableLocator()->get('DepositProducts')->find()->where(['id_product_attribute' => 10])->first();
        $this->assertEquals(0.7, $deposit->deposit);
    }

    public function testEditSellingPriceOfMeatManufactuerWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsMeatManufacturer();
        $this->changeProductPrice(ProductsFixture::ID_FRANKFURTERS, '0,15');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditSellingPriceOfProductAsSuperadminToZero(): void
    {
        $this->loginAsSuperadmin();
        $this->assertSellingPriceChange(ProductsFixture::ID_ARTICHOKE, '0', '0,00', '10');
    }

    public function testEditSellingPriceOfProductAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $this->assertSellingPriceChange(ProductsFixture::ID_ARTICHOKE, '2,20', '2,00', '10');
    }

    public function testEditSellingPriceOfProductAsSuperadminWithChangeOpenOrderDetails(): void
    {
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 5);
        $this->finishCart();

        $orderDetailsTable = TableRegistry::getTableLocator()->get('OrderDetails');
        $orderDetailsTable->save(
            $orderDetailsTable->patchEntity(
                $orderDetailsTable->get(1),
                [
                    'order_state' => OrderDetail::STATE_BILLED_CASHLESS,
                ]
            )
        );

        $this->assertSellingPriceChange(ProductsFixture::ID_ARTICHOKE, '2,10', '1,909091', '10', changeOpenOrderDetails: true);

        $openOrderDetails = $orderDetailsTable->find('all',
            conditions: [
                $orderDetailsTable->aliasField('product_id') => ProductsFixture::ID_ARTICHOKE,
            ])->toArray();

        // order was billed => no price change
        $this->assertEquals(1.82, $openOrderDetails[0]->total_price_tax_incl);
        $this->assertEquals(1.65, $openOrderDetails[0]->total_price_tax_excl);
        $this->assertEquals(0.17, $openOrderDetails[0]->tax_unit_amount);
        $this->assertEquals(0.17, $openOrderDetails[0]->tax_total_amount);

        // order was NOT billed => price change
        $this->assertEquals(10.5, $openOrderDetails[1]->total_price_tax_incl);
        $this->assertEquals(9.55, $openOrderDetails[1]->total_price_tax_excl);
        $this->assertEquals(0.19, $openOrderDetails[1]->tax_unit_amount);
        $this->assertEquals(0.95, $openOrderDetails[1]->tax_total_amount);

        $this->assertFlashMessage('Der Preis des Produktes <b>Artischocke</b> wurde erfolgreich geändert.<br />Der Preis des folgenden bestellten Produktes wurde angepasst: ID: 4');

    }

    public function testEditSellingPricePerUnitOfProductAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $this->assertSellingPriceChange(ProductsFixture::ID_ARTICHOKE, 0, 0, 10, true, 15, 'g', 100, 50);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE
            ],
            contain: [
                'UnitProducts'
            ]
        )->first();
        $this->assertRegExpWithUnquotedString($this->PricePerUnit->getPricePerUnitBaseInfo($product->unit_product->price_incl_per_unit, $product->unit_product->name, $product->unit_product->amount), '`15,00 € / 100 g');
    }

    public function testEditSellingPricePerUnitOfProductAsSuperadminChangeOpenOrderDetails(): void
    {
        $this->loginAsSuperadmin();

        $this->addProductToCart(ProductsFixture::ID_TROUT, 5);
        $this->finishCart();

        $this->addProductToCart(ProductsFixture::ID_TROUT, 2);
        $this->finishCart();

        $this->addProductToCart(ProductsFixture::ID_TROUT, 1);
        $this->finishCart();

        $orderDetailsTable = TableRegistry::getTableLocator()->get('OrderDetails');
        $orderDetailsTable->save(
            $orderDetailsTable->patchEntity(
                $orderDetailsTable->get(5),
                [
                    'order_state' => OrderDetail::STATE_BILLED_CASHLESS,
                ]
            )
        );

        $this->assertSellingPriceChange(ProductsFixture::ID_TROUT, 0, 0, 10, true, 150, 'kg', 1, 350, changeOpenOrderDetails: true);

        $openOrderDetails = $orderDetailsTable->find('all',
            conditions: [
                $orderDetailsTable->aliasField('product_id') => ProductsFixture::ID_TROUT,
            ],
            contain: [
                'OrderDetailUnits',
            ])->toArray();

        // order was NOT billed => price change and order_detail_unit change
        $this->assertEquals(262.5, $openOrderDetails[0]->total_price_tax_incl);
        $this->assertEquals(238.65, $openOrderDetails[0]->total_price_tax_excl);
        $this->assertEquals(150, $openOrderDetails[0]->order_detail_unit->price_incl_per_unit);
        $this->assertEquals('kg', $openOrderDetails[0]->order_detail_unit->unit_name);
        $this->assertEquals(1, $openOrderDetails[0]->order_detail_unit->unit_amount);

        // order was NOT billed => price change and order_detail_unit change
        $this->assertEquals(52.5, $openOrderDetails[2]->total_price_tax_incl);
        $this->assertEquals(47.73, $openOrderDetails[2]->total_price_tax_excl);
        $this->assertEquals(150, $openOrderDetails[2]->order_detail_unit->price_incl_per_unit);
        $this->assertEquals('kg', $openOrderDetails[2]->order_detail_unit->unit_name);
        $this->assertEquals(1, $openOrderDetails[2]->order_detail_unit->unit_amount);

        $this->assertFlashMessage('Der Preis des Produktes <b>Forelle</b> wurde erfolgreich geändert.<br />Der Preis der folgenden 2 bestellten Produkte wurde angepasst: ID: 4, 6');

    }

    public function testEditSellingPriceOfAttributeAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $this->assertSellingPriceChange(ProductsFixture::ID_MILK_0_5L, '1,25', '1,106195', '13');
    }

    public function testEditSellingPriceWith0PercentTax(): void
    {
        $this->loginAsSuperadmin();
        $this->assertSellingPriceChange('163', '1,60', '1,60', '0');
    }

    public function testEditPurchasePriceOfProductAsSuperadminNonExistingProduct(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->doPurchasePriceChange(4, '20');
        $this->assertJsonError();
        $this->assertRegExpWithUnquotedString('product not existing: id 4', $this->getJsonDecodedResponse()->msg);
    }

    public function testEditPurchasePriceOfProductAsSuperadminInvalid(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->doPurchasePriceChange(ProductsFixture::ID_ARTICHOKE, '-1');
        $this->assertJsonError();
        $this->assertRegExpWithUnquotedString('Der Preis muss eine positive Zahl sein.', $this->getJsonDecodedResponse()->msg);
    }

    public function testEditPurchasePriceOfProductAsSuperadmin(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->doPurchasePriceChange(ProductsFixture::ID_ARTICHOKE, '2,20');
        $this->assertJsonOk();
        $this->assertEquals(1.833333, $product->purchase_price_product->price);
    }

    public function testEditPurchasePriceOfProductAsMeatManufacturer(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsMeatManufacturer();
        $this->doPurchasePriceChange(342, '2,20');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditPurchasePricePerUnitOfProductAsSuperadmin(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->doPurchasePriceChange(ProductsFixture::ID_TROUT, '1,00');
        $this->assertJsonOk();
        $this->assertEquals(1.00, $product->unit_product->purchase_price_incl_per_unit);
    }

    public function testEditPurchasePriceOfAttributeAsSuperadmin(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->doPurchasePriceChange(ProductsFixture::ID_MILK_0_5L, '2,20');
        $this->assertJsonOk();
        $this->assertEquals(2, $product->product_attributes[0]->purchase_price_product_attribute->price);
    }

    public function testEditPurchasePricePerUnitOfAttributeAsSuperadmin(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->doPurchasePriceChange(ProductsFixture::ID_BEEF_0_5KG, '13,30');
        $this->assertJsonOk();
        $this->assertEquals(13.30, $product->product_attributes[0]->unit_product_attribute->purchase_price_incl_per_unit);
    }

    public function testEditTaxSellingPriceAsManufacturerWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsVegetableManufacturer();
        $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 1, 2);
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditTaxSellingPriceInvalid(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 5, 2);
        $this->assertEquals($product->price, 1.652893);
    }

    public function testEditTaxSellingPriceValidA(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 1, 1);
        $this->assertEquals($product->price, 1.515152);
    }

    public function testEditTaxSellingPriceValidZero(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 0, 0);
        $this->assertEquals($product->price, 1.818182);
    }

    public function testEditTaxSellingPriceWithAttributesValidZero(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_MILK, 0, 0);
        $this->assertEquals($product->product_attributes[0]->price, 0.616364);
    }

    public function testEditTaxSellingPriceWithAttributesValidA(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_MILK, 2, 2);
        $this->assertEquals($product->product_attributes[0]->price, 0.560331);
    }

    public function testEditTaxPurchasePriceInvalid(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->assertTaxChange(ProductsFixture::ID_GARLIC, 0, 0, 5, 'empty');
    }

    public function testEditTaxPurchasePriceValidA(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 0, 0, 3, 3);
        $this->assertEquals($product->purchase_price_product->price, 1.274336);
    }

    public function testEditTaxPurchasePriceWithAttributeValidA(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES, 0, 0, 3, 3);
        $this->assertEquals($product->product_attributes[0]->purchase_price_product_attribute->price, 1.238938);
    }

    public function testEditTaxPurchasePriceValidZero(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $product = $this->assertTaxChange(ProductsFixture::ID_ARTICHOKE, 0, 0, 0, 0);
        $this->assertEquals($product->purchase_price_product->price, 1.44);
    }

    public function testEditDeliveryRhythmInvalidDeliveryRhythmA(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '5-week');
        $this->assertRegExpWithUnquotedString('Der Lieferrhythmus ist nicht gültig.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalidDeliveryRhythmB(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-week', '31.08.2018');
        $this->assertRegExpWithUnquotedString('Der Lieferrhythmus ist nicht gültig.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalidFirstDeliveryDay(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-week', '30.08.2018');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein Freitag sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOk1Week(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-week');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalid2WeekWithoutDate(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '2-week');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein Freitag sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalid3WeekWithoutDate(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '3-week');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein Freitag sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkFirstOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-month', '03.08.2018');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalidFirstOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-month', '10.08.2018');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein erster Freitag im Monat sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkSecondOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '2-month', '08.01.2021');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalidSecondOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '2-month', '19.03.2021');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein zweiter Freitag im Monat sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkThirdOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '3-month', '15.01.2021');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalidThirdOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '3-month', '08.01.2021');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein dritter Freitag im Monat sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkFourthOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '4-month', '22.01.2021');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalidFourthOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '4-month', '15.01.2021');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein vierter Freitag im Monat sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkLastOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-month', '31.08.2018');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmInvalidLastOfMonth(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-month', '10.08.2018');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag muss ein letzter Freitag im Monat sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalidIndividualWithoutDeliveryDay(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual');
        $this->assertRegExpWithUnquotedString('Der erste Liefertag ist nicht gültig.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalidIndividualWithEmptyOrderPossibleUntil(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '2018-08-31', '');
        $this->assertRegExpWithUnquotedString('Das Bestellbar-bis-Datum ist nicht gültig.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmInvalidIndividualWithWrongOrderPossibleUntil(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '2018-08-31', '2018-09-30');
        $this->assertRegExpWithUnquotedString('Das Bestellbar-bis-Datum muss kleiner als der Liefertag sein.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkIndividual(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '2018-08-31', '2018-08-28');
        $this->assertJsonOk();
    }

    public function testEditDeliveryRhythmIndividualInvalidSendOrderListDay(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '2018-08-31', '2018-08-28', '2', '2019-01-01');
        $this->assertRegExpWithUnquotedString('Das Datum für den Bestellisten-Versand muss zwischen Bestellbar-bis-Datum und dem Liefertag liegen.', $response->msg);
        $this->assertJsonError();
    }

    public function testEditDeliveryRhythmOkWithDatabaseAsserts(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-month', '03.08.2018');
        $this->assertJsonOk();
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ]
        )->first();
        $this->assertEquals($product->delivery_rhythm_type, 'month');
        $this->assertEquals($product->delivery_rhythm_count, 1);
        $this->assertEquals($product->delivery_rhythm_first_delivery_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateLong2')), '03.08.2018');
    }

    public function testEditDeliveryRhythmWeeklyInvalidSendOrderListsWeekday(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '1-week', '', '', '15');
        $this->assertRegExpWithUnquotedString('Bitte gib eine Zahl zwischen 0 und 6 an.', $response->msg);
        $this->assertJsonError();
    }

    public function testDeleteProductOk(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->deleteProduct(ProductsFixture::ID_FRANKFURTERS);
        $this->assertJsonOk();
        $this->assertEquals($product->active, APP_DEL);
    }

    public function testDeleteProductWithOpenOrdersWithoutInvoiceingEnabled(): void
    {
        $this->loginAsSuperadmin();
        $product = $this->deleteProduct(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals($product->active, APP_DEL);
    }

    public function testDeleteProductWithOpenOrdersWithInvoicingEnabled(): void
    {
        $cronjobsTable = TableRegistry::getTableLocator()->get('Cronjobs');
        $cronjobsTable->save(
            $cronjobsTable->newEntity(
                [
                    'id' => Cronjob::SEND_INVOICES_TO_MANUFACTURERS_ID,
                    'name' => 'SendInvoicesToManufacturers',
                    'time_interval' => 'month',
                    'day_of_month' => 11,
                    'weekday' => null,
                    'not_before_time' => '07:30:00',
                    'active' => 1,
                ]
            )
        );
        $this->loginAsSuperadmin();
        $product = $this->deleteProduct(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals($product->active, APP_ON);
    }

    public function testDeleteProductAccessLoggedOut(): void
    {
        $this->deleteProduct(364);
        $this->assertAccessDeniedFlashMessage();
    }

    public function testDeleteProductAccessLoggedInAsWrongManufacturer(): void
    {
        $this->loginAsMeatManufacturer();
        $product = $this->deleteProduct(ProductsFixture::ID_ARTICHOKE);
        // active must not be changed!
        $this->assertEquals($product->active, APP_ON);
    }

    public function testDeleteProductAccessLoggedInAsWrongManufacturerWithOwnProductIdInUrl(): void
    {
        $this->loginAsMeatManufacturer();
        $this->ajaxPost('/admin/products/ajaxDelete/' . ProductsFixture::ID_FRANKFURTERS, [
            'productIds' => [ProductsFixture::ID_ARTICHOKE],
        ]);
        $this->assertAccessDeniedFlashMessage();

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $this->assertEquals(APP_ON, $productsTable->get(ProductsFixture::ID_ARTICHOKE)->active);
    }

    public function testDeleteProductAttributeOfOtherManufacturerWithOwnProductId(): void
    {
        $this->loginAsMeatManufacturer();
        $this->ajaxPost('/admin/products/ajaxEditProductAttribute', [
            'productId' => ProductsFixture::ID_FRANKFURTERS,
            'productAttributeId' => 10, // milk 0.5l of milk manufacturer
            'deleteProductAttribute' => 1,
        ]);
        $this->assertAccessDeniedFlashMessage();

        $productAttributesTable = TableRegistry::getTableLocator()->get('ProductAttributes');
        $this->assertTrue($productAttributesTable->exists(['id_product_attribute' => 10]));
    }

    public function testDuplicateDefault(): void
    {
        $this->loginAsSuperadmin();

        $associations = [
            'DepositProducts',
            'UnitProducts',
            'StockAvailables',
            'CategoryProducts',
        ];

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $srcProduct = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('id_product') => ProductsFixture::ID_STOCK_PRODUCT_A,
            ],
            contain: $associations,
        )->first();

        $this->ajaxPost('/admin/products/ajaxDuplicate',
            [
                'productIds' => [ProductsFixture::ID_STOCK_PRODUCT_A],
                'copyAmount' => 2,
            ],
        );

        $copies = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('name LIKE') => __('{0} - copy {1}', [
                    $srcProduct->name,
                    '%',
                ]),
            ],
            contain: $associations,
        );

        $this->assertGreaterThan(1, $copies->count());
        $copy = $copies->first();

        $normalizedSrc = $this->normalizeProductForComparison($srcProduct->toArray());
        $normalizedCopy = $this->normalizeProductForComparison($copy->toArray());

        $this->assertEquals($normalizedSrc, $normalizedCopy);

        $this->assertTrue($copy->new->isToday());
        $this->assertStringContainsString(__('{0} - copy {1}', ['', '']), $copy->name);
    }

    public function testDuplicatePurchasePrice(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);

        $this->loginAsSuperadmin();

        $associations = [
            'DepositProducts',
            'UnitProducts',
            'StockAvailables',
            'CategoryProducts',
            'PurchasePriceProducts',
        ];

        $purchasePriceProductsTable = $this->getTableLocator()->get('PurchasePriceProducts');
        $entity = $purchasePriceProductsTable->newEntity(
            [
                'product_id' => ProductsFixture::ID_STOCK_PRODUCT_A,
                'tax_id' => 1,
                'price' => 64.03434,
            ],
        );
        $purchasePriceProductsTable->save($entity);

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $srcProduct = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('id_product') => ProductsFixture::ID_STOCK_PRODUCT_A,
            ],
            contain: $associations,
        )->first();

        $this->ajaxPost('/admin/products/ajaxDuplicate',
            [
                'productIds' => [ProductsFixture::ID_STOCK_PRODUCT_A],
                'copyAmount' => 2,
            ],
        );
        $copies = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('name LIKE') => __('{0} - copy {1}', [
                    $srcProduct->name,
                    '%',
                ]),
            ],
            contain: $associations,
        );

        $this->assertGreaterThan(1, $copies->count());
        $copy = $copies->first();

        $normalizedSrc = $this->normalizeProductForComparison($srcProduct->toArray());
        $normalizedCopy = $this->normalizeProductForComparison($copy->toArray());

        $this->assertEquals($normalizedSrc, $normalizedCopy);
    }

    public function testDuplicateProductAttribute(): void
    {
        $this->loginAsSuperadmin();

        $associations = [
            'DepositProducts',
            'UnitProducts',
            'StockAvailables',
            'CategoryProducts',
        ];

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $srcProduct = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('id_product') => ProductsFixture::ID_BEEF,
            ],
            contain: $associations,
        )->first();

        $this->ajaxPost('/admin/products/ajaxDuplicate',
            [
                'productIds' => [ProductsFixture::ID_BEEF],
                'copyAmount' => 2,
            ],
        );

        $copies = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('name LIKE') => __('{0} - copy {1}', [
                    $srcProduct->name,
                    '%',
                ]),
            ],
            contain: $associations,
        );

        $this->assertEquals(0, $copies->count());
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    private function normalizeProductForComparison(array $product): array
    {
        unset($product['id_product']);
        unset($product['name']);
        unset($product['is_new']);
        unset($product['new']);
        unset($product['created']);
        unset($product['modified']);
        unset($product['active']);

        $associations = [
            'deposit_product' => ['id_deposit_product', 'id_product'],
            'unit_product' => ['id', 'id_product'],
            'stock_available' => ['id_stock_available', 'id_product'],
            'purchase_price_product' => ['id', 'product_id'],
            'category_products' => ['id_product'],
        ];

        foreach ($associations as $associationName => $keysToRemove) {
            if (!isset($product[$associationName])) {
                continue;
            }

            if ($this->isAssociationHasMany($product[$associationName])) {
                foreach ($product[$associationName] as &$item) {
                    foreach ($keysToRemove as $key) {
                        unset($item[$key]);
                    }
                }
            } else {
                foreach ($keysToRemove as $key) {
                    unset($product[$associationName][$key]);
                }
            }
        }

        return $product;
    }

    private function isAssociationHasMany(mixed $association): bool
    {
        return is_array($association) && isset($association[0]) && is_array($association[0]);
    }


    public function testProductAdminPricesAsManufacturerWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsMeatManufacturer();
        $this->get($this->Slug->getProductAdmin());
        $this->assertResponseNotContains('product-price-edit-button');
        $this->assertResponseNotContains('product-deposit-edit-button');
        $this->assertResponseNotContains('product-purchase-price-edit-button');
        $this->assertResponseNotContains('purchase-price-tax-for-dialog');
        $this->assertResponseNotContains('tax-for-dialog');
    }

    public function testProductAdminPricesAsManufacturerWithPurchasePriceDisabled(): void
    {
        $this->loginAsMeatManufacturer();
        $this->get($this->Slug->getProductAdmin());
        $this->assertResponseContains('product-price-edit-button');
        $this->assertResponseContains('product-deposit-edit-button');
        $this->assertResponseNotContains('product-purchase-price-edit-button');
        $this->assertResponseNotContains('purchase-price-tax-for-dialog');
        $this->assertResponseContains('tax-for-dialog');
    }

    public function testProductAdminPricesAsSuperadminWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getProductAdmin(5));
        $this->assertResponseContains('product-deposit-edit-button');
        $this->assertResponseContains('product-price-edit-button');
        $this->assertResponseContains('product-purchase-price-edit-button');
        $this->assertResponseContains('purchase-price-tax-for-dialog');
        $this->assertResponseContains('tax-for-dialog');
    }

    public function testEditQuantityOk(): void
    {

        $this->loginAsSuperadmin();

        $this->ajaxPost('/admin/products/ajaxEditQuantity', [
            'productId' => ProductsFixture::ID_ARTICHOKE,
            'alwaysAvailable' => 0,
            'quantity' => 10,
            'quantityLimit' => -5,
            'defaultQuantityAfterSendingOrderLists' => 5,
            'changeReason' => 'change reason',
        ]);

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'StockAvailables',
            ],
        )->first();

        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all')->toArray();
        $this->assertEquals('Die Menge des Produktes <b>Artischocke</b> vom Hersteller <b>Demo Gemüse-Hersteller</b> wurde geändert: Verfügbare Menge: Alter Wert: <b>97</b> Neuer Wert: <b>10</b>, Standard-Menge pro Lieferrhythmus: <b>5</b>, Bestellbar bis zu einer Menge von: <b>-5</b>, Änderungsgrund: <b>change reason</b>.', $actionLogs[0]->text);

        $this->assertEquals(10, $product->stock_available->quantity);
        $this->assertEquals(-5, $product->stock_available->quantity_limit);
        $this->assertEquals(5, $product->stock_available->default_quantity_after_sending_order_lists);

    }

    public function testEditQuantityChangeReasonIsSanitized(): void
    {
        $this->loginAsVegetableManufacturer();
        $reasons = [
            '<b onclick="alert(1)">bold</b> <img src=x onerror=alert(1)><script>alert(1)</script>text' => '<b>bold</b> text',
            '&lt;img src=x onerror=alert(1)&gt; text' => '&lt;img src=x onerror=alert(1)&gt; text',
        ];
        $quantity = 10;
        foreach ($reasons as $reason => $expectedReason) {
            $this->ajaxPost('/admin/products/ajaxEditQuantity', [
                'productId' => ProductsFixture::ID_ARTICHOKE,
                'alwaysAvailable' => 0,
                'quantity' => ++$quantity,
                'defaultQuantityAfterSendingOrderLists' => 5,
                'changeReason' => $reason,
            ]);
            $this->assertJsonOk();
            $actionLog = $this->getTableLocator()->get('ActionLogs')->find()
                ->where(['type' => 'product_quantity_changed'])
                ->orderByDesc('id')
                ->firstOrFail();
            $this->assertStringContainsString('Änderungsgrund: <b>' . $expectedReason . '</b>.', $actionLog->text);
        }
    }

    public function testEditNameAsCustomerIsForbidden(): void
    {
        $this->loginAsCustomer();
        $this->ajaxPost('/admin/products/ajaxEditName', [
            'productId' => ProductsFixture::ID_ARTICHOKE,
            'name' => 'new name',
            'description' => '',
            'descriptionShort' => '',
            'unity' => '',
        ]);
        $this->assertAccessDeniedFlashMessage();

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $this->assertEquals('Artischocke', $productsTable->get(ProductsFixture::ID_ARTICHOKE)->name);
    }

    public function testEditNameOk(): void
    {

        $this->loginAsSuperadmin();

        $this->ajaxPost('/admin/products/ajaxEditName', [
            'productId' => ProductsFixture::ID_ARTICHOKE,
            'name' => 'new name',
            'description' => 'new description',
            'descriptionShort' => 'new description short',
            'unity' => 'new unity',
            'idStorageLocation' => 1,
            'isDeclarationOk' => 1,
            'barcode' => '1234567890123',
        ]);

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'BarcodeProducts',
            ],
        )->first();

        $this->assertEquals('new name', $product->name);
        $this->assertEquals('new description', $product->description);
        $this->assertEquals('new description short', $product->description_short);
        $this->assertEquals('new unity', $product->unity);
        $this->assertEquals(1, $product->id_storage_location);
        $this->assertEquals(1, $product->is_declaration_ok);
        $this->assertEquals('1234567890123', $product->barcode_product->barcode);

        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all')->toArray();
        $this->assertEquals('Das Produkt <b>Artischocke</b> vom Hersteller <b>Demo Gemüse-Hersteller</b> wurde umbenannt in <i>"new name"</i>.', $actionLogs[0]->text);

    }

    public function testEditNameRemovesUnsafeHtml(): void
    {

        $this->loginAsSuperadmin();

        $this->ajaxPost('/admin/products/ajaxEditName', [
            'productId' => ProductsFixture::ID_ARTICHOKE,
            'name' => '<b>new</b> name',
            'description' => '<b>bold</b> <i>italic</i><br><img src="/files/images/test.jpg" onerror="alert(1)"><script>alert(2)</script>',
            'descriptionShort' => '<strong>short</strong><img src="x" onerror="alert(3)">',
            'unity' => 'new unity',
        ]);
        $this->assertJsonOk();

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->get(ProductsFixture::ID_ARTICHOKE);

        $this->assertEquals('new name', $product->name);
        $this->assertEquals('<b>bold</b> <i>italic</i><br /><img src="/files/images/test.jpg" alt="test.jpg" />', $product->description);
        $this->assertEquals('<strong>short</strong>', $product->description_short);

        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $actionLogTexts = implode(' ', $actionLogsTable->find('all')->all()->extract('text')->toList());
        $this->assertStringNotContainsString('onerror', $actionLogTexts);
        $this->assertStringNotContainsString('<script', $actionLogTexts);

    }

    public function testAjaxGetProductsForDropdown(): void
    {
        $this->loginAsSuperadmin();
        $this->ajaxGet('/admin/products/ajaxGetProductsForDropdown/4');
        $this->assertJsonOk();
        $this->assertNotEmpty($this->getJsonDecodedResponse());
        $expectedDropdownData = json_decode(json_encode([
            ['value' => '', 'text' => 'Alle Produkte'],
            ['label' => 'online-5', 'options' => [
                ['value' => '340', 'text' => 'Beuschl - Demo Fleisch-Hersteller'],
                ['value' => '103', 'text' => 'Bratwürstel - Demo Fleisch-Hersteller'],
                ['value' => '347', 'text' => 'Forelle - Demo Fleisch-Hersteller'],
                ['value' => '102', 'text' => 'Frankfurter - Demo Fleisch-Hersteller'],
                ['value' => '348', 'text' => 'Rindfleisch - Demo Fleisch-Hersteller'],
            ]],
        ]));
        $this->assertEquals($expectedDropdownData, $this->getJsonDecodedResponse()->dropdownData);
    }

    private function deleteProduct(int $productId): ?Product
    {
        $this->ajaxPost('/admin/products/ajaxDelete', [
            'productIds' => [$productId]
        ]);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId
            ]
        )->first();
        return $product;
    }

    public function testChangePricesByPercentageIncreaseAsSuperadmin(): void
    {
        $this->loginAsSuperadmin();
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE, ProductsFixture::ID_MILK], '10');
        $this->assertJsonOk();

        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(2.00, $product->gross_price); // 1,82 + 10% = 2,002
        $this->assertEquals(1.818182, $product->price);
        $this->assertEquals(10, $product->tax->rate);

        $product = $this->getProductWithPrices(ProductsFixture::ID_MILK);
        $this->assertEquals(0.909091, $product->price); // main product price of product with attributes is not changed
        $this->assertEquals(0.601770, $product->product_attributes[0]->price); // 0,62 + 10% = 0,68 gross, 13% tax

        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all',
            conditions: [
                'type' => 'product_price_changed',
                'object_type' => 'manufacturers',
            ],
            order: ['object_id' => 'ASC'],
        )->toArray();
        $this->assertCount(2, $actionLogs);
        foreach ($actionLogs as $actionLog) {
            $actionLog->text = str_replace("\u{00A0}", ' ', $actionLog->text); // currency is formatted with non-breaking space
        }
        $this->assertEquals(5, $actionLogs[0]->object_id);
        $this->assertStringContainsString('Die Preise von 2 Produkten wurden um <b>10,00%</b> geändert.', $actionLogs[0]->text);
        $this->assertStringContainsString('<b>Artischocke</b>: ID 346', $actionLogs[0]->text);
        $this->assertStringContainsString('1,82 € → 2,00 €', $actionLogs[0]->text);
        $this->assertEquals(15, $actionLogs[1]->object_id);
        $this->assertStringContainsString('ID 60-10', $actionLogs[1]->text);
        $this->assertStringContainsString('0,62 € → 0,68 €', $actionLogs[1]->text);
    }

    public function testChangePricesByPercentageDecreaseAsAdmin(): void
    {
        $this->loginAsAdmin();
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE], '-10,5');
        $this->assertJsonOk();
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(1.63, $product->gross_price); // 1,82 - 10,5% = 1,6289
        $this->assertEquals(1.481818, $product->price);
    }

    public function testChangePricesByPercentagePricePerUnit(): void
    {
        $this->loginAsSuperadmin();

        // use_weight_as_amount must not be reset
        $unitsTable = TableRegistry::getTableLocator()->get('Units');
        $unitsTable->updateAll(['use_weight_as_amount' => 1], ['id_product_attribute' => 11]);

        $this->changePricesByPercentage([ProductsFixture::ID_TROUT, ProductsFixture::ID_BEEF], '10');
        $this->assertJsonOk();

        $product = $this->getProductWithPrices(ProductsFixture::ID_TROUT);
        $this->assertEquals(1.65, $product->unit_product->price_incl_per_unit);
        $this->assertEquals('g', $product->unit_product->name);
        $this->assertEquals(100, $product->unit_product->amount);
        $this->assertEquals(350, $product->unit_product->quantity_in_units);
        $this->assertEquals(1, $product->unit_product->price_per_unit_enabled);
        $this->assertEquals(0, $product->price);

        $product = $this->getProductWithPrices(ProductsFixture::ID_BEEF);
        $attribute05kg = $product->product_attributes[0]->unit_product_attribute;
        $this->assertEquals(22.00, $attribute05kg->price_incl_per_unit);
        $this->assertEquals('kg', $attribute05kg->name);
        $this->assertEquals(0.5, $attribute05kg->quantity_in_units);
        $this->assertEquals(1, $attribute05kg->use_weight_as_amount);
        $attribute1kg = $product->product_attributes[1]->unit_product_attribute;
        $this->assertEquals(22.00, $attribute1kg->price_incl_per_unit);
        $this->assertEquals('g', $attribute1kg->name);
        $this->assertEquals(500, $attribute1kg->amount);
        $this->assertEquals(300, $attribute1kg->quantity_in_units);
    }

    public function testChangePricesByPercentageInvalidPercentages(): void
    {
        $this->loginAsSuperadmin();
        $expectedErrors = [
            '0' => 'Der Prozentsatz darf nicht 0 sein.',
            '0,0' => 'Der Prozentsatz darf nicht 0 sein.',
            '-100' => 'Der Prozentsatz muss größer als -100 sein.',
            '-150' => 'Der Prozentsatz muss größer als -100 sein.',
            'abc' => 'Der Prozentsatz muss eine Zahl sein.',
            '' => 'Bitte gib einen Prozentsatz ein.',
        ];
        foreach ($expectedErrors as $percentage => $expectedError) {
            $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE], (string) $percentage);
            $this->assertJsonError();
            $this->assertEquals($expectedError, $this->getJsonDecodedResponse()->msg);
        }
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(1.652893, $product->price);
    }

    public function testChangePricesByPercentageNeverBelowZero(): void
    {
        $this->loginAsSuperadmin();
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE], '-99');
        $this->assertJsonOk();
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(0.02, $product->gross_price); // 1,82 - 99% = 0,0182
    }

    public function testChangePricesByPercentageInvalidPricePerUnitRollsBackAllChanges(): void
    {
        $this->loginAsSuperadmin();
        // trout: 1,50 € / 100 g - 99,99% = 0,00 € => price per unit needs to be greater than 0
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE, ProductsFixture::ID_TROUT], '-99,99');
        $this->assertJsonError();
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(1.652893, $product->price);
        $product = $this->getProductWithPrices(ProductsFixture::ID_TROUT);
        $this->assertEquals(1.50, $product->unit_product->price_incl_per_unit);
    }

    public function testChangePricesByPercentageWithoutProducts(): void
    {
        $this->loginAsSuperadmin();
        $this->changePricesByPercentage([], '10');
        $this->assertJsonError();
        $this->assertEquals('Bitte wähle mindestens ein Produkt aus.', $this->getJsonDecodedResponse()->msg);
    }

    public function testChangePricesByPercentageAsManufacturerOwnProducts(): void
    {
        $this->loginAsMeatManufacturer();
        $this->changePricesByPercentage([ProductsFixture::ID_TROUT], '10');
        $this->assertJsonOk();
        $product = $this->getProductWithPrices(ProductsFixture::ID_TROUT);
        $this->assertEquals(1.65, $product->unit_product->price_incl_per_unit);
    }

    public function testChangePricesByPercentageAsManufacturerForeignProduct(): void
    {
        $this->loginAsMeatManufacturer();
        $this->changePricesByPercentage([ProductsFixture::ID_TROUT, ProductsFixture::ID_ARTICHOKE], '10');
        $this->assertAccessDeniedFlashMessage();
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(1.652893, $product->price);
        $product = $this->getProductWithPrices(ProductsFixture::ID_TROUT);
        $this->assertEquals(1.50, $product->unit_product->price_incl_per_unit);
    }

    public function testChangePricesByPercentageAsManufacturerWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsMeatManufacturer();
        $this->changePricesByPercentage([ProductsFixture::ID_TROUT], '10');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testChangePricesByPercentageAsSuperadminWithPurchasePriceEnabled(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsSuperadmin();
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE], '10');
        $this->assertAccessDeniedFlashMessage();
        $product = $this->getProductWithPrices(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals(1.652893, $product->price);
    }

    public function testChangePricesByPercentageAsCustomer(): void
    {
        $this->loginAsCustomer();
        $this->changePricesByPercentage([ProductsFixture::ID_ARTICHOKE], '10');
        $this->assertAccessDeniedFlashMessage();
    }

    /**
     * @param array<int|string> $productIds
     */
    private function changePricesByPercentage(array $productIds, string $percentage): void
    {
        $this->ajaxPost('/admin/products/ajaxChangePricesByPercentage', [
            'productIds' => $productIds,
            'percentage' => $percentage,
        ]);
    }

    private function getProductWithPrices(int $productId): Product
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        return $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ],
            contain: [
                'Taxes',
                'UnitProducts',
                'ProductAttributes.UnitProductAttributes',
            ],
        )->first();
    }

    private function doPurchasePriceChange(string|int $productId, string $price): ?Product
    {

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $ids = $productsTable->getProductIdAndAttributeId($productId);

        $this->ajaxPost('/admin/products/ajaxEditPurchasePrice', [
            'productId' => $productId,
            'purchasePrice' => $price,
        ]);

        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $ids['productId'],
            ],
            contain: [
                'ProductAttributes.PurchasePriceProductAttributes',
                'ProductAttributes.UnitProductAttributes',
                'PurchasePriceProducts',
                'UnitProducts',
            ],
        )->first();

        return $product;

    }

    private function assertSellingPriceChange(
        string|int   $productId,
        string|float $price,
        string|float $expectedNetPrice,
        string|float $taxRate,
        bool         $pricePerUnitEnabled = false,
        string|float $priceInclPerUnit = 0,
        string       $priceUnitName = '',
        float        $priceUnitAmount = 0,
        float        $priceQuantityInUnits = 0,
        bool         $changeOpenOrderDetails = false,
    ): void
    {
        $price = Configure::read('app.numberHelper')->parseFloatRespectingLocale($price);
        $expectedNetPrice = Configure::read('app.numberHelper')->parseFloatRespectingLocale($expectedNetPrice);
        $this->changeProductPrice($productId, $price, $pricePerUnitEnabled, $priceInclPerUnit, $priceUnitName, $priceUnitAmount, $priceQuantityInUnits, $changeOpenOrderDetails);
        $this->assertJsonOk();
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $netPrice = $productsTable->getNetPrice($price, $taxRate);
        $this->assertEquals(floatval($expectedNetPrice), $netPrice);
    }

    private function assertTaxChange(
        string|int      $productId,
        int             $newSellingPriceTaxId,
        int             $expectedSellingPriceTaxId,
        ?int            $newPurchasePriceTaxId = null,
        null|int|string $expectedPurchasePriceTaxId = null,
    ): Product
    {
        $data = [
            'productId' => $productId,
            'taxId' => $newSellingPriceTaxId,
        ];
        if ($newPurchasePriceTaxId !== null) {
            $data['purchasePriceTaxId'] = $newPurchasePriceTaxId;
        }

        $this->ajaxPost('/admin/products/ajaxEditTax', $data);

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ],
            contain: [
                'Taxes',
                'ProductAttributes.PurchasePriceProductAttributes',
                'Manufacturers',
                'PurchasePriceProducts',
            ],
        )->first();
        $this->assertEquals($product->id_tax, $expectedSellingPriceTaxId);

        if ($expectedPurchasePriceTaxId === 'empty') {
            $this->assertEmpty($product->purchase_price_product);
        } else {
            if ($expectedPurchasePriceTaxId !== null) {
                $this->assertEquals($product->purchase_price_product->tax_id, $expectedPurchasePriceTaxId);
            }
        }

        return $product;

    }

    public function testUploadAndDeleteProductImage(): void
    {
        $this->loginAsAdmin();

        $filename = 'img/tests/test-image.jpg';
        $imagesTable = TableRegistry::getTableLocator()->get('Images');

        // START upload image
        $this->ajaxPost('/admin/products/ajaxSaveUploadedImageProduct', [
            'objectId' => ProductsFixture::ID_LUNG_STEW,
            'filename' => $filename,
        ]);

        $this->assertJsonOk();
        $imageId = $this->getJsonDecodedResponse()->imageId;

        $imageIdAsPath = $this->Html->getProductImageIdAsPath($imageId);
        $thumbsPath = $this->Html->getProductThumbsPath($imageIdAsPath);
        $expectedFilesizes = [4224, 12364, 36656];
        $i = 0;
        foreach (Configure::read('app.productImageSizes') as $thumbSize => $options) {
            $thumbsFileName = $thumbsPath . DS . $imageId . $options['suffix'] . '.' . 'jpg';
            $this->assertEquals($expectedFilesizes[$i], file_exists($thumbsFileName));
            $this->assertTrue(file_exists($thumbsFileName));
            $i++;
        }

        $image = $imagesTable->find('all',
            conditions: [
                'Images.id_image' => $imageId,
            ],
        )->first();
        $this->assertNotEmpty($image);

        // START delete image
        $this->post('/admin/products/deleteImage/' . ProductsFixture::ID_LUNG_STEW, []);

        foreach (Configure::read('app.productImageSizes') as $thumbSize => $options) {
            $thumbsFileName = $thumbsPath . DS . $imageId . $options['suffix'] . '.' . 'jpg';
            $this->assertFalse(file_exists($thumbsFileName));
        }

        $image = $imagesTable->find('all',
            conditions: [
                'Images.id_image' => $imageId,
            ],
        )->first();
        $this->assertEmpty($image);

    }

    /**
     * @param array<string, mixed> $data
     */
    private function addProduct(array $data): void
    {
        $this->ajaxPost('/admin/products/ajaxAdd', $data);
    }

}
