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

$this->element('addScript', ['script' =>
    Configure::read('app.jsNamespace').".Helper.init();"
]);
?>
<div id="login-form" class="form two-factor-auth">

    <h1><?php echo $title_for_layout; ?></h1>

    <p><?php echo __('Please enter the code of your authenticator app.'); ?></p>

    <?php
    echo $this->Form->create(null, [
        'url' => $this->Slug->getTwoFactorAuth($redirect),
        'id' => 'TwoFactorAuthForm',
    ]);

    echo $this->Form->control('code', [
        'type' => 'text',
        'label' => __('6-digit code from the app'),
        'required' => true,
        'autofocus' => true,
        'maxlength' => 20,
        'inputmode' => 'numeric',
        'autocomplete' => 'one-time-code',
        'value' => '',
    ]);

    echo $this->Form->control('trust_device', [
        'type' => 'checkbox',
        'label' => __('Do not ask for a code on this device for {0} days', [TwoFactorAuthService::TRUSTED_DEVICE_DAYS]),
    ]);
    ?>

    <button type="submit" class="btn btn-success"><i class="fas fa-sign-in-alt"></i> <?php echo __('Sign_in'); ?></button>
    <div class="sc"></div>

    <?php echo $this->Form->end(); ?>

    <div class="reset">
        <p><b><?php echo __('No access to your app?'); ?></b><br /><?php echo __('We will send you an email with a link for disabling two-factor authentication.'); ?></p>
        <?php echo $this->Form->create(null, [
            'url' => $this->Slug->getTwoFactorAuthRequestReset($redirect),
            'id' => 'TwoFactorAuthResetForm',
        ]); ?>
        <button type="submit" class="btn btn-outline-light"><i class="far fa-envelope"></i> <?php echo __('Send email'); ?></button>
        <?php echo $this->Html->link(__('Cancel'), $this->Slug->getLogout(), ['class' => 'btn btn-outline-light']); ?>
        <?php echo $this->Form->end(); ?>
    </div>

</div>

<div class="sc"></div>
