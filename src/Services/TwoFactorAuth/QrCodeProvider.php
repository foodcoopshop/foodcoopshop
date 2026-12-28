<?php
declare(strict_types=1);

namespace App\Services\TwoFactorAuth;

use App\Services\QrCodeService;
use RobThree\Auth\Providers\Qr\IQRCodeProvider;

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
class QrCodeProvider implements IQRCodeProvider
{

    /**
     * $size is ignored, the image is scaled by css
     */
    public function getQRCodeImage(string $qrText, int $size): string
    {
        return (new QrCodeService())->getPng($qrText);
    }

    public function getMimeType(): string
    {
        return 'image/png';
    }

}
