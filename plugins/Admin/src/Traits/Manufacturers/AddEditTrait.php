<?php
declare(strict_types=1);

namespace Admin\Traits\Manufacturers;

use App\Services\SanitizeService;
use App\Controller\Component\StringComponent;
use App\Model\Entity\Manufacturer;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\NotFoundException;
use Cake\Core\Configure;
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

trait AddEditTrait
{

    public function profile(): ?Response
    {
        $this->edit($this->identity->getManufacturerId());
        $this->set('referer', $this->getRequest()->getUri()->getPath());
        $this->set('title_for_layout', __('Edit_profile'));
        if (empty($this->getRequest()->getData())) {
            return $this->render('edit');
        }
        return null;
    }

    public function add(): ?Response
    {
        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $manufacturer = $manufacturersTable->newEntity(
            [
                'active' => APP_ON,
                'is_private' => Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS') ? APP_OFF : APP_ON,
                'anonymize_customers' => APP_ON,
            ],
            [
                'validate' => false,
                'accessibleFields' => Manufacturer::getAccessibleFieldsForAdmins(true),
            ]
        );
        $this->set('title_for_layout', __('Add_manufacturer'));
        $this->_processForm($manufacturer, false);

        if (empty($this->getRequest()->getData())) {
            return $this->render('edit');
        }
        return null;
    }

    public function edit(int $manufacturerId): ?Response
    {
        $_SESSION['ELFINDER'] = [
            'uploadUrl' => Configure::read('App.fullBaseUrl') . "/files/kcfinder/manufacturers/" . $manufacturerId,
            'uploadPath' => $_SERVER['DOCUMENT_ROOT'] . "/files/kcfinder/manufacturers/" . $manufacturerId
        ];

        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $manufacturer = $manufacturersTable->find('all',
        conditions: [
            'Manufacturers.id_manufacturer' => $manufacturerId,
        ],
        contain: [
            'AddressManufacturers'
        ])->first();

        if (empty($manufacturer)) {
            throw new NotFoundException;
        }
        $this->set('title_for_layout', __('Edit_manufacturer'));
        $customerRecord = $manufacturersTable->getCustomerRecord((string) $manufacturer->address_manufacturer?->email);
        $this->set('customerRecordId', empty($customerRecord) ? null : $customerRecord->id_customer);
        return $this->_processForm($manufacturer, true);
    }

    private function _processForm(Manufacturer $manufacturer, bool $isEditMode): ?Response
    {
        $this->setFormReferer();
        $this->set('isEditMode', $isEditMode);
        if (empty($this->getRequest()->getData())) {
            $this->set('manufacturer', $manufacturer);
            return null;
        }

        $sanitizeService = new SanitizeService();
        $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->trimRecursive($this->getRequest()->getData())));
        $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->stripTagsAndPurifyRecursive($this->getRequest()->getData(), ['description', 'short_description'])));

        $iban = $this->getRequest()->getData('Manufacturers.iban') ?? '';
        $this->setRequest($this->getRequest()->withData('Manufacturers.iban', str_replace(' ', '', $iban)));
        $bic = $this->getRequest()->getData('Manufacturers.bic') ?? '';
        $this->setRequest($this->getRequest()->withData('Manufacturers.bic', str_replace(' ', '', $bic)));
        $this->setRequest($this->getRequest()->withData('Manufacturers.homepage', StringComponent::addProtocolToUrl($this->getRequest()->getData('Manufacturers.homepage'))));

        if ($isEditMode) {
            // keep original data for getCustomerRecord - clone does not work on nested objects
            $unchangedManufacturerAddress = clone $manufacturer->address_manufacturer;
        }

        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $manufacturer = $manufacturersTable->patchEntity(
            $manufacturer,
            $this->getRequest()->getData(),
            [
                'associated' => [
                    'AddressManufacturers'
                ],
                'accessibleFields' => Manufacturer::getAccessibleFieldsForAdmins(!$this->identity->isManufacturer()),
            ]
        );
        if ($manufacturer->hasErrors()) {
            $this->Flash->error(__('Errors_while_saving!_admin'));
            $this->set('manufacturer', $manufacturer);
            return $this->render('edit');
        } else {
            $manufacturer = $manufacturersTable->save($manufacturer);

            if (!$isEditMode) {
                $customer = [];
                $messageSuffix = __('created');
                $actionLogType = 'manufacturer_added';
            } else {
                $customer = $manufacturersTable->getCustomerRecord($unchangedManufacturerAddress->email);
                $messageSuffix = __('changed');
                $actionLogType = 'manufacturer_changed';
            }

            $customersTable = $this->getTableLocator()->get('Customers');
            $customerData = [
                'email' => $manufacturer->address_manufacturer->email,
                'firstname' => $manufacturer->address_manufacturer->firstname,
                'lastname' => $manufacturer->address_manufacturer->lastname,
                'active' => APP_ON
            ];
            $customerOptions = ['accessibleFields' => ['active' => true]];
            if (empty($customer)) {
                $customerEntity = $customersTable->newEntity($customerData, $customerOptions);
            } else {
                $customerEntity = $customersTable->patchEntity($customer, $customerData, $customerOptions);
            }
            $customersTable->save($customerEntity);

            if (!empty($this->getRequest()->getData('Manufacturers.tmp_image'))) {
                $this->saveUploadedImage($manufacturer->id_manufacturer, $this->getRequest()->getData('Manufacturers.tmp_image'), Configure::read('app.htmlHelper')->getManufacturerThumbsPath(), Configure::read('app.manufacturerImageSizes'));
            }

            if (!empty($this->getRequest()->getData('Manufacturers.delete_image'))) {
                $this->deleteUploadedImage($manufacturer->id_manufacturer, Configure::read('app.htmlHelper')->getManufacturerThumbsPath());
            }

            if (!empty($this->getRequest()->getData('Manufacturers.tmp_general_terms_and_conditions'))) {
                $this->saveUploadedGeneralTermsAndConditions($manufacturer->id_manufacturer, $this->getRequest()->getData('Manufacturers.tmp_general_terms_and_conditions'));
            }

            if (!empty($this->getRequest()->getData('Manufacturers.delete_general_terms_and_conditions'))) {
                $this->deleteUploadedGeneralTermsAndConditions($manufacturer->id_manufacturer);
            }

            $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
            $message = __('The_manufacturer_{0}_has_been_{1}.', ['<b>' . $manufacturer->name . '</b>', $messageSuffix]);
            $actionLogsTable->customSave($actionLogType, $this->identity->getId(), $manufacturer->id_manufacturer, 'manufacturers', $message);
            $this->Flash->success($message);

            $this->getRequest()->getSession()->write('highlightedRowId', $manufacturer->id_manufacturer);

            if ($this->getRequest()->getUri()->getPath() == Configure::read('app.slugHelper')->getManufacturerProfile()) {
                $this->renewAuthSession();
            }

            return $this->redirect($this->getPreparedReferer());
        }

    }

    private function saveUploadedGeneralTermsAndConditions(int $manufacturerId, string $filename): void
    {
        $uploadPath = realpath(WWW_ROOT . Configure::read('app.tmpUploadFilesDir'));
        $sourcePath = realpath(WWW_ROOT . $filename);
        if ($uploadPath === false || $sourcePath === false || dirname($sourcePath) !== $uploadPath ||
            !is_file($sourcePath) || !is_readable($sourcePath) ||
            mime_content_type($sourcePath) !== 'application/pdf') {
            throw new BadRequestException(__('The_uploaded_file_needs_to_have_the_format:_{0}', ['PDF']));
        }

        $newFilename = Configure::read('app.htmlHelper')->getManufacturerTermsOfUseSrcTemplate($manufacturerId);
        $path = dirname(WWW_ROOT . $newFilename);
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        copy($sourcePath, WWW_ROOT . $newFilename);
    }

    private function deleteUploadedGeneralTermsAndConditions(int $manufacturerId): void
    {
        $fileName = Configure::read('app.htmlHelper')->getManufacturerTermsOfUseSrcTemplate($manufacturerId);
        if (file_exists(WWW_ROOT . $fileName)) {
            unlink(WWW_ROOT . $fileName);
        }
    }

}