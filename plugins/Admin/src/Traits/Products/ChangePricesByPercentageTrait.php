<?php
declare(strict_types=1);

namespace Admin\Traits\Products;

use Cake\Core\Configure;
use Cake\Http\Response;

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

trait ChangePricesByPercentageTrait
{

    public function ajaxChangePricesByPercentage(): ?Response
    {

        $this->request = $this->request->withParam('_ext', 'json');

        try {

            $productsTable = $this->getTableLocator()->get('Products');

            $data = [
                'productIds' => $this->getRequest()->getData('productIds'),
                'percentage' => str_replace(',', '.', trim((string) $this->getRequest()->getData('percentage'))),
            ];
            $entity = $productsTable->newEntity($data, ['validate' => 'changePricesByPercentage']);
            if ($entity->hasErrors()) {
                throw new \Exception(join(' ', $productsTable->getAllValidationErrors($entity)));
            }
            $productIds = array_filter((array) $data['productIds'], 'is_scalar');
            $percentage = (float) $data['percentage'];

            $result = $productsTable->getPricesChangedByPercentage($productIds, $percentage);
            if (empty($result['pricesToChange'])) {
                throw new \Exception(__('None of the selected products has a price that can be changed.'));
            }
            $productsTable->changePrice($result['pricesToChange']);

        } catch (\Exception $e) {
            return $this->sendAjaxError($e);
        }

        $message = __('The prices of {0} products were changed by {1}.', [
            count($result['pricesToChange']),
            '<b>' . Configure::read('app.numberHelper')->formatAsPercent($percentage) . '</b>',
        ]);
        $this->Flash->success($message);
        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        // one entry per manufacturer, so that manufacturers can see the changes of their products
        foreach ($result['preparedProductsForActionLog'] as $manufacturerId => $logLines) {
            $actionLogsTable->customSave('product_price_changed', $this->identity->getId(), $manufacturerId, 'manufacturers', $message . '<br />' . join('<br />', $logLines));
        }

        $this->set([
            'status' => 1,
            'msg' => 'ok',
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
        return null;

    }

}
