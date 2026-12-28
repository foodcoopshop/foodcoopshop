<?php
declare(strict_types=1);

namespace Admin\Traits\Products;

use Cake\Http\Response;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

trait EditNameTrait 
{

    public function ajaxEditName(): ?Response
    {
        $this->request = $this->request->withParam('_ext', 'json');

        $productId = (int) $this->getRequest()->getData('productId');

        $productsTable = $this->getTableLocator()->get('Products');
        $oldProduct = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('id_product') => $productId,
            ],
            contain: [
                'Manufacturers',
            ]
        )->first();

        try {
            $productsTable->changeName(
                [
                    [$productId => [
                        'name' => $this->getRequest()->getData('name'),
                        'description' => $this->getRequest()->getData('description'),
                        'description_short' => $this->getRequest()->getData('descriptionShort'),
                        'unity' => $this->getRequest()->getData('unity'),
                        'is_declaration_ok' => $this->getRequest()->getData('isDeclarationOk'),
                        'id_storage_location' => $this->getRequest()->getData('idStorageLocation'),
                        'barcode' => $this->getRequest()->getData('barcode'),
                    ]]
                ]
            );
        } catch (\Exception $e) {
            return $this->sendAjaxError($e);
        }

        $newProduct = $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('id_product') => $productId,
            ],
        )->first();

        $this->Flash->success(__('The_product_was_changed_successfully.'));
        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        if ($newProduct->name != $oldProduct->name) {
            $actionLogMessage = __('The_product_{0}_from_manufacturer_{1}_was_renamed_to_{2}.', [
                '<b>' . $oldProduct->name . '</b>',
                '<b>' . $oldProduct->manufacturer->name . '</b>',
                '<i>"' . $newProduct->name . '"</i>'
            ]);
            $actionLogsTable->customSave('product_name_changed', $this->identity->getId(), $productId, 'products', $actionLogMessage);
        }
        if ($newProduct->unity != $oldProduct->unity) {
            $actionLogMessage = __('The_unity_of_the_product_{0}_from_manufacturer_{1}_was_changed_to_{2}.', [
                '<b>' . $oldProduct->name . '</b>',
                '<b>' . $oldProduct->manufacturer->name . '</b>',
                '<i>"' . $newProduct->unity . '"</i>'
            ]);
            $actionLogsTable->customSave('product_unity_changed', $this->identity->getId(), $productId, 'products', $actionLogMessage);
        }
        if ($newProduct->description != $oldProduct->description) {
            $actionLogMessage = __('The_description_of_the_product_{0}_from_manufacturer_{1}_was_changed:_{2}', [
                '<b>' . $oldProduct->name . '</b>',
                '<b>' . $oldProduct->manufacturer->name . '</b>',
                '<div class="changed">' . $newProduct->description . ' </div>'
            ]);
            $actionLogsTable->customSave('product_description_changed', $this->identity->getId(), $productId, 'products', $actionLogMessage);
        }
        if ($newProduct->description_short != $oldProduct->description_short) {
            $actionLogMessage = __('The_short_description_of_the_product_{0}_from_manufacturer_{1}_was_changed:_{2}', [
                '<b>' . $oldProduct->name . '</b>',
                '<b>' . $oldProduct->manufacturer->name . '</b>',
                '<div class="changed">' . $newProduct->description_short . ' </div>'
            ]);
            $actionLogsTable->customSave('product_description_short_changed', $this->identity->getId(), $productId, 'products', $actionLogMessage);
        }

        $this->getRequest()->getSession()->write('highlightedRowId', $productId);

        $this->set([
            'status' => 1,
            'msg' => 'ok',
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
        return null;
    }

}
