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

use App\Services\TwoFactorAuth\TwoFactorAuthService;
use Cake\Core\Configure;

if (!$identity->isSuperadmin() || $identity->getId() === $customerId || !(new TwoFactorAuthService())->isEnabled($customerId)) {
    return;
}

$this->element('addScript', [
    'script' => Configure::read('app.jsNamespace') . ".ModalCustomerTwoFactorAuthReset.init();"
]);
echo '<a class="reset-two-factor-auth-button btn btn-outline-light" data-customer-id="' . $customerId . '" href="javascript:void(0);"><i class="fas fa-shield-halved"></i> ' . __('Reset two-factor authentication') . '</a>';
