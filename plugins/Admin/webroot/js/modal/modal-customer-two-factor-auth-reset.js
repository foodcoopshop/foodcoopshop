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
foodcoopshop.ModalCustomerTwoFactorAuthReset = {

    init : function() {

        var modalSelector = '#modal-customer-two-factor-auth-reset';

        $('.reset-two-factor-auth-button').on('click', function () {
            foodcoopshop.ModalCustomerTwoFactorAuthReset.getOpenHandler(modalSelector, $(this).data('customer-id'));
        });

    },

    getOpenHandler : function(modalSelector, customerId) {

        var buttons = [
            foodcoopshop.Modal.createButton(['btn-success'], __('Yes'), 'fa-fw fas fa-check'),
            foodcoopshop.Modal.createButton(['btn-outline-light'], __('No'), null, true)
        ];

        foodcoopshop.Modal.appendModalToDom(
            modalSelector,
            __('Reset two-factor authentication'),
            '<p>' + __('Please make sure that the request really comes from this person. Afterwards the password is sufficient for signing in.') + '</p>',
            buttons
        );

        foodcoopshop.Modal.bindSuccessButton(modalSelector, function() {
            foodcoopshop.Helper.postForm('/admin/customers/resetTwoFactorAuth/' + customerId);
        });

        $(modalSelector).on('hidden.bs.modal', function () {
            $(modalSelector).remove();
        });

        new bootstrap.Modal(document.getElementById(modalSelector.replace(/#/, ''))).show();
    }

};
