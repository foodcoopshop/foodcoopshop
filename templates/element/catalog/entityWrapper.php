<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.4.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use App\Model\Entity\Customer;
use App\Services\OrderCustomerService;
use App\Services\ProductQuantityService;
use Cake\Core\Configure;

/**
 * variant specific part of the product card (main product or one attribute)
 * Cart.js::getProductDataForAddToCart() reads input[name="productId"], input[name="amount"] and .quantity-in-units-input-field-wrapper
 *
 * @var \App\Model\Entity\Product $product
 * @var string $productId
 * @var bool $isActive
 * @var string|float $grossPrice
 * @var array<string, mixed> $sellingPrices
 * @var string|float $calculatedTax
 * @var string|float|null $deposit
 * @var object|null $unitObject
 * @var object $stockAvailable
 * @var int|null $orderedTotalAmount
 * @var array<int, string> $unityStrings
 * @var string $chipsHtml
 * @var bool $showProductPrice
 * @var bool $isStockProductOrderPossible
 * @var bool $showUnitBox
 */

$isSelfServiceMode = OrderCustomerService::isSelfServiceModeByUrl();
$isStockProduct = $product->is_stock_product && $product->manufacturer->stock_management_enabled;
$pricePerUnitEnabled = !empty($unitObject) && $unitObject->price_per_unit_enabled;

echo '<div class="ew' . ($isActive ? ' active' : '') . '" id="ew-' . $productId . '">';

    echo '<div class="pc-price">';
    if ($showProductPrice) {
        $tooltipRows = [__('Tax_rate') => $this->Number->formatTaxRate($product->tax->rate) . '%'];
        if ($identity === null || $identity->shopping_price != Customer::SELLING_PRICE) {
            $sellingPrice = $sellingPrices['gross_price'];
            if ($pricePerUnitEnabled) {
                $sellingPrice = $this->PricePerUnit->getPricePerUnit($sellingPrices['price_incl_per_unit'], $unitObject->quantity_in_units, $unitObject->amount);
            }
            $tooltipRows[__('Selling_price')] = $this->Number->formatAsCurrency($sellingPrice);
        }
        $tooltip = $this->Html->getProductCardTooltip($tooltipRows);
        $price = $grossPrice;
        if ($pricePerUnitEnabled) {
            $price = $this->PricePerUnit->getPricePerUnit($unitObject->price_incl_per_unit, $unitObject->quantity_in_units, $unitObject->amount);
        }
        echo '<div class="pc-price-main">';
            echo '<span class="price pc-tip" tabindex="0" title="' . h($tooltip) . '">' . $this->Number->formatAsCurrency($price) . '</span>';
            if ($pricePerUnitEnabled) {
                echo '<span class="price-asterisk">*</span>';
            }
        echo '</div>';

        foreach ($unityStrings as $unityString) {
            echo '<span class="pc-price-sub unity">' . $unityString . '</span>';
        }
        if ($pricePerUnitEnabled) {
            $basePriceInfo = strip_tags($this->PricePerUnit->getPricePerUnitInfoText(
                $unitObject->price_incl_per_unit,
                $unitObject->name,
                $unitObject->amount,
                !$isSelfServiceMode,
            ));
            echo '<span class="pc-price-sub pc-tip base-price" tabindex="0" title="' . h($this->Html->getProductCardTooltip([], [trim(str_replace('* ', '', $basePriceInfo))])) . '">';
                echo $this->PricePerUnit->getPricePerUnitBaseInfo($unitObject->price_incl_per_unit, $unitObject->name, $unitObject->amount);
            echo '</span>';
        }
        if (!empty($deposit)) {
            echo '<span class="pc-price-sub deposit">+ ' . $this->Number->formatAsCurrency($deposit) . ' ' . __('deposit') . '</span>';
        }
        echo '<span class="tax hide">' . $this->Number->formatAsCurrency($calculatedTax) . '</span>';
    } else {
        foreach ($unityStrings as $unityString) {
            echo '<span class="pc-price-sub unity">' . $unityString . '</span>';
        }
        // Cart.js::initAddToCartButton() needs the following elements!
        echo '<span class="price hide">' . $this->Number->formatAsCurrency(0) . '</span>';
        echo '<span class="tax hide">' . $this->Number->formatAsCurrency(0) . '</span>';
    }
    echo '</div>';

    // chips: product related (pickup day, stock product ...) + variant related (availability, ordered amount)
    $variantChips = [];
    $availableQuantity = $stockAvailable->quantity - $stockAvailable->quantity_limit;
    if (($isStockProduct || $availableQuantity <= Configure::read('appDb.FCS_PRODUCT_AVAILABILITY_LOW')) && !$stockAvailable->always_available) {
        $productQuantityService = new ProductQuantityService();
        $isAmountBasedOnQuantityInUnits = $productQuantityService->isAmountBasedOnQuantityInUnits($product, $unitObject);
        $formattedQuantity = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $stockAvailable->quantity, $unitObject->name ?? '');
        $isLow = $availableQuantity <= Configure::read('appDb.FCS_PRODUCT_AVAILABILITY_LOW');
        $label = $formattedQuantity . ' ' . __('available');
        $variantChips[] = '<span class="pc-chip availibility' . ($isLow ? ' ' . ($availableQuantity <= 0 ? 'is-danger' : 'is-warning') : '') . '"><i class="fas fa-fw fa-cubes-stacked"></i> <span>' . $label . '</span></span>';
    }
    if (Configure::read('app.showOrderedProductsTotalAmountInCatalog') && !is_null($orderedTotalAmount) && $product->next_delivery_day != 'delivery-rhythm-triggered-delivery-break') {
        $tooltip = __('{0}_times_ordered_for_pickup_day_{1}.', [
            '<b>' . $orderedTotalAmount . '</b>',
            '<b>' . $this->Time->getDateFormattedWithWeekday(strtotime((string) $product->next_delivery_day)) . '</b>',
        ]);
        $variantChips[] = '<span class="pc-chip pc-tip ordered-products-total-amount" tabindex="0" title="' . h($this->Html->getProductCardTooltip([], [$tooltip])) . '"><i class="fas fa-fw fa-users"></i> <span>' . $orderedTotalAmount . '×</span></span>';
    }
    echo '<div class="pc-chips">' . $chipsHtml . join('', $variantChips) . '</div>';

    // product without variants: unit is shown left of the cart button (where the variant dropdown is placed otherwise)
    if (!empty($showUnitBox) && !empty($unityStrings)) {
        echo '<div class="pc-unit">' . join(' · ', $unityStrings) . '</div>';
    }

    // amount: combined with the cart button (-/+ and number field left of the button, see .pc-combo)
    // not shown if there is no usable cart button or if the weight is entered (self service)
    $showAmountField = !$isStockProductOrderPossible && !($pricePerUnitEnabled && $isSelfServiceMode) && !($product->delivery_break_enabled ?? false);
    $maxAmount = null;
    if ($showAmountField) {
        $isAmountValidationEnabled = !$isSelfServiceMode || Configure::read('app.selfServiceIsAmountValidationEnabled');
        $isAmountBasedOnQuantityInUnits = (new ProductQuantityService())->isAmountBasedOnQuantityInUnits($product, $unitObject);
        if ($isAmountValidationEnabled && !$isAmountBasedOnQuantityInUnits && (!$stockAvailable->always_available || $isStockProduct)) {
            // same calculation as in catalog/cartButton
            $maxAmount = (int) floor((float) ($isStockProduct ? $availableQuantity : $stockAvailable->quantity));
            $showAmountField = $maxAmount > 1;
        }
    }

    $cartButtonHtml = $this->element('catalog/cartButton', [
        'deliveryBreakManufacturerEnabled' => $product->delivery_break_enabled ?? false,
        'productId' => $productId,
        'product' => $product,
        'stockAvailableQuantity' => $stockAvailable->quantity,
        'stockAvailableQuantityLimit' => $stockAvailable->quantity_limit,
        'stockAvailableAlwaysAvailable' => $stockAvailable->always_available,
        'hideButton' => $isStockProductOrderPossible,
        'cartButtonLabel' => $isSelfServiceMode ? __('Move_in_shopping_bag') : __('Move_in_cart'),
        'cartButtonIcon' => $isSelfServiceMode ? 'fa-shopping-bag' : 'fa-cart-plus',
    ]);

    echo '<div class="pc-buy">';
        echo $this->element('catalog/hiddenProductIdField', ['productId' => $productId]);
        echo $this->element('catalog/includeStockProductsInOrdersWithDeliveryRhythmInfoText', [
            'showInfoText' => $isStockProductOrderPossible,
            'keyword' => $isSelfServiceMode ? $product->ProductIdentifier : null,
        ]);
        echo $this->element('catalog/quantityInUnitsInputFieldForSelfService', [
            'pricePerUnitEnabled' => $pricePerUnitEnabled,
            'unitName' => $unitObject->name ?? '',
        ]);
        if ($showAmountField) {
            // product-card.js disables - at 1 and + at the maximum (available quantity)
            echo '<div class="pc-combo">';
                echo '<div class="pc-qty">';
                    echo '<button type="button" class="pc-qty-minus" title="' . h(__('Decrease_amount')) . '" aria-label="' . h(__('Decrease_amount')) . '" disabled><i class="fas fa-minus"></i></button>';
                    echo '<input class="pc-amount" name="amount" value="1" type="number" min="1"' . (!is_null($maxAmount) ? ' max="' . $maxAmount . '"' : '') . ' step="1" inputmode="numeric" title="' . h(__('Amount')) . '" aria-label="' . h(__('Amount')) . '" />';
                    echo '<button type="button" class="pc-qty-plus" title="' . h(__('Increase amount')) . '" aria-label="' . h(__('Increase amount')) . '"><i class="fas fa-plus"></i></button>';
                echo '</div>';
                echo $cartButtonHtml;
            echo '</div>';
        } else {
            echo '<input name="amount" value="1" type="hidden" />';
            echo $cartButtonHtml;
        }
    echo '</div>';

echo '</div>';
