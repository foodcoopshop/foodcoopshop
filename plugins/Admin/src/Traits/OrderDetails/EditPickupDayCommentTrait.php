<?php
declare(strict_types=1);

namespace Admin\Traits\OrderDetails;

use Cake\Core\Configure;
use App\Services\SanitizeService;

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

trait EditPickupDayCommentTrait 
{

    public function ajaxEditPickupDayComment(): void
    {
        $this->request = $this->request->withParam('_ext', 'json');

        $customerId = (int) $this->getRequest()->getData('customerId');
        $pickupDay = $this->getRequest()->getData('pickupDay');
        $pickupDay = Configure::read('app.timeHelper')->formatToDbFormatDate($pickupDay);
        $pickupDayComment = (new SanitizeService())->purifyBasicFormatting((string) $this->getRequest()->getData('pickupDayComment'));

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                'id_customer' => $customerId,
            ]
        )->first();

        $pickupDaysTable = $this->getTableLocator()->get('PickupDays');
        $result = $pickupDaysTable->insertOrUpdate(
            [
                'customer_id' => $customerId,
                'pickup_day' => $pickupDay
            ],
            [
                'comment' => $pickupDayComment
            ]
        );

        $this->Flash->success(__('The_comment_was_changed_successfully.'));

        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $actionLogsTable->customSave('order_comment_changed', $this->identity->getId(), $customerId, 'customers', __('The_pickup_day_comment_of_{0}_was_changed:', [$customer->name]) . ' <div class="changed">' . $pickupDayComment . ' </div>');

        $this->set([
            'result' => $result,
            'status' => !empty($result),
            'msg' => 'ok',
        ]);
        $this->viewBuilder()->setOption('serialize', ['result', 'status', 'msg']);

    }

}
