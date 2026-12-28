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

$this->element('addScript', ['script' =>
    Configure::read('app.jsNamespace').".Helper.init();"
]);
?>
<div id="login-form" class="form two-factor-auth">

    <h1><?php echo $title_for_layout; ?></h1>

    <p><?php echo __('Do you really want to disable two-factor authentication?'); ?> <?php echo __('Your account will only be protected by your password.'); ?></p>

    <?php echo $this->Form->create(null, [
        'url' => $this->Slug->getTwoFactorAuthConfirmReset($resetCode),
    ]); ?>
    <button type="submit" class="btn btn-danger"><i class="fas fa-times"></i> <?php echo __('Disable'); ?></button>
    <?php echo $this->Form->end(); ?>

</div>

<div class="sc"></div>
