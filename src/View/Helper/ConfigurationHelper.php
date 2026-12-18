<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Core\Configure;
use Cake\Utility\Hash;
use Cake\View\Helper;
use App\Services\ConfigurationDropdownOptionsService;
use App\Services\PickupDayExceptionService;
use Cake\ORM\TableRegistry;
use App\Model\Entity\Configuration;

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
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class ConfigurationHelper extends Helper
{
    /**
    * @return array<int|string, string|int|array<int, string>>
     */
    public function getConfigurationDropdownOptions(string $name): array
    {
        switch ($name) {
            case 'FCS_SHOW_PRODUCTS_FOR_GUESTS':
            case 'FCS_SHOW_PRODUCT_PRICE_FOR_GUESTS':
            case 'FCS_DEFAULT_NEW_MEMBER_ACTIVE':
            case 'FCS_SHOW_FOODCOOPSHOP_BACKLINK':
            case 'FCS_ORDER_COMMENT_ENABLED':
            case 'FCS_FOODCOOPS_MAP_ENABLED':
            case 'FCS_ORDER_POSSIBLE_FOR_STOCK_PRODUCTS_IN_ORDERS_WITH_DELIVERY_RHYTHM':
            case 'FCS_SHOW_NON_STOCK_PRODUCTS_IN_INSTANT_ORDERS':
            case 'FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED':
            case 'FCS_SELF_SERVICE_MODE_TEST_MODE_ENABLED':
            case 'FCS_FEEDBACK_TO_PRODUCTS_ENABLED':
            case 'FCS_SAVE_STORAGE_LOCATION_FOR_PRODUCTS':
            case 'FCS_ALLOW_ORDERS_FOR_DELIVERY_RHYTHM_ONE_OR_TWO_WEEKS_ONLY_IN_WEEK_BEFORE_DELIVERY':
            case 'FCS_NEWSLETTER_ENABLED':
            case 'FCS_MEMBER_TYPES_ENABLED':
            case 'FCS_USER_FEEDBACK_ENABLED':
            case 'FCS_SHOW_ONLY_PRODUCTS_FOR_NEXT_WEEK_FILTER_ENABLED':
                return Configure::read('app.htmlHelper')->getYesNoArray();
            case 'FCS_LOCALE':
                return Configure::read('app.implementedLocales');
            case 'FCS_NO_DELIVERY_DAYS_GLOBAL':
            case 'FCS_MEMBER_FEE_PRODUCTS':
            case 'FCS_INFO_CHANNELS':
                return (new ConfigurationDropdownOptionsService())->getMultipleDropdownOptions($name);
            case 'FCS_CASHLESS_PAYMENT_ADD_TYPE':
                return $this->getCashlessPaymentAddTypeOptions();
            case 'FCS_BLOG_POSTS_ON_PRODUCT_PAGES':
                return $this->getBlogPostsOnProductPagesOptions();
            case 'FCS_FONT_HEADER_PROMO_TITLE':
            case 'FCS_FONT_BLOCK_HEADING':
                return $this->getFontDropdownOptions();
        }

        return [];
    }

    public function isCashlessPaymentTypeManual(): bool
    {
        return Configure::read('appDb.FCS_CASHLESS_PAYMENT_ADD_TYPE') == Configuration::CASHLESS_PAYMENT_ADD_TYPE_MANUAL;
    }

    /**
     * @return array<string, string>
     */
    public function getCashlessPaymentAddTypeOptions(): array
    {
        return [
            Configuration::CASHLESS_PAYMENT_ADD_TYPE_MANUAL => __('Customer_adds_payment_manually'),
            Configuration::CASHLESS_PAYMENT_ADD_TYPE_LIST_UPLOAD => __('Payment_is_added_by_uploading_a_list'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getBlogPostsOnProductPagesOptions(): array
    {
        return [
            Configuration::BLOG_POSTS_ON_PRODUCT_PAGES_ABOVE => __('Above the products'),
            Configuration::BLOG_POSTS_ON_PRODUCT_PAGES_BELOW => __('Below the products'),
            Configuration::BLOG_POSTS_ON_PRODUCT_PAGES_HIDDEN => __('Do not show'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getFontDropdownOptions(): array
    {
        return [
            'amatic-sc' => 'Amatic SC',
            'courgette' => 'Courgette',
            'fuzzy-bubbles' => 'Fuzzy Bubbles',
            'open-sans' => 'Open Sans',
            'shadows-into-light-two' => 'Shadows Into Light Two',
        ];
    }

    public function getDisplayValue(Configuration $configuration): string
    {
        $isFontConfig = in_array($configuration->name, ['FCS_FONT_HEADER_PROMO_TITLE', 'FCS_FONT_BLOCK_HEADING']);
        return match($configuration->type) {
            'number', 'text', 'textarea', 'textarea_big' => (string) $configuration->value,
            'textarea_css' => !empty(trim((string) $configuration->value)) ? __('Custom CSS is available.') : __('No custom CSS available.'),
            'dropdown' => $isFontConfig
                ? $this->getFontPreview($configuration->name, $configuration->value)
                : $this->getConfigurationDropdownOption($configuration->name, $configuration->value),
            'multiple_dropdown' => $this->getConfigurationMultipleDropdownOptions($configuration->name, (string) $configuration->value),
            'boolean' => (bool) $configuration->value ? __('yes') : __('no'),
            'json' => $this->getPickupDayExceptionsAsString((string) $configuration->value),
            default => '',
        };
    }

    public function getConfigurationDropdownOption(string $name, string $value): string
    {
        return self::getConfigurationDropdownOptions($name)[$value];
    }

    public function getFontPreview(string $name, string $value): string
    {
        $label = h(self::getConfigurationDropdownOption($name, $value));
        $previewClass = 'font-' . h($value);
        $previewText = h(__('All human beings are born free and equal in dignity and rights.'));
        return $label . '<p class="' . $previewClass . '" style="margin-top:5px;margin-bottom:5px;font-size:1.3em">' . $previewText . '</p>';
    }

    public function getPickupDayExceptionsAsString(string $value): string
    {
        $timeHelper = Configure::read('app.timeHelper');
        $result = [];
        foreach((new PickupDayExceptionService())->decode($value) as $exception) {
            $result[] = __('{0}_moved_to_{1}_order_possible_until_{2}', [
                $timeHelper->getDateFormattedWithWeekday(strtotime($exception['original_pickup_day'])),
                '<b>' . $timeHelper->getDateFormattedWithWeekday(strtotime($exception['pickup_day'])) . '</b>',
                $timeHelper->getDateFormattedWithWeekday(strtotime($exception['order_possible_until'])),
            ]);
        }
        return empty($result) ? __('No_pickup_day_exceptions') : implode('<br />', $result);
    }

    public function getConfigurationMultipleDropdownOptions(string $name, string $value): string
    {
        switch($name) {
            case 'FCS_INFO_CHANNELS':
                $options = $this->getConfigurationDropdownOptions($name);
                $selected = array_intersect_key($options, array_flip(explode(',', $value)));
                return $selected === [] ? __('None') : implode(', ', $selected);
            case 'FCS_NO_DELIVERY_DAYS_GLOBAL':
                $formattedAndCleanedDeliveryDays = Configure::read('app.htmlHelper')->getFormattedAndCleanedDeliveryDays($value);
                return join(', ', $formattedAndCleanedDeliveryDays);
            case 'FCS_MEMBER_FEE_PRODUCTS':
                $value = explode(',', $value);
                $productsTable = TableRegistry::getTableLocator()->get('Products');
                $products = $productsTable->find('all',
                    conditions: [
                        'Products.id_product IN' => $value,
                    ]
                )->toArray();
                return join(', ', Hash::extract($products, '{n}.name'));
        }
        return '';
    }
}
