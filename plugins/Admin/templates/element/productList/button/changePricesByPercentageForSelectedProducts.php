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
use Cake\Core\Configure;

if (empty($products) || ($identity->isManufacturer() && Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED'))) {
    return false;
}

$this->element('addScript', [
    'script' => Configure::read('app.jsNamespace') . ".ModalProductChangePricesByPercentage.init(" . (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED') ? 1 : 0) . ");"
]);
echo '<a id="changePricesByPercentageForSelectedProducts" class="dropdown-item" href="javascript:void(0);"><i class="fa-fw fas fa-percent"></i> ' . __('Change prices by percentage') . '</a>';
