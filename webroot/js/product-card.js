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
        this.initQuickView();
    },

    initVariantDropdowns: function () {

        var self = this;

        $('.pc-variants').each(function () {

            var wrapper = $(this);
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

        });

        $(document).on('click.productCardDropdown', function (e) {
            $('.pc-variants.is-open').each(function () {
                if (!$.contains(this, e.target)) {
                    self.closeDropdown($(this), false);
                }
            });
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
        var checked = wrapper.find('input[type="radio"]:checked').closest('.attribute-button');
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

        var modalSelector = this.quickViewSelector;
        $(modalSelector).remove();

        var activeEntityWrapper = card.find('.ew.active');

        var media = $('<div class="pc-quick-view-media"></div>');
        var image = card.find('.pc-image');
        media.append($('<img />').attr('src', image.data('large-image')).attr('alt', card.find('.pc-name').text().trim()));

        var text = $('<div class="pc-quick-view-text"></div>');
        var head = $('<div class="pc-quick-view-head"></div>');
        head.append(this.getClone(card.find('.pc-head')));
        head.append(this.getClone(activeEntityWrapper.find('.pc-price')));
        text.append(head);
        if (card.find('.pc-variants').length > 0) {
            text.append($('<p class="pc-quick-view-variant"></p>')
                .append('<i class="fas fa-fw fa-layer-group"></i> ')
                .append(card.find('.pc-variants-label').html()));
        }
        text.append(this.getClone(card.find('.pc-short')));
        text.append(this.getClone(card.find('.ew.active .pc-chips, .pc-body > .pc-chips').first()));
        text.append(this.getClone(card.find('.pc-description')));
        text.append(this.getClone(card.find('.pc-facts')));

        var body = $('<div class="pc-quick-view"></div>').append(media).append(text);

        // the cart button in the quick view triggers the cart button of the card (selected variant)
        var buttons = [];
        var cartButton = activeEntityWrapper.find('.btn-cart');
        var hasQuantityInUnitsField = activeEntityWrapper.find('.quantity-in-units-input-field-wrapper').length > 0;
        if (cartButton.length > 0 && !cartButton.hasClass('disabled') && !hasQuantityInUnitsField) {
            buttons.push('<button type="button" class="btn btn-success pc-quick-view-cart-button">' + cartButton.html() + '</button>');
        }
        buttons.push(foodcoopshop.Modal.createButton(['btn-outline-light'], __('Close'), null, true));

        var title = card.find('.pc-name').html();
        foodcoopshop.Modal.appendModalToDom(modalSelector, title, body.prop('outerHTML'), buttons);
        $(modalSelector).addClass('pc-quick-view-modal');
        $(modalSelector + ' .modal-dialog').addClass('modal-dialog-centered modal-lg');

        $(modalSelector + ' .pc-quick-view-cart-button').on('click', function () {
            bootstrap.Modal.getInstance(document.getElementById(modalSelector.replace(/#/, ''))).hide();
            cartButton.trigger('click');
        });

        $(modalSelector).on('hidden.bs.modal', function () {
            $(modalSelector).remove();
        });

        foodcoopshop.Helper.initTooltip(modalSelector + ' .pc-tip');
        new bootstrap.Modal(document.getElementById(modalSelector.replace(/#/, ''))).show();

    }

};
