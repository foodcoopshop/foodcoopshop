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
 */
class QrCodeService
{

    public function getPng(string $payload): string
    {
        return (new Barcode())->getBarcodeObj('QRCODE,M', $payload, -4, -4, 'black', [-4, -4, -4, -4])->setBackgroundColor('white')->getPngData();
    }

}
