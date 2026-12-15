<?php
declare(strict_types=1);

use App\Model\Entity\Configuration;
use Migrations\BaseMigration;

/**
 * Settings are grouped by topic on the settings page (see Configuration::GROUP_MAP).
 * The position is now the order within a group.
 */
class AddGroupIdToConfigurations extends BaseMigration
{

    /**
     * name => [group_id, position]
     */
    private const GROUPS_AND_POSITIONS = [
        'FCS_APP_NAME' => [Configuration::GROUP_FOODCOOP, 10],
        'FCS_APP_ADDRESS' => [Configuration::GROUP_FOODCOOP, 20],
        'FCS_APP_ADDITIONAL_DATA' => [Configuration::GROUP_FOODCOOP, 30],
        'FCS_PLATFORM_OWNER' => [Configuration::GROUP_FOODCOOP, 40],
        'FCS_APP_EMAIL' => [Configuration::GROUP_FOODCOOP, 50],
        'FCS_BACKUP_EMAIL_ADDRESS_BCC' => [Configuration::GROUP_FOODCOOP, 60],
        'FCS_PICKUP_DAY_EXCEPTIONS' => [Configuration::GROUP_PICKUP_DAY, 10],
        'FCS_NO_DELIVERY_DAYS_GLOBAL' => [Configuration::GROUP_PICKUP_DAY, 20],
        'FCS_DELIVERY_DETAILS_FOR_MANUFACTURERS' => [Configuration::GROUP_PICKUP_DAY, 30],
        'FCS_ALLOW_ORDERS_FOR_DELIVERY_RHYTHM_ONE_OR_TWO_WEEKS_ONLY_IN_WEEK_BEFORE_DELIVERY' => [Configuration::GROUP_PICKUP_DAY, 40],
        'FCS_WEEKLY_PICKUP_DAY' => [Configuration::GROUP_PICKUP_DAY, 50],
        'FCS_DEFAULT_SEND_ORDER_LISTS_DAY_DELTA' => [Configuration::GROUP_PICKUP_DAY, 60],
        'FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY' => [Configuration::GROUP_PICKUP_DAY, 70],
        'FCS_ORDER_COMMENT_ENABLED' => [Configuration::GROUP_ORDERS, 10],
        'FCS_ORDER_POSSIBLE_FOR_STOCK_PRODUCTS_IN_ORDERS_WITH_DELIVERY_RHYTHM' => [Configuration::GROUP_ORDERS, 20],
        'FCS_SHOW_NON_STOCK_PRODUCTS_IN_INSTANT_ORDERS' => [Configuration::GROUP_ORDERS, 30],
        'FCS_PRODUCT_AVAILABILITY_LOW' => [Configuration::GROUP_PRODUCTS, 10],
        'FCS_DAYS_SHOW_PRODUCT_AS_NEW' => [Configuration::GROUP_PRODUCTS, 20],
        'FCS_SHOW_PRODUCTS_FOR_GUESTS' => [Configuration::GROUP_PRODUCTS, 30],
        'FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS' => [Configuration::GROUP_PRODUCTS, 40],
        'FCS_SHOW_ONLY_PRODUCTS_FOR_NEXT_WEEK_FILTER_ENABLED' => [Configuration::GROUP_PRODUCTS, 50],
        'FCS_SAVE_STORAGE_LOCATION_FOR_PRODUCTS' => [Configuration::GROUP_PRODUCTS, 60],
        'FCS_FEEDBACK_TO_PRODUCTS_ENABLED' => [Configuration::GROUP_PRODUCTS, 70],
        'FCS_PURCHASE_PRICE_ENABLED' => [Configuration::GROUP_PRODUCTS, 80],
        'FCS_CASHLESS_PAYMENT_ADD_TYPE' => [Configuration::GROUP_PAYMENTS, 10],
        'FCS_MINIMAL_CREDIT_BALANCE' => [Configuration::GROUP_PAYMENTS, 20],
        'FCS_CHECK_CREDIT_BALANCE_LIMIT' => [Configuration::GROUP_PAYMENTS, 30],
        'FCS_BANK_ACCOUNT_DATA' => [Configuration::GROUP_PAYMENTS, 40],
        'FCS_BANK_ACCOUNT_HOLDER' => [Configuration::GROUP_PAYMENTS, 50],
        'FCS_BANK_ACCOUNT_IBAN' => [Configuration::GROUP_PAYMENTS, 60],
        'FCS_BANK_ACCOUNT_BIC' => [Configuration::GROUP_PAYMENTS, 70],
        'FCS_ACCOUNTING_EMAIL' => [Configuration::GROUP_INVOICES, 10],
        'FCS_SEND_INVOICES_TO_CUSTOMERS' => [Configuration::GROUP_INVOICES, 20],
        'FCS_INVOICE_HEADER_TEXT' => [Configuration::GROUP_INVOICES, 30],
        'FCS_INVOICE_NUMBER_PREFIX' => [Configuration::GROUP_INVOICES, 40],
        'FCS_TAX_BASED_ON_NET_INVOICE_SUM' => [Configuration::GROUP_INVOICES, 50],
        'FCS_DEPOSIT_TAX_RATE' => [Configuration::GROUP_INVOICES, 60],
        'FCS_INCLUDE_STOCK_PRODUCTS_IN_INVOICES' => [Configuration::GROUP_INVOICES, 70],
        'FCS_HELLO_CASH_API_ENABLED' => [Configuration::GROUP_INVOICES, 80],
        'FCS_DEFAULT_NEW_MEMBER_ACTIVE' => [Configuration::GROUP_MEMBERS, 10],
        'FCS_REGISTRATION_NOTIFICATION_EMAILS' => [Configuration::GROUP_MEMBERS, 20],
        'FCS_REGISTRATION_INFO_TEXT' => [Configuration::GROUP_MEMBERS, 30],
        'FCS_REGISTRATION_EMAIL_TEXT' => [Configuration::GROUP_MEMBERS, 40],
        'FCS_INFO_CHANNELS' => [Configuration::GROUP_MEMBERS, 50],
        'FCS_MEMBER_TYPES_ENABLED' => [Configuration::GROUP_MEMBERS, 60],
        'FCS_NEWSLETTER_ENABLED' => [Configuration::GROUP_MEMBERS, 70],
        'FCS_MEMBER_FEE_PRODUCTS' => [Configuration::GROUP_MEMBERS, 80],
        'FCS_USER_FEEDBACK_ENABLED' => [Configuration::GROUP_MEMBERS, 90],
        'FCS_USE_VARIABLE_MEMBER_FEE' => [Configuration::GROUP_MEMBERS, 100],
        'FCS_DEFAULT_VARIABLE_MEMBER_FEE_PERCENTAGE' => [Configuration::GROUP_MEMBERS, 110],
        'FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED' => [Configuration::GROUP_SELF_SERVICE, 10],
        'FCS_SELF_SERVICE_MODE_TEST_MODE_ENABLED' => [Configuration::GROUP_SELF_SERVICE, 20],
        'FCS_RIGHT_INFO_BOX_HTML' => [Configuration::GROUP_WEBSITE, 10],
        'FCS_FOOTER_CMS_TEXT' => [Configuration::GROUP_WEBSITE, 20],
        'FCS_FACEBOOK_URL' => [Configuration::GROUP_WEBSITE, 30],
        'FCS_INSTAGRAM_URL' => [Configuration::GROUP_WEBSITE, 40],
        'FCS_SHOW_FOODCOOPSHOP_BACKLINK' => [Configuration::GROUP_WEBSITE, 50],
        'FCS_FONT_HEADER_PROMO_TITLE' => [Configuration::GROUP_WEBSITE, 60],
        'FCS_FONT_BLOCK_HEADING' => [Configuration::GROUP_WEBSITE, 70],
        'FCS_CUSTOM_CSS' => [Configuration::GROUP_WEBSITE, 80],
        'FCS_HOME_TEXT' => [Configuration::GROUP_WEBSITE, 90],
        'FCS_HOME_META_TITLE' => [Configuration::GROUP_WEBSITE, 100],
        'FCS_HOME_META_DESCRIPTION' => [Configuration::GROUP_WEBSITE, 110],
        'FCS_FOODCOOPS_MAP_ENABLED' => [Configuration::GROUP_WEBSITE, 120],
        'FCS_NETWORK_PLUGIN_ENABLED' => [Configuration::GROUP_NETWORK, 10],
        'FCS_CURRENCY_SYMBOL' => [Configuration::GROUP_SYSTEM, 10],
        'FCS_DEFAULT_LOCALE' => [Configuration::GROUP_SYSTEM, 20],
    ];

    public function up(): void
    {
        $this->execute("ALTER TABLE `fcs_configuration` ADD `group_id` INT UNSIGNED NOT NULL DEFAULT '0' AFTER `type`;");
        foreach (self::GROUPS_AND_POSITIONS as $name => [$groupId, $position]) {
            $this->execute("UPDATE `fcs_configuration` SET `group_id` = {$groupId}, `position` = {$position} WHERE `name` = '{$name}';");
        }
    }

}
