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
 *
 * FilePond 5 is only available as ES module, therefore it cannot be bundled with asset_compress.
 * This module registers the <file-pond> custom element and exposes the upload store
 * to the classic scripts via foodcoopshop.FilePond (see foodcoopshop.Upload).
 */
import { defineFilePond, createStoreExtension } from '/node_modules/filepond/cdn/index.js';

const lang = document.documentElement.lang.substring(0, 2);
const localeFile = lang === 'de' ? 'de-de' : 'en-gb';
const { locale } = await import('/node_modules/filepond/cdn/locales/' + localeFile + '.js');

/**
 * Posts the file to the upload form's action url and expects the json response of
 * ToolsController::ajaxDoTmpImageUpload / ajaxDoTmpFileUpload ({status, filename, msg}).
 *
 * FilePond's FormPostStore is not used because it sends a DELETE request to the same url
 * when an uploaded file is removed from the list, which the server does not support.
 */
const FcsUploadStore = createStoreExtension({
    name: 'FcsUploadStore',
    props: {
        url: '',
        name: 'upload',
        csrfToken: '',
        onResponse: () => {},
    },
    factory: ({ props }) => ({
        storeEntry: (entry, { onprogress, signal }) => new Promise((resolve, reject) => {
            if (!(entry.file instanceof File)) {
                resolve();
                return;
            }
            const xhr = new XMLHttpRequest();
            xhr.open('POST', props.url);
            xhr.upload.onprogress = onprogress;
            xhr.onload = () => {
                try {
                    if (xhr.status !== 200) {
                        throw new Error(xhr.status + ' ' + xhr.statusText);
                    }
                    const result = JSON.parse(xhr.responseText);
                    props.onResponse(result, entry);
                    if (!result.status) {
                        throw new Error(result.msg);
                    }
                    resolve(result.filename);
                } catch (e) {
                    reject(e);
                }
            };
            xhr.onerror = () => reject(new Error('Network error'));
            if (signal) {
                signal.addEventListener('abort', () => {
                    xhr.abort();
                    reject(new DOMException('Aborted', 'AbortError'));
                });
            }
            const formData = new FormData();
            formData.append(props.name, entry.file, entry.file.name);
            formData.append('_csrfToken', props.csrfToken);
            xhr.send(formData);
        }),
    }),
});

// [...] is rendered as browse button, styled like the former upload button (see foodcoopshop.Upload)
const browseDrop = {
    'de-de': '{{maxFilesUnit}} hier ablegen oder [' + __('Search_PC') + ']',
    'en-gb': 'Drop {{maxFilesUnit}} here or [' + __('Search_PC') + ']',
};
defineFilePond({
    locale: { ...locale, descriptionBrowseDrop: browseDrop[localeFile] },
});

foodcoopshop.FilePond = {
    FcsUploadStore: FcsUploadStore,
};
document.dispatchEvent(new CustomEvent('fcs:filepond-ready'));
