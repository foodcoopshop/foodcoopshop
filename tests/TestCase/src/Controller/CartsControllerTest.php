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
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestEmailTransport;
use App\Services\DeliveryRhythmService;
use Cake\I18n\Date;
use App\Model\Entity\Customer;
use App\Model\Entity\Cart;
use App\Model\Entity\OrderDetail;
use Cake\ORM\TableRegistry;
use App\Test\Fixture\ProductsFixture;
use App\Test\Fixture\ShoppingListsFixture;

class CartsControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use EmailTrait;
    use LoginTrait;

    public function testAddLoggedOut(): void
    {
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2);
        $this->assertRegExpWithUnquotedString('Zum Bestellen <a href="/anmelden">bitte zuerst anmelden oder neu registrieren</a>.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddAsManufacturer(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2);
        $this->assertRegExpWithUnquotedString('Herstellern steht diese Funktion leider nicht zur Verfügung.', $this->getJsonDecodedResponse()->msg);
        $this->assertJsonError();
    }

    public function testAddWrongProductIdInteger(): void
    {
        $this->loginAsCustomer();
        $response = $this->addProductToCart(8787, 2);
        $this->assertRegExpWithUnquotedString('Das Produkt mit der ID 8787 ist nicht vorhanden.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddWrongProductIdString(): void
    {
        $this->loginAsCustomer();
        $response = $this->addProductToCart('test', 2);
        $this->assertRegExpWithUnquotedString('Das Produkt mit der ID 0 ist nicht vorhanden.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductAmountInvalid(): void
    {
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 251);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>251</b> ist nicht gültig.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductAmountNotAvailableAnyMore(): void
    {
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 98);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>98</b> des Produktes <b>Artischocke</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 97', $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductAmountNotAvailableAnyMoreProductAlreadyInCart(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 95);
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 3);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>98</b> des Produktes <b>Artischocke</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 97', $response->msg);
        $this->assertRegExpWithUnquotedString('Das Produkt liegt bereits im Warenkorb, die Menge kann dort angepasst werden.', $response->msg);
        $this->assertJsonError();
    }

    public function testOrderProductWithNegativeDeposit(): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->changeDeposit([
            [ProductsFixture::ID_ARTICHOKE => -10]
        ]);
        $productsTable->changePrice([
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => 0]],
        ]);

        $customersTable = TableRegistry::getTableLocator()->get('Customers');
        $creditBalanceBeforeOrder = $customersTable->getCreditBalance(Configure::read('test.customerId'));
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2);
        $this->finishCart();
        $creditBalanceAfterOrder = $customersTable->getCreditBalance(Configure::read('test.customerId'));
        $creditOrderDifference = $creditBalanceAfterOrder - $creditBalanceBeforeOrder;
        $this->assertEquals(20, $creditOrderDifference);
    }

    public function testAddProductWithoutCredit(): void
    {
        $this->resetCustomerCreditBalance();
        $this->changeConfiguration('FCS_MINIMAL_CREDIT_BALANCE', 0);
        $this->loginAsCustomer();
        // test product without attribute and deposit
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 8);
        $errorMessage = 'Das Produkt um <b>15,06 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        // test product without attribute and NO deposit
        $response = $this->addProductToCart(ProductsFixture::ID_GARLIC, 1);
        $errorMessage = 'Das Produkt um <b>0,64 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        // test product with attribute and deposit
        $errorMessage = 'Das Produkt um <b>9,18 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $response = $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 14);
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        $this->assertJsonError();
        // test product with attribute and NO deposit
        $errorMessage = 'Das Produkt um <b>10,00 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $response = $this->addProductToCart(ProductsFixture::ID_BEEF_0_5KG, 1);
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductWithPricePerUnitWithoutCredit(): void
    {
        $this->resetCustomerCreditBalance();
        $this->changeConfiguration('FCS_MINIMAL_CREDIT_BALANCE', 0);
        $this->loginAsCustomer();
        // test product without attribute
        $response = $this->addProductToCart(ProductsFixture::ID_TROUT, 1);
        $errorMessage = 'Das Produkt um <b>5,25 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        // test product with attribute
        $errorMessage = 'Das Produkt um <b>10,00 €</b> kann nicht in den Warenkorb gelegt werden, bitte lade neues Guthaben auf.<br />Dein Guthaben abzüglich Warenwert und Pfand beträgt <b>0,00 €</b>, du kannst bis <b>0,00 €</b> bestellen.';
        $response = $this->addProductToCart(ProductsFixture::ID_BEEF_0_5KG, 1);
        $this->assertRegExpWithUnquotedString($errorMessage, $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductWithPricePerUnitWithoutCreditAndPurchasePriceCustomer(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->changeCustomer(Configure::read('test.customerId'), 'shopping_price', Customer::PURCHASE_PRICE);
        $this->resetCustomerCreditBalance();
        $this->changeConfiguration('FCS_MINIMAL_CREDIT_BALANCE', 0);
        $this->loginAsCustomer();
        // test product without attribute
        $this->addProductToCart(ProductsFixture::ID_TROUT, 1);
        $this->assertJsonOk();
    }

    public function testAddProductDeliveryRhythmIndividualOrderNotPossibleAnyMore(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm((int) ProductsFixture::ID_ARTICHOKE, '0-individual', '2018-12-14', '2018-07-12');
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->assertRegExpWithUnquotedString('Das Produkt <b>Artischocke</b> kann nicht mehr bestellt werden.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddProductDeliveryRhythmIndividualOrderPossible(): void
    {
        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm((int) ProductsFixture::ID_ARTICHOKE, '0-individual', '2035-12-14', '2035-07-12');
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->assertJsonOk();
    }

    public function testOrderAlwaysAvailableWithNotEnoughQuantityForProductAttribute(): void
    {
        $originalQuantity = 2;
        $this->doPrepareAlwaysAvailable(ProductsFixture::ID_MILK_0_5L, $originalQuantity);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productsTable->getProductIdAndAttributeId(ProductsFixture::ID_MILK_0_5L)['productId'],
            ],
            contain: [
                'ProductAttributes.StockAvailables',
            ],
        )->first();
        // quantity must not have changed
        $this->assertEquals($originalQuantity, $product->product_attributes[0]->stock_available->quantity);
    }

    public function testOrderAlwaysAvailableWithNotEnoughQuantityForProduct(): void
    {
        $originalQuantity = 2;
        $this->doPrepareAlwaysAvailable(ProductsFixture::ID_ARTICHOKE, $originalQuantity);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'StockAvailables',
            ],
        )->first();
        // quantity must not have changed
        $this->assertEquals($originalQuantity, $product->stock_available->quantity);
    }

    public function testOrderAlwaysAvailableWithNotEnoughQuantityForEnabledStockProduct(): void
    {
        $originalQuantity = 2;
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $this->changeManufacturer(5, 'stock_management_enabled', 1);
        $productsTable->changeIsStockProduct([[ProductsFixture::ID_ARTICHOKE => true]]);
        $productsTable->changeQuantity([[ProductsFixture::ID_ARTICHOKE => [
            'always_available' => 1,
            'quantity' => $originalQuantity,
        ]]]);
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 50);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>50</b> des Produktes <b>Artischocke</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 2', $response->msg);
    }

    public function testOrderAlwaysAvailableWithNotEnoughQuantityForEnabledStockProductAttributes(): void
    {
        $originalQuantity = 2;
        $this->changeManufacturer(15, 'stock_management_enabled', 1);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productId = $productsTable->getProductIdAndAttributeId(ProductsFixture::ID_MILK_0_5L)['productId'];
        $productsTable->changeIsStockProduct([[$productId => true]]);
        $productsTable->changeQuantity([[ProductsFixture::ID_MILK_0_5L => [
            'always_available' => 1,
            'quantity' => $originalQuantity,
        ]]]);
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 50);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>50</b> der Variante <b>0,5l</b> des Produktes <b>Milch</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 2', $response->msg);
    }

    public function testStockManagementEnabledIsStockProductFalseAndQuantityLimitLessThanZero(): void
    {
        $this->changeManufacturer(15, 'stock_management_enabled', 1);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productId = $productsTable->getProductIdAndAttributeId(ProductsFixture::ID_MILK_0_5L)['productId'];
        $productsTable->changeIsStockProduct([[$productId => false]]);
        $productsTable->changeQuantity([[ProductsFixture::ID_MILK_0_5L => [
            'always_available' => 0,
            'quantity' => 0,
            'quantity_limit' => -5,
        ]]]);
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>1</b> der Variante <b>0,5l</b> des Produktes <b>Milch</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 0', $response->msg);
    }

    /**
     * very rarely product ids were mixed
     */
    public function testDecreaseQuantityIfProductWithAttributeWasInSameCart(): void
    {
        $this->changeManufacturer(5, 'stock_management_enabled', 0);
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->changeIsStockProduct([[ProductsFixture::ID_ARTICHOKE => false]]);
        $productsTable->changeQuantity([[ProductsFixture::ID_ARTICHOKE => [
            'always_available' => 0,
            'quantity' => 6,
            'quantity_limit' => 0,
            'sold_out_limit' => 0,
        ]]]);
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->addProductToCart(ProductsFixture::ID_BEEF_1KG, 5);
          $this->finishCart();
        $this->checkStockAvailable(ProductsFixture::ID_ARTICHOKE, 5);
    }

    private function doPrepareAlwaysAvailable(string|int $productId, float $originalQuantity): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->changeQuantity([[$productId => [
            'always_available' => 1,
            'quantity' => $originalQuantity,
        ]]]);
        $this->loginAsCustomer();
        $this->addProductToCart($productId, 50);
        $this->assertJsonOk();
        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->assertTrue(is_int($cartId), 'cart not finished correctly');
    }

    public function testRemoveProduct(): void
    {
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2);
        $this->assertJsonOk();
        // the frontend renders the cart only with the data of the response
        $this->assertCount(1, $response->cartData->products);
        $this->assertEquals(ProductsFixture::ID_ARTICHOKE, $response->cartData->products[0]->productId);
        $this->assertEquals(2, $response->cartData->amountSum);
        $this->assertEquals($response->cartData->productSum + $response->cartData->depositSum, $response->cartData->totalSum);
        $response = $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, -1);
        $this->assertJsonOk();
        $this->assertEquals(1, $response->cartData->products[0]->amount);
        $response = $this->removeProduct(ProductsFixture::ID_ARTICHOKE);
        $this->assertEquals([], $response->cartData->products);
        $this->assertEquals(0, $response->cartData->totalSum);
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals([], $cart->products, 'cart must be empty');
        $this->assertJsonOk();
        $response = $this->removeProduct(ProductsFixture::ID_ARTICHOKE);
        $this->assertRegExpWithUnquotedString('Produkt ' . ProductsFixture::ID_ARTICHOKE . ' war nicht in Warenkorb vorhanden.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddedProductWithoutAttributesInCartAndOnFinishProductHasAttributes(): void
    {
        $this->loginAsSuperadmin();
        $productId = 103;
        $this->addProductToCart($productId, 1);
        $this->assertJsonOk();
        $productAttributesTable = TableRegistry::getTableLocator()->get('ProductAttributes');
        $productAttributesTable = $this->getTableLocator()->get('ProductAttributes');
        $productAttributesTable->add($productId, 35);
        $this->finishCart();
        $this->checkValidationError();
        $this->assertRegExpWithUnquotedString('Dem Produkt wurden in der Zwischenzeit Varianten hinzugef', $this->_getBodyAsString());
    }

    public function testRemoveProductIfProductAttributeWasDeletedAndOtherProductAttributesExistAfterAddingToCart(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->get(60);
        $product->active = APP_OFF;
        $productsTable->save($product);

        $cartProductsTable = TableRegistry::getTableLocator()->get('CartProducts');
        $cartProduct = $cartProductsTable->get(3);
        $cartProduct->id_product_attribute = 5000;
        $cartProductsTable->save($cartProduct);

        $this->removeProduct(ProductsFixture::ID_MILK_0_5L);
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals([], $cart->products, 'cart must be empty');
        $this->assertJsonOk();
    }

    public function testProductPlacedInCart(): void
    {
        $this->loginAsSuperadmin();

        $amount1 = 2;
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, $amount1);
        $this->assertJsonOk();

        // check if product was placed in cart
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals(ProductsFixture::ID_ARTICHOKE, $cart->products[0]['productId'], 'product id not found in cart');
        $this->assertEquals($amount1, $cart->products[0]['amount'], 'amount not found in cart or amount wrong');
    }

    public function testAttributePlacedInCart(): void
    {
        $this->loginAsSuperadmin();
        $amount2 = 3;
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, $amount2);
        $this->assertJsonOk();
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals(ProductsFixture::ID_MILK_0_5L, $cart->products[0]['productId'], 'product id not found in cart');
        $this->assertEquals($amount2, $cart->products[0]['amount'], 'amount not found in cart or amount wrong');
    }

    public function testAddTooManyProducts(): void
    {
        $this->loginAsSuperadmin();
        $amount = 1;
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, $amount);
        $this->addTooManyProducts(ProductsFixture::ID_ARTICHOKE, 250, $amount, 'Die gewünschte Menge <b>251</b> des Produktes <b>Artischocke</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 97', 0);
    }

    public function testAddTooManyAttributes(): void
    {
        $this->loginAsCustomer();
        $amount = 1;
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, $amount);
        $this->addTooManyProducts(ProductsFixture::ID_MILK_0_5L, 48, 1, 'Die gewünschte Menge <b>49</b> der Variante <b>0,5l</b> des Produktes <b>Milch</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 19', 0);
    }

    public function testProductDeactivatedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $this->changeProductStatus(ProductsFixture::ID_ARTICHOKE, APP_OFF);
        $this->finishCart();
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/Das Produkt (.*) ist leider nicht mehr aktiviert und somit nicht mehr bestellbar./', $this->_getBodyAsString());
        $this->changeProductStatus(ProductsFixture::ID_ARTICHOKE, APP_ON);
    }

    public function testManufacturerDeactivatedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $manufacturerId = 5;
        $this->changeManufacturerStatus($manufacturerId, APP_OFF);
        $this->finishCart();
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/Der Hersteller des Produktes (.*) hat entweder Lieferpause oder er ist nicht mehr aktiviert und das Produkt ist somit nicht mehr bestellbar./', $this->_getBodyAsString());
        $this->changeManufacturerStatus($manufacturerId, APP_ON);
    }

    public function testManufacturerDeliveryBreakActivatedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $manufacturerId = 5;
        $this->changeManufacturerNoDeliveryDays($manufacturerId, (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb());
        $this->finishCart();
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/Der Hersteller des Produktes (.*) hat entweder Lieferpause oder er ist nicht mehr aktiviert und das Produkt ist somit nicht mehr bestellbar./', $this->_getBodyAsString());
    }

    public function testManufacturerDeliveryBreakActivatedWhileShoppingWithStockProduct(): void
    {
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_GARLIC, 1);
        $this->checkCartStatus();

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->save(
            $productsTable->patchEntity(
                $productsTable->get(ProductsFixture::ID_GARLIC),
                [
                    'is_stock_product' => '1',
                ]
            )
        );

        $manufacturerId = 5;
        $this->changeManufacturerNoDeliveryDays($manufacturerId, (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb());
        $this->finishCart();

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);
        $this->assertEquals(ProductsFixture::ID_GARLIC, $cart->cart_products[0]->id_product);
    }

    public function testGlobalDeliveryBreakActivatedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();
        $this->changeConfiguration('FCS_NO_DELIVERY_DAYS_GLOBAL', (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb());
        $this->loginAsSuperadmin();
        $this->finishCart(0, 0);
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/(.*) hat die Lieferpause aktiviert und das Produkt (.*) ist nicht mehr bestellbar./', $this->_getBodyAsString());
    }

    public function testProductStockAvailableDecreasedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $this->changeStockAvailable(ProductsFixture::ID_ARTICHOKE, 1);
        $this->finishCart();
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/Menge <b>2/', $this->_getBodyAsString());
        $this->assertResponseContains('Menge: 1');
        $this->changeStockAvailable(ProductsFixture::ID_ARTICHOKE, 98); // reset to old stock available
    }

    public function testAttributeStockAvailableDecreasedWhileShopping(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $this->changeStockAvailable(ProductsFixture::ID_MILK_0_5L, 1);
        $this->finishCart();
        $this->checkValidationError();
        $this->assertMatchesRegularExpression('/Menge \<b\>3/', $this->_getBodyAsString());
        $this->assertResponseContains('Menge: 1');
        $this->changeStockAvailable(ProductsFixture::ID_MILK_0_5L, 20); // reset to old stock available
    }

    public function testAddAndOrderProductCustomerCanSelectPickupDayWithGlobalDeliveryBreakSameDay(): void
    {
        $this->changeConfiguration('FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY', 1);
        $this->changeConfiguration('FCS_NO_DELIVERY_DAYS_GLOBAL', Configure::read('app.timeHelper')->getCurrentDateForDatabase());
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->assertJsonOk();
        $this->finishCart(1, 1, '', Configure::read('app.timeHelper')->getCurrentDateForDatabase());
        $this->assertResponseNotContains('hat die Lieferpause aktiviert');
    }

    public function testCustomerCanSelectPickupDayFinishWithPickupDayValidation(): void
    {
        $this->changeConfiguration('FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY', 1);
        $tomorrow = $this->Time->getTomorrowForDatabase();
        $this->changeConfiguration('FCS_NO_DELIVERY_DAYS_GLOBAL', $tomorrow);
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();
        $this->finishCart();
        $this->assertResponseContains('Bitte wähle einen Abholtag aus.');
        $this->finishCart();
        $this->assertResponseContains('Bitte wähle einen Abholtag aus.');
        $this->finishCart(1, 1, '', '2020-01-01'); // do not allow past pickup days
        $this->assertResponseContains('Der Abholtag ist nicht gültig.');
        $this->finishCart(1, 1, '', $tomorrow); // pickup day has value of FCS_NO_DELIVERY_DAYS_GLOBAL
        $this->assertResponseContains('Der Abholtag ist nicht gültig.');
    }

    public function testCustomerCanSelectPickupDayFinishWithCorrectPickupDayAndComment(): void
    {

        $pickupDay = $this->Time->getTomorrowForDatabase();
        $comment = 'this is the <b>comment</b>';

        $this->changeConfiguration('FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY', 1);
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();
        $this->finishCart(1, 1, $comment, $pickupDay);

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();

        $cart = $this->getCartById($cartId);
        $this->checkOrderDetails($cart->cart_products[0]->order_detail, 'Artischocke : Stück', 2, 0, 1, 3.3, 3.64, 0.17, 0.34, 10, $pickupDay);

        $pickupDaysTable = $this->getTableLocator()->get('PickupDays');
        $pickupDayEntity = $pickupDaysTable->find('all')->toArray();
        $this->assertEquals(1, count($pickupDayEntity));
        $this->assertEquals($pickupDay, $pickupDayEntity[0]->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Database')));

        $this->assertMailSubjectContainsAt(0, 'Bestellbestätigung');
        $this->assertMailContainsHtmlAt(0, 'Abholtag: <b> ' . $this->Time->getDateFormattedWithWeekday(strtotime($pickupDay)) . '</b>');
        $this->assertMailContainsHtmlAt(0, 'Kommentar: "<b>this is the comment</b>"');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailSuperadmin'));
    }

    public function testFinishCartCheckboxesValidation(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();
        $this->finishCart(0, 0);
        $this->assertResponseContains('Bitte akzeptiere die AGB.');
        $this->assertResponseContains('Bitte akzeptiere die Information über das Rücktrittsrecht und dessen Ausschluss.');
    }

    public function testFinishCartOrderCommentValidation(): void
    {
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();
        $this->finishCart(1, 1, 'Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa. Cum sociis natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus. Donec quam felis, ultricies nec, pellentesque eu, pretium quis, sem. Nulla consequat massa quis enim. Donec pede justo, fringilla vel, aliquet nec, vulputate eget, arcu. In enim justo, rhoncus ut, imperdiet a, venenatis vitae, justo. Nullam dictum felis eu pede mollis pretium. Integer tincidunt. Cras dapibus. Vivamus elementum semper nisi. Aenean vulputate eleifend tellus. Aenean leo ligula, porttitor eu, consequat vitae, eleifend ac, enim. Aliquam lorem ante, dapibus in, viverra quis, feugiat a, tellus. Phasellus viverra nulla ut metus varius laoreet. Quisque rutrum. Aenean imperdiet. Etiam ultricies nisi vel augue. Curabitur ullamcorper ultricies nisi. Nam eget dui. Etiam rhoncus. Maecenas tempus, tellus eget condimentum rhoncus, sem quam semper libero, sit amet adipiscing sem neque sed ipsum. Nam quam nunc, blandit vel, luctus pulvinar, hendrerit id, lorem. Maecenas nec odio et ante tincidunt tempus. Donec vitae sapien ut libero venenatis faucibus. Nullam quis ante. Etiam sit amet orci eget eros faucibus tincidunt. Duis leo. Sed fringilla mauris sit amet nibh. Donec sodales sagittis magna. Sed consequat, leo eget bibendum sodales, augue velit cursus nunc, adfasfd sa');
        $this->assertResponseContains('Bitte gib maximal 500 Zeichen ein.');
    }

    public function testFinishCartWithMinimalCreditBalanceCheck(): void
    {
        $this->loginAsAdmin();
        $this->fillCart();
        $this->changeConfiguration('FCS_MINIMAL_CREDIT_BALANCE', 0);
        $this->finishCart();
        $this->assertResponseContains('Bitte lade neues Guthaben auf.');
        $this->assertResponseContains('-8,64');
        $this->assertMailCount(0);
    }

    public function testFinishWithPurchasePriceIncludingProductsWithoutPurchasePrice(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsAdmin();

        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES_1KG, 1);
        $this->addProductToCart(ProductsFixture::ID_LUNG_STEW, 1);
        $unitsTable = TableRegistry::getTableLocator()->get('Units');
        $unitsTable = $this->getTableLocator()->get('Units');
        $unitsTable->saveUnits(ProductsFixture::ID_ARTICHOKE, 12, false, 1, 'kg', 1, 0.4, 0);
        $unitsTable->saveUnits(ProductsFixture::ID_TROUT, 0, false, 1, 'kg', 1, 0.4, 0);

        $this->addAllDifferentProductTypesToCart();
        $this->finishCart();
        // product and missing pp per piece
        $this->assertMatchesRegularExpression('/Das Produkt (.*)Beuschl(.*) kann aufgrund von fehlenden Produktdaten zur Zeit leider nicht bestellt werden./', $this->_getBodyAsString());
        // product and missing pp per unit
        $this->assertMatchesRegularExpression('/Das Produkt (.*)Forelle(.*) kann aufgrund von fehlenden Produktdaten zur Zeit leider nicht bestellt werden./', $this->_getBodyAsString());
        // attribute and missing pp per piece
        $this->assertMatchesRegularExpression('/Die Variante (.*)1 kg(.*) des Produktes (.*)Lagerprodukt mit Varianten(.*) kann aufgrund von fehlenden Produktdaten zur Zeit leider nicht bestellt werden./', $this->_getBodyAsString());
        // attribute and missing pp per unit
        $this->assertMatchesRegularExpression('/Die Variante (.*)1 kg(.*) des Produktes (.*)Rindfleisch(.*) kann aufgrund von fehlenden Produktdaten zur Zeit leider nicht bestellt werden./', $this->_getBodyAsString());
    }

    public function testFinishWithPickupDayCommentNotification(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);

        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $pickupDayComment = 'this is a valid pickup day comment';
        $this->finishCart(1, 1, $pickupDayComment);

        $this->assertMailCount(2);
        $this->assertMailSubjectContainsAt(0, 'Neuer Bestell-Kommentar von Demo Superadmin');
        $this->assertMailContainsAt(0, $pickupDayComment);

    }

    public function testFinishWithPurchasePriceOk(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->loginAsAdmin();
        $this->addAllDifferentProductTypesToCart();

        $purchasePriceProductsTable = TableRegistry::getTableLocator()->get('PurchasePriceProducts');
        $purchasePriceProductsTable = $this->getTableLocator()->get('PurchasePriceProducts');
        $entity = $purchasePriceProductsTable->newEntity(
            [
                'product_id' => ProductsFixture::ID_LUNG_STEW,
                'tax_id' => 2,
                'price' => 1.072727,
            ],
        );
        $purchasePriceProductsTable->save($entity);
        $this->addProductToCart(ProductsFixture::ID_LUNG_STEW, 2);
        $this->addProductToCart(ProductsFixture::ID_CHARD, 1);
        $this->finishCart();

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);

        $objectA = $cart->cart_products[0]->order_detail; // Artischocke
        $objectB = $cart->cart_products[1]->order_detail; // Forelle
        $objectC = $cart->cart_products[2]->order_detail; // Rindfleisch
        $objectD = $cart->cart_products[3]->order_detail; // Milch
        $objectE = $cart->cart_products[4]->order_detail; // Beuschl
        $objectF = $cart->cart_products[5]->order_detail; // Mangold

        $this->assertEmpty($objectA->order_detail_unit);
        $this->assertEquals($objectB->order_detail_unit->purchase_price_incl_per_unit, 0.98);
        $this->assertEquals($objectC->order_detail_unit->purchase_price_incl_per_unit, 14);
        $this->assertEmpty($objectD->order_detail_unit);
        $this->assertEmpty($objectE->order_detail_unit);
        $this->assertEmpty($objectF->order_detail_unit);

        $this->assertEquals($objectA->order_detail_purchase_price->tax_rate, 20);
        $this->assertEquals($objectB->order_detail_purchase_price->tax_rate, 13);
        $this->assertEquals($objectC->order_detail_purchase_price->tax_rate, 13);
        $this->assertEquals($objectD->order_detail_purchase_price->tax_rate, 10);
        $this->assertEquals($objectE->order_detail_purchase_price->tax_rate, 10);
        $this->assertEquals($objectF->order_detail_purchase_price->tax_rate, 0);

        $this->assertEquals($objectA->order_detail_purchase_price->total_price_tax_incl, 2.88);
        $this->assertEquals($objectB->order_detail_purchase_price->total_price_tax_incl, 10.29);
        $this->assertEquals($objectC->order_detail_purchase_price->total_price_tax_incl, 25.2);
        $this->assertEquals($objectD->order_detail_purchase_price->total_price_tax_incl, 0.28);
        $this->assertEquals($objectE->order_detail_purchase_price->total_price_tax_incl, 2.36);
        $this->assertEquals($objectF->order_detail_purchase_price->total_price_tax_incl, 1.07);

        $this->assertEquals($objectA->order_detail_purchase_price->total_price_tax_excl, 2.40);
        $this->assertEquals($objectB->order_detail_purchase_price->total_price_tax_excl, 9.11);
        $this->assertEquals($objectC->order_detail_purchase_price->total_price_tax_excl, 22.30);
        $this->assertEquals($objectD->order_detail_purchase_price->total_price_tax_excl, 0.25);
        $this->assertEquals($objectE->order_detail_purchase_price->total_price_tax_excl, 2.14);
        $this->assertEquals($objectF->order_detail_purchase_price->total_price_tax_excl, 1.07);

        $this->assertEquals($objectA->order_detail_purchase_price->tax_unit_amount, 0.24);
        $this->assertEquals($objectB->order_detail_purchase_price->tax_unit_amount, 0.39);
        $this->assertEquals($objectC->order_detail_purchase_price->tax_unit_amount, 0.97);
        $this->assertEquals($objectD->order_detail_purchase_price->tax_unit_amount, 0.03);
        $this->assertEquals($objectE->order_detail_purchase_price->tax_unit_amount, 0.11);
        $this->assertEquals($objectF->order_detail_purchase_price->tax_unit_amount, 0);

        $this->assertEquals($objectA->order_detail_purchase_price->tax_total_amount, 0.48);
        $this->assertEquals($objectB->order_detail_purchase_price->tax_total_amount, 1.17);
        $this->assertEquals($objectC->order_detail_purchase_price->tax_total_amount, 2.91);
        $this->assertEquals($objectD->order_detail_purchase_price->tax_total_amount, 0.03);
        $this->assertEquals($objectE->order_detail_purchase_price->tax_total_amount, 0.22);
        $this->assertEquals($objectF->order_detail_purchase_price->tax_total_amount, 0);

    }

    public function testDecreaseStockAvailableForMultipleAttributesOfOneProduct(): void
    {
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES_0_5KG_PRICE_PER_UNIT, 1);
        $this->finishCart();
        $this->checkStockAvailable(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES_0_5KG_PRICE_PER_UNIT, 4);
        $this->checkStockAvailable(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES_1KG, 999); // must be same as before fnishing order
    }

    public function testIsSubscribeNewsletterLinkAddedToMail(): void
    {
        $this->changeConfiguration('FCS_NEWSLETTER_ENABLED', 1);
        $this->changeCustomer(Configure::read('test.superadminId'), 'newsletter_enabled', 0);
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->finishCart();
        $this->assertMailContainsAt(0, 'Du kannst unseren Newsletter <a href="' . Configure::read('App.fullBaseUrl') . '/admin/customers/profile">im Admin-Bereich unter "Meine Daten"</a> abonnieren.');
    }

    public function testIsSubscribeNewsletterLinkNotAddedToMail(): void
    {
        $this->changeConfiguration('FCS_NEWSLETTER_ENABLED', 1);
        $this->changeCustomer(Configure::read('test.superadminId'), 'newsletter_enabled', 1);
        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->finishCart();
        // assertMailNotContainsAt not available!
        $this->assertDoesNotMatchRegularExpressionWithUnquotedString('Du kannst unseren Newsletter', TestEmailTransport::getMessages()[0]->getBodyHtml());
    }

    public function testFinishOrderWithComment(): void
    {

        $this->loginAsSuperadmin();
        $this->fillCart();
        $this->checkCartStatus();

        $pickupDayComment = 'this is a valid pickup day comment';
        $this->finishCart(1, 1, $pickupDayComment);

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();

        $cart = $this->getCartById($cartId);
        $pickupDay = (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb();

        // check order_details for product1 (index 2!)
        $this->checkOrderDetails($cart->cart_products[0]->order_detail, 'Artischocke : Stück', 2, 0, 1, 3.3, 3.64, 0.17, 0.34, 10, $pickupDay);

        // check order_details for product2 (index 0!)
        $this->checkOrderDetails($cart->cart_products[1]->order_detail, 'Milch : 0,5l', 3, 10, 1.5, 1.65, 1.86, 0.07, 0.21, 13, $pickupDay);

        // check order_details for product3 (index 1!)
        $this->checkOrderDetails($cart->cart_products[2]->order_detail, 'Knoblauch : 100 g', 1, 0, 0, 0.64, 0.64, 0.000000, 0.000000, 0, $pickupDay);

        $this->checkStockAvailable(ProductsFixture::ID_ARTICHOKE, 95);
        $this->checkStockAvailable(ProductsFixture::ID_MILK_0_5L, 16); // product is NOT always available!
        $this->checkStockAvailable(ProductsFixture::ID_GARLIC, 77);

        // check new (empty) cart
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals($cart->id_cart, 3, 'cake cart id wrong');
        $this->assertEquals([], $cart->products, 'cake cart products not empty');

        $this->assertMailSubjectContainsAt(0, 'Bestellbestätigung');
        $this->assertMailContainsHtmlAt(0, 'Hallo Demo Superadmin,');
        $this->assertMailContainsHtmlAt(0, 'Kommentar: "<b>' . $pickupDayComment . '</b>"');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailSuperadmin'));
        $this->assertMailContainsAttachment('Informationen-ueber-Ruecktrittsrecht-und-Ruecktrittsformular.pdf');
        $this->assertMailContainsAttachment('Bestelluebersicht.pdf');
        $this->assertMailContainsAttachment('Allgemeine-Geschaeftsbedingungen.pdf');

        $this->assertMailContainsHtmlAt(0, 'Artischocke : Stück');
        $this->assertMailContainsHtmlAt(0, 'Knoblauch : 100 g');
        $this->assertMailContainsHtmlAt(0, 'Milch : 0,5l');

        $this->logout();
    }

    public function testProductsWithAllowedNegativeStock(): void
    {
        $this->changeManufacturer(5, 'stock_management_enabled', 1);
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_A, 8);
        $this->assertJsonOk();
    }

    public function testProductsWithAllowedNegativeStockButTooHighAmount(): void
    {
        $this->changeManufacturer(5, 'stock_management_enabled', 1);
        $this->loginAsCustomer();
        $response = $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_A, 11);
        $this->assertRegExpWithUnquotedString('Die gewünschte Menge <b>11</b> des Produktes <b>Lagerprodukt</b> ist leider nicht mehr verfügbar. Verfügbare Menge: 10', $response->msg);
        $this->assertJsonError();
    }

    private function placeOrderWithStockProducts(): void
    {
        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_A, 6);
        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES_0_5KG_PRICE_PER_UNIT, 5);
        $this->finishCart();
    }

    public function testFinishOrderWithMultiplePickupDays(): void
    {

        $this->loginAsSuperadmin();
        $this->changeProductDeliveryRhythm(ProductsFixture::ID_ARTICHOKE, '0-individual', '28.09.2018');
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 3);
        $this->addProductToCart(ProductsFixture::ID_TROUT, 2);
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);
        $this->finishCart();

        $this->assertMailCount(1);
    }

    public function testFinishOrderStockNotificationsIsStockProductDisabled(): void
    {

        $this->loginAsSuperadmin();
        $this->ajaxPost('/admin/products/ajaxEditIsStockProduct', [
            'productId' => ProductsFixture::ID_STOCK_PRODUCT_WITH_ATTRIBUTES,
            'isStockProduct' => 0
        ]);
        $this->ajaxPost('/admin/products/ajaxEditIsStockProduct', [
            'productId' => ProductsFixture::ID_STOCK_PRODUCT_A,
            'isStockProduct' => 0
        ]);
        $this->placeOrderWithStockProducts();

        $this->assertMailCount(1);
    }

    public function testFinishOrderStockNotificationsStockManagementDisabled(): void
    {
        $this->loginAsSuperadmin();
        $this->changeManufacturer(5, 'stock_management_enabled', 0);
        $this->placeOrderWithStockProducts();
        $this->assertMailCount(1);
    }

    public function testFinishOrderStockNotificationsDisabled(): void
    {
        $customersTable = TableRegistry::getTableLocator()->get('Customers');
        $manufacturerId = $customersTable->getManufacturerIdByCustomerId(Configure::read('test.vegetableManufacturerId'));
        $this->changeManufacturer($manufacturerId, 'send_product_sold_out_limit_reached_for_manufacturer', 0);
        $this->changeManufacturer($manufacturerId, 'send_product_sold_out_limit_reached_for_contact_person', 0);
        $this->loginAsSuperadmin();
        $this->placeOrderWithStockProducts();
        $this->assertMailCount(1);
    }

    public function testFinishOrderStockNotificationsEnabled(): void
    {

        $this->loginAsCustomer();
        $customersTable = TableRegistry::getTableLocator()->get('Customers');
        $manufacturerId = $customersTable->getManufacturerIdByCustomerId(Configure::read('test.vegetableManufacturerId'));
        $this->changeManufacturer($manufacturerId, 'stock_management_enabled', 1);

        $this->placeOrderWithStockProducts();

        // check email to manufacturer
        $this->assertMailSubjectContainsAt(2, 'Lagerstand für Produkt "Lagerprodukt mit Varianten : 0,5 kg": 0');
        $this->assertMailContainsHtmlAt(2, 'Lagerstand: <b>0</b>');
        $this->assertMailContainsHtmlAt(2, 'Bestellungen möglich bis zu einem Lagerstand von: <b>-5</b>');
        $this->assertMailSentToAt(2, Configure::read('test.loginEmailVegetableManufacturer'));

        // check email to contact person
        $this->assertMailSentToAt(1, Configure::read('test.loginEmailAdmin'));

        // check email to manufacturer
        $this->assertMailSubjectContainsAt(0, 'Lagerstand für Produkt "Lagerprodukt": -1');
        $this->assertMailContainsHtmlAt(0, 'Lagerstand: <b>-1</b>');
        $this->assertMailContainsHtmlAt(0, 'Bestellungen möglich bis zu einem Lagerstand von: <b>-5</b>');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailVegetableManufacturer'));

        // check email to contact person
        $this->assertMailSentToAt(3, Configure::read('test.loginEmailAdmin'));

        $this->logout();
    }

    public function testFinishCartWithPricePerUnit(): void
    {
        $this->loginAsSuperadmin();

        $this->addProductToCart(ProductsFixture::ID_TROUT, 2);
        $this->addProductToCart(ProductsFixture::ID_BEEF_0_5KG, 3);

        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));

        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);
        $pickupDay = (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb();

        // check order_details
        $this->checkOrderDetails($cart->cart_products[0]->order_detail, 'Forelle : Stück', 2, 0, 0, 9.54, 10.5, 0.48, 0.96, 10, $pickupDay);
        $this->checkOrderDetails($cart->cart_products[1]->order_detail, 'Rindfleisch', 3, 11, 0, 27.27, 30, 0.91, 2.73, 10, $pickupDay);

        // check order_details_units
        $orderDetailA = $cart->cart_products[0]->order_detail;
        $orderDetailB = $cart->cart_products[1]->order_detail;

        $this->assertEquals($orderDetailA->order_detail_unit->product_quantity_in_units, 700);
        $this->assertEquals($orderDetailA->order_detail_unit->price_incl_per_unit, 1.5);
        $this->assertEquals($orderDetailA->order_detail_unit->quantity_in_units, 350);
        $this->assertEquals($orderDetailA->order_detail_unit->unit_name, 'g');
        $this->assertEquals($orderDetailA->order_detail_unit->unit_amount, 100);
        $this->assertEquals($orderDetailA->order_detail_unit->mark_as_saved, 0);

        $this->assertEquals($orderDetailB->order_detail_unit->product_quantity_in_units, 1.5);
        $this->assertEquals($orderDetailB->order_detail_unit->price_incl_per_unit, 20);
        $this->assertEquals($orderDetailB->order_detail_unit->quantity_in_units, 0.5);
        $this->assertEquals($orderDetailB->order_detail_unit->unit_name, 'kg');
        $this->assertEquals($orderDetailB->order_detail_unit->unit_amount, 1);
        $this->assertEquals($orderDetailB->order_detail_unit->mark_as_saved, 0);

        $this->assertEquals($orderDetailA->tax_rate, 10);
        $this->assertEquals($orderDetailA->tax_unit_amount, 0.48);
        $this->assertEquals($orderDetailA->tax_total_amount, 0.96);

        $this->assertEquals($orderDetailB->tax_rate, 10);
        $this->assertEquals($orderDetailB->tax_unit_amount, 0.91);
        $this->assertEquals($orderDetailB->tax_total_amount, 2.73);

        $this->assertMailContainsHtmlAt(0, 'Forelle : Stück, je ca. 350 g');
        $this->assertMailContainsHtmlAt(0, 'Rindfleisch : je ca. 0,5 kg');
        $this->assertMailContainsAttachment('Bestelluebersicht.pdf');

    }

    public function testFinishCartWithPricePerUnitAndUseWeightAsAmount(): void
    {
        $this->loginAsSuperadmin();

        $productIdC = 351; // stock product

        $unitsTable = $this->getTableLocator()->get('Units');
        $unitEntityA = $unitsTable->get(1);
        $unitEntityA->use_weight_as_amount = 1;
        $unitEntityB = $unitsTable->get(2);
        $unitEntityB->use_weight_as_amount = 1;
        $unitEntityC = $unitsTable->get(8);
        $unitEntityC->use_weight_as_amount = 1;
        $unitsTable->saveMany([$unitEntityA, $unitEntityB, $unitEntityC]);

        $this->addProductToCart(ProductsFixture::ID_TROUT, 2);
        $this->addProductToCart(ProductsFixture::ID_BEEF_0_5KG, 3);
        $this->addProductToCart($productIdC, 3);

        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));

        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);
        $pickupDay = (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb();

        // check order_details
        $this->checkOrderDetails($cart->cart_products[0]->order_detail, 'Forelle : Stück', 2, 0, 0, 9.54, 10.5, 0.48, 0.96, 10, $pickupDay);
        $this->checkOrderDetails($cart->cart_products[1]->order_detail, 'Rindfleisch', 3, 11, 0, 27.27, 30, 0.91, 2.73, 10, $pickupDay);
        $this->checkOrderDetails($cart->cart_products[2]->order_detail, 'Lagerprodukt 2', 3, 0, 0, 22.5, 45, 7.5, 22.5, 20, $pickupDay);

        $this->checkStockAvailable($productIdC, 996);

        // check order_details_units
        $orderDetailA = $cart->cart_products[0]->order_detail;
        $orderDetailB = $cart->cart_products[1]->order_detail;
        $orderDetailC = $cart->cart_products[2]->order_detail;

        $this->assertEquals($orderDetailA->order_detail_unit->product_quantity_in_units, 700);
        $this->assertEquals($orderDetailA->order_detail_unit->price_incl_per_unit, 1.5);
        $this->assertEquals($orderDetailA->order_detail_unit->quantity_in_units, 350);
        $this->assertEquals($orderDetailA->order_detail_unit->unit_name, 'g');
        $this->assertEquals($orderDetailA->order_detail_unit->unit_amount, 100);
        $this->assertEquals($orderDetailA->order_detail_unit->mark_as_saved, 0);

        $this->assertEquals($orderDetailB->order_detail_unit->product_quantity_in_units, 1.5);
        $this->assertEquals($orderDetailB->order_detail_unit->price_incl_per_unit, 20);
        $this->assertEquals($orderDetailB->order_detail_unit->quantity_in_units, 0.5);
        $this->assertEquals($orderDetailB->order_detail_unit->unit_name, 'kg');
        $this->assertEquals($orderDetailB->order_detail_unit->unit_amount, 1);
        $this->assertEquals($orderDetailB->order_detail_unit->mark_as_saved, 0);

        $this->assertEquals($orderDetailC->order_detail_unit->product_quantity_in_units, 3);
        $this->assertEquals($orderDetailC->order_detail_unit->price_incl_per_unit, 15);
        $this->assertEquals($orderDetailC->order_detail_unit->quantity_in_units, 1);
        $this->assertEquals($orderDetailC->order_detail_unit->unit_name, 'kg');
        $this->assertEquals($orderDetailC->order_detail_unit->unit_amount, 1);
        $this->assertEquals($orderDetailC->order_detail_unit->mark_as_saved, 0);

        $this->assertEquals($orderDetailA->tax_rate, 10);
        $this->assertEquals($orderDetailA->tax_unit_amount, 0.48);
        $this->assertEquals($orderDetailA->tax_total_amount, 0.96);

        $this->assertEquals($orderDetailB->tax_rate, 10);
        $this->assertEquals($orderDetailB->tax_unit_amount, 0.91);
        $this->assertEquals($orderDetailB->tax_total_amount, 2.73);

        $this->assertEquals($orderDetailC->tax_rate, 20);
        $this->assertEquals($orderDetailC->tax_unit_amount, 7.5);
        $this->assertEquals($orderDetailC->tax_total_amount, 22.5);

        $this->assertMailContainsHtmlAt(0, 'Forelle : Stück, je ca. 350 g');
        $this->assertMailContainsHtmlAt(0, 'Rindfleisch : je ca. 0,5 kg');
        $this->assertMailContainsHtmlAt(0, 'Lagerprodukt 2 : je ca. 1 kg');

    }

    public function testFinishCartWithShoppingPricesAreZeroPrices(): void
    {
        $this->changeConfiguration('FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->changeCustomer(Configure::read('test.superadminId'), 'shopping_price', Customer::ZERO_PRICE);
        $this->loginAsSuperadmin();
        $this->addAllDifferentProductTypesToCart();
        $this->finishCart();

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);

        $objectA = $cart->cart_products[1]->order_detail;
        $objectB = $cart->cart_products[2]->order_detail;
        $objectC = $cart->cart_products[0]->order_detail;
        $objectD = $cart->cart_products[3]->order_detail;

        $this->assertEquals($objectA->total_price_tax_incl, 0);
        $this->assertEquals($objectA->total_price_tax_excl, 0);
        $this->assertEquals($objectA->tax_unit_amount, 0);
        $this->assertEquals($objectA->tax_total_amount, 0);
        $this->assertEquals($objectA->deposit, 0);
        $this->assertEquals($objectA->order_detail_unit->price_incl_per_unit, 0);
        $this->assertNull($objectA->order_detail_unit->purchase_price_incl_per_unit);
        $this->assertEmpty($objectA->order_detail_purchase_price);

        $this->assertEquals($objectB->total_price_tax_incl, 0);
        $this->assertEquals($objectB->total_price_tax_excl, 0);
        $this->assertEquals($objectB->tax_unit_amount, 0);
        $this->assertEquals($objectB->tax_total_amount, 0);
        $this->assertEquals($objectB->deposit, 0);
        $this->assertEquals($objectB->order_detail_unit->price_incl_per_unit, 0);
        $this->assertNull($objectB->order_detail_unit->purchase_price_incl_per_unit);
        $this->assertEmpty($objectB->order_detail_purchase_price);

        $this->assertEquals($objectC->total_price_tax_incl, 0);
        $this->assertEquals($objectC->total_price_tax_excl, 0);
        $this->assertEquals($objectC->tax_unit_amount, 0);
        $this->assertEquals($objectC->tax_total_amount, 0);
        $this->assertEquals($objectC->deposit, 0);
        $this->assertEmpty($objectC->order_detail_unit);
        $this->assertEmpty($objectC->order_detail_purchase_price);

        $this->assertEquals($objectD->total_price_tax_incl, 0);
        $this->assertEquals($objectD->total_price_tax_excl, 0);
        $this->assertEquals($objectD->tax_unit_amount, 0);
        $this->assertEquals($objectD->tax_total_amount, 0);
        $this->assertEquals($objectD->deposit, 0);
        $this->assertEmpty($objectD->order_detail_unit);
        $this->assertEmpty($objectD->order_detail_purchase_price);

    }

    public function testFinishCartWithShoppingPricesArePurchasePrices(): void
    {
        $this->changeConfiguration('FCS_PURCHASE_PRICE_ENABLED', 1);
        $this->changeCustomer(Configure::read('test.superadminId'), 'shopping_price', Customer::PURCHASE_PRICE);
        $this->loginAsSuperadmin();
        $this->addAllDifferentProductTypesToCart();
        $this->finishCart();

        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);

        $objectA = $cart->cart_products[1]->order_detail;
        $objectB = $cart->cart_products[2]->order_detail;
        $objectC = $cart->cart_products[3]->order_detail;
        $objectD = $cart->cart_products[0]->order_detail;

        $this->assertEquals($objectA->total_price_tax_incl, 9.99);
        $this->assertEquals($objectA->total_price_tax_excl, 9.09);
        $this->assertEquals($objectA->tax_unit_amount, 0.30);
        $this->assertEquals($objectA->tax_total_amount, 0.90);
        $this->assertEquals($objectA->deposit, 0.00);
        $this->assertEquals($objectA->order_detail_unit->price_incl_per_unit, 0.95);

        $this->assertEquals($objectB->total_price_tax_incl, 24.54);
        $this->assertEquals($objectB->total_price_tax_excl, 22.32);
        $this->assertEquals($objectB->tax_unit_amount, 0.74);
        $this->assertEquals($objectB->tax_total_amount, 2.22);
        $this->assertEquals($objectB->deposit, 0.00);
        $this->assertEquals($objectB->order_detail_unit->price_incl_per_unit, 13.63);

        $this->assertEquals($objectC->total_price_tax_incl, 0.28);
        $this->assertEquals($objectC->total_price_tax_excl, 0.25);
        $this->assertEquals($objectC->tax_unit_amount, 0.03);
        $this->assertEquals($objectC->tax_total_amount, 0.03);
        $this->assertEquals($objectC->deposit, 0.50);
        $this->assertEmpty($objectC->order_detail_unit);

        $this->assertEquals($objectD->total_price_tax_incl, 2.64);
        $this->assertEquals($objectD->total_price_tax_excl, 2.40);
        $this->assertEquals($objectD->tax_unit_amount, 0.12);
        $this->assertEquals($objectD->tax_total_amount, 0.24);
        $this->assertEquals($objectD->deposit, 1);
        $this->assertEmpty($objectD->order_detail_unit);

    }

    public function testInstantOrderOk(): void
    {
        // add a product to the "normal" cart (Cart::TYPE_WEEKLY_RHYTHM)
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 5);
        $this->logout();

        $this->loginAsSuperadmin();
        $customersTable = TableRegistry::getTableLocator()->get('Customers');
        $testCustomer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('id_customer') => Configure::read('test.customerId'),
            ],
        )->first();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $this->get($this->_response->getHeaderLine('Location'));
        $this->assertResponseContains('Diese Bestellung wird für <b>' . $testCustomer->name . '</b> getätigt.');

        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 3); // attribute
        $this->addProductToCart(ProductsFixture::ID_STOCK_PRODUCT_A, 1); // stock product - no notification!

        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->find()->where(
            [
                'Carts.id_customer' => Configure::read('test.customerId'),
                'Carts.cart_type' => Cart::TYPE_INSTANT_ORDER,
            ]
        )->contain(['CartProducts'])->first();
        $this->assertCount(2, $cart->cart_products);

        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $cart = $this->getCartById($cartId);

        // product that was added as Cart::TYPE_WEEKLY_RHYTHM must not be included in Cart::TYPE_INSTANT_ORDER cart
        $this->assertEquals(2, count($cart->cart_products));

        foreach($cart->cart_products as $cartProduct) {
            $orderDetail = $cartProduct->order_detail;
            $this->assertEquals($orderDetail->id_customer, $testCustomer->id_customer, 'order_detail id_customer not correct');
            $this->assertEquals($orderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Database')), Configure::read('app.timeHelper')->getCurrentDateForDatabase(), 'order_detail pickup_day not correct');
        }

        $this->assertMailCount(2);
        $this->assertMailSubjectContainsAt(0, 'Benachrichtigung über Sofort-Bestellung');
        $this->assertMailContainsHtmlAt(0, 'Milch : 0,5l');
        $this->assertMailContainsHtmlAt(0, 'Hallo Demo,');
        $this->assertMailContainsHtmlAt(0, '1,86');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailMilkManufacturer'));

        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all')->toArray();
        $this->assertEquals('carts', $actionLogs[0]->object_type);
        $this->assertEquals($cart->id_cart, $actionLogs[0]->object_id);
        $this->assertEquals(Configure::read('test.superadminId'), $actionLogs[0]->customer_id);
    }

    public function testInstantOrderCartShowsPricesOfOrderCustomer(): void
    {
        $this->changeCustomer(Configure::read('test.superadminId'), 'shopping_price', Customer::ZERO_PRICE);
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 3);
        $this->get('/'); // the cart in the layout is loaded in beforeRender
        $this->assertResponseContains('"productId":"60-10"');
        $this->assertResponseContains('"price":1.85'); // selling price of the order customer, not zero price
        // no links to the credit balance (admin area) in instant order mode
        $this->assertResponseNotContains('class="credit-balance has-icon"');
        $this->assertResponseNotContains('credit-balance-wrapper');
    }

    public function testInstantOrderDoesNotChangeLoggedInCustomerInSession(): void
    {
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $this->assertSession(Configure::read('test.superadminId'), 'OriginalIdentity.id_customer');
        $this->assertSession(Configure::read('test.customerId'), 'OrderIdentity.id_customer');

        // ajax request (no beforeRender) must not persist the order customer as logged in customer
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);
        $this->assertSession(Configure::read('test.superadminId'), 'Auth');

        // redirect (no beforeRender) must not persist the order customer as logged in customer
        $this->get('/warenkorb/emptyCart');
        $this->assertSession(Configure::read('test.superadminId'), 'Auth');
        $this->assertSession(Configure::read('test.superadminId'), 'OriginalIdentity.id_customer');
        $this->assertSession(Configure::read('test.customerId'), 'OrderIdentity.id_customer');
    }

    public function testInstantOrderWithDeliveryBreak(): void
    {
        $this->changeConfiguration('FCS_NO_DELIVERY_DAYS_GLOBAL', (new DeliveryRhythmService())->getDeliveryDateByCurrentDayForDb());
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $this->get($this->_response->getHeaderLine('Location'));
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->finishCart();
        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all')->toArray();
        $this->assertRegExpWithUnquotedString('Die Sofort-Bestellung (1,82 €) für <b>Demo Mitglied</b> wurde erfolgreich getätigt.', $actionLogs[0]->text);
    }

    public function testInstantOrderWithExpiredBulkOrder(): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->save(
            $productsTable->patchEntity(
                $productsTable->get(ProductsFixture::ID_ARTICHOKE),
                [
                    'delivery_rhythm_type' => 'individual',
                    'delivery_rhythm_count' => '0',
                    'is_stock_product' => '0',
                    'delivery_rhythm_first_delivery_day' => new Date('2018-08-03')
                ]
            )
        );

        $this->loginAsSuperadmin();
        $this->get($this->Slug->getOrderDetailsList().'/initInstantOrder/' . Configure::read('test.customerId'));
        $this->loginAsSuperadminAddOrderCustomerToSession($_SESSION);
        $this->get($this->_response->getHeaderLine('Location'));
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->finishCart();
        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $actionLogs = $actionLogsTable->find('all')->toArray();
        $this->assertRegExpWithUnquotedString('Die Sofort-Bestellung (1,82 €) für <b>Demo Mitglied</b> wurde erfolgreich getätigt.', $actionLogs[0]->text);
    }

    public function testFinishCartWithDeletedProduct(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);

        // delete product that was already placed in cart
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $product = $productsTable->get(ProductsFixture::ID_ARTICHOKE);
        $product->active = APP_DEL;
        $productsTable->save($product);

        $this->finishCart();
        $this->assertResponseContains('ist leider nicht mehr aktiviert und somit nicht mehr bestellbar');
    }

    public function testFinishEmptyCart(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->removeProduct(ProductsFixture::ID_ARTICHOKE);
        $this->finishCart();
        $this->assertRedirectContains(Configure::read('app.slugHelper')->getCartDetail());
    }

    /**
     * cart products should never have the amount 0
     * with a bit of hacking it would be possible
     * check here that if that happens, finishing the cart does not break the order
     */
    public function testOrderIfAmountOfOneProductIsNull(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 1);
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, -1);
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);
        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $this->assertTrue(is_int($cartId), 'cart not finished correctly');

        $this->checkCartStatusAfterFinish();
        $cart = $this->getCartById($cartId);
        $this->assertEquals(1, count($cart->cart_products));
        $this->assertEquals(1, $cart->cart_products[0]->order_detail->product_amount);

    }

    public function testLastOrders(): void
     {
        $this->loginAsSuperadmin();
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 3);
        $this->finishCart();
        $cartId = Configure::read('app.htmlHelper')->getCartIdFromCartFinishedUrl($this->_response->getHeaderLine('Location'));
        $cart = $this->getCartById($cartId);

        $orderDetailId = $cart->cart_products[0]->order_detail->id_order_detail;
        $orderDetailsTable = TableRegistry::getTableLocator()->get('OrderDetails');
        $orderDetail = $orderDetailsTable->get($orderDetailId);

        $orderDetail->created = $orderDetail->created->subDays(14);
        $orderDetailsTable->save($orderDetail);

        $lastOrders = $orderDetailsTable->getLastOrderDetailsForDropdown(Configure::read('test.superadminId'));
        $this->assertEquals(1, count($lastOrders));

        // only the last three order periods with orders are returned, periods without orders are skipped
        $expectedLastOrders = $lastOrders;
        foreach ([28, 28, 56, 84] as $daysAgo) {
            $olderOrderDetail = $orderDetailsTable->newEntity($orderDetailsTable->get($orderDetailId)->toArray(), ['accessibleFields' => ['id_order_detail' => false]]);
            $olderOrderDetail->created = $orderDetail->created->addDays(14)->subDays($daysAgo);
            $orderDetailsTable->saveOrFail($olderOrderDetail);
        }
        $lastOrders = $orderDetailsTable->getLastOrderDetailsForDropdown(Configure::read('test.superadminId'));
        $this->assertCount(3, $lastOrders);
        $this->assertSame(reset($expectedLastOrders), reset($lastOrders));
        $this->assertStringContainsString('1 Produkt', array_values($lastOrders)[0]);
        $this->assertStringContainsString('2 Produkte', array_values($lastOrders)[1]);
        $this->assertStringContainsString('1 Produkt', array_values($lastOrders)[2]);

        $this->post('/warenkorb/addOrderToCart?deliveryDate=' . $orderDetail->created->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateLong2')));
        $this->assertFlashMessage('Dein Warenkorb wurde geleert und deine vergangene Bestellung in den Warenkorb geladen.<br />Du kannst jetzt weitere Produkte hinzufügen.');

        $this->post('/warenkorb/emptyCart');
        $this->assertFlashMessage('Dein Warenkorb wurde geleert, du kannst jetzt neue Produkte hinzufügen.');

     }

    public function testAddShoppingListToCart(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_GARLIC, 1);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertRedirect($this->Slug->getCartDetail());
        $this->assertFlashMessage('Die Einkaufsliste <b>Wocheneinkauf</b> wurde zu deinem Warenkorb hinzugefügt.');

        // products are added to the existing cart (cart is not emptied)
        $this->assertEquals([
            ProductsFixture::ID_GARLIC . '-0' => 1,
            ProductsFixture::ID_ARTICHOKE . '-0' => 2,
            '60-10' => 1,
        ], $this->getCartAmountsOfCustomer());
    }

    public function testAddShoppingListToCartAndEmptyCart(): void
    {
        $this->loginAsCustomer();
        $this->addProductToCart(ProductsFixture::ID_GARLIC, 1);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY), ['emptyCart' => 1]);
        $this->assertRedirect($this->Slug->getCartDetail());
        $this->assertFlashMessage('Dein Warenkorb wurde geleert und die Einkaufsliste <b>Wocheneinkauf</b> in den Warenkorb geladen.');

        // garlic was removed with emptying the cart
        $this->assertEquals([
            ProductsFixture::ID_ARTICHOKE . '-0' => 2,
            '60-10' => 1,
        ], $this->getCartAmountsOfCustomer());
    }

    /**
     * @return array<string, int>
     */
    private function getCartAmountsOfCustomer(): array
    {
        $cartProducts = $this->getTableLocator()->get('CartProducts')->find()
            ->innerJoinWith('Carts', fn($q) => $q->where(['Carts.id_customer' => Configure::read('test.customerId'), 'Carts.status' => APP_ON]))
            ->orderBy(['CartProducts.id_cart_product' => 'ASC'])
            ->all();
        $amounts = [];
        foreach ($cartProducts as $cartProduct) {
            $amounts[$cartProduct->id_product . '-' . $cartProduct->id_product_attribute] = $cartProduct->amount;
        }
        return $amounts;
    }

    public function testAddShoppingListToCartWithNotAvailableProduct(): void
    {
        $this->loginAsCustomer();
        $this->getTableLocator()->get('Products')->updateAll(['active' => APP_OFF], ['id_product' => ProductsFixture::ID_ARTICHOKE]);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertFlashMessage('Die Einkaufsliste <b>Wocheneinkauf</b> wurde zu deinem Warenkorb hinzugefügt.<div class="error"><b>1 Produkt ist nicht mehr verfügbar. </b><ul><li>Das Produkt <b>Artischocke</b> ist leider nicht mehr aktiviert und somit nicht mehr bestellbar.</li></ul></div>');
    }

    public function testAddShoppingListToCartWithDeletedProduct(): void
    {
        $this->loginAsCustomer();
        // products are deleted by manufacturers by setting active to APP_DEL
        $this->getTableLocator()->get('Products')->updateAll(['active' => APP_DEL], ['id_product' => ProductsFixture::ID_ARTICHOKE]);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertFlashMessage('Die Einkaufsliste <b>Wocheneinkauf</b> wurde zu deinem Warenkorb hinzugefügt.<div class="error"><b>1 Produkt ist nicht mehr verfügbar. </b><ul><li>Das Produkt <b>Artischocke</b> ist leider nicht mehr aktiviert und somit nicht mehr bestellbar.</li></ul></div>');
    }

    public function testAddShoppingListToCartWithDeletedAttribute(): void
    {
        $this->loginAsCustomer();
        $this->getTableLocator()->get('ProductAttributes')->deleteProductAttribute(60, 10);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertFlashMessage('Die Einkaufsliste <b>Wocheneinkauf</b> wurde zu deinem Warenkorb hinzugefügt.<div class="error"><b>1 Produkt ist nicht mehr verfügbar. </b><ul><li>Die Variante existiert nicht: 60-10</li></ul></div>');
    }

    public function testAddShoppingListToCartWithNotExistingProduct(): void
    {
        $this->loginAsCustomer();
        $this->getTableLocator()->get('Products')->deleteAll(['id_product' => ProductsFixture::ID_ARTICHOKE]);
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertFlashMessage('Die Einkaufsliste <b>Wocheneinkauf</b> wurde zu deinem Warenkorb hinzugefügt.<div class="error"><b>1 Produkt ist nicht mehr verfügbar. </b><ul><li>Das Produkt mit der ID 346 ist nicht vorhanden.</li></ul></div>');
    }

    public function testAddShoppingListToCartOfOtherCustomer(): void
    {
        $this->loginAsCustomer();
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_SUPERADMIN));
        $this->assertResponseCode(404);
    }

    public function testAddShoppingListToCartWithGetNotAllowed(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertResponseCode(405);
    }

    public function testAddShoppingListToCartLoggedOut(): void
    {
        $this->post($this->Slug->getAddShoppingListToCart(ShoppingListsFixture::ID_CUSTOMER_WEEKLY));
        $this->assertRedirectToLoginPage();
    }

    protected function addAllDifferentProductTypesToCart(): void
    {
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2);  // main product with normal price
        $this->addProductToCart(ProductsFixture::ID_TROUT, 3);      // main product with price per unit
        $this->addProductToCart(ProductsFixture::ID_BEEF_1KG, 3);   // attribute with price per unit
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 1);  // attribute with normal price
    }

    private function fillCart(): void
    {
        $this->addProductToCart(ProductsFixture::ID_ARTICHOKE, 2); // product
        $this->addProductToCart(ProductsFixture::ID_MILK_0_5L, 3); // attribute
        $this->addProductToCart(ProductsFixture::ID_GARLIC, 1); // product with zero tax
    }

    /**
     * before finishing cart!
     */
    private function checkCartStatus(): void
    {
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals($cart->status, 1, 'cake cart status wrong');
        $this->assertEquals($cart->id_cart, 2, 'cake cart id wrong');
    }

    /**
     * cake cart status check AFTER finish
     * as cart is finished, a new cart is already existing
     */
    private function checkCartStatusAfterFinish(): void
    {
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->find('all',
            conditions: [
                'Carts.id_cart' => 1,
            ],
        )->first();
        $this->assertEquals($cart->status, 0, 'cake cart status wrong');
    }

    private function addTooManyProducts(string|int $productId, int $amount, int $expectedAmount, string $expectedErrorMessage, int $productIndex): void
    {
        $this->addProductToCart($productId, $amount);
        $response = $this->getJsonDecodedResponse();
        $this->assertRegExpWithUnquotedString($expectedErrorMessage, $response->msg);
        $this->assertEquals($productId, $response->productId);
        $this->assertJsonError();
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->getCart($this->getId(), Cart::TYPE_WEEKLY_RHYTHM);
        $this->assertEquals($expectedAmount, $cart->products[$productIndex]['amount'], 'amount not found in cart or wrong');
    }

    private function checkValidationError(): void
    {
        $this->assertMatchesRegularExpression('/initCartErrors()/', $this->_getBodyAsString());
    }

    private function changeStockAvailable(string|int $productId, int $amount): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->changeQuantity([[$productId => ['quantity' => $amount]]]);
    }

    private function checkStockAvailable(string|int $productId, int $result): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $ids = $productsTable->getProductIdAndAttributeId($productId);

        // get changed product
        $stockAvailablesTable = TableRegistry::getTableLocator()->get('StockAvailables');
        $stockAvailable = $stockAvailablesTable->find('all',
            conditions: [
                'StockAvailables.id_product' => $ids['productId'],
                'StockAvailables.id_product_attribute' => $ids['attributeId'],
            ],
        )->first();

        // stock available check of changed product
        $this->assertEquals($stockAvailable->quantity, $result, 'stockavailable quantity wrong');
    }

    private function checkOrderDetails(OrderDetail $orderDetail, string $name, int $amount, int $productAttributeId, float $deposit, float $totalPriceTaxExcl, float $totalPriceTaxIncl, float $taxUnitAmount, float $taxTotalAmount, float $taxRate, string $pickupDay): void
    {
        $this->assertEquals($orderDetail->product_name, $name);
        $this->assertEquals($orderDetail->product_amount, $amount);
        $this->assertEquals($orderDetail->product_attribute_id, $productAttributeId);
        $this->assertEquals($orderDetail->deposit, $deposit);
        $this->assertEquals($orderDetail->total_price_tax_excl, $totalPriceTaxExcl);
        $this->assertEquals($orderDetail->total_price_tax_incl, $totalPriceTaxIncl);
        $this->assertEquals($orderDetail->id_customer, $this->getId());
        $this->assertEquals($orderDetail->order_state, OrderDetail::STATE_OPEN);
        $this->assertEquals($orderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Database')), $pickupDay);
        $this->assertEquals($orderDetail->tax_unit_amount, $taxUnitAmount);
        $this->assertEquals($orderDetail->tax_total_amount, $taxTotalAmount);
        $this->assertEquals($orderDetail->tax_rate, $taxRate);
    }

    private function changeProductStatus(string|int $productId, int $status): void
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $productsTable->changeStatus([[$productId => $status]]);
    }

    private function changeManufacturerStatus(int $manufacturerId, int $status): void
    {
        $this->changeManufacturer($manufacturerId, 'active', $status);
    }

    private function removeProduct(string|int $productId): ?object
    {
        $this->ajaxPost('/warenkorb/ajaxRemove', [
            'productId' => $productId,
        ]);
        return $this->getJsonDecodedResponse();
    }
}
