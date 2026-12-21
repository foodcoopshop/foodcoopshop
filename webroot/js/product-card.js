/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 5.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
foodcoopshop.ProductCard = {

    quickViewSelector: '#modal-product-quick-view',

    init: function () {
        // tooltipster removes the title attribute, the quick view needs it for its cloned chips
        $('.pc .pc-tip').each(function () {
            $(this).attr('data-tip', $(this).attr('title'));
        });
        foodcoopshop.Helper.initTooltip('.pc .pc-tip');
        this.initVariantDropdowns();
        this.initAmountFields();
        this.initQuickView();
    },

    getAmount: function (field) {
        var amount = parseInt(field.val(), 10);
        var max = parseInt(field.attr('max'), 10);
        if (!(amount > 0)) {
            amount = 1;
        }
        if (max > 0 && amount > max) {
            amount = max;
        }
        return amount;
    },

    // - and + are disabled at 1 / at the maximum (available quantity)
    updateAmountButtons: function (field) {
        var amount = parseInt(field.val(), 10);
        var max = parseInt(field.attr('max'), 10);
        var qty = field.closest('.pc-qty');
        qty.find('.pc-qty-minus').prop('disabled', !(amount > 1));
        qty.find('.pc-qty-plus').prop('disabled', max > 0 && amount >= max);
    },

    initAmountFields: function () {
        var self = this;
        $('.pc input.pc-amount').each(function () {
            self.updateAmountButtons($(this));
        });
        $(document)
            .off('.productCardAmount')
            .on('input.productCardAmount', 'input.pc-amount', function () {
                self.updateAmountButtons($(this));
            })
            .on('change.productCardAmount', 'input.pc-amount', function () {
                $(this).val(self.getAmount($(this))).trigger('input');
            })
            .on('click.productCardAmount', '.pc-qty-minus, .pc-qty-plus', function () {
                var field = $(this).closest('.pc-qty').find('input.pc-amount');
                var amount = self.getAmount(field) + ($(this).hasClass('pc-qty-plus') ? 1 : -1);
                field.val(Math.max(1, amount)).trigger('change');
            })
            // the value can be overwritten directly
            .on('focus.productCardAmount', 'input.pc-amount', function () {
                $(this).trigger('select');
            })
            // enter: add to cart (card or quick view)
            .on('keydown.productCardAmount', 'input.pc-amount', function (e) {
                if (e.key !== 'Enter') {
                    return;
                }
                e.preventDefault();
                $(this).trigger('change');
                $(this).closest('.pc-combo').find('.btn-cart, .pc-quick-view-cart-button').first().trigger('click');
            });
    },

    // after adding to the cart the amount is reset (eg. self service terminal: next product / next customer)
    resetAmount: function (entityWrapper) {
        entityWrapper.find('input.pc-amount').val('1').trigger('input');
    },

    initVariantDropdowns: function () {

        var self = this;

        $('.pc .pc-variants').each(function () {
            self.initVariantDropdown($(this));
        });

        $(document).on('click.productCardDropdown', function (e) {
            $('.pc-variants.is-open').each(function () {
                if (!$.contains(this, e.target)) {
                    self.closeDropdown($(this), false);
                }
            });
        });

    },

    initVariantDropdown: function (wrapper) {

        var self = this;
        var button = wrapper.find('.pc-variants-button');

        button.on('click', function () {
            if (wrapper.hasClass('is-open')) {
                self.closeDropdown(wrapper, true);
            } else {
                self.openDropdown(wrapper);
            }
        });

        button.on('keydown', function (e) {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].indexOf(e.key) !== -1) {
                e.preventDefault();
                self.openDropdown(wrapper);
            }
        });

        wrapper.find('.attribute-button').on('click', function () {
            wrapper.find('.radio').attr('aria-selected', 'false');
            $(this).closest('.radio').attr('aria-selected', 'true');
            wrapper.find('.pc-variants-label').html($(this).find('.pc-option-label').html());
            self.closeDropdown(wrapper, true);
        });

        wrapper.find('.pc-variants-list').on('keydown', function (e) {
            var options = wrapper.find('.attribute-button');
            var index = options.index($(document.activeElement));
            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    options.eq(Math.min(index + 1, options.length - 1)).trigger('focus');
                    break;
                case 'ArrowUp':
                    e.preventDefault();
                    options.eq(Math.max(index - 1, 0)).trigger('focus');
                    break;
                case 'Home':
                    e.preventDefault();
                    options.first().trigger('focus');
                    break;
                case 'End':
                    e.preventDefault();
                    options.last().trigger('focus');
                    break;
                case 'Enter':
                case ' ':
                    e.preventDefault();
                    if (index > -1) {
                        options.eq(index).trigger('click');
                    }
                    break;
                case 'Escape':
                    e.preventDefault();
                    self.closeDropdown(wrapper, true);
                    break;
                case 'Tab':
                    self.closeDropdown(wrapper, false);
                    break;
            }
        });
    },

    openDropdown: function (wrapper) {
        var self = this;
        $('.pc-variants.is-open').not(wrapper).each(function () {
            self.closeDropdown($(this), false);
        });
        var list = wrapper.find('.pc-variants-list');
        wrapper.addClass('is-open');
        // open upwards if there is not enough space below
        var buttonRect = wrapper.find('.pc-variants-button')[0].getBoundingClientRect();
        var spaceBelow = window.innerHeight - buttonRect.bottom;
        wrapper.toggleClass('is-up', spaceBelow < list.outerHeight() + 10 && buttonRect.top > spaceBelow);
        wrapper.find('.pc-variants-button').attr('aria-expanded', 'true');
        var checked = wrapper.find('.radio[aria-selected="true"] .attribute-button');
        (checked.length > 0 ? checked : wrapper.find('.attribute-button').first()).trigger('focus');
    },

    closeDropdown: function (wrapper, focusButton) {
        if (!wrapper.hasClass('is-open')) {
            return;
        }
        wrapper.removeClass('is-open is-up');
        var button = wrapper.find('.pc-variants-button');
        button.attr('aria-expanded', 'false');
        if (focusButton) {
            button.trigger('focus');
        }
    },

    initQuickView: function () {
        var self = this;
        $('.pc .open-quick-view').on('click', function () {
            self.openQuickView($(this).closest('.pc'));
        });
    },

    getClone: function (element) {
        var clone = element.clone();
        clone.find('.tooltipstered').addBack('.tooltipstered').each(function () {
            $(this).removeClass('tooltipstered').attr('title', $(this).attr('data-tip'));
        });
        clone.removeAttr('id');
        return clone;
    },

    openQuickView: function (card) {

        var self = this;
        var modalSelector = this.quickViewSelector;
        $(modalSelector).remove();

        var media = $('<div class="pc-quick-view-media"></div>');
        var image = card.find('.pc-image');
        media.append($('<img class="is-loading" />').attr('src', image.data('large-image')).attr('alt', card.find('.pc-name').text().trim()));
        // shopping list and edit button as on the detail page
        var actions = card.find('.pc-actions').clone();
        actions.find('.btn-shopping-list').removeClass('btn-shopping-list').addClass('pc-quick-view-shopping-list');
        if (actions.children().length > 0) {
            media.append(actions);
        }

        var body = $('<div class="pc-quick-view"></div>').append(media).append(this.getQuickViewText(card));
        body.toggleClass('delivery-break-enabled', card.hasClass('delivery-break-enabled'));

        var buttons = [foodcoopshop.Modal.createButton(['btn-outline-light'], __('Close'), null, true)];

        var title = card.find('.pc-name').html();
        foodcoopshop.Modal.appendModalToDom(modalSelector, title, body.prop('outerHTML'), buttons);
        $(modalSelector).addClass('pc-quick-view-modal');
        $(modalSelector + ' .modal-dialog').addClass('modal-dialog-centered modal-lg');

        this.initQuickViewText(card);

        // placeholder until the large image is loaded
        var quickViewImage = $(modalSelector + ' .pc-quick-view-media img');
        var showQuickViewImage = function () {
            quickViewImage.removeClass('is-loading');
        };
        if (quickViewImage[0].complete) {
            showQuickViewImage();
        } else {
            quickViewImage.on('load error', showQuickViewImage);
        }

        // the shopping list modal of the card is opened after the quick view is closed
        $(modalSelector + ' .pc-quick-view-shopping-list').on('click', function () {
            self.hideQuickView(function () {
                card.find('.btn-shopping-list').trigger('click');
            });
        });

        $(modalSelector).on('hidden.bs.modal', function () {
            $(modalSelector).remove();
        });

        new bootstrap.Modal(document.getElementById(modalSelector.replace(/#/, ''))).show();

    },

    getQuickViewText: function (card) {

        var activeEntityWrapper = card.find('.ew.active');

        var text = $('<div class="pc-quick-view-text"></div>');
        var head = $('<div class="pc-quick-view-head"></div>');
        head.append(this.getClone(card.find('.pc-head')));
        head.append(this.getClone(activeEntityWrapper.find('.pc-price')));
        text.append(head);
        text.append(this.getClone(card.find('.pc-short')));
        text.append(this.getClone(card.find('.ew.active .pc-chips, .pc-body > .pc-chips').first()));

        // buy row as on the detail page: variant dropdown or unit left, cart button right (also if disabled, eg. delivery break)
        // hint (eg. stock product only orderable via self service) below the buy row
        var buyRow = $('<div class="pc-quick-view-buy"></div>');
        var cartButton = activeEntityWrapper.find('.btn-cart');
        var notice = activeEntityWrapper.find('.pc-notice');
        var hasQuantityInUnitsField = activeEntityWrapper.find('.quantity-in-units-input-field-wrapper').length > 0;
        var showCartButton = cartButton.length > 0 && notice.length === 0 && !hasQuantityInUnitsField;
        var variants = card.find('.pc-variants');
        if (variants.length > 0) {
            buyRow.append(this.getQuickViewVariants(variants));
        } else if (showCartButton) {
            buyRow.append(this.getClone(activeEntityWrapper.find('.pc-unit')));
        }
        if (showCartButton) {
            var quickViewCartButton = $('<button type="button" class="btn pc-quick-view-cart-button"></button>').html(cartButton.html());
            if (cartButton.hasClass('disabled')) {
                quickViewCartButton.addClass('disabled').attr('disabled', 'disabled');
                quickViewCartButton.toggleClass('is-delivery-break', cartButton.hasClass('is-delivery-break'));
            }
            // amount and cart button are combined as in the card (and kept together if the buy row wraps)
            var order = $('<div class="pc-quick-view-order pc-combo"></div>');
            var amount = activeEntityWrapper.find('.pc-qty');
            if (amount.length > 0 && !cartButton.hasClass('disabled')) {
                // value is set in initQuickViewText (the modal is built from html)
                order.append(amount.clone());
            }
            buyRow.append(order.append(quickViewCartButton));
        }
        if (buyRow.children().length > 0) {
            text.append(buyRow);
        }
        if (notice.length > 0) {
            text.append($('<div class="pc-quick-view-notice"></div>').append(this.getClone(notice)));
        }

        text.append(this.getClone(card.find('.pc-description')));
        text.append(this.getClone(card.find('.pc-facts')));

        return text;

    },

    // copy of the variant dropdown of the card: without ids and radio buttons, an option selects the variant of the card
    getQuickViewVariants: function (variants) {
        var clone = variants.clone();
        clone.removeClass('is-open is-up');
        clone.find('.pc-variants-button').removeAttr('aria-controls').attr('aria-expanded', 'false');
        clone.find('.pc-variants-list').removeAttr('id');
        clone.find('.attribute-button').each(function (index) {
            $(this).removeAttr('id').attr('data-index', index);
        });
        clone.find('input[type="radio"]').remove();
        return clone;
    },

    getQuickViewCartButton: function (card) {
        var activeEntityWrapper = card.find('.ew.active');
        var cartButton = activeEntityWrapper.find('.btn-cart');
        var hasQuantityInUnitsField = activeEntityWrapper.find('.quantity-in-units-input-field-wrapper').length > 0;
        if (cartButton.length === 0 || cartButton.hasClass('disabled') || hasQuantityInUnitsField) {
            return null;
        }
        return cartButton;
    },

    // the shopping list button refers to the selected variant
    syncQuickViewShoppingListButton: function (card) {
        var cardButton = card.find('.btn-shopping-list');
        $(this.quickViewSelector + ' .pc-quick-view-shopping-list')
            .toggleClass('hide', cardButton.hasClass('hide'))
            .toggleClass('is-on-shopping-list', cardButton.hasClass('is-on-shopping-list'))
            .attr('title', cardButton.attr('title'))
            .attr('aria-label', cardButton.attr('aria-label'));
    },

    hideQuickView: function (callback) {
        var modal = document.getElementById(this.quickViewSelector.replace(/#/, ''));
        if (callback) {
            modal.addEventListener('hidden.bs.modal', callback, { once: true });
        }
        bootstrap.Modal.getInstance(modal).hide();
    },

    initQuickViewText: function (card) {

        var self = this;
        var modalSelector = this.quickViewSelector;

        // the amount in the quick view is the amount of the card (selected variant)
        $(modalSelector + ' .pc-quick-view-buy input.pc-amount')
            .val(card.find('.ew.active input.pc-amount').val())
            .trigger('input')
            .on('input change', function () {
                card.find('.ew.active input.pc-amount').val($(this).val()).trigger('input');
            });

        // the cart button in the quick view triggers the cart button of the card (selected variant)
        $(modalSelector + ' .pc-quick-view-cart-button:not(.disabled)').on('click', function () {
            var cartButton = self.getQuickViewCartButton(card);
            self.hideQuickView();
            if (cartButton !== null) {
                cartButton.trigger('click');
            }
        });

        var variants = $(modalSelector + ' .pc-quick-view-buy .pc-variants');
        if (variants.length > 0) {
            this.initVariantDropdown(variants);
            variants.find('.attribute-button').on('click', function () {
                // select the variant in the card, then show price, chips and button of this variant
                card.find('.pc-variants .attribute-button').eq($(this).data('index')).trigger('click');
                $(modalSelector + ' .pc-quick-view-text').replaceWith(self.getQuickViewText(card));
                self.initQuickViewText(card);
                self.syncQuickViewShoppingListButton(card);
                $(modalSelector + ' .pc-quick-view-buy .pc-variants-button').trigger('focus');
            });
        }

        foodcoopshop.Helper.initTooltip(modalSelector + ' .pc-tip');

    }
};
