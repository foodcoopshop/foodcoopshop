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
use App\Model\Entity\Customer;
use App\Services\OrderCustomerService;
use App\Services\PickupDayExceptionService;

$this->element('addScript', ['script' =>
    Configure::read('app.jsNamespace').".Cart.setCartButtonIcon('".$cartButtonIcon."');"
]);

if ($identity === null || $identity->isManufacturer()) {
    return;
}

$movedPickupDayInfos = [];
// pickup day info is not needed in self-service mode (products are taken immediately)
$pickupDayExceptions = OrderCustomerService::isSelfServiceMode() ? [] : (new PickupDayExceptionService())->getExceptions();
foreach($pickupDayExceptions as $exception) {
    $movedPickupDayInfos[$this->Time->getDateFormattedWithWeekday(strtotime($exception['pickup_day']))] = (new PickupDayExceptionService())->getMovedPickupDayInfo($exception['pickup_day']);
}
$this->element('addScript', ['script' => Configure::read('app.jsNamespace') . ".Cart.movedPickupDayInfos = " . json_encode($movedPickupDayInfos, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) . ";"]);

$this->element('addScript', ['script' =>
    Configure::read('app.jsNamespace').".Cart.initCart(".json_encode($cart->getFrontendData(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).");"
]);

if (!empty($cartErrors)) {
    $javascriptClass = 'Cart';
    if ($selfServiceModeEnabled) {
        $javascriptClass = 'SelfService';
    }
    $this->element('addScript', ['script' =>
        Configure::read('app.jsNamespace').".".$javascriptClass.".initCartErrors('".addslashes(json_encode($cartErrors))."');"
    ]);
}
?>

<?php
// overlay: same product rows as on the cart detail page (image, manufacturer, amount buttons), not in self service
$cartClasses = array_filter([$additionalClassForCart ?? '', 'cart']);
if (!$selfServiceModeEnabled) {
    $cartClasses[] = 'cart-editable';
    if (Configure::read('app.showManufacturerListAndDetailPage')) {
        $cartClasses[] = 'showManufacturerListAndDetailPage';
    }
}
?>
<div id="cart" class="<?php echo join(' ', $cartClasses); ?>">

    <?php if (OrderCustomerService::isSelfServiceMode()) { ?>
        <h3>
            <i class="fas <?php echo $icon; ?>"></i>
            <?php echo $name; ?>
        </h3>
    <?php } ?>

    <div class="inner">

    <?php
        if (OrderCustomerService::isOrderForDifferentCustomerMode()) {
            $this->element('addScript', ['script' =>
                Configure::read('app.jsNamespace').".ModalOrderForDifferentCustomerCancel.init();"
            ]);
            echo '<p class="cart-extra-info order-for-different-customer-info">';
                echo '<span class="info-text">';
                    echo __('This_order_will_be_placed_for_{0}.', ['<b>'.$identity->name.'</b>']);
                    if (Configure::read('appDb.FCS_SHOW_NON_STOCK_PRODUCTS_IN_INSTANT_ORDERS')) {
                        echo ' ' . __('Only_stock_products_are_shown.');
                    }
                echo '</span>';
                echo '<a class="btn btn-outline-light" href="javascript:void(0);">'.__('Cancel').'</a>';
            echo '</p>';
        }

        if (isset($shoppingPrice) && in_array($shoppingPrice, [Customer::PURCHASE_PRICE, Customer::ZERO_PRICE])) {
            echo '<p class="cart-extra-info shopping-price-info">';
                echo $this->Html->getShoppingPricesForDropdown()[$shoppingPrice] . ' ' . __('activated');
            echo '</p>';
        }

        if ($showLoadLastOrderDetailsDropdown && !OrderCustomerService::isOrderForDifferentCustomerMode()) {
            $lastOrderDetails = $identity->getLastOrderDetailsForDropdown();
            $lastOrderDetails['remove-all-products-from-cart'] = __('Empty_cart').'...';
            echo $this->Form->control('load-last-order-details', [
                'label' => '',
                'id' => null,
                'class' => 'load-last-order-details',
                'type' => 'select',
                'empty' => __('Load_past_orders').'...',
                'options' => $lastOrderDetails,
            ]);
        }

        if ($identity && $this->Html->paymentIsCashless() && !$identity->isSelfServiceCustomer() && !OrderCustomerService::isSelfServiceOrOrderForDifferentCustomerMode()) {
            $class = ['payment'];
            if ($creditBalance < 0) {
                $class[] = 'negative';
            }
            echo '<div class="credit-balance-wrapper">';
              echo '<b><a href="'.$this->Slug->getMyCreditBalance().'">'.__('Your_credit_balance').'</a></b><b class="'.implode(' ', $class).'">'.$this->Number->formatAsCurrency($creditBalance).'</b>';
            echo '</div>';
        }
        ?>

        <p class="no-products"><?php echo $cartEmptyMessage; ?></p>
        <div class="products"></div>

        <div class="sums-wrapper">
            <p class="product-sum-wrapper"><b><?php echo __('Value_of_goods'); ?></b><span class="sum"><?php echo $this->Number->formatAsCurrency(0); ?></span></p>
            <p class="deposit-sum-wrapper"><b>+ <?php echo __('Deposit_sum'); ?></b><span class="sum"><?php echo $this->Number->formatAsCurrency(0); ?></span></p>
            <p class="total-sum-wrapper">
                <b class="amount-sum-wrapper"><span class="sum"><span class="value">0</span>x</span></b>
                <b><?php echo __('Total'); ?></b><span class="sum"><?php echo $this->Number->formatAsCurrency(0); ?></span>
            </p>
            <p class="tax-sum-wrapper"><b><?php echo __('Value_added_tax'); ?></b><span class="sum"><?php echo $this->Number->formatAsCurrency(0); ?></span></p>
        </div>

        <div class="sc"></div>

        <?php
            if ($showFutureOrderDetails && !empty($futureOrderDetails)) {
                echo '<p class="future-orders">';
                    echo '<b>'.__('Already_ordered_products').'</b><br />';
                    $links = [];
                    foreach($futureOrderDetails as $futureOrderDetail) {
                        $links[] = $this->Html->link(
                            $futureOrderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateLong2')) . ' (' . $futureOrderDetail->orderDetailsCount . ')' ,
                            '/admin/order-details?customerId='.$identity->getId().'&pickupDay[]=' . $futureOrderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateLong2'))
                        );
                    }
                    echo join(' / ', $links);
                echo '</p>';
            }
        ?>

    </div>
</div>