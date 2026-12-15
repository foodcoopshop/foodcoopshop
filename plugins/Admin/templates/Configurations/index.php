<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use Cake\Core\Configure;
use App\Model\Entity\Configuration;
use App\Services\DeliveryRhythmService;
use App\Services\PickupDayExceptionService;

$this->element('addScript', [
    'script' => Configure::read('app.jsNamespace') . ".Admin.init();"
]);
?>
<div id="configurations">

        <?php
        $this->element('addScript', [
        'script' => "$('table.list').show();
        "
        ]);
    ?>

    <div class="filter-container">
        <h1><?php echo $title_for_layout; ?></h1>
        <div class="right">
            <?php echo $this->element('headerIcons', ['helperLink' => $this->Html->getDocsUrl(__('docs_route_settings'))]); ?>
        </div>
    </div>

    <?php
        echo $this->element('navTabs/configurationNavTabs', [
            'key' => 'configurations',
        ]);
    ?>

    <h2 class="info"><?php echo __('The_following_settings_can_be_changed_in_the_admin_area.'); ?></h2>

    <table class="list no-hover no-clone-last-row no-stretch">

        <tr>
            <th><?php echo __('Setting'); ?></th>
            <th class="center"></th>
            <th><?php echo __('Value'); ?></th>
        </tr>

        <?php
        foreach ($configurations as $configuration) {
            if ($configuration->type == 'readonly') {
                continue;
            }

            if (! Configure::read('app.htmlHelper')->paymentIsCashless() && in_array($configuration->name, [
                'FCS_BANK_ACCOUNT_DATA',
                'FCS_BANK_ACCOUNT_HOLDER',
                'FCS_BANK_ACCOUNT_IBAN',
                'FCS_BANK_ACCOUNT_BIC',
                'FCS_MINIMAL_CREDIT_BALANCE',
                'FCS_CASHLESS_PAYMENT_ADD_TYPE',
                'FCS_CHECK_CREDIT_BALANCE_LIMIT',
            ])) {
                continue;
            }

            if (in_array($configuration->name, ['FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS']) && !Configure::read('appDb.FCS_SHOW_PRODUCTS_FOR_GUESTS')) {
                continue;
            }

            if (! Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED') && $configuration->name == 'FCS_SELF_SERVICE_MODE_TEST_MODE_ENABLED') {
                continue;
            }

            if ($configuration->name == PickupDayExceptionService::CONFIGURATION_NAME && !PickupDayExceptionService::isAvailable()) {
                continue;
            }

            echo '<tr>';

                echo '<td class="first">';
                    echo $configuration->fulltext;
                echo '</td>';

                echo '<td class="center">';
                    echo $this->Html->link(
                        '<i class="fas fa-pencil-alt ok"></i>',
                        $this->Slug->getConfigurationEdit($configuration->name),
                        [
                            'class' => 'btn btn-outline-light',
                            'title' => __('Edit'),
                            'escape' => false
                        ]
                    );
                echo '</td>';

                echo '<td>';

                $isFontConfig = in_array($configuration->name, ['FCS_FONT_HEADER_PROMO_TITLE', 'FCS_FONT_BLOCK_HEADING']);
                echo match($configuration->type) {
                    'number', 'text', 'textarea', 'textarea_big' => $configuration->value,
                    'textarea_css' => !empty(trim($configuration->value)) ? __('Custom CSS is available.') : __('No custom CSS available.'),
                    'dropdown' => $isFontConfig
                        ? $this->Configuration->getFontPreview($configuration->name, $configuration->value)
                        : $this->Configuration->getConfigurationDropdownOption($configuration->name, $configuration->value),
                    'multiple_dropdown' => $this->Configuration->getConfigurationMultipleDropdownOptions($configuration->name, $configuration->value),
                    'boolean' => (bool) $configuration->value ? __('yes') : __('no'),
                    'json' => $this->Configuration->getPickupDayExceptionsAsString($configuration->value),
                    default => '',
                };

                echo '</td>';

            echo '</tr>';
        }
        ?>

        <?php if (Configure::read('appDb.FCS_NETWORK_PLUGIN_ENABLED')) { ?>
            <tr>
                <td class="first">
                    <b><?php echo __('Remote_foodcoops'); ?></b>
                    <br /><div class="small"><?php echo __('Foodcoops_with_which_manufacturers_can_synchronize_their_product_data.'); ?><br /><a target="_blank" href="<?php echo $this->Network->getNetworkPluginDocs(); ?>"><?php echo __('Info_page_for_network_module'); ?></a></div>
                </td>
                <?php if (!Configure::read('appDb.FCS_USE_VARIABLE_MEMBER_FEE')) { ?>
                <td colspan="2" class="sync-domain-list">
                <?php
                    echo $this->Html->link('<i class="fas fa-plus-circle ok"></i>', $this->Network->getSyncDomainAdd(), [
                        'class' => 'btn btn-outline-light',
                        'title' => __('Add_remote_foodcoop'),
                        'escape' => false
                    ]);
                if (!empty($syncDomains)) {
                    echo '<table class="list">';
                    echo '<tr class="sort">';
                    echo '<th class="stretch">'.__('Domain').'</th>';
                    echo '<th>'.__('Active').'</th>';
                    echo '<th></th>';
                    echo '</th>';
                }

                foreach ($syncDomains as $syncDomain) {
                    echo '<tr>';
                    echo '<td>'.$syncDomain->domain.'</td>';
                    echo '<td align="center">';
                    if ($syncDomain->active == 1) {
                        echo '<i class="fas fa-check-circle ok"></i>';
                    } else {
                        echo '<i class="fas fa-minus-circle not-ok"></i>';
                    }
                    echo '</td>';
                    echo '<td>';
                    echo $this->Html->link(
                        '<i class="fas fa-pencil-alt ok"></i>',
                        $this->Network->getSyncDomainEdit($syncDomain->id),
                        [
                            'class' => 'btn btn-outline-light',
                            'title' => __('Edit'),
                            'escape' => false
                        ]
                    );
                    echo '</td>';
                    echo '<tr>';
                }
                if (!empty($syncDomains)) {
                    echo '</table>';
                }
                    ?>
                </td>
                <?php } else { ?>
                <td colspan="2"><p><?php echo __('As_long_as_the_variable_member_fee_is_active_no_remote_foodcoops_can_be_added_for_this_foodcoop.'); ?></p></td>
                <?php } ?>
        </tr>
        <?php } ?>
    </table>

    <br />


    <h2 class="info"><?php echo __('The_following_settings_can_not_be_changed_in_the_admin_area.'); ?></h2>

    <table class="list no-hover">

        <tr>
            <th><?php echo __('Setting'); ?></th>
            <th><?php echo __('Value'); ?></th>
        </tr>

        <?php
        foreach ($configurations as $configuration) {

            if ($configuration->type != 'readonly') {
                continue;
            }

            if (in_array($configuration->name, ['FCS_DEPOSIT_TAX_RATE', 'FCS_INVOICE_HEADER_TEXT']) && !Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
                continue;
            }

            echo '<tr>';

                echo '<td class="first">';
                    echo $configuration->fulltext;
                echo '</td>';

                echo '<td>';
                    echo match($configuration->name) {
                        'FCS_WEEKLY_PICKUP_DAY' => $this->MyTime->getWeekdayName((int) $configuration->value),
                        'FCS_DEFAULT_SEND_ORDER_LISTS_DAY_DELTA' => $configuration->value . ' (' . $this->MyTime->getWeekdayName((new DeliveryRhythmService)->getSendOrderListsWeekday()) . ')',
                        default => $configuration->value,
                    };
                echo '</td>';

            echo '</tr>';
        }
        ?>

        <tr>
            <td><?php echo __('Version_FoodCoopShop'); ?></td>
            <td><?php echo $versionFoodCoopShop; ?> (<?php echo $this->Html->link(__('Changelog'), '/admin/configurations/changelog'); ?>)</td>
        </tr>

        <?php if (!empty($lastMigration)) { ?>
        <tr>
            <td><?php echo __('Last_executed_migration'); ?></td>
            <td><?php echo $lastMigration[0][0] . ' ' . $lastMigration[0][1]; ?></td>
        </tr>
        <?php } ?>

        <tr>
            <td>PHP Version</td>
            <td><?php echo PHP_VERSION; ?></td>
        </tr>

        <tr>
            <td>App.defaultTimezone</td>
            <td><?php echo Configure::read('App.defaultTimezone'); ?></td>
        </tr>

        <tr>
            <td>App.fullBaseUrl</td>
            <td><a target="_blank"href="<?php echo Configure::read('App.fullBaseUrl'); ?>"><?php echo Configure::read('App.fullBaseUrl'); ?></a></td>
        </tr>

        <tr>
            <td>app.emailOrderReminderEnabled</td>
            <td><?php echo Configure::read('app.emailOrderReminderEnabled') ? __('yes') : __('no'); ?></td>
        </tr>

        <?php
        if (Configure::read('appDb.FCS_CASHLESS_PAYMENT_ADD_TYPE') == Configuration::CASHLESS_PAYMENT_ADD_TYPE_LIST_UPLOAD) { ?>
        <tr>
            <td>app.bankNameForCreditSystem</td>
            <td><?php echo Configure::read('app.bankNameForCreditSystem'); ?></td>
        </tr>
        <?php } ?>

        <tr>
            <td>app.paymentMethods</td>
            <td><?php echo join(', ', Configure::read('app.paymentMethods')); ?></td>
        </tr>

        <tr>
            <td>app.orderStates</td>
            <td><?php
                foreach(Configure::read('app.orderStates') as $key => $value) {
                    echo $value . ' (' . $key . ')<br />';
                }
            ?></td>
        </tr>

        <tr>
            <td>app.isDepositEnabled</td>
            <td><?php echo Configure::read('app.isDepositEnabled') ? __('yes') : __('no'); ?></td>
        </tr>

        <?php if ($this->Html->paymentIsCashless()) { ?>
            <tr>
                <td>app.depositPaymentCashlessStartDate</td>
                <td><?php echo date(Configure::read('app.timeHelper')->getI18Format('DateShortAlt'), strtotime(Configure::read('app.depositPaymentCashlessStartDate'))); ?></td>
            </tr>
        <?php } ?>

        <tr>
            <td>app.depositForManufacturersStartDate</td>
            <td><?php echo date(Configure::read('app.timeHelper')->getI18Format('DateShortAlt'), strtotime(Configure::read('app.depositForManufacturersStartDate'))); ?></td>
        </tr>

        <?php if (Configure::read('appDb.FCS_HELLO_CASH_API_ENABLED')) { ?>
            <tr>
                <td>app.helloCashAccountChangedDate</td>
                <td><?php echo date(Configure::read('app.timeHelper')->getI18Format('DateShortAlt'), strtotime(Configure::read('app.helloCashAccountChangedDate'))); ?></td>
            </tr>
        <?php } ?>

        <tr>
            <td>app.customerMainNamePart</td>
            <td><?php echo Configure::read('app.customerMainNamePart'); ?></td>
        </tr>

        <tr>
            <td>app.isCustomerAllowedToModifyOwnOrders</td>
            <td><?php echo Configure::read('app.isCustomerAllowedToModifyOwnOrders') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.isCustomerAllowedToViewOwnOrders</td>
            <td><?php echo Configure::read('app.isCustomerAllowedToViewOwnOrders') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.isZeroTaxEnabled</td>
            <td><?php echo Configure::read('app.isZeroTaxEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.additionalTextForInvoice</td>
            <td><?php echo Configure::read('app.additionalTextForInvoice'); ?></td>
        </tr>

        <tr>
            <td>app.showStatisticsForAdmins</td>
            <td><?php echo Configure::read('app.showStatisticsForAdmins') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.isBlogFeatureEnabled</td>
            <td><?php echo Configure::read('app.isBlogFeatureEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.applyOrdersNotYetBilledCheckOnDeletingCustomers</td>
            <td><?php echo Configure::read('app.applyOrdersNotYetBilledCheckOnDeletingCustomers') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.applyPaymentsOkCheckOnDeletingCustomers</td>
            <td><?php echo Configure::read('app.applyPaymentsOkCheckOnDeletingCustomers') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.isPaidCashForManualCustomerInvoiceGenerationDefaultEnabled</td>
            <td><?php echo Configure::read('app.isPaidCashForManualCustomerInvoiceGenerationDefaultEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.sendEmailWhenOrderDetailQuantityChanged</td>
            <td><?php echo Configure::read('app.sendEmailWhenOrderDetailQuantityChanged') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceModeAutoLogoutDesktopEnabled</td>
            <td><?php echo Configure::read('app.selfServiceModeAutoLogoutDesktopEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceModeShowOnlyStockProducts</td>
            <td><?php echo Configure::read('app.selfServiceModeShowOnlyStockProducts') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceIsAmountValidationEnabled</td>
            <td><?php echo Configure::read('app.selfServiceIsAmountValidationEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceEasyModeEnabled</td>
            <td><?php echo Configure::read('app.selfServiceEasyModeEnabled') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceModeAutoGenerateInvoice</td>
            <td><?php echo Configure::read('app.selfServiceModeAutoGenerateInvoice') ?  __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.selfServiceLoginCustomers</td>
            <td><?php
                $output = array_map(function($selfServiceLoginCustomer) {
                    return $selfServiceLoginCustomer['label'] . ' (' . $selfServiceLoginCustomer['customerId'] . ')';
                }, Configure::read('app.selfServiceLoginCustomers'));
                echo $output ? join(' / ', $output) : '';
            ?></td>
        </tr>

        <tr>
            <td>app.selfServicePaymentTypes</td>
            <td><?php
                $output = array_map(function($selfServicePaymentType) {
                    return $selfServicePaymentType['payment_type'];
                }, Configure::read('app.selfServicePaymentTypes'));
                echo $output ? join(' / ', $output) : '';
            ?></td>
        </tr>

        <tr>
            <td>app.showTaxInOrderConfirmationEmail</td>
            <td><?php echo Configure::read('app.showTaxInOrderConfirmationEmail') ? __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.applyOpenOrderCheckForOrderReminder</td>
            <td><?php echo Configure::read('app.applyOpenOrderCheckForOrderReminder') ? __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.changeOpenOrderDetailPriceOnProductPriceChangeDefaultEnabled</td>
            <td><?php echo Configure::read('app.changeOpenOrderDetailPriceOnProductPriceChangeDefaultEnabled') ? __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.emailErrorLoggingEnabled</td>
            <td><?php echo Configure::read('app.emailErrorLoggingEnabled') ? __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td>app.paypalMeUsername</td>
            <td><?php echo Configure::read('app.paypalMeUsername'); ?></td>
        </tr>

        <tr>
            <td>app.defaultTax</td>
            <td><?php echo $this->Number->formatAsPercent($defaultTax->rate); ?> - <?php echo $defaultTax->active ? __('activated_admin') : __('deactivated_admin'); ?></td>
        </tr>

        <tr>
            <td>app.maxProductAmountForCart</td>
            <td><?php echo $this->Number->formatAsDecimal(Configure::read('app.maxProductAmountForCart'), 0); ?></td>
        </tr>

        <tr>
            <td>app.extraBillingDayForManufacturers</td>
            <td><?php 
                if (Configure::read('app.extraBillingDayForManufacturers') != '') {
                    $date = DateTime::createFromFormat('m-d', Configure::read('app.extraBillingDayForManufacturers'));
                    if ($date !== false) {
                        echo $date->format('d') . '. ' . Configure::read('app.timeHelper')->getMonthName((int)$date->format('m'));
                    }
                }
            ?></td>
        </tr>

        <tr>
            <td>app.confirmNewSuperadminPayments</td>
            <td><?php echo Configure::read('app.confirmNewSuperadminPayments') ? __('yes') : __('no'); ?></td>
        </tr>

        <tr>
            <td><?php echo __('Logo_for_website,_width:'); ?> 260px<br /><?php echo Configure::read('App.fullBaseUrl'); ?>/files/images/<?php echo Configure::read('app.logoFileName'); ?></td>
            <td><img src="/files/images/<?php echo Configure::read('app.logoFileName'); ?>" /></td>
        </tr>

        <tr>
            <td><?php echo __('Logo_for_order_lists_and_invoices,_width:'); ?> 260px<br /><?php echo Configure::read('App.fullBaseUrl'); ?>/files/images/logo-pdf.jpg</td>
            <td><img src="/files/images/logo-pdf.jpg" /></td>
        </tr>

        <tr>
            <td><?php echo __('Default_image_for_product,_width:'); ?> 150x150<br /><?php echo Configure::read('App.fullBaseUrl'); ?>/files/images/products/de-default-home_default.jpg</td>
            <td><img src="/files/images/products/de-default-home_default.jpg" /></td>
        </tr>

        <tr>
            <td><?php echo __('Default_image_for_manufacturer,_width:'); ?> 150x150<br /><?php echo Configure::read('App.fullBaseUrl'); ?>/files/images/manufacturers/de-default-medium_default.jpg</td>
            <td><img src="/files/images/manufacturers/de-default-medium_default.jpg" /></td>
        </tr>

        <tr>
            <td><?php echo __('Default_image_for_blog_post,_width:'); ?> 150x113<br /><?php echo Configure::read('App.fullBaseUrl'); ?>/files/images/blog_posts/no-home-default.jpg</td>
            <td><img src="/files/images/blog_posts/no-home-default.jpg" /></td>
        </tr>

    </table>

</div>
