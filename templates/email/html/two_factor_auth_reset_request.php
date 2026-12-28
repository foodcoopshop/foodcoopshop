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

?>
<?php echo $this->element('email/tableHead'); ?>
    <tbody>

        <?php echo $this->element('email/greeting', ['data' => $customer]); ?>

        <tr>
            <td>

                <?php $url = Configure::read('App.fullBaseUrl') . $this->Slug->getTwoFactorAuthConfirmReset($resetCode); ?>
                <p>
                    <?php echo __('Please click on this link to disable two-factor authentication:'); ?><br />
                    <a href="<?php echo $url; ?>"><?php echo $url; ?></a>
                </p>

                <p>
                    <?php echo __('The link is valid for {0} minutes.', [TwoFactorAuthService::RESET_CODE_VALID_HOURS * 60]); ?>
                </p>

                <p>
                    <b><?php echo __('If you did not request this email, somebody else knows your password. Do not click on the link and change your password immediately.'); ?></b>
                </p>

            </td>

        </tr>

    </tbody>
<?php echo $this->element('email/tableFoot'); ?>
