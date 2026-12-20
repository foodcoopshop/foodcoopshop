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

use App\Services\DeliveryRhythmService;
use App\Services\OrderCustomerService;
use App\Services\PickupDayExceptionService;
use App\Services\ShoppingListAccessService;
use Cake\Core\Configure;

/**
 * product card
 * - variant specific data (price, availability, cart button) is rendered in .ew (entity wrapper), see catalog/entityWrapper
 * - .ew.active uses "display: contents", so its children are placed in the grid areas of .pc-body
 * - long description and .pc-facts are hidden in lists and shown in the quick view and on the product detail page
 */

$isDetail = $isDetail ?? false;
$isSelfServiceMode = OrderCustomerService::isSelfServiceModeByUrl();
$isInstantOrderMode = OrderCustomerService::isOrderForDifferentCustomerMode();
$isStockProduct = $product->is_stock_product && $product->manufacturer->stock_management_enabled;
$isBulkOrder = $product->delivery_rhythm_type == 'individual';
$deliveryBreakManufacturerEnabled = $product->delivery_break_enabled ?? false;
$deliveryRhythmService = new DeliveryRhythmService();

$showProductPrice = (Configure::read('appDb.FCS_SHOW_PRODUCTS_FOR_GUESTS') && Configure::read('appDb.FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS')) || $identity !== null;

$isStockProductOrderPossible = $this->Html->isStockProductOrderPossible(
    $isInstantOrderMode,
    $isSelfServiceMode,
    (bool) Configure::read('appDb.FCS_ORDER_POSSIBLE_FOR_STOCK_PRODUCTS_IN_ORDERS_WITH_DELIVERY_RHYTHM'),
    (bool) $product->manufacturer->stock_management_enabled,
    (bool) $product->is_stock_product,
);

$chip = function (string $icon, string $label, string $tooltip, string $class = ''): string {
    $labelHtml = '<i class="fas fa-fw ' . $icon . '"></i>' . ($label != '' ? ' <span>' . $label . '</span>' : '');
    // a tooltip that only repeats the label is omitted
    if (trim(strip_tags($tooltip)) == trim(strip_tags($label))) {
        return '<span class="pc-chip ' . $class . '">' . $labelHtml . '</span>';
    }
    return '<span class="pc-chip pc-tip ' . $class . '" tabindex="0" title="' . h($tooltip) . '">' . $labelHtml . '</span>';
};

$chips = [];
$facts = [];
$bulkOrderBadge = '';

$manufacturerHeadHtml = '';
if (Configure::read('app.showManufacturerListAndDetailPage')) {
    $manufacturerHtml = $product->manufacturer->name;
    if ($showManufacturerDetailLink) {
        $manufacturerHtml = $this->Html->link(
            $product->manufacturer->name,
            $this->Slug->getManufacturerDetail($product->id_manufacturer, $product->manufacturer->name),
            ['escape' => false],
        );
    }
    $manufacturerHeadHtml = $manufacturerHtml;
}

if (!Configure::read('appDb.FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY')) {

    $hasPickupDay = $product->next_delivery_day != 'delivery-rhythm-triggered-delivery-break';
    $pickupDayTimestamp = $hasPickupDay ? strtotime((string) $product->next_delivery_day) : 0;

    $movedPickupDayInfo = '';
    if (!$isInstantOrderMode && !$isSelfServiceMode && !$isBulkOrder) {
        $movedPickupDayInfo = (new PickupDayExceptionService())->getMovedPickupDayInfo((string) $product->next_delivery_day);
    }

    $lastOrderDay = '';
    if (!$isInstantOrderMode && !$isStockProduct) {
        $calculatedLastOrderDay = $deliveryRhythmService->getLastOrderDay(
            $product->next_delivery_day,
            $product->delivery_rhythm_type,
            $product->delivery_rhythm_send_order_list_weekday,
            $product->delivery_rhythm_order_possible_until,
        );
        $isDefaultDeliveryRhythm = $product->delivery_rhythm_type == 'week'
            && $product->delivery_rhythm_count == 1
            && $deliveryRhythmService->getSendOrderListsWeekday() == $product->delivery_rhythm_send_order_list_weekday;
        if ((!$isDefaultDeliveryRhythm || $movedPickupDayInfo != '') && $calculatedLastOrderDay != '') {
            $lastOrderDay = $calculatedLastOrderDay;
        }
    }

    if ($isInstantOrderMode) {
        $deliveryRhythmString = __('Instant_order');
    } else {
        $deliveryRhythmString = $this->Html->getDeliveryRhythmString(
            $isStockProduct,
            $product->delivery_rhythm_type,
            $product->delivery_rhythm_count,
        );
    }

    $pickupDayDistance = '';
    if (!$isSelfServiceMode && !$isInstantOrderMode && $hasPickupDay && $pickupDayTimestamp != $deliveryRhythmService->getDeliveryDayByCurrentDay()) {
        $weeksAsFloat = ($pickupDayTimestamp - strtotime(date($this->MyTime->getI18Format('DateShortAlt')))) / 24/60/60;
        $fullWeeks = (int) ($weeksAsFloat / 7);
        $days = (int) $weeksAsFloat % 7;
        if ($days == 0) {
            $pickupDayDistance = __('{0,plural,=1{1_week} other{#_weeks}}', [$fullWeeks]);
        } else {
            $pickupDayDistance = __('{0,plural,=1{1_week} other{#_weeks}} {1,plural,=1{and_1_day} other{and_#_days}}', [$fullWeeks, $days]);
        }
    }

    $pickupDayFormatted = $hasPickupDay ? $this->Time->getDateFormattedWithWeekday($pickupDayTimestamp) : '';
    $pickupDayFact = '<span class="pickup-day">' . $pickupDayFormatted . '</span>';
    if (!$isSelfServiceMode) {
        $pickupDayFact .= ' (' . $deliveryRhythmString . ')';
    }
    if ($pickupDayDistance != '') {
        $pickupDayFact .= ' - <b>' . $pickupDayDistance . '</b>';
    }
    if ($movedPickupDayInfo != '') {
        $pickupDayFact .= '<span class="pickup-day-exception-info">' . h($movedPickupDayInfo) . '</span>';
    }
    $facts[__('Pickup_day')] = $pickupDayFact;

    if ($lastOrderDay != '') {
        $lastOrderDayFormatted = $this->Time->getDateFormattedWithWeekday(strtotime($lastOrderDay));
        // fact only if not already shown as badge (see below)
        if ($isSelfServiceMode) {
            $facts[__('Order_possible_until')] = '<span class="last-order-day">' . $lastOrderDayFormatted . '</span>';
        }
    }

    // the regular pickup day is shown once above the list (catalog/nextPickupDayInfo), chips only show differences
    // delivery break: dates are not relevant as the product can not be ordered
    if (!$isSelfServiceMode && !$isInstantOrderMode && !$deliveryBreakManufacturerEnabled) {
        if ($lastOrderDay != '') {
            $lastOrderDayShort = $this->MyTime->getDateFormattedWithShortWeekday(strtotime($lastOrderDay));
            $tooltip = $this->Html->getProductCardTooltip(
                [__('Order_possible_until') => $lastOrderDayFormatted],
                [],
                $isBulkOrder ? __('bulk_order') : '',
            );
            if ($isBulkOrder) {
                // bulk order: one badge "bulk order · until ..." instead of a separate deadline badge
                $bulkOrderBadge = $chip('fa-people-group', __('bulk_order') . ' · ' . __('until {0}', [$lastOrderDayShort]), $tooltip, 'is-bulk');
            } else {
                $chips[] = $chip('fa-hourglass-half', __('until {0}', [$lastOrderDayShort]), $tooltip);
            }
        }
        if ($hasPickupDay && ($pickupDayDistance != '' || $movedPickupDayInfo != '' || $isBulkOrder)) {
            $tooltipNotes = [];
            if ($pickupDayDistance != '') {
                $tooltipNotes[] = '<i class="fas fa-fw fa-clock"></i> ' . __('in {0}', [$pickupDayDistance]);
            }
            if ($movedPickupDayInfo != '') {
                $tooltipNotes[] = '<i class="fas fa-fw fa-triangle-exclamation"></i> ' . h($movedPickupDayInfo);
            }
            $tooltip = $this->Html->getProductCardTooltip(
                [
                    __('Pickup_day') => $pickupDayFormatted,
                    __('Delivery_rhythm') => $deliveryRhythmString,
                ],
                $tooltipNotes,
            );
            $chipClass = $movedPickupDayInfo != '' ? 'is-warning' : ($isBulkOrder ? 'is-bulk' : 'is-highlighted');
            $chips[] = $chip('fa-calendar-day', $this->MyTime->getDateFormattedWithShortWeekday($pickupDayTimestamp), $tooltip, $chipClass);
        }
    }

}

if ($isStockProduct) {
    // fact only if not already shown as badge
    if (!$isSelfServiceMode && !$isStockProductOrderPossible) {
        $chips[] = $chip('fa-store', __('Stock_product'), $this->Html->getProductCardTooltip([], [__('Stock_product')]));
    } else {
        $facts[__('Stock_product')] = __('Yes');
    }
}

// badges shown first: new, delivery break, bulk order
$leadingChips = [];
if ($product->is_new) {
    $isNewSrc = $showIsNewBadgeAsLink ? $this->Slug->getNewProducts() : 'javascript:void(0);';
    $leadingChips[] = '<a href="' . $isNewSrc . '" class="pc-chip is-new"><i class="fas fa-fw fa-star"></i> <span>' . __('New') . '</span></a>';
}
if ($deliveryBreakManufacturerEnabled) {
    $leadingChips[] = $chip('fa-times', __('Delivery_break'), $this->Html->getProductCardTooltip([], [__('Delivery_break')]), 'is-danger');
}
if ($bulkOrderBadge != '') {
    $leadingChips[] = $bulkOrderBadge;
}
$chips = array_merge($leadingChips, $chips);

$cardImage = $this->Html->getProductCardImageData(
    !empty($product->image) ? $product->image->id_image : 0,
    $product->id_manufacturer,
);

$classes = ['pw', 'pc'];
if ($isDetail) {
    $classes[] = 'is-detail';
}
if ($isBulkOrder && !$isSelfServiceMode) {
    $classes[] = 'is-bulk';
}
if ($deliveryBreakManufacturerEnabled) {
    $classes[] = 'delivery-break-enabled';
}

$productDetailUrl = $this->Slug->getProductDetail($product->id_product, $product->name);
$productNameHtml = $showProductDetailLink ? '<a class="product-name" href="' . $productDetailUrl . '">' . $product->name . '</a>' : $product->name;

echo '<article class="' . join(' ', $classes) . '" id="pw-' . $product->id_product . '">';

    echo '<div class="pc-media">';

        $imageAttributes = 'class="lazyload' . ($cardImage['largeExists'] ? '' : ' is-placeholder') . ($cardImage['isPortrait'] ? ' is-portrait' : '') . '" alt="' . h($product->name) . '" data-src="' . $cardImage['src'] . '"';
        if ($isDetail && $cardImage['srcset'] != '') {
            $imageAttributes .= ' data-srcset="' . $cardImage['srcset'] . '" data-sizes="auto"';
        }
        if ($isDetail) {
            // detail page: image opens lightbox
            if ($cardImage['largeExists']) {
                echo '<a class="pc-image open-with-modal" href="javascript:void(0);" data-modal-title="' . h($product->name) . ', ' . h($product->manufacturer->name) . '" data-modal-image="' . $cardImage['largeSrc'] . '">';
            } else {
                echo '<span class="pc-image">';
            }
        } else {
            // lists: image opens quick view
            echo '<a class="pc-image open-quick-view" href="javascript:void(0);" data-large-image="' . $cardImage['largeSrc'] . '" title="' . h(__('Show_more')) . '" aria-label="' . h(__('More_infos_to_product_{0}', [$product->name])) . '">';
        }
        echo '<img ' . $imageAttributes . ' />';
        echo $isDetail && !$cardImage['largeExists'] ? '</span>' : '</a>';

        echo '<div class="pc-actions">';
            if (ShoppingListAccessService::isEnabled($identity, $this->request) && !$isSelfServiceMode) {
                // product id is taken from the active entity wrapper (main product or selected attribute) in modal-shopping-list.js
                echo '<a href="javascript:void(0);" class="pc-round btn-shopping-list hide" title="' . h(__('Add_to_shopping_list')) . '" aria-label="' . h(__('Add_to_shopping_list')) . '">';
                    echo '<i class="fas fa-heart"></i>';
                echo '</a>';
            }
            if (!$isInstantOrderMode && $identity !== null) {
                if ($identity->isSuperadmin() || ($identity->isManufacturer() && $product->id_manufacturer == $identity->getManufacturerId())) {
                    echo $this->Html->link(
                        '<i class="fas fa-pencil-alt"></i>',
                        $this->Slug->getProductAdmin(($identity->isSuperadmin() ? $product->id_manufacturer : null), $product->id_product),
                        [
                            'class' => 'pc-round edit-shortcut-button',
                            'title' => __('Edit'),
                            'escape' => false,
                        ],
                    );
                }
            }
        echo '</div>';

    echo '</div>';

    echo '<div class="pc-body">';

        echo '<div class="pc-head">';
            // manufacturer is only shown here (not again in .pc-facts)
            if ($manufacturerHeadHtml != '') {
                echo '<div class="pc-manufacturer">' . $manufacturerHeadHtml . '</div>';
            }
            echo '<h4 class="pc-name">' . $productNameHtml . '</h4>';
        echo '</div>';

        // trailing line breaks / empty paragraphs would leave a gap before the chips
        $descriptionShort = preg_replace('/(\s|&nbsp;|<br\b[^>]*>|<p\b[^>]*>(\s|&nbsp;|<br\b[^>]*>)*<\/p>)+$/i', '', (string) $product->description_short);
        echo '<div class="pc-short">' . $descriptionShort . '</div>';

        $chipsHtml = join('', $chips);
        $entityParams = [
            'product' => $product,
            'chipsHtml' => $chipsHtml,
            'showProductPrice' => $showProductPrice,
            'isStockProductOrderPossible' => $isStockProductOrderPossible,
        ];
        if (!empty($product->product_attributes)) {
            echo $this->element('catalog/productWithAttributes', $entityParams);
        } else {
            echo $this->element('catalog/productWithoutAttributes', $entityParams);
        }

        if ($product->description != '') {
            echo '<div class="pc-description">' . $product->description . '</div>';
        }

        if (!empty($facts)) {
            echo '<dl class="pc-facts">';
            foreach ($facts as $label => $value) {
                echo '<dt>' . $label . '</dt><dd>' . $value . '</dd>';
            }
            echo '</dl>';
        }

    echo '</div>';

echo '</article>';
