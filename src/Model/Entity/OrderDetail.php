<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
class OrderDetail extends AppEntity
{

    const STATE_OPEN = 3;
    const STATE_ORDER_LIST_SENT_TO_MANUFACTURER = 10;
    const STATE_BILLED_CASHLESS = 11;
    const STATE_BILLED_CASH = 12;

    const ORDER_STATES_NOT_BILLED = [
        self::STATE_OPEN,
        self::STATE_ORDER_LIST_SENT_TO_MANUFACTURER,
    ];

    const ORDER_STATES_CASHLESS = [
        self::STATE_OPEN,
        self::STATE_ORDER_LIST_SENT_TO_MANUFACTURER,
        self::STATE_BILLED_CASHLESS,
    ];

}
