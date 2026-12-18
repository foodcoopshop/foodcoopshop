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

use App\Services\ProductQuantityService;

$isAmountBasedOnQuantityInUnitsIncludingSelfServiceCheck = (new ProductQuantityService())->isAmountBasedOnQuantityInUnitsIncludingSelfServiceCheck($product, $product->unit_product);

$unityStrings = [];
if ($product->unity != '') {
    $unityStrings[] = $product->unity;
}
if (!$isAmountBasedOnQuantityInUnitsIncludingSelfServiceCheck) {
    $unitString = $this->PricePerUnit->getQuantityInUnits($product->unit_product->price_per_unit_enabled, $product->unit_product->quantity_in_units, $product->unit_product->name);
    if ($unitString != '') {
        $unityStrings[] = $unitString;
    }
}

echo $this->element('catalog/entityWrapper', [
    'product' => $product,
    'productId' => (string) $product->id_product,
    'isActive' => true,
    'grossPrice' => $product->gross_price,
    'sellingPrices' => $product->selling_prices,
    'calculatedTax' => $product->calculated_tax,
    'deposit' => $product->deposit_product->deposit ?? null,
    'unitObject' => $product->unit_product,
    'stockAvailable' => $product->stock_available,
    'orderedTotalAmount' => $product->ordered_total_amount ?? null,
    'unityStrings' => $unityStrings,
    'chipsHtml' => $chipsHtml,
    'showProductPrice' => $showProductPrice,
    'isStockProductOrderPossible' => $isStockProductOrderPossible,
    'showUnitBox' => true,
]);
