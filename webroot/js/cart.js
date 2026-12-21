/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

foodcoopshop.Cart = {

    orderButtons: '.cart .btn-success.btn-order, .responsive-cart',

    userNaviLink: 'a.modal-link-cart',

    cartButtonIcon : '',

    movedPickupDayInfos : {},

    setCartButtonIcon : function(cartButtonIcon) {
        this.cartButtonIcon = cartButtonIcon;
    },

    initCart: function (cart) {
        this.renderCart(cart);
        this.initRemoveFromCartLinks();
        this.initChangeAmountLinks();
    },

    initCartFinish: function () {
        $('button.btn-order').on('click', function () {
            foodcoopshop.Helper.disableButton($(this));
            foodcoopshop.Helper.addSpinnerToButton($(this), 'fa-check');
            $(this).closest('form').submit();
        });
    },

    scrollToCartFinishButton: function() {
        setTimeout(function() {
            $('body,html').animate({
                scrollTop: $('button.btn-order').offset().top - $(window).height() + 50
            }, 400);
        }, 500);
    },

    initCartErrors: function (cartErrors) {
        cartErrors = JSON.parse(cartErrors);
        for (var key in cartErrors) {
            var container;
            var errorMessageString = '<ul class="error-message ' + key + '"><li>' + cartErrors[key].join('</li><li>') + '</li></ul>';
            if (key == 'global') {
                container = $('.carts .cart:not(#cart) #CartsDetailForm');
                container.addClass('error');
                container.prepend(errorMessageString);
            } else {
                // inside the row: the grid places the message below name and amount
                container = $('.carts .cart:not(#cart) .cart-product.' + key);
                container.addClass('error');
                container.append(errorMessageString);
            }
        }
    },

    showMovedIntoCartSuccessMessage : function(productName) {
        var cartModalLink = '<a href="javascript:void(0);" class="modal-link-cart" data-element-selector="#modal-cart-wrapper">' + __('to the cart') + '</a>';
        foodcoopshop.Helper.showSuccessMessage(__('{0} was added {1}.', '<b>' + productName + '</b>', cartModalLink));
        foodcoopshop.ModalCart.init('#flashMessage a.modal-link-cart');
    },

    /**
     * the only place where the product markup of the catalog is accessed
     */
    getProductDataForAddToCart: function (button) {
        var productWrapper = button.closest('.ew');
        var data = {
            productId: button.data('product-id'),
            amount: Math.max(1, parseInt(productWrapper.find('input[name="amount"]').val(), 10) || 1),
            orderedQuantityInUnits: -1
        };
        // self service mode: quantity entered by the customer (eg. weighed)
        var quantityInUnitsWrapper = productWrapper.find('.quantity-in-units-input-field-wrapper');
        if (quantityInUnitsWrapper.length > 0) {
            // value of input type="number" always uses . as decimal separator
            var orderedQuantityInUnits = parseFloat(quantityInUnitsWrapper.find('input[type="number"]').val()) * data.amount;
            quantityInUnitsWrapper.toggleClass('error', !(orderedQuantityInUnits > 0));
            if (orderedQuantityInUnits > 0) {
                data.orderedQuantityInUnits = orderedQuantityInUnits;
            }
        }
        return data;
    },

    initAddToCartButton: function () {

        // if delivery break is enabled, disable button
        $('.pw a.btn.btn-cart.disabled').each(function() {
            foodcoopshop.Helper.disableButton($(this));
        });

        $('.pw a.btn.btn-cart').on('click', function () {
            var button = $(this);
            foodcoopshop.Helper.removeFlashMessage();
            foodcoopshop.Cart.postCartChange(
                'ajaxAdd',
                foodcoopshop.Cart.getProductDataForAddToCart(button),
                button,
                foodcoopshop.Cart.cartButtonIcon,
                function (data) {
                    if (foodcoopshop.ProductCard) {
                        foodcoopshop.ProductCard.resetAmount(button.closest('.ew'));
                    }
                    var cartProduct = foodcoopshop.Cart.getCartProduct(data.cartData, data.productId);
                    if (cartProduct && !foodcoopshop.Helper.isMobile()) {
                        foodcoopshop.Cart.showMovedIntoCartSuccessMessage(cartProduct.productName);
                    }
                }
            );
        });

    },

    initChangeAmountLinks: function () {
        $(document).off('click.cartAmount').on('click.cartAmount', '.cart .products .cp-qty button', function () {
            var button = $(this);
            var isMinus = button.hasClass('minus');
            // while the request is running: no further click on the other button of the same product (enabled again in postCartChange)
            foodcoopshop.Helper.disableButton(button.siblings('button:not(:disabled)').addClass('cp-temp-disabled'));
            foodcoopshop.Cart.postCartChange(
                'ajaxAdd',
                {
                    productId: button.closest('.cart-product').data('product-id'),
                    amount: isMinus ? -1 : 1
                },
                button,
                isMinus ? 'fa-minus' : 'fa-plus'
            );
        });
    },

    initRemoveFromCartLinks: function () {
        $(document).off('click.cartRemove').on('click.cartRemove', '.cart .products .cp-delete, .cart .products span.delete a', function () {
            var button = $(this);
            foodcoopshop.Cart.postCartChange(
                'ajaxRemove',
                {
                    productId: button.closest('[data-product-id]').data('product-id')
                },
                button,
                'fa-times-circle'
            );
        });
    },

    postCartChange: function (action, data, button, buttonIcon, onOk) {

        foodcoopshop.Helper.disableButton(button);
        foodcoopshop.Helper.addSpinnerToButton(button, buttonIcon);
        foodcoopshop.Helper.disableButton($(foodcoopshop.Cart.orderButtons));

        var onEnd = function (response) {
            foodcoopshop.Helper.enableButton(button);
            foodcoopshop.Helper.enableButton(button.siblings('.cp-temp-disabled').removeClass('cp-temp-disabled'));
            foodcoopshop.Helper.removeSpinnerFromButton(button, buttonIcon);
            foodcoopshop.Helper.enableButton($(foodcoopshop.Cart.orderButtons));
            if (response.cartData) {
                foodcoopshop.Cart.renderCart(response.cartData);
            }
        };

        foodcoopshop.Helper.ajaxCall(
            '/' + __('route_cart') + '/' + action + '/',
            data,
            {
                onOk: function (response) {
                    onEnd(response);
                    if (onOk) {
                        onOk(response);
                    }
                    if (response.callback) {
                        eval(response.callback);
                    }
                },
                onError: function (response) {
                    onEnd(response);
                    foodcoopshop.Helper.showErrorMessage(response.msg);
                    if (response.callback) {
                        eval(response.callback);
                    }
                }
            }
        );
    },

    getCartProduct: function (cart, productId) {
        return cart.products.find(function (cartProduct) {
            return cartProduct.productId == productId;
        });
    },

    /**
     * renders all carts on the page (sidebar / overlay, cart detail page, self service)
     */
    renderCart: function (cart) {

        var formatCurrency = foodcoopshop.Helper.formatFloatAsCurrency.bind(foodcoopshop.Helper);
        var hasProducts = cart.products.length > 0;

        // overlay and cart detail page: image, manufacturer and amount buttons (.cart-editable)
        // self service: compact list without amount buttons
        $('.cart.cart-editable .products').html(this.getProductsHtml(cart.products, true)).toggle(hasProducts);
        $('.cart:not(.cart-editable) .products').html(this.getProductsHtml(cart.products, false)).toggle(hasProducts);
        $('.cart p.no-products').toggle(!hasProducts);

        var sums = $('.cart .sums-wrapper');
        sums.find('.product-sum-wrapper span.sum').html(formatCurrency(cart.productSum));
        sums.find('.deposit-sum-wrapper span.sum').html(formatCurrency(cart.depositSum));
        sums.find('.product-sum-wrapper, .deposit-sum-wrapper').toggle(cart.depositSum != 0);
        sums.find('.amount-sum-wrapper > span.sum span.value').html(cart.amountSum);
        sums.find('.amount-sum-wrapper').toggle(cart.amountSum != 0);
        sums.find('.total-sum-wrapper > span.sum').html(formatCurrency(cart.totalSum));
        $('.cart .tax-sum-wrapper span.sum').html(formatCurrency(cart.taxSum));

        var totalSumHtml = formatCurrency(cart.totalSum);
        $(this.userNaviLink).attr('title', totalSumHtml).find('.menu-item-label').html(totalSumHtml);

        foodcoopshop.ModalImage.init('.cart .products a.image, .cart .products a.cp-image');
    },

    getProductsHtml: function (products, editable) {

        // the backend delivers the newest product first
        var pickupDays = {};
        products.slice().reverse().forEach(function (cartProduct) {
            var pickupDay = cartProduct.nextDeliveryDay;
            var productHtml = editable ? foodcoopshop.Cart.getEditableCartProductHtml(cartProduct) : foodcoopshop.Cart.getCartProductHtml(cartProduct);
            pickupDays[pickupDay] = (pickupDays[pickupDay] || '') + productHtml;
        });

        var productsHtml = '';
        for (var pickupDay in pickupDays) {
            var movedPickupDayInfo = this.movedPickupDayInfos[pickupDay] ? '<span class="pickup-day-exception-info">' + this.movedPickupDayInfos[pickupDay] + '</span>' : '';
            productsHtml += '<div class="pickup-day-header"><span class="label">' + __('Pickup_day') + ': <b>' + pickupDay + '</b>' + movedPickupDayInfo + '</span>' + pickupDays[pickupDay] + '</div>';
        }
        return productsHtml;
    },

    getImageHtml: function (cp, cssClass) {
        var imageSrc = $(cp.image).attr('src');
        if (imageSrc.match(/de-default-home/)) {
            return '<span class="' + cssClass + '">' + cp.image + '</span>';
        }
        return '<a href="javascript:void(0);" data-modal-title="' + cp.productName + '" data-modal-image="' + imageSrc.replace(/-home_/, '-thickbox_') + '" class="' + cssClass + '">' + cp.image + '</a>';
    },

    getUnity: function (cp) {
        if (cp.orderedQuantityInUnits) {
            return parseFloat(cp.orderedQuantityInUnits).toLocaleString() + ' ' + cp.unitName;
        }
        return cp.unity_with_unit;
    },

    /**
     * overlay and cart detail page: grid row with image, name, manufacturer, amount buttons, price and delete button
     */
    getEditableCartProductHtml: function (cp) {

        var formatCurrency = foodcoopshop.Helper.formatFloatAsCurrency.bind(foodcoopshop.Helper);

        return '<div data-product-id="' + cp.productId + '" class="cart-product ' + cp.productId + '">' +
            this.getImageHtml(cp, 'cp-image') +
            '<span class="cp-name-wrapper">' +
                '<span class="cp-name">' + cp.productName + '</span>' +
                '<span class="cp-unity">' + this.getUnity(cp) + '</span>' +
            '</span>' +
            '<span class="cp-manufacturer">' + cp.manufacturerLink + '</span>' +
            '<span class="cp-qty">' +
                '<button type="button" class="minus" title="' + __('Decrease_amount') + '"' + (cp.amount < 2 ? ' disabled="disabled"' : '') + '><i class="fas fa-minus"></i></button>' +
                '<span class="value">' + cp.amount + '</span>' +
                '<button type="button" class="plus" title="' + __('Increase amount') + '"><i class="fas fa-plus"></i></button>' +
            '</span>' +
            '<span class="cp-price">' + formatCurrency(cp.price) +
                (cp.deposit != 0 ? '<span class="cp-deposit">' + __('deposit') + ' + ' + formatCurrency(cp.deposit) + '</span>' : '') +
            '</span>' +
            '<button type="button" class="cp-delete" title="' + __('Remove_from_cart?') + '"><i class="fa-fw fas fa-times-circle"></i></button>' +
        '</div>';
    },

    /**
     * self service: compact row without image and amount buttons
     */
    getCartProductHtml: function (cp) {

        var formatCurrency = foodcoopshop.Helper.formatFloatAsCurrency.bind(foodcoopshop.Helper);

        return '<span data-product-id="' + cp.productId + '" class="product ' + cp.productId + '">' +
            this.getImageHtml(cp, 'image') +
            '<span class="amount"><span class="value">' + cp.amount + '</span>x</span>' +
            '<span class="product-name-wrapper">' +
                '<span class="product-name">' + cp.productName + '</span>' +
                '<span class="unity">' + this.getUnity(cp) + '</span>' +
            '</span>' +
            '<span class="manufacturer-link">' + cp.manufacturerLink + '</span>' +
            '<span class="right">' +
                '<span class="delete"><a class="btn" title="' + __('Remove_from_cart?') + '" href="javascript:void(0);"><i class="fa-fw fas fa-times-circle"></i></a></span>' +
                '<span class="price">' + formatCurrency(cp.price) + '</span>' +
                (cp.deposit != 0 ? '<span class="deposit">' + __('deposit') + ' + <span>' + formatCurrency(cp.deposit) + '</span></span>' : '') +
                '<span class="tax">' + formatCurrency(cp.tax) + '</span>' +
            '</span>' +
        '</span>';
    }

};
