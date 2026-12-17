<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 3.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

// 1) kick attributes if not available
$preparedProductAttributes = [];
foreach ($product->product_attributes as $attribute) {
    if ($attribute->stock_available->always_available || $attribute->stock_available->quantity - $attribute->stock_available->quantity_limit > 0) {
        $preparedProductAttributes[] = $attribute;
    }
}

// 2) preselect "default on" attribute, otherwise the first available attribute
// (usually if quantity of default attribute is 0)
$hasCheckedAttribute = false;
foreach ($preparedProductAttributes as $attribute) {
    $attribute->checked = $attribute->default_on == 1;
    if ($attribute->checked) {
        $hasCheckedAttribute = true;
    }
}
if (!$hasCheckedAttribute && !empty($preparedProductAttributes)) {
    $preparedProductAttributes[0]->checked = true;
}

// every attribute has quantity = 0
if (empty($preparedProductAttributes)) {
    echo '<div class="pc-chips">' . $chipsHtml . '</div>';
    echo '<div class="pc-buy"><div class="pc-notice is-muted"><i class="fas fa-fw fa-ban"></i><span>' . __('Currently_not_on_stock') . '.</span></div></div>';
    return;
}

$checkedLabel = '';
$options = [];
foreach ($preparedProductAttributes as $attribute) {

    echo $this->element('catalog/entityWrapper', [
        'product' => $product,
        'productId' => $product->id_product . '-' . $attribute->id_product_attribute,
        'isActive' => $attribute->checked,
        'grossPrice' => $attribute->gross_price,
        'sellingPrices' => $attribute->selling_prices,
        'calculatedTax' => $attribute->calculated_tax,
        'deposit' => $attribute->deposit_product_attribute->deposit ?? null,
        'unitObject' => $attribute->unit_product_attribute,
        'stockAvailable' => $attribute->stock_available,
        'orderedTotalAmount' => $attribute->ordered_total_amount ?? null,
        'unityStrings' => [],
        'chipsHtml' => $chipsHtml,
        'showProductPrice' => $showProductPrice,
        'isStockProductOrderPossible' => $isStockProductOrderPossible,
    ]);

    $label = $this->PricePerUnit->getQuantityInUnitsStringForAttributes(
        $attribute->product_attribute_combination->attribute->name,
        $attribute->product_attribute_combination->attribute->can_be_used_as_unit,
        $attribute->unit_product_attribute->price_per_unit_enabled,
        $attribute->unit_product_attribute->quantity_in_units,
        $attribute->unit_product_attribute->name,
    );
    if ($attribute->checked) {
        $checkedLabel = $label;
    }

    // custom dropdown: the options are the radio buttons (.attribute-button) that switch the active entity wrapper (Helper.initProductAttributesButtons)
    $options[] = '<div class="radio" role="option" aria-selected="' . ($attribute->checked ? 'true' : 'false') . '">
            <label class="attribute-button" id="attribute-button-' . $attribute->id_product_attribute . '" tabindex="-1">
                <input type="radio" name="product-' . $product->id_product . '" ' . ($attribute->checked ? 'checked' : '') . '><span class="pc-option-label">' . $label . '</span>
            </label>
        </div>';
}

$listId = 'pc-variants-' . $product->id_product;
echo '<div class="pc-variants">';
    echo '<button type="button" class="pc-variants-button" aria-haspopup="listbox" aria-expanded="false" aria-controls="' . $listId . '">';
        echo '<i class="fas fa-fw fa-layer-group"></i>';
        echo '<span class="pc-variants-label">' . $checkedLabel . '</span>';
        echo '<i class="fas fa-fw fa-chevron-down pc-variants-chevron"></i>';
    echo '</button>';
    echo '<div class="pc-variants-list" id="' . $listId . '" role="listbox">' . join('', $options) . '</div>';
echo '</div>';
