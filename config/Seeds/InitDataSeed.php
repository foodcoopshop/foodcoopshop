<?php
declare(strict_types=1);

use Migrations\BaseSeed;

class InitDataSeed extends BaseSeed
{
    public function run(): void
    {

        $query = "
            INSERT INTO `fcs_cronjobs` VALUES
            (1,'BackupDatabase','day',NULL,NULL,'04:00:00',1),
            (2,'CheckCreditBalance','week',NULL,'Friday','22:50:00',1),
            (3,'EmailOrderReminder','week',NULL,'Monday','18:10:00',1),
            (4,'PickupReminder','week',NULL,'Monday','09:10:00',1),
            (5,'SendInvoicesToManufacturers','month',5,NULL,'10:30:00',1),
            (6,'SendOrderLists','day',NULL,NULL,'04:20:00',1),
            (7,'SendInvoicesToCustomers','week',NULL,'Saturday','10:00:00',0),
            (8,'SendDeliveryNotes','month',1,NULL,'18:00:00',0);
        ";
        $this->execute($query);

        $query = "
            INSERT INTO `fcs_configuration` (active, name, value, type, group_id, position) VALUES
            (1,'FCS_PRODUCT_AVAILABILITY_LOW','10','number',40,10),
            (1,'FCS_DAYS_SHOW_PRODUCT_AS_NEW','7','number',40,20),
            (1,'FCS_FOOTER_CMS_TEXT',NULL,'textarea_big',90,20),
            (1,'FCS_FACEBOOK_URL','','text',90,30),
            (1,'FCS_REGISTRATION_EMAIL_TEXT','','textarea_big',70,40),
            (1,'FCS_RIGHT_INFO_BOX_HTML','<h3>Abholzeiten</h3>\r\n\r\n<p>Du kannst jede Woche bis sp&auml;testens Dienstag Mitternacht bestellen und die Produkte am Freitag abholen.</p>\r\n','textarea_big',90,10),
            (1,'FCS_NO_DELIVERY_DAYS_GLOBAL','','multiple_dropdown',20,20),
            (1,'FCS_ACCOUNTING_EMAIL','','text',60,10),
            (1,'FCS_REGISTRATION_INFO_TEXT','Um bei uns zu bestellen musst du Vereinsmitglied sein.','textarea_big',70,30),
            (1,'FCS_SHOW_PRODUCTS_FOR_GUESTS','0','boolean',40,30),
            (1,'FCS_DEFAULT_NEW_MEMBER_ACTIVE','0','boolean',70,10),
            (1,'FCS_MINIMAL_CREDIT_BALANCE','0','number',50,20),
            (1,'FCS_BANK_ACCOUNT_DATA','Guthaben-Konto Testbank / IBAN: AT65 5645 4154 8748 8999 / BIC: ABC87878','text',50,40),
            (1,'FCS_BANK_ACCOUNT_HOLDER','','text',50,50),
            (1,'FCS_BANK_ACCOUNT_IBAN','AT075645415487488999','text',50,60),
            (1,'FCS_BANK_ACCOUNT_BIC','TESTAT2L','text',50,70),
            (1,'FCS_DELIVERY_DETAILS_FOR_MANUFACTURERS',', 15:00 bis 17:00 Uhr','text',20,30),
            (1,'FCS_BACKUP_EMAIL_ADDRESS_BCC','','text',10,60),
            (1,'FCS_SHOW_FOODCOOPSHOP_BACKLINK','1','boolean',90,50),
            (1,'FCS_APP_NAME','','text',10,10),
            (1,'FCS_APP_ADDRESS','','textarea',10,20),
            (1,'FCS_APP_EMAIL','','text',10,50),
            (1,'FCS_PLATFORM_OWNER','','textarea',10,40),
            (1,'FCS_ORDER_COMMENT_ENABLED','1','boolean',30,10),
            (1,'FCS_USE_VARIABLE_MEMBER_FEE','0','readonly',70,100),
            (1,'FCS_DEFAULT_VARIABLE_MEMBER_FEE_PERCENTAGE','0','readonly',70,110),
            (1,'FCS_NETWORK_PLUGIN_ENABLED','0','readonly',100,10),
            (1,'FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS','0','boolean',40,40),
            (1,'FCS_CURRENCY_SYMBOL','€','readonly',110,10),
            (1,'FCS_DEFAULT_LOCALE','de_DE','readonly',110,20),
            (1,'FCS_FOODCOOPS_MAP_ENABLED','1','boolean',90,120),
            (1,'FCS_WEEKLY_PICKUP_DAY','5','readonly',20,50),
            (1,'FCS_DEFAULT_SEND_ORDER_LISTS_DAY_DELTA','2','readonly',20,60),
            (1,'FCS_ORDER_POSSIBLE_FOR_STOCK_PRODUCTS_IN_ORDERS_WITH_DELIVERY_RHYTHM','1','boolean',30,20),
            (1,'FCS_SHOW_NON_STOCK_PRODUCTS_IN_INSTANT_ORDERS','0','boolean',30,30),
            (1,'FCS_INCLUDE_STOCK_PRODUCTS_IN_INVOICES','1','readonly',60,70),
            (1,'FCS_REGISTRATION_NOTIFICATION_EMAILS','','text',70,20),
            (1,'FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED','0','boolean',80,10),
            (1,'FCS_APP_ADDITIONAL_DATA','','textarea',10,30),
            (1,'FCS_SELF_SERVICE_MODE_TEST_MODE_ENABLED','0','boolean',80,20),
            (1,'FCS_CASHLESS_PAYMENT_ADD_TYPE','list-upload','dropdown',50,10),
            (1,'FCS_FEEDBACK_TO_PRODUCTS_ENABLED','0','boolean',40,70),
            (1,'FCS_CUSTOMER_CAN_SELECT_PICKUP_DAY','0','readonly',20,70),
            (1,'FCS_SEND_INVOICES_TO_CUSTOMERS','0','readonly',60,20),
            (1,'FCS_DEPOSIT_TAX_RATE','20,00','readonly',60,60),
            (1,'FCS_INVOICE_HEADER_TEXT','','readonly',60,30),
            (1,'FCS_MEMBER_FEE_PRODUCTS','','multiple_dropdown',70,80),
            (1,'FCS_CHECK_CREDIT_BALANCE_LIMIT','50','number',50,30),
            (1,'FCS_PURCHASE_PRICE_ENABLED','0','readonly',40,80),
            (1,'FCS_HELLO_CASH_API_ENABLED','0','readonly',60,80),
            (1,'FCS_SAVE_STORAGE_LOCATION_FOR_PRODUCTS','1','boolean',40,60),
            (1,'FCS_INSTAGRAM_URL','','text',90,40),
            (1,'FCS_ALLOW_ORDERS_FOR_DELIVERY_RHYTHM_ONE_OR_TWO_WEEKS_ONLY_IN_WEEK_BEFORE_DELIVERY','0','boolean',20,40),
            (1,'FCS_INVOICE_NUMBER_PREFIX','','readonly',60,40),
            (1,'FCS_TAX_BASED_ON_NET_INVOICE_SUM','0','readonly',60,50),
            (1,'FCS_NEWSLETTER_ENABLED','0','boolean',70,70),
            (1,'FCS_USER_FEEDBACK_ENABLED','0','boolean',70,90);
            ";
            // FCS_HOME_TEXT added in Migration AddConfigurationTextForHome
            // FCS_CUSTOM_CSS added in Migration AddConfigurationCustomCss
            // FCS_FONT_HEADER_PROMO_TITLE and FCS_FONT_BLOCK_HEADING added in Migration AddConfigurationFontsForHomeTexts
            // FCS_BLOG_POSTS_ON_PRODUCT_PAGES added in Migration AddConfigurationBlogPostsOnProductPages
        $this->execute($query);

        $query = "
            INSERT INTO `fcs_storage_locations` VALUES
            (1,'Keine Kühlung',10),
            (2,'Kühlschrank',20),
            (3,'Tiefkühler',30);
        ";
        $this->execute($query);

        $query = "
            INSERT INTO `fcs_category` VALUES
            (20,2,'Alle Produkte','',3,4,1,'2016-10-19 21:05:00','2016-10-19 21:05:00');
        ";
        $this->execute($query);

    }
}
