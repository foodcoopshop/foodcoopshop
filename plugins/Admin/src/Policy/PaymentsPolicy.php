<?php
declare(strict_types=1);

namespace Admin\Policy;

use Cake\Http\ServerRequest;
use Authorization\Policy\RequestPolicyInterface;
use Cake\Core\Configure;
use Authorization\Policy\ResultInterface;
use Authorization\IdentityInterface;
use App\Model\Entity\Payment;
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
class PaymentsPolicy implements RequestPolicyInterface
{

    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool|ResultInterface
    {

        if ($identity === null) {
            return false;
        }

        return match($request->getParam('action')) {
            'overview', 'epcQrCode' => Configure::read('app.htmlHelper')->paymentIsCashless() && !$identity->isManufacturer(),
            'product' => $identity->isSuperadmin(),
            'edit', 'previewEmail' => $identity->isSuperadmin(),
            'ajaxAddCustomerPayment' => $this->canAddCustomerPayment($identity, $request),
            'ajaxAddManufacturerPayment' => !$identity->isCustomer() && (!$identity->isManufacturer() || (int) ($request->getParam('pass')[0] ?? 0) == $identity->getManufacturerId()),
            'ajaxChangeStatus' => $this->canChangeStatus($identity, $request),
             default => !$identity->isManufacturer(),
        };

    }

    private function canAddCustomerPayment(IdentityInterface $identity, ServerRequest $request): bool
    {
        if ($identity->isManufacturer()) {
            return false;
        }
        if (!$identity->isCustomer()) {
            return true;
        }
        if ((int) ($request->getParam('pass')[0] ?? 0) != $identity->getId()) {
            return false;
        }
        if ((int) $request->getData('type') == Payment::TYPE_DEPOSIT) {
            return (bool) Configure::read('app.isCustomerAllowedToModifyOwnOrders');
        }
        return true;
    }

    private function canChangeStatus(IdentityInterface $identity, ServerRequest $request): bool
    {
        if ($identity->isSuperadmin()) {
            return true;
        }

        $paymentsTable = TableRegistry::getTableLocator()->get('Payments');
        $payment = $paymentsTable->find('all', conditions: [
            'Payments.id' => (int) $request->getData('paymentId'),
        ])->first();
        if (empty($payment)) {
            return false;
        }

        if ($identity->isManufacturer()) {
            return $payment->id_manufacturer > 0 && $payment->id_manufacturer == $identity->getManufacturerId();
        }

        if ($identity->isAdmin() && $payment->type == Payment::TYPE_DEPOSIT) {
            return true;
        }

        if ($identity->isCustomer() && $payment->type == Payment::TYPE_DEPOSIT && !Configure::read('app.isCustomerAllowedToModifyOwnOrders')) {
            return false;
        }

        return $payment->id_customer > 0 && $payment->id_customer == $identity->getId();
    }

}