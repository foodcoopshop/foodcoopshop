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

use App\Services\DeliveryRhythmService;
use App\Services\OrderCustomerService;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;

/**
 * the pickup day for orders placed now is shown once above the product list (it changes as soon as the order deadline is over),
 * product cards only show a pickup day if it differs (see catalog/product)
 */
if (Configure::read('appDb.FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY')
    || OrderCustomerService::isSelfServiceModeByUrl()
    || OrderCustomerService::isOrderForDifferentCustomerMode()
    || empty($products)
    || count($products) == 0) {
    return;
}

$nextPickupDayTimestamp = (new DeliveryRhythmService())->getDeliveryDayByCurrentDay();
$nextPickupDay = $this->Time->getDateFormattedWithWeekday($nextPickupDayTimestamp);

$productsTable = TableRegistry::getTableLocator()->get('Products');
if ($productsTable->deliveryBreakGlobalEnabled(Configure::read('appDb.FCS_NO_DELIVERY_DAYS_GLOBAL'), date('Y-m-d', $nextPickupDayTimestamp))) {
    echo '<p class="pc-next-pickup-day is-error">';
        echo '<i class="fas fa-fw fa-calendar-xmark"></i> ';
        echo __('{0}_takes_a_break_on_{1}.', [
            Configure::read('appDb.FCS_APP_NAME'),
            '<b>' . $this->Time->formatToDateShort(date('Y-m-d', $nextPickupDayTimestamp)) . '</b>',
        ]);
        echo '<span> · ' . __('products without their own date cannot be ordered') . '</span>';
    echo '</p>';
    return;
}

echo '<p class="pc-next-pickup-day">';
    echo '<i class="fas fa-fw fa-calendar-day"></i> ';
    echo __('Pickup day for new orders: {0}', ['<b>' . $nextPickupDay . '</b>']);
    echo '<span> · ' . __('applies to all products without their own date') . '</span>';
echo '</p>';
