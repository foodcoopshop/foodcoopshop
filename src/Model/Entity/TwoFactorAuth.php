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
 * @since         FoodCoopShop 4.4.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 *
 * @property int $id
 * @property int $id_customer
 * @property string $secret encrypted
 * @property int $last_used_timeslice
 * @property int $failed_attempts
 * @property \Cake\I18n\DateTime|null $locked_until
 * @property string|null $reset_code hashed
 * @property \Cake\I18n\DateTime|null $reset_code_created
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class TwoFactorAuth extends AppEntity
{

    protected array $_hidden = [
        'secret',
        'reset_code',
    ];

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => false,
    ];

}
