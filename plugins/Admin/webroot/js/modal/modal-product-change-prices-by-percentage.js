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
foodcoopshop.ModalProductChangePricesByPercentage = {

    init : function(purchasePriceEnabled) {

        var modalSelector = '#modal-product-change-prices-by-percentage';

        var button = $('#changePricesByPercentageForSelectedProducts');
        foodcoopshop.Helper.disableButton(button);

        $('table.list').find('input.row-marker[type="checkbox"],#row-marker-all').on('click', function () {
            foodcoopshop.Admin.updateObjectSelectionActionButton(button);
        });

        button.on('click', function () {

            var productIds = foodcoopshop.Admin.getSelectedProductIds();
            var title = __('Change prices by percentage');

            var html = '<p>' + __('Selected products: {0}', '<b>' + productIds.length + '</b>') + '</p>';
            html += '<div class="field-wrapper">';
            html += '<label for="dialogProductPercentage">' + __('Percentage') + '</label>';
            html += '<input type="number" step="0.01" min="-99.99" name="dialogProductPercentage" id="dialogProductPercentage" value="" />';
            html += '</div>';
            var infoText = __('Positive values raise the prices, negative values lower them. Variants and prices per unit (e.g. per kg) are changed as well, gross prices are rounded to 2 decimals. Tax rates and deposits remain unchanged.');
            if (purchasePriceEnabled) {
                infoText += ' ' + __('Purchase prices remain unchanged.');
            }
            html += '<p class="small">' + infoText + '</p>';
            html += '<p>' + __('Be_careful_there_is_no_way_back!') + '</p>';
            foodcoopshop.Modal.appendModalToDom(
                modalSelector,
                title,
                html
            );

            foodcoopshop.Modal.bindSuccessButton(modalSelector, function() {
                foodcoopshop.ModalProductChangePricesByPercentage.getSuccessHandler(modalSelector, productIds);
            });

            $(modalSelector).on('hidden.bs.modal', function (e) {
                foodcoopshop.ModalProductChangePricesByPercentage.getCloseHandler(modalSelector);
            });
            foodcoopshop.ModalProductChangePricesByPercentage.getOpenHandler(modalSelector);

        });

    },

    getCloseHandler : function(modalSelector) {
        $(modalSelector).remove();
    },

    getSuccessHandler : function(modalSelector, productIds) {
        foodcoopshop.Helper.ajaxCall(
            '/admin/products/change-prices-by-percentage',
            {
                productIds: productIds,
                percentage: $('#dialogProductPercentage').val()
            },
            {
                onOk: function (data) {
                    document.location.reload();
                },
                onError: function (data) {
                    var message = '<p>';
                    message += __('Errors occurred while changing the prices.');
                    message += ':</p>';
                    message = message + data.msg;
                    foodcoopshop.Modal.appendFlashMessageError(modalSelector, message);
                    foodcoopshop.Modal.resetButtons(modalSelector);
                }
            }
        );
    },

    getOpenHandler : function(modalSelector) {
        new bootstrap.Modal(document.getElementById(modalSelector.replace(/#/, ''))).show();
        $(modalSelector + ' #dialogProductPercentage').focus();
    }

};
