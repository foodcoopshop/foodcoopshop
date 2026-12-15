<?php
declare(strict_types=1);

namespace App\Services;

use Cake\Core\Configure;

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
 * Bank account for the EPC QR code, stored in FCS_BANK_ACCOUNT_HOLDER, FCS_BANK_ACCOUNT_IBAN and FCS_BANK_ACCOUNT_BIC
 */
class BankAccountService
{

    public static function normalize(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $value));
    }

    public function getHolder(): string
    {
        $holder = trim((string) Configure::read('appDb.FCS_BANK_ACCOUNT_HOLDER'));
        if ($holder === '') {
            $holder = trim((string) Configure::read('appDb.FCS_APP_NAME'));
        }
        return $holder;
    }

    public function getIban(): string
    {
        return self::normalize((string) Configure::read('appDb.FCS_BANK_ACCOUNT_IBAN'));
    }

    public function getBic(): string
    {
        return self::normalize((string) Configure::read('appDb.FCS_BANK_ACCOUNT_BIC'));
    }

}
