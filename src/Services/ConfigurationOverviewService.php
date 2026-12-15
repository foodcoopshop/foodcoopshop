<?php
declare(strict_types=1);

namespace App\Services;

use App\Model\Entity\Configuration;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use DateTime;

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
class ConfigurationOverviewService
{

    const CASHLESS_ONLY_CONFIGURATIONS = [
        'FCS_BANK_ACCOUNT_DATA',
        'FCS_BANK_ACCOUNT_HOLDER',
        'FCS_BANK_ACCOUNT_IBAN',
        'FCS_BANK_ACCOUNT_BIC',
        'FCS_MINIMAL_CREDIT_BALANCE',
        'FCS_CASHLESS_PAYMENT_ADD_TYPE',
        'FCS_CHECK_CREDIT_BALANCE_LIMIT',
    ];

    /**
     * @param iterable<Configuration> $configurations
     * @return array<int, array{label: string, editable: list<Configuration>, readonly: list<array{label: string, key: string, value: string}>}>
     */
    public function getGroups(iterable $configurations): array
    {
        $groups = [];
        foreach (Configuration::getGroupOptions() as $groupId => $label) {
            $groups[$groupId] = [
                'label' => $label,
                'editable' => [],
                'readonly' => [],
            ];
        }

        foreach ($configurations as $configuration) {
            if (!isset($groups[$configuration->group_id]) || !$this->isVisible($configuration)) {
                continue;
            }
            if ($configuration->type == 'readonly') {
                $groups[$configuration->group_id]['readonly'][] = [
                    'label' => $configuration->fulltext,
                    'key' => '',
                    'value' => $this->getReadonlyValue($configuration),
                ];
                continue;
            }
            $groups[$configuration->group_id]['editable'][] = $configuration;
        }

        foreach ($this->getFileConfigurations() as $groupId => $rows) {
            $groups[$groupId]['readonly'] = array_merge($groups[$groupId]['readonly'], $rows);
        }

        return $groups;
    }

    public function isVisible(Configuration $configuration): bool
    {
        if ($configuration->type == 'hidden') {
            return false;
        }

        if (in_array($configuration->name, self::CASHLESS_ONLY_CONFIGURATIONS) && !Configure::read('app.htmlHelper')->paymentIsCashless()) {
            return false;
        }

        return match ($configuration->name) {
            'FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS' => (bool) Configure::read('appDb.FCS_SHOW_PRODUCTS_FOR_GUESTS'),
            'FCS_SELF_SERVICE_MODE_TEST_MODE_ENABLED' => (bool) Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED'),
            PickupDayExceptionService::CONFIGURATION_NAME => PickupDayExceptionService::isAvailable(),
            'FCS_DEPOSIT_TAX_RATE', 'FCS_INVOICE_HEADER_TEXT' => (bool) Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS'),
            default => true,
        };
    }

    private function getReadonlyValue(Configuration $configuration): string
    {
        $timeHelper = Configure::read('app.timeHelper');
        return match ($configuration->name) {
            'FCS_WEEKLY_PICKUP_DAY' => $timeHelper->getWeekdayName((int) $configuration->value),
            'FCS_DEFAULT_SEND_ORDER_LISTS_DAY_DELTA' => $configuration->value . ' (' . $timeHelper->getWeekdayName((new DeliveryRhythmService())->getSendOrderListsWeekday()) . ')',
            default => (string) $configuration->value,
        };
    }

    /**
     * Settings from the configuration files (app_config.php, custom_config.php), they can not be changed in the admin area.
     * @return array<int, list<array{label: string, key: string, value: string}>>
     */
    public function getFileConfigurations(): array
    {
        $rows = [
            Configuration::GROUP_ORDERS => [
                $this->row(__('Order states'), 'app.orderStates', $this->getOrderStates()),
                $this->row(__('Maximum amount of a product in the cart'), 'app.maxProductAmountForCart', Configure::read('app.numberHelper')->formatAsDecimal(Configure::read('app.maxProductAmountForCart'), 0)),
                $this->boolRow(__('Members can change their own orders'), 'app.isCustomerAllowedToModifyOwnOrders'),
                $this->boolRow(__('Members can view their own orders'), 'app.isCustomerAllowedToViewOwnOrders'),
                $this->boolRow(__('Send an email if the amount of an ordered product is changed'), 'app.sendEmailWhenOrderDetailQuantityChanged'),
                $this->boolRow(__('Show tax in order confirmation email'), 'app.showTaxInOrderConfirmationEmail'),
                $this->boolRow(__('Order reminder email is enabled'), 'app.emailOrderReminderEnabled'),
                $this->boolRow(__('Order reminder is only sent to members without open orders'), 'app.applyOpenOrderCheckForOrderReminder'),
                $this->boolRow(__('Adapt open orders when the price of a product is changed (default value)'), 'app.changeOpenOrderDetailPriceOnProductPriceChangeDefaultEnabled'),
            ],
            Configuration::GROUP_PRODUCTS => [
                $this->boolRow(__('Deposit is enabled'), 'app.isDepositEnabled'),
            ],
            Configuration::GROUP_PAYMENTS => array_values(array_filter([
                $this->row(__('Payment methods'), 'app.paymentMethods', join(', ', Configure::read('app.paymentMethods'))),
                Configure::read('appDb.FCS_CASHLESS_PAYMENT_ADD_TYPE') == Configuration::CASHLESS_PAYMENT_ADD_TYPE_LIST_UPLOAD
                    ? $this->row(__('Bank name for uploading the credit list'), 'app.bankNameForCreditSystem', (string) Configure::read('app.bankNameForCreditSystem'))
                    : null,
                $this->row(__('PayPal.me username'), 'app.paypalMeUsername', (string) Configure::read('app.paypalMeUsername')),
                $this->boolRow(__('Payments added by superadmins need to be confirmed'), 'app.confirmNewSuperadminPayments'),
                Configure::read('app.htmlHelper')->paymentIsCashless()
                    ? $this->dateRow(__('Start date for cashless deposit payments'), 'app.depositPaymentCashlessStartDate')
                    : null,
                $this->dateRow(__('Start date for deposit of manufacturers'), 'app.depositForManufacturersStartDate'),
            ])),
            Configuration::GROUP_INVOICES => array_filter([
                $this->row(__('Default tax rate'), 'app.defaultTax', $this->getDefaultTax()),
                $this->boolRow(__('Tax rate 0% is enabled'), 'app.isZeroTaxEnabled'),
                $this->row(__('Additional text for invoices'), 'app.additionalTextForInvoice', (string) Configure::read('app.additionalTextForInvoice')),
                $this->boolRow(__('Invoices generated manually are marked as paid in cash by default'), 'app.isPaidCashForManualCustomerInvoiceGenerationDefaultEnabled'),
                $this->row(__('Additional billing day for manufacturers'), 'app.extraBillingDayForManufacturers', $this->getExtraBillingDayForManufacturers()),
                Configure::read('appDb.FCS_HELLO_CASH_API_ENABLED')
                    ? $this->dateRow(__('Date of the HelloCash account change'), 'app.helloCashAccountChangedDate')
                    : null,
            ]),
            Configuration::GROUP_MEMBERS => [
                $this->row(__('Display of member names'), 'app.customerMainNamePart', Configure::read('app.customerMainNamePart') == 'lastname'
                    ? __('Lastname') . ' ' . __('Firstname')
                    : __('Firstname') . ' ' . __('Lastname')),
                $this->boolRow(__('Check for orders not yet billed when deleting members'), 'app.applyOrdersNotYetBilledCheckOnDeletingCustomers'),
                $this->boolRow(__('Check for unconfirmed payments when deleting members'), 'app.applyPaymentsOkCheckOnDeletingCustomers'),
            ],
            Configuration::GROUP_SELF_SERVICE => [],
            Configuration::GROUP_WEBSITE => [
                $this->boolRow(__('Blog is enabled'), 'app.isBlogFeatureEnabled'),
                $this->imageRow(__('Logo_for_website,_width:') . ' 260px', 'files/images/' . Configure::read('app.logoFileName')),
                $this->imageRow(__('Logo_for_order_lists_and_invoices,_width:') . ' 260px', 'files/images/logo-pdf.jpg'),
                $this->imageRow(__('Default_image_for_product,_width:') . ' 150x150', 'files/images/products/de-default-home_default.jpg'),
                $this->imageRow(__('Default_image_for_manufacturer,_width:') . ' 150x150', 'files/images/manufacturers/de-default-medium_default.jpg'),
                $this->imageRow(__('Default_image_for_blog_post,_width:') . ' 150x113', 'files/images/blog_posts/no-home-default.jpg'),
            ],
            Configuration::GROUP_SYSTEM => $this->getSystemRows(),
        ];

        if (Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED')) {
            $rows[Configuration::GROUP_SELF_SERVICE] = [
                $this->boolRow(__('Automatic logout on desktop computers'), 'app.selfServiceModeAutoLogoutDesktopEnabled'),
                $this->boolRow(__('Show only stock products'), 'app.selfServiceModeShowOnlyStockProducts'),
                $this->boolRow(__('Validation of the amount is enabled'), 'app.selfServiceIsAmountValidationEnabled'),
                $this->boolRow(__('Easy mode is enabled'), 'app.selfServiceEasyModeEnabled'),
                $this->boolRow(__('Generate invoice automatically'), 'app.selfServiceModeAutoGenerateInvoice'),
                $this->row(__('Login customers'), 'app.selfServiceLoginCustomers', join(' / ', array_map(
                    static fn (array $customer): string => $customer['label'] . ' (' . $customer['customerId'] . ')',
                    Configure::read('app.selfServiceLoginCustomers'),
                ))),
                $this->row(__('Payment types'), 'app.selfServicePaymentTypes', join(' / ', array_map(
                    static fn (array $paymentType): string => $paymentType['payment_type'],
                    Configure::read('app.selfServicePaymentTypes'),
                ))),
            ];
        }

        return $rows;
    }

    /**
     * @return array{label: string, key: string, value: string}
     */
    private function row(string $label, string $key, string $value): array
    {
        return [
            'label' => $label,
            'key' => $key,
            'value' => $value,
        ];
    }

    /**
     * @return array{label: string, key: string, value: string}
     */
    private function boolRow(string $label, string $key): array
    {
        return $this->row($label, $key, Configure::read($key) ? __('yes') : __('no'));
    }

    /**
     * @return array{label: string, key: string, value: string}
     */
    private function dateRow(string $label, string $key): array
    {
        $value = date(Configure::read('app.timeHelper')->getI18Format('DateShortAlt'), strtotime((string) Configure::read($key)));
        return $this->row($label, $key, $value);
    }

    /**
     * @return array{label: string, key: string, value: string}
     */
    private function imageRow(string $label, string $path): array
    {
        $url = Configure::read('App.fullBaseUrl') . '/' . $path;
        return $this->row($label . '<br /><div class="small">' . h($url) . '</div>', '', '<img src="/' . h($path) . '" />');
    }

    private function getOrderStates(): string
    {
        $result = [];
        foreach (Configure::read('app.orderStates') as $key => $value) {
            $result[] = $value . ' (' . $key . ')';
        }
        return join('<br />', $result);
    }

    private function getDefaultTax(): string
    {
        $taxesTable = TableRegistry::getTableLocator()->get('Taxes');
        $defaultTax = $taxesTable->find('all', conditions: [
            'Taxes.id_tax' => Configure::read('app.defaultTaxId'),
        ])->first();
        if ($defaultTax === null) {
            return '';
        }
        return Configure::read('app.numberHelper')->formatAsPercent($defaultTax->rate) . ' - ' . ($defaultTax->active ? __('activated_admin') : __('deactivated_admin'));
    }

    private function getExtraBillingDayForManufacturers(): string
    {
        $value = (string) Configure::read('app.extraBillingDayForManufacturers');
        if ($value == '') {
            return '';
        }
        $date = DateTime::createFromFormat('m-d', $value);
        if ($date === false) {
            return '';
        }
        return $date->format('d') . '. ' . Configure::read('app.timeHelper')->getMonthName((int) $date->format('m'));
    }

    /**
     * @return list<array{label: string, key: string, value: string}>
     */
    private function getSystemRows(): array
    {
        $configurationsTable = TableRegistry::getTableLocator()->get('Configurations');
        $rows = [
            $this->row(__('Time zone'), 'App.defaultTimezone', (string) Configure::read('App.defaultTimezone')),
            $this->row(__('Version_FoodCoopShop'), '', $configurationsTable->getVersion() . ' (<a href="/admin/configurations/changelog">' . __('Changelog') . '</a>)'),
        ];

        try {
            $query = 'SELECT migration_name, version FROM cake_migrations WHERE start_time IS NOT NULL AND plugin IS NULL ORDER by version DESC LIMIT 1;';
            $lastMigration = $configurationsTable->getConnection()->execute($query)->fetchAll();
            if (!empty($lastMigration)) {
                $rows[] = $this->row(__('Last_executed_migration'), '', $lastMigration[0][0] . ' ' . $lastMigration[0][1]);
            }
        } catch (\PDOException $e) {
        }

        $fullBaseUrl = h((string) Configure::read('App.fullBaseUrl'));
        $rows[] = $this->row(__('PHP version'), '', PHP_VERSION);
        $rows[] = $this->row(__('Base URL'), 'App.fullBaseUrl', '<a target="_blank" href="' . $fullBaseUrl . '">' . $fullBaseUrl . '</a>');
        $rows[] = $this->boolRow(__('Errors are sent by email'), 'app.emailErrorLoggingEnabled');
        $rows[] = $this->boolRow(__('Admins can see the statistics'), 'app.showStatisticsForAdmins');

        return $rows;
    }

}
