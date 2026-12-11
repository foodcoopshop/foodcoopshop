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

foodcoopshop.Datepicker = {

    instances: [],

    init: function (selector, options) {
        foodcoopshop.Datepicker.destroyOrphaned();
        $(selector).each(function () {
            foodcoopshop.Datepicker.create(this, options || {});
        });
    },

    create: function (input, options) {

        var existingCalendar = $(input).data('calendar');
        if (existingCalendar) {
            existingCalendar.destroy();
        }

        var date = foodcoopshop.Datepicker.parseDate(input.value);
        var maxYear = new Date().getFullYear() + 10;

        var dateOptions = {};
        if (date) {
            dateOptions = {
                selectedDates: [foodcoopshop.Datepicker.formatDateAsIso(date)],
                selectedMonth: date.getMonth(),
                selectedYear: date.getFullYear(),
            };
        }

        var calendar = new VanillaCalendarPro.Calendar(input, $.extend({
            inputMode: true,
            positionToInput: 'auto',
            locale: foodcoopshop.config.defaultLocaleInBCP47,
            firstWeekday: 1,
            themeAttrDetect: '',
            selectedTheme: foodcoopshop.ColorMode.getColorMode(),
            enableDateToggle: false,
            enableJumpToSelectedDate: true,
            dateMin: '2014-01-01',
            dateMax: maxYear + '-12-31',
            onShow: function (self) {
                var theme = foodcoopshop.ColorMode.getColorMode();
                self.selectedTheme = theme;
                self.context.mainElement.setAttribute('data-vc-theme', theme);
            },
            onClickDate: function (self) {
                var selectedDate = self.context.selectedDates[0];
                if (selectedDate === undefined) {
                    return;
                }
                var parts = selectedDate.split('-');
                input.value = foodcoopshop.Datepicker.formatDate(new Date(parts[0], parts[1] - 1, parts[2]));
                self.hide();
                $(input).trigger('change');
            },
        }, dateOptions, options));

        calendar.init();
        $(input).data('calendar', calendar);
        foodcoopshop.Datepicker.instances.push(calendar);

        // keep calendar in sync if value is typed manually or changed by prev / next day buttons
        $(input).on('change.datepicker', function () {
            foodcoopshop.Datepicker.syncWithInput(input);
        });

        // calendar closes on "click" (= mouseup) by default, close other calendars already on mousedown
        $(input).on('mousedown.datepicker focus.datepicker', function () {
            foodcoopshop.Datepicker.hideOthers(calendar);
        });

    },

    syncWithInput: function (input) {
        var calendar = $(input).data('calendar');
        var date = foodcoopshop.Datepicker.parseDate(input.value);
        if (!calendar || !date) {
            return;
        }
        var isoDate = foodcoopshop.Datepicker.formatDateAsIso(date);
        // context is not initialized before calendar was opened the first time (inputMode)
        var selectedDates = calendar.context.selectedDates || calendar.selectedDates || [];
        if (selectedDates[0] === isoDate) {
            return;
        }
        calendar.set({
            selectedDates: [isoDate],
            selectedMonth: date.getMonth(),
            selectedYear: date.getFullYear(),
        }, {
            dates: true,
            month: true,
            year: true,
        });
    },

    hideOthers: function (currentCalendar) {
        foodcoopshop.Datepicker.instances.forEach(function (calendar) {
            if (calendar !== currentCalendar && calendar.context.isShowInInputMode) {
                calendar.hide();
            }
        });
    },

    /**
     * calendars of inputs in removed modals would stay in DOM otherwise
     */
    destroyOrphaned: function () {
        foodcoopshop.Datepicker.instances = foodcoopshop.Datepicker.instances.filter(function (calendar) {
            var input = calendar.context.inputElement;
            if (input && !document.body.contains(input)) {
                calendar.destroy();
                return false;
            }
            return true;
        });
    },

    getDateFormatParts: function () {
        // format is defined in jquery-ui-syntax (eg. dd.mm.yy or mm/dd/yy), yy = 4-digit year
        var format = foodcoopshop.config.dateFormat;
        var separator = format.replace(/[a-z]/gi, '').charAt(0);
        return {
            separator: separator,
            order: format.split(separator),
        };
    },

    /**
     * @return Date|null
     */
    parseDate: function (value) {
        if (typeof value !== 'string' || value.trim() === '') {
            return null;
        }
        var format = foodcoopshop.Datepicker.getDateFormatParts();
        var values = value.trim().split(format.separator);
        if (values.length !== 3) {
            return null;
        }
        var day, month, year;
        format.order.forEach(function (token, index) {
            var number = parseInt(values[index], 10);
            switch (token) {
            case 'dd':
                day = number;
                break;
            case 'mm':
                month = number;
                break;
            case 'yy':
                year = number;
                break;
            }
        });
        var date = new Date(year, month - 1, day);
        if (isNaN(date.getTime()) || date.getDate() !== day || date.getMonth() !== month - 1) {
            return null;
        }
        return date;
    },

    formatDate: function (date) {
        var format = foodcoopshop.Datepicker.getDateFormatParts();
        var values = format.order.map(function (token) {
            switch (token) {
            case 'dd':
                return String(date.getDate()).padStart(2, '0');
            case 'mm':
                return String(date.getMonth() + 1).padStart(2, '0');
            case 'yy':
                return String(date.getFullYear());
            }
            return '';
        });
        return values.join(format.separator);
    },

    formatDateAsIso: function (date) {
        return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    }

};
