<?php
declare(strict_types=1);

namespace App\Services;

use Com\Tecnick\Barcode\Barcode;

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
 *
 * EPC QR code ("GiroCode") for prefilling a SEPA credit transfer in banking apps
 */
class EpcQrCodeService
{

    public function getPayload(string $holder, string $iban, string $bic, string $remittance, float $amount = 0): ?string
    {
        $iban = BankAccountService::normalize($iban);
        if ($iban === '' || $holder === '') {
            return null;
        }
        $amount = $amount > 0 ? 'EUR' . number_format(min($amount, 999999999.99), 2, '.', '') : '';
        return implode("\n", ['BCD', '002', '1', 'SCT', BankAccountService::normalize($bic), mb_substr($holder, 0, 70), $iban, $amount, '', '', mb_substr($remittance, 0, 140)]);
    }

    public function getPng(string $payload): string
    {
        return (new Barcode())->getBarcodeObj('QRCODE,M', $payload, -4, -4, 'black', [-4, -4, -4, -4])->setBackgroundColor('white')->getPngData();
    }

}
