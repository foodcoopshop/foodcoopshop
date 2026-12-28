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

$this->element('addScript', [
    'script' => Configure::read('app.jsNamespace') . ".Admin.init();" .
        Configure::read('app.jsNamespace') . ".Helper.initConfirmButtons();" .
        Configure::read('app.jsNamespace') . ".Helper.initPasswordToggle();"
]);

$codeFieldOptions = [
    'type' => 'text',
    'required' => true,
    'maxlength' => 20,
    'autocomplete' => 'one-time-code',
    'value' => '',
];
?>

<div class="filter-container">
    <h1><?php echo $title_for_layout; ?></h1>
</div>

<div class="sc"></div>

<div class="two-factor-auth-wrapper">

<?php
if ($twoFactorAuth === null) {

    echo '<p>' . __('With two-factor authentication you need a code from an app on your smartphone in addition to your password when signing in. This protects your account even if someone knows your password.') . '</p>';

    echo '<p>' . __('If you lose your smartphone, you can disable two-factor authentication with a link that is sent to your email address.') . '</p>';

    echo '<h2>1. ' . __('Scan the QR code') . '</h2>';
    echo '<p>' . __('Install an authenticator app (e. g. Aegis, 2FAS, Google Authenticator or your password manager) and scan the QR code with it.') . '</p>';
    echo '<img class="qr-code" src="' . $qrCode . '" alt="' . __('QR code for the authenticator app') . '" />';
    echo '<p>' . __('If you cannot scan the QR code, enter this key in the app:') . '<br /><span class="secret">' . join(' ', str_split($secret, 4)) . '</span></p>';

    echo '<h2>2. ' . __('Confirm') . '</h2>';
    echo $this->Form->create(null, [
        'class' => 'fcs-form',
        'url' => $this->Slug->getTwoFactorAuthSettings(),
    ]);
    echo $this->Form->control('password', [
        'label' => __('Your password'),
        'type' => 'password',
        'required' => true,
        'autocomplete' => 'current-password',
        'value' => '',
    ]);
    echo $this->Form->control('code', [
        'label' => __('6-digit code from the app'),
        'inputmode' => 'numeric',
    ] + $codeFieldOptions);
    echo '<button type="submit" class="btn btn-success"><i class="fa-fw fas fa-check"></i> ' . __('Enable') . '</button>';
    echo $this->Form->end();

} else {

    echo '<h2>' . __('Status') . '</h2>';
    echo '<p><i class="fas fa-shield-halved ok"></i> ' . __('Two-factor authentication is enabled since {0}.', [
        '<b>' . $twoFactorAuth->created->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateNTimeShort')) . '</b>',
    ]) . '</p>';
    echo '<h2>' . __('Disable two-factor authentication') . '</h2>';
    echo '<p>' . __('Your account will only be protected by your password.') . '</p>';
    echo $this->Form->create(null, [
        'class' => 'fcs-form',
        'url' => $this->Slug->getTwoFactorAuthDisable(),
    ]);
    echo $this->Form->control('code', [
        'label' => __('6-digit code from the app'),
        'inputmode' => 'numeric',
    ] + $codeFieldOptions);
    echo '<button type="submit" class="btn btn-danger" data-confirm-message="' . h(__('Do you really want to disable two-factor authentication?')) . '"><i class="fa-fw fas fa-times"></i> ' . __('Disable') . '</button>';
    echo $this->Form->end();

    echo '<div class="sc"></div>';
    echo '<h2>' . __('No access to your app?') . '</h2>';
    echo '<p>' . __('We will send you an email with a link for disabling two-factor authentication.') . '</p>';
    echo $this->Form->create(null, [
        'class' => 'fcs-form',
        'url' => $this->Slug->getTwoFactorAuthSettingsRequestReset(),
    ]);
    echo '<button type="submit" class="btn btn-outline-light"><i class="fa-fw far fa-envelope"></i> ' . __('Send email') . '</button>';
    echo $this->Form->end();

}
?>

</div>

<div class="sc"></div>
