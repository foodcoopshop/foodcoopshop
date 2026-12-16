/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 3.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
foodcoopshop.ModalOrderForDifferentCustomerCancel = {

    /**
     * called once on page load: the cancel button is in the cart on the page (eg. self service) and in the cart overlay
     */
    init : function() {

        var modalSelector = '#order-for-different-customer-cancel';
        if ($(modalSelector).length > 0) {
            return;
        }

        var buttons = [
            foodcoopshop.Modal.createButton(['btn-success'], __('Yes'), 'fa-fw fas fa-check'),
            foodcoopshop.Modal.createButton(['btn-outline-light'], __('No'), null, true)
        ];

        foodcoopshop.Modal.appendModalToDom(
            modalSelector,
            __('Cancel_order?'),
            this.getHtml(),
            buttons
        );

        foodcoopshop.Modal.bindSuccessButton(modalSelector, function() {
            foodcoopshop.ModalOrderForDifferentCustomerCancel.getSuccessHandler();
        });

        $(document).on('click', '.order-for-different-customer-info a.btn', function () {
            foodcoopshop.ModalOrderForDifferentCustomerCancel.getOpenHandler(modalSelector);
        });

    },

    getHtml : function() {
        return '<p>' + __('Really_cancel_order?') + '</p>';
    },

    getSuccessHandler : function() {
        foodcoopshop.Helper.ajaxCall(
            '/' + __('route_cart') + '/ajaxDeleteOrderForDifferentCustomer',
            {},
            {
                onOk: function (data) {
                    foodcoopshop.Modal.destroy('#order-for-different-customer-add', window.parent.document);
                    document.location.reload();
                },
                onError: function (data) {
                    document.location.reload();
                }
            }
        );
    },

    getOpenHandler : function(modalSelector) {
        // the modal is created on page load: move it to the end of the body, otherwise it is hidden behind the cart overlay (same z-index)
        $(modalSelector).appendTo('body');
        bootstrap.Modal.getOrCreateInstance(document.getElementById(modalSelector.replace(/#/, ''))).show();
    }

};