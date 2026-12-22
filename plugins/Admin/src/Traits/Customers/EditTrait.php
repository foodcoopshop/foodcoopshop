<?php
declare(strict_types=1);

namespace Admin\Traits\Customers;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use App\Services\SanitizeService;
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

trait EditTrait
{

    public function profile(): ?Response
    {
        $this->set('title_for_layout', __('Edit_my_profile'));
        $this->_processForm($this->identity->getId());
        if (empty($this->getRequest()->getData())) {
            return $this->render('edit');
        }
        return null;
    }

    public function edit(int $customerId): ?Response
    {
        $this->set('title_for_layout', __('Edit_profile'));
        $this->_processForm($customerId);
        if (empty($this->getRequest()->getData())) {
            return $this->render('edit');
        }
        return null;
    }

    private function _processForm(int $customerId): ?Response
    {

        $isOwnProfile = $this->identity->getId() == $customerId;
        $this->set('isOwnProfile', $isOwnProfile);

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
        conditions: [
            'Customers.id_customer' => $customerId
        ],
        contain: [
            'AddressCustomers'
        ])->first();

        if (empty($customer)) {
            throw new NotFoundException('customer not found');
        }

        $this->setFormReferer();

        if (empty($this->getRequest()->getData())) {
            $this->set('customer', $customer);
            return null;
        }

        $sanitizeService = new SanitizeService();
        $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->trimRecursive($this->getRequest()->getData())));
        $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->stripTagsAndPurifyRecursive($this->getRequest()->getData())));

        // validation of the company name needs both fields, even if they were not submitted
        foreach (['firstname', 'is_company'] as $field) {
            if ($this->getRequest()->getData('Customers.' . $field) === null) {
                $this->setRequest($this->getRequest()->withData('Customers.' . $field, $customer->get($field)));
            }
        }

        $this->setRequest($this->getRequest()->withData('Customers.email', $this->getRequest()->getData('Customers.address_customer.email')));
        $this->setRequest($this->getRequest()->withData('Customers.address_customer.firstname', $this->getRequest()->getData('Customers.firstname')));
        $this->setRequest($this->getRequest()->withData('Customers.address_customer.lastname', $this->getRequest()->getData('Customers.lastname')));

        $customer = $customersTable->patchEntity(
            $customer,
            $this->getRequest()->getData(),
            [
                'validate' => 'edit',
                'associated' => [
                    'AddressCustomers'
                ],
                'accessibleFields' => ['shopping_price' => $this->identity->isSuperadmin()],
            ]
            );

        if ($customer->hasErrors()) {
            $this->Flash->error(__('Errors_while_saving!_admin'));
            $this->set('customer', $customer);
            return $this->render('edit');
        } else {
            $customer->email = $customer->address_customer->email;
            $customersTable->save(
                $customer,
                [
                    'associated' => [
                        'AddressCustomers'
                    ]
                ]
                );

            if (!empty($this->getRequest()->getData('Customers.tmp_image'))) {
                $this->saveUploadedImage($customer->id_customer, $this->getRequest()->getData('Customers.tmp_image'), Configure::read('app.htmlHelper')->getCustomerThumbsPath(), Configure::read('app.customerImageSizes'));
            }

            if (!empty($this->getRequest()->getData('Customers.delete_image'))) {
                $this->deleteUploadedImage($customer->id_customer, Configure::read('app.htmlHelper')->getCustomerThumbsPath());
            }

            $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
            if ($isOwnProfile) {
                $message = __('Your_profile_was_changed.');
            } else {
                $message = __('The_profile_of_{0}_was_changed.', ['<b>' . $customer->name . '</b>']);
            }
            $actionLogsTable->customSave('customer_profile_changed', $this->identity->getId(), $customer->id_customer, 'customers', $message);
            $this->Flash->success($message);

            $this->getRequest()->getSession()->write('highlightedRowId', $customer->id_customer);

            if ($this->getRequest()->getUri()->getPath() == Configure::read('app.slugHelper')->getCustomerProfile()) {
                $this->renewAuthSession();
            }

            return $this->redirect($this->getPreparedReferer());
        }

    }

}