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

/**
 * the regular pickup day is shown once above the product list,
 * product cards only show a pickup day if it differs (see catalog/product)
 */
if (Configure::read('appDb.FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY')
    || OrderCustomerService::isSelfServiceModeByUrl()
    || OrderCustomerService::isOrderForDifferentCustomerMode()
    || empty($products)
    || count($products) == 0) {
    return;
}

$nextPickupDay = $this->Time->getDateFormattedWithWeekday((new DeliveryRhythmService())->getDeliveryDayByCurrentDay());
echo '<p class="pc-next-pickup-day">';
    echo '<i class="fas fa-fw fa-calendar-day"></i> ';
    echo __('Next pickup day: {0}', ['<b>' . $nextPickupDay . '</b>']);
    echo '<span> · ' . __('applies to all products without their own date') . '</span>';
echo '</p>';
