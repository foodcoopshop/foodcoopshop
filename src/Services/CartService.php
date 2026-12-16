<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\DeliveryRhythmService;
use App\Services\HelloCash\HelloCashService;
use App\Services\Invoice\GenerateInvoiceToCustomerService;
use App\Services\PdfWriter\GeneralTermsAndConditionsPdfWriterService;
use App\Services\PdfWriter\InformationAboutRightOfWithdrawalPdfWriterService;
use App\Services\PdfWriter\OrderConfirmationPdfWriterService;
use App\Mailer\AppMailer;
use App\Model\Traits\CartValidatorTrait;
use Cake\Core\Configure;
use App\Controller\Component\StringComponent;
use Cake\Routing\Router;
use Cake\I18n\Date;
use App\Model\Entity\Customer;
use App\Model\Entity\Cart;
use App\Model\Entity\OrderDetail;
use Cake\Controller\Controller;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use App\Model\Entity\Product;
use App\Model\Entity\ProductAttribute;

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

class CartService
{

    use CartValidatorTrait;

    /** @var \App\Model\Entity\Customer the identity (decorated by Authorization\Identity) */
    private mixed $identity;
    private ServerRequest $request;
    private Controller $controller;
    private int $cartType;
    private ?Cart $cart = null;

    /**
     * needs to be created after the identity was changed to the orderCustomer (instant order mode):
     * the cart is loaded immediately because the prices depend on the identity of the request
     */
    public function __construct(Controller $controller)
    {
        $this->identity = Router::getRequest()->getAttribute('identity');
        $this->request  = Router::getRequest();
        $this->controller = $controller;
        $this->cartType = OrderCustomerService::getCartType();
        $this->getCart();
    }

    public function getRequest(): ServerRequest
    {
        return $this->request;
    }

    /**
     * the open cart of the customer (in instant order mode: of the customer the order is placed for)
     * is reloaded only after changes
     */
    public function getCart(): Cart
    {
        return $this->cart ??= TableRegistry::getTableLocator()->get('Carts')->getCart(
            $this->identity->getId(),
            $this->cartType,
        );
    }

    /**
     * @return true|array{status: 0, msg: string, productId: int|string}
     */
    public function addProduct(int $productId, int $attributeId, int $amount, float $orderedQuantityInUnits = -1): array|true
    {
        $result = TableRegistry::getTableLocator()->get('CartProducts')->add($this->getCart(), $productId, $attributeId, $amount, $orderedQuantityInUnits);
        $this->cart = null;
        return $result;
    }

    /**
     * @return bool false if the product was not in the cart
     */
    public function removeProduct(string $compositeProductId): bool
    {
        if ($this->getCart()->getProduct($compositeProductId) === null) {
            return false;
        }
        $ids = TableRegistry::getTableLocator()->get('Products')->getProductIdAndAttributeId($compositeProductId);
        TableRegistry::getTableLocator()->get('CartProducts')->remove($this->getCart()->id_cart, $ids['productId'], $ids['attributeId']);
        $this->cart = null;
        return true;
    }

    public function emptyCart(): void
    {
        TableRegistry::getTableLocator()->get('CartProducts')->deleteAll(['id_cart' => $this->getCart()->id_cart]);
        $this->cart = null;
    }

    /**
     * adds multiple products to the cart (eg. from a past order or from a shopping list)
     *
     * @param iterable<array{productId: int, attributeId: int, amount: int}> $items
     * @return list<string> error messages of the products that could not be added
     */
    public function addProducts(iterable $items): array
    {
        $errorMessages = [];
        foreach ($items as $item) {
            $result = $this->addProduct($item['productId'], $item['attributeId'], $item['amount']);
            if (is_array($result)) {
                $errorMessages[] = $result['msg'];
            }
        }
        return $errorMessages;
    }

    /**
     * @param list<string> $errorMessages
     */
    public function getNotAvailableProductsMessage(array $errorMessages): string
    {
        if (empty($errorMessages)) {
            return '';
        }
        $removedProducts = count($errorMessages);
        $message = '<div class="error">';
            $message .= '<b>';
            if ($removedProducts == 1) {
                $message .= __('1_product_is_not_available_any_more.');
            } else {
                $message .= __('{0}_products_are_not_available_any_more.', [$removedProducts]);
            }
            $message .= ' </b>';
            $message .= '<ul><li>' . join('</li><li>', $errorMessages) . '</li></ul>';
        $message .= '</div>';
        return $message;
    }

    /**
     * @return list<string>
     */
    protected function getProductContain(): array
    {
        $contain = [
            'Manufacturers',
            'Manufacturers.AddressManufacturers',
            'StockAvailables',
            'ProductAttributes.StockAvailables',
            'ProductAttributes.ProductAttributeCombinations.Attributes',
            'ProductAttributes.UnitProductAttributes',
            'Taxes',
            'UnitProducts'
        ];
        if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
            $contain[] = 'PurchasePriceProducts.Taxes';
            $contain[] = 'ProductAttributes.PurchasePriceProductAttributes';
        }
        return $contain;
    }

    /**
     * @param list<array<string, mixed>> $orderDetails2save
     * @param list<array<string, mixed>> $stockAvailable2saveData
     * @param list<array<string, mixed>> $stockAvailable2saveConditions
     * @param list<\App\Model\Entity\Product> $products
     */
    protected function saveCart(
        Cart $cart,
        array $orderDetails2save,
        array $stockAvailable2saveData,
        array $stockAvailable2saveConditions,
        ?string $customerSelectedPickupDay,
        array $products,
        ): void
    {

        $this->saveOrderDetails($orderDetails2save);
        $stockAvailablesTable = TableRegistry::getTableLocator()->get('StockAvailables');
        $stockAvailablesTable->saveStockAvailable($stockAvailable2saveData, $stockAvailable2saveConditions);

        $manufacturersThatReceivedInstantOrderNotification = $this->sendInstantOrderNotificationToManufacturers($cart->products);
        $this->sendStockAvailableLimitReachedEmailToManufacturer($cart->id_cart);

        $pickupDayEntities = null;
        if (Configure::read('appDb.FCS_ORDER_COMMENT_ENABLED')) {
            $pickupDayEntities = $cart->pickup_day_entities;
            $pickupDaysTable = TableRegistry::getTableLocator()->get('PickupDays');
            $pickupDaysTable->saveMany($pickupDayEntities);
        }

        // the cart is finished: the modified timestamp is used as order date
        $cart->status = APP_OFF;
        TableRegistry::getTableLocator()->get('Carts')->saveOrFail($cart, ['associated' => false]);
        $this->cart = null;

        $userIdForActionLog = $this->identity->getId();
        $formattedProductSum = Configure::read('app.numberHelper')->formatAsCurrency($cart->getProductSum());

        switch($this->cartType) {
            case Cart::TYPE_WEEKLY_RHYTHM:
                $actionLogType = 'customer_order_finished';
                $message = __('Your_order_has_been_placed_succesfully.');
                $messageForActionLog = __('{0}_has_placed_a_new_order_({1}).', [$this->identity->name, $formattedProductSum]);
                $this->sendConfirmationEmailToCustomer($cart, $customerSelectedPickupDay, $products, $pickupDayEntities);
                break;
            case Cart::TYPE_INSTANT_ORDER:
                $actionLogType = 'instant_order_added';
                $userIdForActionLog = $this->request->getSession()->read('OriginalIdentity')['id_customer'];
                if (empty($manufacturersThatReceivedInstantOrderNotification)) {
                    $message = __('Instant_order_({0})_successfully_placed_for_{1}.', [
                        $formattedProductSum,
                        '<b>' . $this->identity->name . '</b>'
                    ]);
                } else {
                    $message = __('Instant_order_({0})_successfully_placed_for_{1}._The_following_manufacturers_were_notified:_{2}', [
                        $formattedProductSum,
                        '<b>' . $this->identity->name . '</b>',
                        '<b>' . join(', ', $manufacturersThatReceivedInstantOrderNotification) . '</b>'
                    ]);
                }
                $message .= '<br />' . __('Pickup_day') . ': <b>' . Configure::read('app.timeHelper')->getDateFormattedWithWeekday(Configure::read('app.timeHelper')->getCurrentDay()).'</b>';
                $messageForActionLog = $message;
                if (!(OrderCustomerService::isOrderForDifferentCustomerMode() && Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS'))) {
                    $this->sendConfirmationEmailToCustomer($cart, null, $products, []);
                }
                break;
            case Cart::TYPE_SELF_SERVICE:

                if (Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS') && Configure::read('app.selfServiceModeAutoGenerateInvoice')) {
                    $invoicesTable = TableRegistry::getTableLocator()->get('Invoices');
                    $currentDay = Configure::read('app.timeHelper')->getCurrentDateTimeForDatabase();
                    $invoiceData = $invoicesTable->getDataForCustomerInvoice($this->identity->getId(), $currentDay);

                    if (!OrderCustomerService::isOrderForDifferentCustomerMode()) {
                        $paidInCash = 0;
                        if ($this->identity->isSelfServiceCustomer()) {
                            $paidInCash = 1;
                        }
                        if (Configure::read('appDb.FCS_HELLO_CASH_API_ENABLED')) {
                            $helloCashService = new HelloCashService();
                            $responseObject = $helloCashService->generateInvoice($invoiceData, $currentDay, $paidInCash, false);
                            $invoiceRoute = Configure::read('app.slugHelper')->getHelloCashReceipt($responseObject->invoice_id);
                        } else {
                            $invoiceToCustomerService = new GenerateInvoiceToCustomerService();
                            $newInvoice = $invoiceToCustomerService->run($invoiceData, $currentDay, $paidInCash);
                            $invoiceRoute = Configure::read('app.slugHelper')->getInvoiceDownloadRoute($newInvoice->filename);
                        }
                        if (!$this->identity->invoices_per_email_enabled) {
                            $this->request->getSession()->write('invoiceRouteForAutoPrint', $invoiceRoute);
                        }
                    }
                }

                $actionLogType = 'self_service_order_added';
                $message = __('Thank_you_for_your_purchase!');
                $message .= '<br />';
                $message .= '<a class="btn-flash-message btn-flash-message-logout btn btn-outline-light" href="'.Configure::read('app.slugHelper')->getLogout(Configure::read('app.slugHelper')->getSelfService()) . '"><i class="fas fa-sign-out-alt ok"></i> '.__('Sign_out').'</a>';
                $message .= '<a class="btn-flash-message btn-flash-message-continue btn btn-outline-light" href="'.Configure::read('app.slugHelper')->getSelfService().'"><i class="fas fa-shopping-bag ok"></i> '.__('Continue_shopping').'</a>';
                if (isset($invoiceRoute)) {
                    $message .= '<a onclick="'.h(Configure::read('app.jsNamespace') . '.Helper.openPrintDialogForFile("'.Configure::read('App.fullBaseUrl') . $invoiceRoute. '");'). '" class="btn-flash-message btn-flash-message-print-invoice btn btn-outline-light" href="javascript:void(0);"><i class="fas ok fa-print"></i> '.__('Print_receipt').'</a>';
                }
                $messageForActionLog = __('{0}_has_placed_a_new_order_({1}).', [$this->identity->name, $formattedProductSum]);

                if (OrderCustomerService::isOrderForDifferentCustomerMode()) {
                    $userIdForActionLog = $this->request->getSession()->read('OriginalIdentity')['id_customer'];
                    $messageForActionLog = __('{0}_has_placed_a_new_order_for_{1}_({2}).', [
                        $this->request->getSession()->read('OriginalIdentity')['name'],
                        '<b>' . $this->identity->name . '</b>',
                        $formattedProductSum,
                    ]);
                } else {
                    $this->sendConfirmationEmailToCustomerSelfService($cart);
                }
                break;
        }

        if (isset($actionLogType) && isset($messageForActionLog) && isset($message)) {
            $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
            $actionLogsTable->customSave($actionLogType, $userIdForActionLog, $cart->id_cart, 'carts', $messageForActionLog);
            $this->controller->Flash->success($message);
        }

    }

    /**
     * validates the cart and places the order
     * @return Cart|null the finished cart, null if errors occurred (view vars "cartErrors" and "formErrors" are set)
     */
    public function finish(): ?Cart
    {

        $cart = $this->getCart();

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $deliveryRhythmService = new DeliveryRhythmService();
        $productQuantityService = new ProductQuantityService();

        $cartErrors = [];

        if (Configure::read('app.htmlHelper')->paymentIsCashless() && !OrderCustomerService::isOrderForDifferentCustomerMode()) {
            $creditBalance = $this->getCreditBalanceMinusCartSum($cart);
            if ($creditBalance < Configure::read('appDb.FCS_MINIMAL_CREDIT_BALANCE')) {
                $cartErrors['global'][] = __('Please_add_credit_({0})_(minimal_credit_is_{1}).', [
                    '<b>'.Configure::read('app.numberHelper')->formatAsCurrency($creditBalance).'</b>',
                    '<b>'.Configure::read('app.numberHelper')->formatAsCurrency(Configure::read('appDb.FCS_MINIMAL_CREDIT_BALANCE')).'</b>',
                ]);
            }
        }

        $customerSelectedPickupDay = null;
        if (Configure::read('appDb.FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY')) {
            $customerSelectedPickupDay = h($this->request->getData('Carts.pickup_day'));
        }
        $purchasePriceEnabledForCustomer = Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')
            && in_array($this->identity->shopping_price, [Customer::PURCHASE_PRICE, Customer::SELLING_PRICE]);
        $pleaseDelete = ' ' . __('Please_delete_product_from_cart_to_place_order.');

        $orderDetails2save = [];
        $products = [];
        $stockAvailable2saveData = [];
        $stockAvailable2saveConditions = [];

        foreach ($cart->products as $cartProduct) {

            $ids = $productsTable->getProductIdAndAttributeId($cartProduct['productId']);
            /** @var \App\Model\Entity\Product $product */
            $product = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $ids['productId']
                ],
                contain: $this->getProductContain(),
            )->first();
            $product->next_delivery_day = $deliveryRhythmService->getNextDeliveryDayForProduct($product);
            $products[] = $product;

            $errors = [];

            $attribute = null;
            if ($ids['attributeId'] > 0) {
                $attribute = $product->getProductAttribute($ids['attributeId']);
                if ($attribute === null) {
                    $errors[] = __('The_attribute_does_not_exist.') . $pleaseDelete;
                }
            } elseif (!empty($product->product_attributes)) {
                $errors[] = __('The_product_now_contains_attributes.') . $pleaseDelete . ' ' . __('You_can_add_it_again_after_having_it_deleted.');
            }

            $stockAvailable = ($attribute ?? $product)->stock_available;
            $unitObject = $attribute === null ? $product->unit_product : $attribute->unit_product_attribute;
            $isStockProductWithStockManagement = $product->is_stock_product && $product->manufacturer->stock_management_enabled;

            $availableQuantity = $stockAvailable->quantity;
            if ($isStockProductWithStockManagement) {
                $availableQuantity -= $stockAvailable->quantity_limit;
            }

            $isAmountBasedOnQuantityInUnits = $productQuantityService->isAmountBasedOnQuantityInUnits($product, $unitObject);
            $orderedQuantity = $cartProduct['amount'];
            if ($isAmountBasedOnQuantityInUnits) {
                $orderedQuantity = $cartProduct['orderedQuantityInUnits'] ?? -1;
                if ($orderedQuantity == -1 && !OrderCustomerService::isSelfServiceMode()) {
                    $orderedQuantity = $unitObject->quantity_in_units * $cartProduct['amount'];
                }
            }
            $unitName = $isAmountBasedOnQuantityInUnits ? $unitObject->name : '';

            if ($attribute === null) {
                $message = $this->isAmountAvailableProduct((bool) $product->is_stock_product, (bool) $product->manufacturer->stock_management_enabled, (bool) $stockAvailable->always_available, $ids['attributeId'], $availableQuantity, $orderedQuantity, $product->name, $unitName, false);
            } else {
                $message = $this->isAmountAvailableAttribute((bool) $product->is_stock_product, (bool) $product->manufacturer->stock_management_enabled, (bool) $stockAvailable->always_available, $availableQuantity, $orderedQuantity, $attribute->product_attribute_combination->attribute->name, $product->name, $unitName, false);
            }
            if ($message !== true) {
                $errors[] = $message . ' ' . __('Please_change_amount_or_delete_product_from_cart_to_place_order.');
            }

            if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
                if ($ids['attributeId'] == 0 && !TableRegistry::getTableLocator()->get('PurchasePriceProducts')->isPurchasePriceSet($product)) {
                    $errors[] = __('The_product_{0}_cannot_be_ordered_any_more_due_to_interal_reasons.', ['<b>' . $product->name . '</b>']) . $pleaseDelete;
                }
                if ($attribute !== null && !TableRegistry::getTableLocator()->get('PurchasePriceProductAttributes')->isPurchasePriceSet($attribute)) {
                    $errors[] = __('The_attribute_{0}_of_the_product_{1}_cannot_be_ordered_any_more_due_to_interal_reasons.', ['<b>' . $attribute->product_attribute_combination->attribute->name . '</b> ', '<b>' . $product->name . '</b>']) . $pleaseDelete;
                }
            }

            $message = $this->isProductActive($product->active, $product->name);
            if ($message !== true) {
                $errors[] = $message . $pleaseDelete;
            }

            $message = $this->hasProductDeliveryRhythmTriggeredDeliveryBreak($product->next_delivery_day, $product->name);
            if ($message !== true) {
                $errors[] = $message;
            }

            $message = $this->isManufacturerActiveOrManufacturerHasDeliveryBreak(
                $product->manufacturer->active,
                $product->manufacturer->no_delivery_days,
                $product->next_delivery_day,
                (bool) $product->manufacturer->stock_management_enabled,
                (bool) $product->is_stock_product,
                $product->name,
            );
            if ($message !== true) {
                $errors[] = $message . $pleaseDelete;
            }

            $message = $this->isProductBulkOrderStillPossible(
                (bool) $product->manufacturer->stock_management_enabled,
                (bool) $product->is_stock_product,
                $product->delivery_rhythm_type,
                $product->delivery_rhythm_order_possible_until,
                $product->name,
            );
            if ($message !== true) {
                $errors[] = $message . $pleaseDelete;
            }

            $message = $this->isGlobalDeliveryBreakEnabled($product->next_delivery_day, $product->name);
            if ($message !== true) {
                $errors[] = $message . $pleaseDelete;
            }

            if (!empty($errors)) {
                $cartErrors[$cartProduct['productId']] = $errors;
                continue;
            }

            $orderDetail2save = [
                'product_id' => $ids['productId'],
                'product_attribute_id' => $ids['attributeId'],
                'product_name' => TableRegistry::getTableLocator()->get('Carts')->getProductNameWithUnity($cartProduct['productName'], $cartProduct['unity']),
                'product_amount' => $cartProduct['amount'],
                'total_price_tax_excl' => $cartProduct['priceExcl'],
                'total_price_tax_incl' => $cartProduct['price'],
                'tax_unit_amount' => $cartProduct['taxPerPiece'],
                'tax_total_amount' => $cartProduct['tax'],
                'tax_rate' => $product->tax_rate,
                'order_state' => OrderDetail::STATE_OPEN,
                'id_customer' => $this->identity->getId(),
                'id_cart_product' => $cartProduct['cartProductId'],
                'pickup_day' => $customerSelectedPickupDay ?? $cartProduct['pickupDay'],
                'deposit' => $cartProduct['deposit'],
                'product' => $product,
                'cartProductId' => $cartProduct['cartProductId'],
            ];

            if (isset($cartProduct['quantityInUnits'])) {
                $orderDetail2save['order_detail_unit'] = [
                    'unit_name' => $cartProduct['unitName'],
                    'unit_amount' => $cartProduct['unitAmount'],
                    'mark_as_saved' => $cartProduct['markAsSaved'],
                    'price_incl_per_unit' => $cartProduct['priceInclPerUnit'],
                    'quantity_in_units' => $cartProduct['quantityInUnits'],
                    'product_quantity_in_units' => $cartProduct['productQuantityInUnits']
                ];
                if ($purchasePriceEnabledForCustomer && isset($cartProduct['purchasePriceInclPerUnit'])) {
                    $orderDetail2save['order_detail_unit']['purchase_price_incl_per_unit'] = $cartProduct['purchasePriceInclPerUnit'];
                }
            }

            if ($purchasePriceEnabledForCustomer) {
                $orderDetail2save['order_detail_purchase_price'] = $this->prepareOrderDetailPurchasePrices($product, $attribute, $cartProduct);
            }

            $orderDetails2save[] = $orderDetail2save;

            if ($isStockProductWithStockManagement || !$stockAvailable->always_available) {
                $newQuantity = $stockAvailable->quantity - $cartProduct['amount'];
                if ($isAmountBasedOnQuantityInUnits) {
                    $newQuantity = $stockAvailable->quantity - ($unitObject->quantity_in_units * $cartProduct['amount']);
                }
                if ($productQuantityService->isAmountBasedOnQuantityInUnitsIncludingSelfServiceCheck($product, $unitObject) && isset($cartProduct['productQuantityInUnits']) && $cartProduct['productQuantityInUnits'] > 0) {
                    $newQuantity = $stockAvailable->quantity - $cartProduct['productQuantityInUnits'];
                }
                $stockAvailable2saveData[] = [
                    'quantity' => $newQuantity,
                ];
                $stockAvailable2saveConditions[] = [
                    'id_product' => $ids['productId'],
                    'id_product_attribute' => $ids['attributeId'],
                ];
            }

        }

        $this->controller->set('cartErrors', $cartErrors);
        $options = [];

        if (Configure::read('appDb.FCS_ORDER_COMMENT_ENABLED')) {
            // save pickup day: primary key needs to be changed!
            $pickupDaysTable = TableRegistry::getTableLocator()->get('PickupDays');
            $pickupDaysTable->setPrimaryKey(['customer_id', 'pickup_day']);
            $options = [
                'associated' => [
                    'PickupDayEntities'
                ]
            ];

            $preparedPickupDayEntities = [];
            $pickupEntities = $this->request->getData('Carts.pickup_day_entities');
            if (!empty($pickupEntities)) {
                foreach($pickupEntities as $pickupDay) {
                    $preparedPickupDayEntities[] = $pickupDaysTable->newEntity([
                        'customer_id' => $this->identity->getId(),
                        'pickup_day' => Date::createFromFormat(Configure::read('app.timeHelper')->getI18Format('DatabaseAlt'), $pickupDay['pickup_day']),
                        'comment' => strip_tags($pickupDay['comment']),
                    ]);
                }
                $this->sendOrderCommentNotificationToPlatformOwner($pickupEntities);
            }

        }

        if (Configure::read('appDb.FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY')) {
            $options['validate'] = 'customerCanSelectPickupDay';
        }

        if ($this->cartType == Cart::TYPE_SELF_SERVICE && OrderCustomerService::isOrderForDifferentCustomerMode()) {
            $options['validate'] = 'selfServiceForDifferentCustomer';
        }

        // the patched cart is shown in the form (with validation errors)
        TableRegistry::getTableLocator()->get('Carts')->patchEntity($cart, $this->request->getData(), $options);

        // $preparedPickupDayEntities are not merged properly in patchEntity above, so set the entities manually
        $cart->pickup_day_entities = $preparedPickupDayEntities ?? [];

        $formErrors = $cart->hasErrors();
        $this->controller->set('formErrors', $formErrors);

        if (!empty($cartErrors) || $formErrors) {
            $this->controller->Flash->error(__('Errors_occurred.'));
            return null;
        }

        $this->saveCart($cart, $orderDetails2save, $stockAvailable2saveData, $stockAvailable2saveConditions, $customerSelectedPickupDay, $products);
        return $cart;

    }

    /**
     * @param array<string, mixed> $cartProduct
     * @return array{tax_rate: float|int, total_price_tax_incl: float|int, total_price_tax_excl: float|int, tax_unit_amount: float|int, tax_total_amount: float|int}
     */
    private function prepareOrderDetailPurchasePrices(Product $product, ?ProductAttribute $attribute, array $cartProduct): array
    {

        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $amount = $cartProduct['amount'];
        $taxRate = $product->purchase_price_product->tax->rate ?? 0;
        $unit = $attribute === null ? $product->unit_product : $attribute->unit_product_attribute;
        $purchasePrice = $attribute === null ? $product->purchase_price_product : $attribute->purchase_price_product_attribute;

        if (!empty($unit) && $unit->price_per_unit_enabled) {
            $totalPriceTaxIncl = round((float) ($unit->purchase_price_incl_per_unit ?? 0) * $cartProduct['productQuantityInUnits'] / $unit->amount, 2);
            $totalPriceTaxExcl = round($productsTable->getNetPrice($totalPriceTaxIncl, $taxRate), 2);
        } else {
            $priceTaxExcl = round((float) ($purchasePrice->price ?? 0), 2);
            $totalPriceTaxIncl = $productsTable->getGrossPrice($priceTaxExcl, $taxRate) * $amount;
            $totalPriceTaxExcl = $priceTaxExcl * $amount;
        }

        $unitPriceTaxExcl = $productsTable->getNetPrice($totalPriceTaxIncl / $amount, $taxRate);
        $unitTaxAmount = $productsTable->getUnitTax($totalPriceTaxIncl, $unitPriceTaxExcl, $amount);

        return [
            'tax_rate' => $taxRate,
            'total_price_tax_incl' => $totalPriceTaxIncl,
            'total_price_tax_excl' => $totalPriceTaxExcl,
            'tax_unit_amount' => $unitTaxAmount,
            'tax_total_amount' => $unitTaxAmount * $amount,
        ];

    }

    /**
     * @param array<array<string, mixed>> $orderDetails2save
     */
    private function saveOrderDetails(array $orderDetails2save): void
    {
        $orderDetailsTable = TableRegistry::getTableLocator()->get('OrderDetails');
        $orderDetailsTable->saveMany(
            $orderDetailsTable->newEntities($orderDetails2save),
        );
    }

    /**
     * @param list<array<string, mixed>> $cartProducts
     * @return list<string>
     */
    private function sendInstantOrderNotificationToManufacturers(array $cartProducts): array
    {

        if (!OrderCustomerService::isOrderForDifferentCustomerMode() || Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
            return [];
        }

        $manufacturers = [];
        foreach ($cartProducts as $cartProduct) {
            if ($cartProduct['isStockProduct']) {
                continue;
            }
            $manufacturers[$cartProduct['manufacturerId']][] = $cartProduct;
        }

        $manufacturersTable = TableRegistry::getTableLocator()->get('Manufacturers');
        $manufacturersThatReceivedInstantOrderNotification = [];
        foreach ($manufacturers as $manufacturerId => $cartProducts) {

            $manufacturer = $manufacturersTable->find('all',
                conditions: [
                    'Manufacturers.id_manufacturer' => $manufacturerId,
                ],
                contain: [
                    'AddressManufacturers',
                ]
            )->first();

            $depositSum = 0;
            $productSum = 0;
            foreach ($cartProducts as $cartProduct) {
                $depositSum += $cartProduct['deposit'];
                $productSum += $cartProduct['price'];
            }

            $sendInstantOrderNotification = $manufacturersTable->getOptionSendInstantOrderNotification($manufacturer->send_instant_order_notification);
            if ($sendInstantOrderNotification) {
                $manufacturersThatReceivedInstantOrderNotification[] = $manufacturer->name;
                $email = new AppMailer();
                $email->viewBuilder()->setTemplate('instant_order_notification');
                $email->setTo($manufacturer->address_manufacturer->email)
                ->setSubject(__('Notification_about_instant_order_order'))
                ->setViewVars([
                    'identity' => $this->identity,
                    'cartProducts' => $cartProducts,
                    'originalLoggedCustomer' => $this->request->getSession()->read('OriginalIdentity'),
                    'manufacturer' => $manufacturer,
                    'depositSum' => $depositSum,
                    'productSum' => $productSum,
                    'productAndDepositSum' => $depositSum + $productSum,
                    'showManufacturerUnsubscribeLink' => true
                ]);
                $email->addToQueue();
            }
        }

        return $manufacturersThatReceivedInstantOrderNotification;
    }

    private function sendStockAvailableLimitReachedEmailToManufacturer(int $cartId): void
    {
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->find('all',
            conditions: [
                'Carts.id_cart' => $cartId,
            ],
            contain: [
                'CartProducts.Products.Manufacturers.AddressManufacturers',
                'CartProducts.Products.Manufacturers.Customers.AddressCustomers',
                'CartProducts.Products.StockAvailables',
                'CartProducts.ProductAttributes.StockAvailables',
                'CartProducts.OrderDetails',
            ]
        )->first();

        foreach($cart->cart_products as $cartProduct) {
            $stockAvailable = $cartProduct->product->stock_available;
            if (!empty($cartProduct->product_attribute)) {
                $stockAvailable = $cartProduct->product_attribute->stock_available;
            }
            if (is_null($stockAvailable->sold_out_limit)) {
                continue;
            }

            $stockAvailableLimitReached = $stockAvailable->quantity <= $stockAvailable->sold_out_limit;

            $productQuantityService = new ProductQuantityService();
            $unitsTable = TableRegistry::getTableLocator()->get('Units');
            $unitObject = $unitsTable->getUnitsObject($cartProduct->id_product, $cartProduct->id_product_attribute);
            $isAmountBasedOnQuantityInUnits = $productQuantityService->isAmountBasedOnQuantityInUnits($cartProduct->product, $unitObject);
            $unitName = !empty($unitObject) ? $unitObject->name : '';
            $formattedQuantity = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $stockAvailable->quantity, $unitName);
            $formattedQuantityLimit = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $stockAvailable->quantity_limit, $unitName);
            $formattedSoldOutLimit = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $stockAvailable->sold_out_limit, $unitName);

            // send email to manufacturer
            if ($stockAvailableLimitReached && $cartProduct->product->manufacturer->stock_management_enabled && $cartProduct->product->is_stock_product && $cartProduct->product->manufacturer->send_product_sold_out_limit_reached_for_manufacturer) {

                $email = new AppMailer();
                $email->viewBuilder()->setTemplate('stock_available_limit_reached_notification');
                $email->setTo($cartProduct->product->manufacturer->address_manufacturer->email)
                ->setSubject(__('Product_{0}:_Only_{1}_units_on_stock', [
                    $cartProduct->order_detail->product_name,
                    $formattedQuantity,
                ]))
                ->setViewVars([
                    'identity' => $this->identity,
                    'greeting' => __('Hello') . ' ' . $cartProduct->product->manufacturer->address_manufacturer->firstname,
                    'productEditLink' => Configure::read('app.slugHelper')->getProductAdmin(null, $cartProduct->product->id_product),
                    'cartProduct' => $cartProduct,
                    'stockAvailable' => $stockAvailable,
                    'formattedQuantity' => $formattedQuantity,
                    'formattedQuantityLimit' => $formattedQuantityLimit,
                    'formattedSoldOutLimit' => $formattedSoldOutLimit,
                    'manufacturer' => $cartProduct->product->manufacturer,
                    'showManufacturerUnsubscribeLink' => true
                ]);
                $email->addToQueue();
            }

            // send email to contact person
            if ($stockAvailableLimitReached && $cartProduct->product->manufacturer->stock_management_enabled && $cartProduct->product->is_stock_product && !empty($cartProduct->product->manufacturer->customer) && $cartProduct->product->manufacturer->send_product_sold_out_limit_reached_for_contact_person) {
                $email = new AppMailer();
                $email->viewBuilder()->setTemplate('stock_available_limit_reached_notification');
                $email->setTo($cartProduct->product->manufacturer->customer->address_customer->email)
                ->setSubject(__('Product_{0}:_Only_{1}_units_on_stock', [
                    $cartProduct->order_detail->product_name,
                    $formattedQuantity,
                ]))
                ->setViewVars([
                    'identity' => $this->identity,
                    'greeting' => __('Hello') . ' ' . $cartProduct->product->manufacturer->customer->firstname,
                    'productEditLink' => Configure::read('app.slugHelper')->getProductAdmin($cartProduct->product->id_manufacturer, $cartProduct->product->id_product),
                    'cartProduct' => $cartProduct,
                    'stockAvailable' => $stockAvailable,
                    'formattedQuantity' => $formattedQuantity,
                    'formattedQuantityLimit' => $formattedQuantityLimit,
                    'formattedSoldOutLimit' => $formattedSoldOutLimit,
                    'manufacturer' => $cartProduct->product->manufacturer,
                    'showManufacturerName' => true,
                    'notificationEditLink' => __('You_can_unsubscribe_this_email_<a href="{0}">in_the_settings_of_the_manufacturer</a>.', [Configure::read('App.fullBaseUrl') . Configure::read('app.slugHelper')->getManufacturerEditOptions($cartProduct->product->id_manufacturer)])
                ]);
                $email->addToQueue();
            }

        }

    }

    private function sendConfirmationEmailToCustomerSelfService(Cart $cart): void
    {
        $email = new AppMailer();
        $email->viewBuilder()->setTemplate('order_successful_self_service');
        $email->setTo($this->identity->email)
        ->setSubject(__('Your_purchase'))
        ->setViewVars([
            'cart' => $cart,
            'productsByPickupDay' => $cart->getProductsGroupedByPickupDay(),
            'identity' => $this->identity,
        ]);
        $email->addToQueue();
    }

    /**
     * @param \App\Model\Entity\PickupDay[] $pickupDayEntities
     */
    private function sendOrderCommentNotificationToPlatformOwner(array $pickupDayEntities): null
    {
        if (!Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS') || Configure::read('appDb.FCS_APP_EMAIL') == '') {
            return null;
        }
        foreach($pickupDayEntities as $pickupDay) {
            if ($pickupDay['comment'] == '') { // @phpstan-ignore-line
                continue;
            }
            $formattedPickupDay = Date::createFromFormat(
                Configure::read('app.timeHelper')->getI18Format('DatabaseAlt'),
                $pickupDay['pickup_day'], // @phpstan-ignore-line
            );
            $formattedPickupDay = $formattedPickupDay->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateLong2'));
            $email = new AppMailer();
            $email->viewBuilder()->setTemplate('order_comment_notification');
            $email->setTo(Configure::read('appDb.FCS_APP_EMAIL'))
            ->setSubject(__('New_order_comment__was_written_by_{0}_for_{1}', [
                $this->identity->name,
                $formattedPickupDay,
            ]))
            ->setViewVars([
                'comment' => $pickupDay['comment'], // @phpstan-ignore-line
                'formattedPickupDay' => $formattedPickupDay,
                'identity' => $this->identity,
            ]);
            $email->addToQueue();
        }
        return null;
    }

    /**
     * does not send email to inactive users (superadmins can place instant orders for inactive users!)
     * @param list<\App\Model\Entity\Product> $products
     * @param list<\App\Model\Entity\PickupDay>|null $pickupDayEntities
     * @return null
     */
    private function sendConfirmationEmailToCustomer(Cart $cart, ?string $customerSelectedPickupDay, array $products, ?array $pickupDayEntities): null
    {

        if (!$this->identity->active) {
            return null;
        }

        $email = new AppMailer();
        $email->viewBuilder()->setTemplate('order_successful');
        $email->setTo($this->identity->email)
        ->setSubject(__('Order_confirmation'))
        ->setViewVars([
            'cart' => $cart,
            'productsByPickupDay' => $cart->getProductsGroupedByPickupDay($customerSelectedPickupDay),
            'pickupDayEntities' => $pickupDayEntities,
            'identity' => $this->identity,
            'originalLoggedCustomer' => $this->request->getSession()->check('OriginalIdentity') ? $this->request->getSession()->read('OriginalIdentity') : null
        ]);

        if (Configure::read('app.rightOfWithdrawalEnabled')) {
            $email->addAttachments([__('Filename_Right-of-withdrawal-information-and-form').'.pdf' => ['data' => $this->generateRightOfWithdrawalInformationAndForm($cart, $products), 'mimetype' => 'application/pdf']]);
        }

        if (!Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
            $email->addAttachments([__('Filename_Order-confirmation').'.pdf' => ['data' => $this->generateOrderConfirmation($cart), 'mimetype' => 'application/pdf']]);
        }
        if (Configure::read('app.generalTermsAndConditionsEnabled')) {
            $generalTermsAndConditionsFiles = [];
            $manufacturerNames = $cart->getManufacturerNames();
            foreach($manufacturerNames as $manufacturerId => $manufacturerName) {
                $src = Configure::read('app.htmlHelper')->getManufacturerTermsOfUseSrc($manufacturerId);
                if ($src !== false) {
                    $generalTermsAndConditionsFiles[__('Filename_General-terms-and-conditions') . '-' . StringComponent::slugify($manufacturerName) . '.pdf'] = [
                        'file' => WWW_ROOT . Configure::read('app.htmlHelper')->getManufacturerTermsOfUseSrcTemplate($manufacturerId), // avoid timestamp
                        'mimetype' => 'application/pdf'
                    ];
                }
            }
            if (count($manufacturerNames) > count($generalTermsAndConditionsFiles)) {
                $generalTermsAndConditionsFiles[__('Filename_General-terms-and-conditions').'.pdf'] = [
                    'data' => $this->generateGeneralTermsAndConditions(),
                    'mimetype' => 'application/pdf'
                ];
            }

            $email->addAttachments($generalTermsAndConditionsFiles);
        }

        $email->addToQueue();
        return null;
    }

    /**
     * @param \App\Model\Entity\Product[] $products
     */
    private function generateRightOfWithdrawalInformationAndForm(Cart $cart, array $products): string
    {
        $manufacturers = [];
        foreach ($products as $product) {
            $manufacturers[$product->manufacturer->id_manufacturer][] = $product;
        }

        $pdfWriter = new InformationAboutRightOfWithdrawalPdfWriterService();
        $pdfWriter->setData([
            'products' => $products,
            'identity' => $this->identity,
            'cart' => $cart,
            'manufacturers' => $manufacturers,
        ]);
        return $pdfWriter->writeAttachment();
    }

    private function generateGeneralTermsAndConditions(): string
    {
        $pdfWriter = new GeneralTermsAndConditionsPdfWriterService();
        return $pdfWriter->writeAttachment();
    }

    private function generateOrderConfirmation(Cart $cart): string
    {

        $manufacturers = [];
        $cartsTable = TableRegistry::getTableLocator()->get('Carts');
        $cart = $cartsTable->find('all',
            conditions: [
                'Carts.id_cart' => $cart->id_cart,
            ],
            contain: [
                'CartProducts.OrderDetails',
                'CartProducts.Products',
                'CartProducts.Products.Manufacturers.AddressManufacturers',
            ],
        )->first();

        foreach ($cart->cart_products as $cartProduct) {
            $manufacturers[$cartProduct->product->id_manufacturer] = [
                'CartProducts' => $cart->cart_products,
                'Manufacturer' => $cartProduct->product->manufacturer
            ];
        }

        $pdfWriter = new OrderConfirmationPdfWriterService();
        $pdfWriter->setData([
            'identity' => $this->identity,
            'cart' => $cart,
            'manufacturers' => $manufacturers,
        ]);
        return $pdfWriter->writeAttachment();
    }

}
