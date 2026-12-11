/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 2.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
foodcoopshop.SelfService = {

    autoLogoutTimer : 180,
    currentLogoutTimer : 0,

    init : function() {
        foodcoopshop.ModalLogout.init(document.location.pathname + document.location.search);
        foodcoopshop.ColorMode.init();
        this.initWindowResize();
        this.initSearchForm();
        this.bindQuantityInUnitsInputFields();
        this.initDepositPayment();
    },

    injectLoginButtons : function(buttonHtml) {
        $('.self-service-login-button-wrapper').append(atob(buttonHtml));
        $('.self-service-auto-login-button').on('click', function(e) {
            e.preventDefault();
            foodcoopshop.Helper.postForm($(this).attr('href'));
        });
    },

    initMobileBarcodeScanningWithCamera : function(afterElementForLoader, afterElementForCamera, callback) {

        if (!this.isMobileBarcodeScanningSupported) {
            alert('mobile_barcode_scanning_not_supported');
            return;
        }

        if ($('#camera').length > 0) {
            Quagga.stop();
            $('#camera').remove();
            return;
        }

        $(afterElementForCamera).after($('<div />').attr('id', 'camera'));
        foodcoopshop.SelfService.hideLoader();
        foodcoopshop.SelfService.showLoader(afterElementForLoader);

        Quagga.init({
            inputStream : {
                name : 'Live',
                type : 'LiveStream',
                target: document.querySelector('#camera'),
            },
            numOfWorkers: navigator.hardwareConcurrency,
            decoder : {
                readers : [
                    'code_39_reader',
                    'ean_reader',
                ],
            },
        }, function(err) {
            if (err) {
                console.log(err);
                return;
            }

            Quagga.start();

            $('#camera').animate({
                height: 'toggle'
            }, 150);
            foodcoopshop.SelfService.hideLoader();

        });
        Quagga.offDetected();
        Quagga.onDetected(function(result) {
            Quagga.stop();
            foodcoopshop.SelfService.hideLoader();
            foodcoopshop.SelfService.showLoader(afterElementForLoader);
            callback(result);
        });

    },

    mobileScannerCallbackForLogin : function(result) {
        var loginForm = $('#LoginForm');
        loginForm.find('#barcode').val(result.codeResult.code);
        foodcoopshop.SelfService.submitForm(loginForm, 'fa-sign-in-alt');
    },

    mobileScannerCallbackForProducts : function(result) {
        var redirectUrl = '/' + __('route_self_service') + '?keyword=' + result.codeResult.code;
        document.location.href = redirectUrl;
    },

    showLoader : function(afterElementForLoader) {
        $('#responsive-header ' + afterElementForLoader).after($('<i />').addClass('fa fa-circle-notch fa-spin fa-2x'));
    },

    hideLoader: function() {
        $('#responsive-header i.fa-circle-notch').remove();
    },

    isMobileBarcodeScanningSupported : function() {
        return navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function';
    },

    initLoginForm : function() {

        var barcodeInputField = $('#barcode');
        barcodeInputField.on('keyup focus', function (e) {
            $(this).prop('type', 'password'); // to avoid autocomplete
        });

        var loginForm = $('#LoginForm');
        var formIsSubmitted = false;
        loginForm.on('submit', function(e) {
            if (formIsSubmitted) {
                return false;
            }
            formIsSubmitted = true;
        });
        barcodeInputField.focus();

        var cameraButton = $('<a/>').
            addClass('btn').
            addClass('btn-camera').
            addClass('btn-success').
            attr('href', 'javascript:void(0);').
            html('<i class="fas fa-camera fa-2x"></i>').
            on('click', function() {
                foodcoopshop.SelfService.initMobileBarcodeScanningWithCamera('.btn-camera', '#login-form h1', foodcoopshop.SelfService.mobileScannerCallbackForLogin);
            });
        $('#responsive-header .sb-toggle-left').after(cameraButton);

    },

    initDepositPayment : function() {
        foodcoopshop.ModalPaymentAdd.initDepositSingle('.btn-add-deposit', $('#add-payment-deposit-form'));
    },

    initSearchForm : function() {

        var searchForms = $('.product-search-form-wrapper form');

        searchForms.each(function() {

            var searchForm = $(this);
            var formIsSubmitted = false;
            searchForm.on('submit', function(e) {
                if (formIsSubmitted) {
                    return false;
                }
                formIsSubmitted = true;
            });

            if (!foodcoopshop.Helper.isMobile()) {
                foodcoopshop.TomSelectCustom.initAll(searchForm);
            }
            searchForm.find('select, input[type="text"]').on('change', function() {
                foodcoopshop.SelfService.submitForm(searchForm, 'fa-search');
            });

            var inputField = searchForm.find('input[type="text"]');
            if (inputField.length > 0) {
                var length = inputField.val().length;
                inputField[0].setSelectionRange(length, length);
                inputField.focus();
            }

        });

    },

    submitForm : function(searchForm, icon) {
        var submitButton = searchForm.find('.btn[type="submit"]');
        foodcoopshop.Helper.addSpinnerToButton(submitButton, icon);
        foodcoopshop.Helper.disableButton(submitButton);
        searchForm.submit();
    },

    initHighlightedProductIdForMobileBarcodeScanning: function(productId) {
        $('#products').show();
        $('.pw').hide();
        var rowId = '#pw-' + productId;
        $(rowId).show();
        this.initHighlightedProductId(productId);
    },

    initHighlightedProductId: function(productId) {
        var rowId = '#pw-' + productId;
        $.scrollTo(rowId, 1000, {
            offset: {
                top: -100
            }
        });
        $(rowId).css('background-color', '#f3515c');
        $(rowId).css('color', 'white');
        $(rowId).find('.line *').css('color', 'white');
        $(rowId).one('mouseover', function () {
            $(this).find('.line *').removeAttr('style');
            $(this).removeAttr('style');
        });
        $(rowId).find('.quantity-in-units-input-field-wrapper input').focus();
    },

    bindQuantityInUnitsInputFields: function(){
        $('.quantity-in-units-input-field-wrapper input').on('keypress', function(e) {
            if (e.which === 13) {
                $(this).closest('.ew').find('.btn-cart').trigger('click');
                $(this).val('');
            }
        });
    },

    initCartErrors: function (cartErrors) {
        cartErrors = JSON.parse(cartErrors);
        for (var key in cartErrors) {
            var container;
            var errorMessageString = '<ul class="error-message ' + key + '"><li>' + cartErrors[key].join('</li><li>') + '</li></ul>';
            if (key == 'global') {
                container = $('#SelfServiceForm');
                container.addClass('error');
                container.prepend(errorMessageString);
            } else {
                container = $('#cart .product.' + key);
                container.addClass('error');
                container.after(errorMessageString);
            }
        }
    },

    initWindowResize: function () {
        $(window).on('resize', function () {
            foodcoopshop.SelfService.onWindowResize();
        });
        foodcoopshop.SelfService.onWindowResize();
    },

    setFocusToSearchInputField : function() {
        $('.product-search-form-wrapper input[name="keyword"]').focus();
    },

    onWindowResize : function() {
        $('.right-box').css('max-height', parseInt($(window).height()));
    },

    initAutoLogout : function() {

        this.resetTimer();
        this.renderTimer();

        var onIdleTick = function() {
            foodcoopshop.SelfService.currentLogoutTimer--;
            foodcoopshop.SelfService.renderTimer();
            if (foodcoopshop.SelfService.currentLogoutTimer == 0) {
                document.location.href = '/' + __('route_sign_out') + '?redirect=' + encodeURIComponent(document.location.pathname + document.location.search);
            }
        };

        var intervalId = setInterval(onIdleTick, 1000);

        // any user activity resets the countdown and restarts the 1-second interval
        $(document).on('mousemove keydown mousedown touchstart', function() {
            clearInterval(intervalId);
            foodcoopshop.SelfService.resetTimer();
            foodcoopshop.SelfService.renderTimer();
            intervalId = setInterval(onIdleTick, 1000);
        });

    },

    resetTimer : function() {
        this.currentLogoutTimer = this.autoLogoutTimer;
    },

    renderTimer : function() {
        $('.auto-logout-timer').html(this.currentLogoutTimer);
    }

};
