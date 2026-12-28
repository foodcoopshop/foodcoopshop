<?php
declare(strict_types=1);

namespace App\Services\TwoFactorAuth;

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
enum VerificationResult
{

    case Valid;
    case Invalid;
    case AlreadyUsed;
    case Locked;

    public function getErrorMessage(): string
    {
        return match($this) {
            self::Valid => '',
            self::Invalid => __('The code is not valid.'),
            self::AlreadyUsed => __('This code has already been used. Please wait until your app shows a new code.'),
            self::Locked => __('Too many wrong codes. Please try again in {0} minutes.', [TwoFactorAuthService::LOCK_MINUTES]),
        };
    }

}
