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

if (empty($showEpcQrCode)) {
    return;
}

$defaultAmount = 100;
$url = '/admin/payments/epcQrCode?amount=';

$this->element('addScript', [
    'script' => "
        const epcQrCodeImg = document.querySelector('.epc-qr-code img');
        let epcQrCodeTimeout;
        document.querySelector('#epc-qr-code-amount').addEventListener('input', function() {
            const amount = this.value;
            const paymentsAmount = document.querySelector('#payments-amount');
            if (paymentsAmount) {
                paymentsAmount.value = amount;
            }
            clearTimeout(epcQrCodeTimeout);
            epcQrCodeTimeout = setTimeout(() => epcQrCodeImg.src = '" . $url . "' + encodeURIComponent(amount), 300);
        });
        const paymentsAmount = document.querySelector('#payments-amount');
        if (paymentsAmount) {
            paymentsAmount.value = " . $defaultAmount . ";
        }
    "
]);
?>
<div class="epc-qr-code">
    <img src="<?php echo $url . $defaultAmount; ?>" alt="QR-Code" />
    <div>
        <label class="epc-qr-code-amount">
            <?php echo __('Amount_in_{0}', [Configure::read('appDb.FCS_CURRENCY_SYMBOL')]); ?>
            <input id="epc-qr-code-amount" type="number" step="10" min="0" value="<?php echo $defaultAmount; ?>" />
        </label>
        <p><?php echo __('Scan this QR code with your banking app to prefill the bank transfer.'); ?></p>
    </div>
</div>
