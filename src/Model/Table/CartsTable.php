<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Cart;
use App\Model\Entity\CartProduct;
use App\Model\Entity\UnitProduct;
use App\Model\Entity\UnitProductAttribute;
use App\Services\DeliveryRhythmService;
use App\Services\OrderCustomerService;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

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
 *
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\Cart>
 */
class CartsTable extends AppTable
{

    const DELIVERY_RHYTHM_TRIGGERED_DELIVERY_BREAK = 'delivery-rhythm-triggered-delivery-break';

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setPrimaryKey('id_cart');
        $this->belongsTo('Customers', [
            'foreignKey' => 'id_customer',
        ]);
        $this->hasMany('CartProducts', [
            'foreignKey' => 'id_cart',
            'conditions' => [
                'CartProducts.amount > 0',
            ],
        ]);
        $this->hasMany('PickupDayEntities', [
            'className' => 'PickupDays', // field has same name and would clash
            'foreignKey' => [
                'id_customer',
            ]
        ]);
        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyArray('self_service_payment_type', __('Please_select_your_payment_type.'));

        if (Configure::read('app.selfServiceEasyModeEnabled') && OrderCustomerService::isSelfServiceMode()) {
            return $validator;
        }

        if (Configure::read('app.rightOfWithdrawalEnabled')) {
            $validator->requirePresence('cancellation_terms_accepted', true, __('Please_accept_the_information_about_right_of_withdrawal'));
            $validator->equals('cancellation_terms_accepted', 1, __('Please_accept_the_information_about_right_of_withdrawal.'));
        }

        if (Configure::read('app.generalTermsAndConditionsEnabled')) {
            $validator->requirePresence('general_terms_and_conditions_accepted', true, __('Please_accept_the_general_terms_and_conditions.'));
            $validator->equals('general_terms_and_conditions_accepted', 1, __('Please_accept_the_general_terms_and_conditions.'));
        }

        return $validator;

    }

    /**
     * no checkboxes are shown here - do not validate them neither use requirePresence
     */
    public function validationSelfServiceForDifferentCustomer(Validator $validator): Validator
    {
        $validator->notEmptyArray('self_service_payment_type', __('Please_select_your_payment_type.'));
        return $validator;
    }

    public function validationCustomerCanSelectPickupDay(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->requirePresence('pickup_day', true, __('Please_select_a_pickup_day.'));
        $validator->notEmptyDate('pickup_day', __('Please_select_a_pickup_day.'));
        $validator = $this->getAllowOnlyDefinedPickupDaysValidator($validator, 'pickup_day');
        return $validator;
    }

    public function getAllowOnlyDefinedPickupDaysValidator(Validator $validator, string $field): Validator
    {
        $validator->add($field, 'allow-only-defined-pickup-days', [
            'rule' => function ($value, $context) {
            if (!in_array($value, array_keys((new DeliveryRhythmService())->getNextDailyDeliveryDays(21)))
                || in_array($value, Configure::read('app.htmlHelper')->getGlobalNoDeliveryDaysAsArray())) {
                    return false;
                }
                return true;
            },
            'message' => __('The_pickup_day_is_not_valid.'),
        ]);
        return $validator;
    }

    public function getProductNameWithUnity(string $productName, string $unity): string
    {
        return $productName . ($unity != '' ? ' : ' . $unity : '');
    }

    /**
     * returns the open cart of the customer (creates it if it does not exist yet)
     * including the products with calculated prices and the pickup days
     */
    public function getCart(int $customerId, int $cartType): Cart
    {
        $cart = $this->find('all', conditions: [
            'Carts.status' => APP_ON,
            'Carts.id_customer' => $customerId,
            'Carts.cart_type' => $cartType,
        ])->first();

        if ($cart === null) {
            $cart = $this->newEmptyEntity();
            $cart->id_customer = $customerId;
            $cart->cart_type = $cartType;
            $cart->status = APP_ON;
            $cart = $this->saveOrFail($cart);
        }

        $cartProducts = $this->CartProducts->find('all',
            conditions: [
                'CartProducts.id_cart' => $cart->id_cart,
            ],
            contain: [
                'Products.Manufacturers',
                'Products.DepositProducts',
                'Products.UnitProducts',
                'Products.Images',
                'Products.Taxes',
                'ProductAttributes.ProductAttributeCombinations.Attributes',
                'ProductAttributes.DepositProductAttributes',
                'ProductAttributes.UnitProductAttributes',
            ],
            order: [
                'CartProducts.id_cart_product' => 'DESC', // !sic the frontend shows the products in reversed order
            ],
        );

        $deliveryRhythmService = new DeliveryRhythmService();
        $pickupDays = [];
        foreach ($cartProducts as $cartProduct) {
            $pickupDay = $deliveryRhythmService->getNextDeliveryDayForProduct($cartProduct->product);
            $pickupDays[] = $pickupDay;
            $cart->products[] = $this->prepareCartProduct($cartProduct, $pickupDay);
        }
        $cart->pickup_day_entities = $this->getPickupDayEntities($customerId, $pickupDays);

        return $cart;
    }

    /**
     * @param list<string> $pickupDays
     * @return list<\App\Model\Entity\PickupDay> existing pickup days (eg. with comments) and new ones for the missing days
     */
    private function getPickupDayEntities(int $customerId, array $pickupDays): array
    {
        $pickupDays = array_unique(array_diff($pickupDays, [self::DELIVERY_RHYTHM_TRIGGERED_DELIVERY_BREAK]));
        if (empty($pickupDays)) {
            return [];
        }
        sort($pickupDays);

        $pickupDaysTable = TableRegistry::getTableLocator()->get('PickupDays');
        $existingPickupDays = $pickupDaysTable->find('all', conditions: [
            'PickupDays.customer_id' => $customerId,
            'PickupDays.pickup_day IN' => $pickupDays,
        ])->all()->indexBy(
            fn($pickupDay) => $pickupDay->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Database'))
        )->toArray();

        return array_map(fn($pickupDay) => $existingPickupDays[$pickupDay] ?? $pickupDaysTable->newEntity([
            'customer_id' => $customerId,
            'pickup_day' => $pickupDay,
        ]), $pickupDays);
    }

    /**
     * @return array{
     *   net_per_piece: float|int|string|null,
     *   gross_per_piece: float,
     *   gross: float,
     *   net: float,
     *   tax: float,
     *   tax_per_piece: float|int|string,
     *   gross_with_deposit: float|int|string
     * }
     */
    public function getPricesRespectingPricePerUnit(
        string|float|null $netPricePerPiece,
        UnitProduct|UnitProductAttribute|null $unitProduct,
        string|float $amount,
        string|float|null $orderedQuantityInUnits,
        string|float $deposit,
        string|float $taxRate,
        ): array
    {

        $productsTable = TableRegistry::getTableLocator()->get('Products');

        if (is_null($unitProduct) || !$unitProduct->price_per_unit_enabled) {

            $grossPricePerPiece = $productsTable->getGrossPrice($netPricePerPiece, $taxRate);
            $grossPrice = $grossPricePerPiece * $amount;
            $tax = $productsTable->getUnitTax($grossPrice, $netPricePerPiece, $amount) * $amount;

            $prices = [
                'net_per_piece' => $netPricePerPiece,
                'gross_per_piece' => $grossPricePerPiece,
                'gross' => $grossPrice,
                'net' => $grossPrice - $tax,
                'tax' => $tax,
                'tax_per_piece' => $tax / $amount,
                'gross_with_deposit' => $grossPrice + $deposit,
            ];

        } else {

            $priceInclPerUnit = $unitProduct->price_incl_per_unit;
            $unitAmount = $unitProduct->amount;

            $quantityInUnitsForPrice = $unitProduct->quantity_in_units;
            if (!is_null($orderedQuantityInUnits)) {
                $quantityInUnitsForPrice = $orderedQuantityInUnits;
            }

            $grossPricePerPiece = round($priceInclPerUnit * $quantityInUnitsForPrice / $unitAmount, 2);
            $netPricePerPiece = round($productsTable->getNetPrice($grossPricePerPiece, $taxRate), 2);
            $grossPrice = $grossPricePerPiece * $amount;
            if (!is_null($orderedQuantityInUnits)) {
                $grossPrice = $grossPricePerPiece;
            }

            $tax = ($grossPricePerPiece - $netPricePerPiece) * $amount;

            $prices = [
                'net_per_piece' => $netPricePerPiece,
                'gross_per_piece' => $grossPricePerPiece,
                'gross' => $grossPrice,
                'net' => $grossPrice - $tax,
                'tax' => $tax,
                'tax_per_piece' => $tax / $amount,
                'gross_with_deposit' => $grossPrice + ($deposit->deposit ?? 0),
            ];

        }

        return $prices;
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareCartProduct(CartProduct $cartProduct, string $pickupDay): array
    {
        $product = $cartProduct->product;
        // the product attribute can be missing if it was deleted after the product was added to the cart
        $attribute = !empty($cartProduct->product_attribute->product_attribute_combination) ? $cartProduct->product_attribute : null;
        $priceObject = $attribute ?? $product; // provides price and deposit
        $unitObject = $attribute === null ? $product->unit_product : $attribute->unit_product_attribute;
        $unitEnabled = !empty($unitObject) && $unitObject->price_per_unit_enabled;
        $amount = $cartProduct->amount;
        $orderedQuantityInUnits = $cartProduct->ordered_quantity_in_units;

        // override selling prices with purchase prices / zero prices (depending on customer's shopping price)
        $customersTable = TableRegistry::getTableLocator()->get('Customers');
        $priceInclPerUnit = $unitObject?->price_incl_per_unit;
        if ($attribute === null) {
            $modifiedPrices = $customersTable->getModifiedProductPricesByShoppingPrice($product->id_product, $product->price, $priceInclPerUnit, $product->deposit, $product->tax_rate);
            $depositEntity = $product->deposit_product;
        } else {
            $modifiedPrices = $customersTable->getModifiedAttributePricesByShoppingPrice($product->id_product, $attribute->id_product_attribute, $attribute->price, $priceInclPerUnit, $attribute->deposit, $product->tax_rate);
            $depositEntity = $attribute->deposit_product_attribute;
        }
        $priceObject->price = $modifiedPrices['price'];
        if (!empty($unitObject)) {
            $unitObject->price_incl_per_unit = $modifiedPrices['price_incl_per_unit'];
        }
        if (!empty($depositEntity)) {
            $depositEntity->deposit = $modifiedPrices['deposit'];
        }

        $prices = $this->getPricesRespectingPricePerUnit(
            $priceObject->price,
            $unitObject,
            $amount,
            $orderedQuantityInUnits,
            $priceObject->deposit,
            $product->tax_rate,
        );

        $unity = $product->unity;
        if ($attribute !== null) {
            $attributeName = $attribute->product_attribute_combination->attribute->name;
            $canBeUsedAsUnit = $attribute->product_attribute_combination->attribute->can_be_used_as_unit;
            $unity = $unitEnabled && $canBeUsedAsUnit ? '' : $attributeName;
        }

        $productImageData = Configure::read('app.htmlHelper')->getProductImageSrcWithManufacturerImageFallback(
            $product->image->id_image ?? 0,
            $product->id_manufacturer,
        );

        $productData = [
            'cartProductId' => $cartProduct->id_cart_product,
            'productId' => $attribute === null ? $product->id_product : $product->id_product . '-' . $attribute->id_product_attribute,
            'productName' => $product->name,
            'amount' => $amount,
            'manufacturerId' => $product->id_manufacturer,
            'manufacturerName' => $product->manufacturer->name,
            'manufacturerLink' => Configure::read('app.htmlHelper')->link(
                $product->manufacturer->name,
                Configure::read('app.slugHelper')->getManufacturerDetail($product->id_manufacturer, $product->manufacturer->name),
            ),
            'image' => Configure::read('app.htmlHelper')->image($productImageData['productImageSrc']),
            'price' => $prices['gross'],
            'priceExcl' => $prices['net'],
            'tax' => $prices['tax'],
            'taxPerPiece' => $prices['tax_per_piece'],
            'deposit' => Configure::read('app.isDepositEnabled') ? $priceObject->deposit * $amount : 0,
            'pickupDay' => $pickupDay,
            'nextDeliveryDay' => $pickupDay == self::DELIVERY_RHYTHM_TRIGGERED_DELIVERY_BREAK
                ? __('Delivery_break')
                : Configure::read('app.timeHelper')->getDateFormattedWithWeekday(strtotime($pickupDay)),
            'isStockProduct' => $product->is_stock_product,
            'unity' => $unity,
            'unity_with_unit' => $unity,
            'unitName' => '',
            'unitAmount' => 0,
            'priceInclPerUnit' => 0,
        ];

        if (!$unitEnabled) {
            return $productData;
        }

        $quantityInUnits = Configure::read('app.pricePerUnitHelper')->getQuantityInUnits(true, $unitObject->quantity_in_units, $unitObject->name, $amount);
        if ($attribute === null) {
            $unityWithUnit = join(', ', array_filter([$unity, $quantityInUnits]));
        } else {
            $unityWithUnit = Configure::read('app.pricePerUnitHelper')->getQuantityInUnitsStringForAttributes(
                $attributeName, $canBeUsedAsUnit, true, $unitObject->quantity_in_units, $unitObject->name, $amount,
            );
        }

        // in self service mode the ordered quantity (eg. weighed by the customer) is already the final one
        $markAsSaved = !is_null($orderedQuantityInUnits) && OrderCustomerService::isSelfServiceMode();

        $productData = array_merge($productData, [
            'unity_with_unit' => $unityWithUnit,
            'unitName' => $unitObject->name,
            'unitAmount' => $unitObject->amount,
            'priceInclPerUnit' => $unitObject->price_incl_per_unit,
            'usesQuantityInUnits' => true,
            'orderedQuantityInUnits' => $orderedQuantityInUnits,
            'quantityInUnits' => $unitObject->quantity_in_units ?? 0,
            'productQuantityInUnits' => $markAsSaved ? $orderedQuantityInUnits : $unitObject->quantity_in_units * $amount,
            'markAsSaved' => $markAsSaved ? APP_ON : APP_OFF,
        ]);
        if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
            $productData['purchasePriceInclPerUnit'] = $unitObject->purchase_price_incl_per_unit;
        }

        return $productData;
    }

}
