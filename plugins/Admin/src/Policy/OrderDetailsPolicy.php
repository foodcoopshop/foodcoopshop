<?php
declare(strict_types=1);

namespace Admin\Policy;

use App\Model\Entity\OrderDetail;
use Cake\Http\ServerRequest;
use Authorization\Policy\RequestPolicyInterface;
use Cake\Core\Configure;
use Authorization\Policy\ResultInterface;
use Authorization\IdentityInterface;
use Cake\ORM\TableRegistry;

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
class OrderDetailsPolicy implements RequestPolicyInterface
{

    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool|ResultInterface
    {

        if ($identity === null) {
            return false;
        }

        switch ($request->getParam('action')) {
            case 'profit':
            case 'editPurchasePrice':
                return Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED') && $identity->isSuperadmin();
            case 'initInstantOrder':
            case 'initSelfServiceOrder':
            case 'iframeInstantOrder':
            case 'iframeSelfServiceOrder':
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if ($identity->isCustomer() && Configure::read('app.isCustomerAllowedToModifyOwnOrders')) {
                    // iframe actions only render the empty container and do not receive a customer id
                    if (in_array($request->getParam('action'), ['iframeInstantOrder', 'iframeSelfServiceOrder'])) {
                        return true;
                    }
                    $customerId = $request->getParam('pass')[0] ?? null;
                    return (int) $customerId == $identity->getId();
                }
                return false;
            case 'ajaxEditProductName':
                return $identity->isSuperadmin();
            case 'ajaxAddFeedback':
                if (!Configure::read('appDb.FCS_FEEDBACK_TO_PRODUCTS_ENABLED')) {
                    return false;
                }
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if ($identity->isCustomer()) {
                    return $this->isOwnOrderDetail($identity, $request->getData('orderDetailId'));
                }
                return false;
            case 'ajaxEditPickupDayComment':
            case 'ajaxEditProductsPickedUp':
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                // customers are only allowed to change their own pickup day
                if ($identity->isCustomer()) {
                    $customerIds = $request->getParam('action') == 'ajaxEditPickupDayComment'
                        ? [$request->getData('customerId')]
                        : (array) $request->getData('customerIds');
                    if (empty($customerIds)) {
                        return false;
                    }
                    foreach ($customerIds as $customerId) {
                        if ((int) $customerId != $identity->getId()) {
                            return false;
                        }
                    }
                    return true;
                }
                return false;
            case 'ajaxSetElFinderUploadPath':
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if ($identity->isCustomer()) {
                    return $this->isOwnOrderDetail($identity, $request->getParam('pass')[0] ?? null);
                }
                return false;
            case 'ajaxDelete':
            case 'ajaxEditProductPrice':
            case 'ajaxEditProductAmount':
            case 'ajaxEditProductQuantity':
            case 'ajaxEditCustomer':
            case 'ajaxEditPickupDay':
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if ($request->getParam('action') == 'ajaxEditCustomer' && ($identity->isManufacturer() || $identity->isCustomer())) {
                    return false;
                }
                /*
                 * START customer/manufacturer OWNER check
                 * param orderDetailId / orderDetailIds is passed via ajaxCall
                 * all passed ids need to be checked, an action may use any of them
                 */
                $orderDetailIds = (array) $request->getData('orderDetailIds');
                if (!empty($request->getData('orderDetailId'))) {
                    $orderDetailIds[] = $request->getData('orderDetailId');
                }
                if (empty($orderDetailIds)) {
                    return false;
                }
                foreach ($orderDetailIds as $orderDetailId) {
                    if (!is_scalar($orderDetailId) || !$this->checkOrderDetailIdAccess((int) $orderDetailId, $identity)) {
                        return false;
                    }
                }
                return true;
            case 'index':
                if ($identity->isCustomer() && !Configure::read('app.isCustomerAllowedToViewOwnOrders')) {
                    return false;
                }
                return true;
            default:
                return true;
        }

    }

    private function checkOrderDetailIdAccess(int $orderDetailId, IdentityInterface $identity): bool
    {
        if ($identity->isCustomer() || $identity->isManufacturer()) {
            $orderDetailTable = TableRegistry::getTableLocator()->get('OrderDetails');
            $orderDetail = $orderDetailTable->find('all',
                conditions: [
                    'OrderDetails.id_order_detail' => $orderDetailId,
                ],
                contain: [
                    'Products'
                ]
            )->first();
            if (!empty($orderDetail) && in_array($orderDetail->order_state, OrderDetail::ORDER_STATES_NOT_BILLED)) {
                if ($identity->isManufacturer() && $orderDetail->product->id_manufacturer == $identity->getManufacturerId()) {
                    return true;
                }
                if ($identity->isCustomer() && Configure::read('app.isCustomerAllowedToModifyOwnOrders') && $orderDetail->id_customer == $identity->getId()) {
                    return true;
                }
            }
        }
        return false;
    }

    private function isOwnOrderDetail(IdentityInterface $identity, mixed $orderDetailId): bool
    {
        if (empty($orderDetailId)) {
            return false;
        }
        $orderDetailTable = TableRegistry::getTableLocator()->get('OrderDetails');
        return $orderDetailTable->exists([
            'OrderDetails.id_order_detail' => (int) $orderDetailId,
            'OrderDetails.id_customer' => $identity->getId(),
        ]);
    }

}
