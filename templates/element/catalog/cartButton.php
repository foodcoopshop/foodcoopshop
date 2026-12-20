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

 use Cake\Core\Configure;
 use App\Services\OrderCustomerService;
 
if ($hideButton) {
    return;
}
?>

<?php
    $availableQuantity = $stockAvailableQuantity;
    $classes = ['btn', 'btn-cart', 'pc-cart-button'];

    if ($product->is_stock_product && $product->manufacturer->stock_management_enabled) {
        $availableQuantity = $stockAvailableQuantity - $stockAvailableQuantityLimit;
    }
    if ((((($product->is_stock_product && $product->manufacturer->stock_management_enabled) || !$stockAvailableAlwaysAvailable) && $availableQuantity <= 0)
        || $deliveryBreakManufacturerEnabled) && (Configure::read('app.selfServiceIsAmountValidationEnabled') || !OrderCustomerService::isSelfServiceMode())) {
        $classes[] = 'disabled';

        if ($deliveryBreakManufacturerEnabled) {
            $classes[] = 'is-delivery-break';
            $cartButtonIcon = 'fa-times';
            $cartButtonLabel = __('Delivery_break') . '!';
        }

    }
    ?>

    <a id="btn-cart-<?php echo $productId; ?>" data-product-id="<?php echo $productId; ?>" class="<?php echo join(' ', $classes); ?>" href="javascript:void(0);" title="<?php echo h($cartButtonLabel); ?>" aria-label="<?php echo h($cartButtonLabel); ?>">
        <i class="fas fa-fw fa-lg <?php echo $cartButtonIcon; ?>"></i> <span class="pc-cart-label"><?php echo $cartButtonLabel; ?></span>
    </a>
