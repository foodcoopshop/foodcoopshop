<?php
declare(strict_types=1);

namespace Admin\Traits\Products;

use Cake\Core\Configure;
use App\Services\ProductQuantityService;
use App\Services\SanitizeService;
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

trait EditQuantityTrait
{

    public function ajaxEditQuantity(): ?Response
    {
        $this->request = $this->request->withParam('_ext', 'json');

        $originalProductId = $this->getRequest()->getData('productId');

        $productsTable = $this->getTableLocator()->get('Products');
        $ids = $productsTable->getProductIdAndAttributeId($originalProductId);
        $productId = $ids['productId'];

        $oldProduct = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $productId
            ],
            contain: [
                'StockAvailables',
                'Manufacturers',
                'UnitProducts',
                'ProductAttributes',
                'ProductAttributes.StockAvailables',
                'ProductAttributes.UnitProductAttributes',
                'ProductAttributes.ProductAttributeCombinations.Attributes',
            ]
        )->first();

        $unitObject = $oldProduct->unit_product;
        if ($ids['attributeId'] > 0) {
            // override values for messages
            foreach ($oldProduct->product_attributes as $attribute) {
                if ($attribute->id_product_attribute != $ids['attributeId']) {
                    continue;
                }
                $oldProduct->name = $oldProduct->name . ' : ' . $attribute->product_attribute_combination->attribute->name;
                $oldProduct->stock_available = $attribute->stock_available;
                $unitObject = $attribute->unit_product_attribute;
            }
        }

        $oldStockAvailable = $oldProduct->stock_available->quantity;

        try {
            $object2save = [
                'quantity' => $this->getRequest()->getData('quantity'),
                'always_available' => $this->getRequest()->getData('alwaysAvailable'),
                'default_quantity_after_sending_order_lists' => $this->getRequest()->getData('defaultQuantityAfterSendingOrderLists'),
            ];
            if (in_array('quantityLimit', array_keys($this->getRequest()->getData()))) {
                $object2save['quantity_limit'] = $this->getRequest()->getData('quantityLimit');
            }
            if (in_array('soldOutLimit', array_keys($this->getRequest()->getData()))) {
                $object2save['sold_out_limit'] = $this->getRequest()->getData('soldOutLimit');
            }

            $productsTable->changeQuantity(
                [
                    [
                        $originalProductId => $object2save,
                    ],
                ],
            );
        } catch (\Exception $e) {
            return $this->sendAjaxError($e);
        }

        $this->Flash->success(__('The_amount_of_the_product_{0}_was_changed_successfully.', ['<b>' . $oldProduct->name . '</b>']));

        $stockAvailablesTable = $this->getTableLocator()->get('StockAvailables');
        $entity = $stockAvailablesTable->patchEntity($oldProduct->stock_available, $object2save);

        if ($entity->isDirty()) {

            $productQuantityService = new ProductQuantityService();
            $isAmountBasedOnQuantityInUnits = $productQuantityService->isAmountBasedOnQuantityInUnits($oldProduct, $unitObject);

            $dirtyFieldsWithNewValues = [];
            $unitName = $unitObject->name ?? '';

            foreach($entity->getDirty() as $dirtyField) {

                $newValue = $entity->get($dirtyField);
                $originalValue = $oldProduct->stock_available->getOriginal($dirtyField);

                $originalValueToCompare = $originalValue !== null ? Configure::read('app.numberHelper')->formatAsDecimal($originalValue, 3) : null;
                $newValueToCompare = $newValue !== null ? Configure::read('app.numberHelper')->formatAsDecimal($newValue, 3) : null;

                if ($originalValueToCompare == $newValueToCompare) {
                    continue;
                }

                switch($dirtyField) {
                    case 'quantity':
                        $translatedFieldName = __('Available_quantity') . ': '
                            . __('Old_value') . ': <b>' . $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $oldStockAvailable, $unitName) . '</b> '
                            . __('New_value');
                        $newValue = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $newValue, $unitName);
                        break;
                    case 'always_available':
                        $translatedFieldName = __('Always_available');
                        $newValue = $newValue == 1 ? __('yes') : __('no');
                        break;
                    case 'default_quantity_after_sending_order_lists':
                        $translatedFieldName = __('Default_quantity_after_sending_order_lists');
                        $newValue = $newValue == '' ? __('empty') : $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $newValue, $unitName);
                        break;
                    case 'quantity_limit':
                        $translatedFieldName = __('Quantity_limit');
                        $newValue = $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $newValue, $unitName);
                        break;
                    case 'sold_out_limit':
                        $translatedFieldName = __('Sold_out_limit');
                        $newValue = $newValue == '' ? __('empty') : $productQuantityService->getFormattedAmount($isAmountBasedOnQuantityInUnits, $newValue, $unitName);
                        break;
                }
                if (isset($translatedFieldName)) {
                    $dirtyFieldsWithNewValues[] = $translatedFieldName . ': <b>' . $newValue . '</b>';
                }
            }

            if (!empty($dirtyFieldsWithNewValues)) {

                $changeReason = (new SanitizeService())->purifyBasicFormatting((string) $this->getRequest()->getData('changeReason'));
                if ($changeReason != '') {
                    $dirtyFieldsWithNewValues[] = __('Reason_for_change') . ': <b>' . $changeReason . '</b>';
                }

                $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
                $actionLogsTable->customSave(
                    'product_quantity_changed',
                    $this->identity->getId(),
                    $productId,
                    'products',
                    __('The_amount_of_the_product_{0}_from_manufacturer_{1}_was_changed:_{2}.', [
                        '<b>' . $oldProduct->name . '</b>',
                        '<b>' . $oldProduct->manufacturer->name . '</b>',
                        join(', ', $dirtyFieldsWithNewValues),
                    ])
                );
            }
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
