<?php
declare(strict_types=1);

namespace Admin\Traits\Customers;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Http\Response;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

trait ChangePasswordTrait
{

    public function changePassword(): ?Response
    {
        $this->set('title_for_layout', __('Change_password'));

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all', conditions: [
            'Customers.id_customer' => $this->identity->getId()
        ])->first();

        if (empty($this->getRequest()->getData())) {
            $this->set('customer', $customer);
            return null;
        }

        // validate exactly the values that are used below
        $passwords = array_intersect_key(
            (array) $this->getRequest()->getData('Customers'),
            array_flip(['passwd_old', 'passwd_1', 'passwd_2']),
        );
        $customer = $customersTable->patchEntity(
            $customer,
            $passwords,
            [
                'validate' => 'changePassword',
                'fields' => [],
                'associated' => [],
            ]
        );

        if ($customer->hasErrors()) {
            $this->Flash->error(__('Errors_while_saving!_admin'));
            $this->set('customer', $customer);
            return null;
        } else {
            $ph = new DefaultPasswordHasher();
            $customersTable->save(
                $customersTable->patchEntity(
                    $customer,
                    [
                        'passwd' => $ph->hash($passwords['passwd_1'])
                    ],
                    [
                        'accessibleFields' => ['passwd' => true],
                    ]
                    )
                );

            if ($this->identity->isManufacturer()) {
                $message = __('The_manufacturer_{0}_has_changed_his_password.', ['<b>' . $this->identity->getManufacturerName() . '</b>']);
                $actionLogType = 'manufacturer_password_changed';
                $actionLogId = $this->identity->getManufacturerId();
                $actionLogModel = 'manufacturers';
            } else {
                $message = __('{0}_has_changed_the_password.', ['<b>' . $this->identity->name . '</b>']);
                $actionLogType = 'customer_password_changed';
                $actionLogId = $this->identity->getId();
                $actionLogModel = 'customers';
            }

            $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
            $actionLogsTable->customSave($actionLogType, $this->identity->getId(), $actionLogId, $actionLogModel, $message);
            $this->Flash->success(__('Your_new_password_has_been_saved_successfully.'));
            return $this->redirect($this->referer());
        }

    }

}