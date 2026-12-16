<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Cart;
use App\Model\Traits\CartValidatorTrait;
use App\Services\DeliveryRhythmService;
use App\Services\OrderCustomerService;
use App\Services\ProductQuantityService;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;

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
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\CartProduct>
 */
class CartProductsTable extends AppTable
{

    use CartValidatorTrait;

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setPrimaryKey('id_cart_product');
        $this->hasOne('OrderDetails', [
            'foreignKey' => 'id_cart_product'
        ]);
        $this->belongsTo('Products', [
            'foreignKey' => 'id_product'
        ]);
        $this->belongsTo('ProductAttributes', [
            'foreignKey' => 'id_product_attribute'
        ]);
        $this->belongsTo('Carts', [
            'foreignKey' => 'id_cart'
        ]);
        $this->addBehavior('Timestamp');
    }

    /**
     * adds the product to the cart or changes the amount if it is already in the cart (negative $amount decreases it)
     *
     * @return true|array{status: 0, msg: string, productId: int|string}
     */
    public function add(Cart $cart, int $productId, int $attributeId, int $amount, float $orderedQuantityInUnits = -1): array|true
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $initialProductId = $productsTable->getCompositeProductIdAndAttributeId($productId, $attributeId);
        $error = fn(string $message): array => ['status' => 0, 'msg' => $message, 'productId' => $initialProductId];

        if ($amount == 0 || $amount < - 1 || $amount > Configure::read('app.maxProductAmountForCart')) {
            return $error(__('The_desired_amount_{0}_is_not_valid.', ['<b>' . $amount . '</b>']));
        }

        /** @var \App\Model\Entity\Product|null $product */
        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ],
            contain: [
                'DepositProducts',
                'Manufacturers',
                'StockAvailables',
                'UnitProducts',
                'Taxes',
                'ProductAttributes.DepositProductAttributes',
                'ProductAttributes.StockAvailables',
                'ProductAttributes.ProductAttributeCombinations.Attributes',
                'ProductAttributes.UnitProductAttributes',
            ]
        )->first();
        if (empty($product)) {
            return $error(__('Product_with_id_{0}_does_not_exist.', [$productId]));
        }

        $attribute = null;
        if ($attributeId > 0) {
            $attribute = $product->getProductAttribute($attributeId);
            if ($attribute === null) {
                return $error(__('The_attribute_does_not_exist:_{0}', [$initialProductId]));
            }
        }

        $existingCartProduct = $cart->getProduct($initialProductId);
        $newAmount = $amount + ($existingCartProduct['amount'] ?? 0);
        $unitObject = $attribute === null ? $product->unit_product : $attribute->unit_product_attribute;
        $stockAvailable = ($attribute ?? $product)->stock_available;
        $isStockProductWithStockManagement = $product->is_stock_product && $product->manufacturer->stock_management_enabled;

        $isAmountBasedOnQuantityInUnits = (new ProductQuantityService())->isAmountBasedOnQuantityInUnits($product, $unitObject);
        $requestedQuantity = $newAmount;
        if ($isAmountBasedOnQuantityInUnits) {
            if ($orderedQuantityInUnits == -1 && !OrderCustomerService::isSelfServiceMode()) {
                $orderedQuantityInUnits = $unitObject->quantity_in_units * $amount;
            }
            $requestedQuantity = ($existingCartProduct['productQuantityInUnits'] ?? 0) + $orderedQuantityInUnits;
        }

        $availableQuantity = $stockAvailable->quantity;
        if ($isStockProductWithStockManagement) {
            $availableQuantity -= $stockAvailable->quantity_limit;
        }

        $product->next_delivery_day = (new DeliveryRhythmService())->getNextDeliveryDayForProduct($product);
        $prices = TableRegistry::getTableLocator()->get('Carts')->getPricesRespectingPricePerUnit(
            ($attribute ?? $product)->price,
            $unitObject,
            $amount,
            $orderedQuantityInUnits == -1 ? null : $orderedQuantityInUnits,
            ($attribute ?? $product)->deposit,
            $product->tax_rate,
        );

        $unitName = $isAmountBasedOnQuantityInUnits ? $unitObject->name : '';
        $validations = [
            fn() => $amount < 0 ? true : ($attribute === null
                ? $this->isAmountAvailableProduct((bool) $product->is_stock_product, (bool) $product->manufacturer->stock_management_enabled, (bool) $stockAvailable->always_available, $attributeId, $availableQuantity, $requestedQuantity, $product->name, $unitName, $existingCartProduct !== null)
                : $this->isAmountAvailableAttribute((bool) $product->is_stock_product, (bool) $product->manufacturer->stock_management_enabled, (bool) $stockAvailable->always_available, $availableQuantity, $requestedQuantity, $attribute->product_attribute_combination->attribute->name, $product->name, $unitName, $existingCartProduct !== null)
            ),
            fn() => $this->validateMinimalCreditBalance($cart, $prices['gross_with_deposit']),
            fn() => $this->validateQuantityInUnitsForSelfServiceMode($unitObject, $orderedQuantityInUnits),
            fn() => $this->isProductActive($product->active, $product->name),
            fn() => $this->isManufacturerActiveOrManufacturerHasDeliveryBreak($product->manufacturer->active, $product->manufacturer->no_delivery_days, $product->next_delivery_day, (bool) $product->manufacturer->stock_management_enabled, (bool) $product->is_stock_product, $product->name),
            fn() => $this->isProductBulkOrderStillPossible((bool) $product->manufacturer->stock_management_enabled, (bool) $product->is_stock_product, $product->delivery_rhythm_type, $product->delivery_rhythm_order_possible_until, $product->name),
            fn() => $this->isGlobalDeliveryBreakEnabled($product->next_delivery_day, $product->name),
            fn() => $this->hasProductDeliveryRhythmTriggeredDeliveryBreak($product->next_delivery_day, $product->name),
        ];
        foreach ($validations as $validation) {
            $message = $validation();
            if ($message !== true) {
                return $error($message);
            }
        }

        $cartProduct2save = [
            'id_cart' => $cart->id_cart,
            'id_product' => $productId,
            'id_product_attribute' => $attributeId,
            // in self service mode, a weighed product always has amount 1, the weights are summed up
            'amount' => $isAmountBasedOnQuantityInUnits && OrderCustomerService::isSelfServiceMode() ? 1 : $newAmount,
        ];
        if ($orderedQuantityInUnits > 0) {
            $cartProduct2save['ordered_quantity_in_units'] = $orderedQuantityInUnits + ($existingCartProduct['orderedQuantityInUnits'] ?? 0);
        }

        $cartProduct = $existingCartProduct ? $this->get($existingCartProduct['cartProductId']) : $this->newEmptyEntity();
        $this->save($this->patchEntity($cartProduct, $cartProduct2save));

        return true;
    }

    public function remove(int $cartId, int $productId, int $attributeId): int
    {
        $conditions = [
            'CartProducts.id_cart' => $cartId,
            'CartProducts.id_product' => $productId,
            'CartProducts.id_product_attribute' => $attributeId,
        ];
        // if the product attribute was deleted after adding the product to the cart,
        // remove the product without attribute check so that the cart can be emptied
        if (!$this->exists($conditions)) {
            unset($conditions['CartProducts.id_product_attribute']);
        }
        return $this->deleteAll($conditions);
    }

}
