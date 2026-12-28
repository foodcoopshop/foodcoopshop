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

?>
<?php echo $this->element('email/tableHead'); ?>
    <tbody>

        <?php echo $this->element('email/greeting', ['data' => $customer]); ?>

        <tr>
            <td>

                <p>
                    <?php echo __('Two-factor authentication of your account has been disabled. You can now sign in with your password only and set it up again at any time.'); ?>
                </p>

                <p>
                    <a href="<?php echo Configure::read('App.fullBaseUrl') . $this->Slug->getTwoFactorAuthSettings(); ?>"><?php echo Configure::read('App.fullBaseUrl') . $this->Slug->getTwoFactorAuthSettings(); ?></a>
                </p>

                <p>
                    <b><?php echo __('If this was not you, please change your password immediately and contact us.'); ?></b>
                </p>

            </td>

        </tr>

    </tbody>
<?php echo $this->element('email/tableFoot'); ?>
