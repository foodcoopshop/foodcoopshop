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

    public function getPayload(string $bankAccountData, string $name, string $remittance, float $amount = 0): ?string
    {
        if (!preg_match('/IBAN\s*:?\s*([A-Z]{2}\d{2}(?: ?[A-Z0-9]{4})+(?: ?\d{1,3})?)/i', strip_tags($bankAccountData), $matches)) {
            return null;
        }
        $iban = strtoupper(str_replace(' ', '', $matches[1]));
        $amount = $amount > 0 ? 'EUR' . number_format(min($amount, 999999999.99), 2, '.', '') : '';
        return implode("\n", ['BCD', '002', '1', 'SCT', '', mb_substr($name, 0, 70), $iban, $amount, '', '', mb_substr($remittance, 0, 140)]);
    }

    public function getPng(string $payload): string
    {
        return (new Barcode())->getBarcodeObj('QRCODE,M', $payload, -4, -4, 'black', [-4, -4, -4, -4])->getPngData();
    }

}
