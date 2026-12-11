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
foodcoopshop.Upload = {

    checkForEmptyImage : function(modalSelector) {
        var image = $(modalSelector + ' form .drop img');
        if (image.length == 0) {
            foodcoopshop.Modal.appendFlashMessageError(modalSelector, __('Please_upload_an_image.'));
            foodcoopshop.Modal.resetButtons(modalSelector);
        }
        return image;
    },

    saveBlogPostTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        $('body.blog_posts input[name="BlogPosts[tmp_image]"]').val(image.attr('src'));
        var button = $('body.blog_posts a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    savePageTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        var objectId = $(modalSelector + ' form.mini-upload-form-image').data('objectId');
        $('body.pages input[name="Pages[tmp_image]"]').val(image.attr('src'));
        var button = $('body.pages a.add-image-button[data-object-id="' + objectId + '"]');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        $(document).trigger('fcs:page-header-image-updated');
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveManufacturerTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        $('body.manufacturers input[name="Manufacturers[tmp_image]"]').val(image.attr('src'));
        var button = $('body.manufacturers a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveCustomerTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        $('body.customers input[name="Customers[tmp_image]"]').val(image.attr('src'));
        var button = $('body.customers a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveManufacturerTmpGeneralTermsAndConditionsInForm : function(modalSelector) {
        var filename = $(modalSelector + ' form .drop a').attr('href');
        $('body.manufacturers input[name="Manufacturers[tmp_general_terms_and_conditions]"]').val(filename);
        var button= $('body.manufacturers a.add-general-terms-and-conditions-button');
        button.removeClass('uploaded').addClass('uploaded').find('a').attr('href', filename);
        button.find('span').text(__('Change_general_terms_and_conditions'));
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveCategoryTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        $('body.categories input[name="Categories[tmp_image]"]').val(image.attr('src'));
        var button = $('body.categories a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveSliderTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        $('body.sliders input[name="Sliders[tmp_image]"]').val(image.attr('src'));
        var button = $('body.sliders a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveBlockTmpImageInForm : function (modalSelector) {
        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        var form = $(modalSelector + ' form.mini-upload-form-image');
        var objectId = form.data('objectId');
        var row = $('body.pages .home-block-row[data-object-id="' + objectId + '"]');
        row.find('input[name="Blocks[' + objectId + '][tmp_image]"]').val(image.attr('src'));
        row.find('.home-block-image-position-wrapper').removeClass('hide');
        var button = row.find('a.add-image-button');
        button.removeClass('uploaded').addClass('uploaded');
        button.html('');
        var newImage = $('<img />').attr('src', image.attr('src'));
        button.append(newImage);
        foodcoopshop.Modal.destroy(modalSelector);
    },

    saveProductImage : function (modalSelector) {

        var image = foodcoopshop.Upload.checkForEmptyImage(modalSelector);
        if (image.length == 0) {
            return;
        }
        if (image.hasClass('existingImage')) {
            foodcoopshop.Modal.destroy(modalSelector);
            return;
        }
        var filename = foodcoopshop.Helper.cutRandomStringOffImageSrc(image.attr('src'));

        foodcoopshop.Helper.ajaxCall(
            '/admin/products/saveUploadedImageProduct'
            ,
            {
                objectId : $(modalSelector + ' form').data('objectId'),
                filename: filename
            }
            ,
            { onOk : function (data) {
                document.location.reload();
            }
            ,onError : function (data) {
                console.log(data);
            }
            }
        );

    },

    loadImageSrcFromDataAttribute : function (container) {
        var img = $(container + ' .existingImage');
        if (img.attr('src') != img.data('src')) {
            img.on('load', function () {
                $(this).removeClass('loading');
            }).attr('src', img.data('src'));
        }
    },

    initImageUpload : function (button, saveMethod) {
        foodcoopshop.ModalUploadForm.init(button, saveMethod, 'image');
    },

    initFileUpload : function (button, saveMethod) {
        foodcoopshop.ModalUploadForm.init(button, saveMethod, 'file');
    },

    /**
     * FilePond is loaded as ES module (see filepond-init.js) and therefore might not be ready yet
     */
    whenFilePondReady : function (callback) {
        if (foodcoopshop.FilePond) {
            callback();
            return;
        }
        $(document).one('fcs:filepond-ready', callback);
    },

    /**
     * Replaces the file input in the upload form with a <file-pond> element that uploads
     * the file immediately to the form's action url and calls onDone with the parsed json response
     */
    initFilePond : function (uploadForm, onDone) {

        var drop = uploadForm.find('.drop');
        var input = drop.find('input[type="file"]');

        foodcoopshop.Upload.whenFilePondReady(function () {

            var pond = document.createElement('file-pond');
            pond.setAttribute('noattribution', '');
            input.before(pond);
            pond.appendChild(input[0]);

            var sheet = new CSSStyleSheet();
            sheet.replaceSync(
                // FilePond uses line-height 1.15 with overflow hidden, which cuts off descenders (g, p...) of Open Sans
                'file-pond-entry-list::part(entry-info-main), file-pond-entry-list::part(entry-info-sub) { line-height: 1.4; }' +
                // browse button ("PC durchsuchen") next to the drop hint, styled like the former upload button
                'file-pond-source-description { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 10px; }' +
                'file-pond-source-description button[data-browse] { background-color: var(--theme-color); color: #fff; font-weight: 700; font-size: 14px; line-height: 1; padding: 12px 26px; border-radius: 5px; text-decoration: none; }' +
                'file-pond-source-description button[data-browse]:hover { opacity: 0.8; }'
            );
            pond.shadowRoot.adoptedStyleSheets = pond.shadowRoot.adoptedStyleSheets.concat([sheet]);

            // hide the remove / undo / cancel buttons and their "tap to ..." hints
            var hiddenNodes = ['entry-activity-indicator-buttons', 'file-store-busy-info-sub', 'file-store-complete-info-sub'];
            pond.EntryListView = {
                beforeRenderNode: function (node) {
                    if (hiddenNodes.indexOf(node.key) !== -1) {
                        return false;
                    }
                    // vertically center the status text ("Upload abgeschlossen") next to file name and size
                    if (node.key === 'entry-info' && node.props && node.props.subattrs) {
                        node.props.subattrs = $.extend({}, node.props.subattrs, { style: 'align-items: center' });
                    }
                    // status texts have no part attribute, so line-height is set inline
                    if (/^file-store-.*-info-main$/.test(node.key) && node.attrs) {
                        node.attrs = $.extend({}, node.attrs, { style: 'line-height: 1.4' });
                    }
                    return node;
                }
            };

            pond.extensions = [[foodcoopshop.FilePond.FcsUploadStore, {
                url: uploadForm.attr('action'),
                name: input.attr('name'),
                csrfToken: uploadForm.find('input[name="_csrfToken"]').val(),
                // upload immediately after a file was added
                shouldStore: function () {
                    return true;
                },
                // if status is false, FilePond marks the entry as failed (removed by the entrieschange listener below)
                onResponse: function (result, entry) {
                    foodcoopshop.Helper.removeFlashMessage();
                    onDone(result);
                    if (result.status) {
                        removeEntryDelayed(entry);
                    }
                }
            }]];

            // file type is validated by the server, which returns a proper error message;
            // FilePond's own validation would only show a short hint and never upload the file
            var skipValidation = { shouldValidate: function () { return Promise.resolve(false); } };
            pond.FileMimeTypeValidator = skipValidation;
            pond.FileExtensionValidator = skipValidation;

            // only one file is allowed, so a finished or failed entry would block browse / drop for the next file;
            // the uploaded image / file is shown in the form anyway, errors are shown as flash message
            var scheduledEntryIds = {};
            var removeEntryDelayed = function (entry) {
                if (scheduledEntryIds[entry.id]) {
                    return;
                }
                scheduledEntryIds[entry.id] = true;
                setTimeout(function () {
                    pond.removeEntries(entry.id);
                }, 1000);
            };
            pond.addEventListener('entrieschange', function (e) {
                e.detail.forEach(function (entry) {
                    var hasError = Object.values(entry.extensionState || {}).some(function (extension) {
                        return extension && extension.status && extension.status.type === 'error';
                    });
                    if (hasError) {
                        removeEntryDelayed(entry);
                    }
                });
            });

        });

        // Prevent the default action when a file is dropped on the window
        $(document).on('drop dragover', function (e) {
            e.preventDefault();
        });

    },

    initUploadButtonFile: function (modalSelector, fileUploadForm, objectId) {

        foodcoopshop.Upload.initFilePond(fileUploadForm, function (result) {
            if (result.status) {
                var container = fileUploadForm.find('.drop');
                container.find('a.existingFile, a.uploadedFile').remove();
                container.prepend($('<a />').
                    attr('href', result.filename).
                    addClass('uploadedFile').
                    attr('target', '_blank').
                    text(result.text));
            } else {
                foodcoopshop.Modal.appendFlashMessageError(modalSelector, result.msg);
                foodcoopshop.Modal.resetButtons(modalSelector);
            }
        });

    },

    initUploadButtonImage : function (modalSelector, imageUploadForm, objectId) {

        // bind delete button
        if (imageUploadForm.find('a.img-delete').length == 0) {
            if (imageUploadForm.find('img.existingImage').length == 1) {
                $('<a title="' + __('delete') + '" class="modify-icon img-delete" href="javascript:void(0);"><i class="fa fa-trash-alt not-ok fa-lg"></i></a>').appendTo(imageUploadForm.find('.drop'));
                imageUploadForm.find('a.img-delete').on('click', function (e) {
                    var result = confirm(__('Really_delete_image?'));
                    if (result) {
                        foodcoopshop.Helper.postForm('/admin/products/deleteImage/' + objectId);
                    }
                });
            }
        }

        foodcoopshop.Upload.initFilePond(imageUploadForm, function (result) {
            imageUploadForm.find('img.uploadedImage').remove();
            imageUploadForm.find('.modify-icon').remove();
            if (result.status) {
                var container = imageUploadForm.find('.drop');
                container.find('img').remove();
                container.prepend($('<img />').
                    attr('src', result.filename).
                    addClass('uploadedImage'));
                container.append('<a title="' + __('rotate_anti_clockwise?') + '" class="modify-icon img-rotate-acw" href="javascript:void(0);"><i class="fas fa-undo fa-lg"></a>');
                container.append('<a title="' + __('rotate_clockwise?') + '" class="modify-icon img-rotate-cw" href="javascript:void(0);"><i class="fas fa-redo fa-lg"></a>');

                container.find('.img-rotate-acw').on('click', function () {
                    foodcoopshop.Upload.rotateImage($(this), 'CW'); //SIC
                });

                container.find('.img-rotate-cw').on('click', function () {
                    foodcoopshop.Upload.rotateImage($(this), 'ACW'); //SIC
                });

                imageUploadForm.find('button.deleteImage').remove();
            } else {
                foodcoopshop.Modal.appendFlashMessageError(modalSelector, result.msg);
                foodcoopshop.Modal.resetButtons(modalSelector);
            }
        });

    },

    rotateImage : function (button, direction) {

        var image = button.parent().find('img.uploadedImage');
        image.css('opacity', 0.3);

        foodcoopshop.Helper.ajaxCall(
            '/admin/tools/rotateImage/'
            ,
            {filename: foodcoopshop.Helper.cutRandomStringOffImageSrc(image.attr('src')),
                direction: direction}
            ,
            {
                onOk : function (data) {
                    image.attr('src', data.rotatedImageSrc);
                    image.css('opacity', 1);
                }
                ,onError : function (data) {
                    alert(data.message);
                }
            }
        );

    }

};
