<?php
declare(strict_types=1);

namespace App\Model\Entity;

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
class Configuration extends AppEntity
{

    const CASHLESS_PAYMENT_ADD_TYPE_MANUAL = 'manual';
    const CASHLESS_PAYMENT_ADD_TYPE_LIST_UPLOAD = 'list-upload';

    const BLOG_POSTS_ON_PRODUCT_PAGES_ABOVE = 'above';
    const BLOG_POSTS_ON_PRODUCT_PAGES_BELOW = 'below';
    const BLOG_POSTS_ON_PRODUCT_PAGES_HIDDEN = 'hidden';

    const GROUP_FOODCOOP = 10;
    const GROUP_PICKUP_DAY = 20;
    const GROUP_ORDERS = 30;
    const GROUP_PRODUCTS = 40;
    const GROUP_PAYMENTS = 50;
    const GROUP_INVOICES = 60;
    const GROUP_MEMBERS = 70;
    const GROUP_SELF_SERVICE = 80;
    const GROUP_WEBSITE = 90;
    const GROUP_NETWORK = 100;
    const GROUP_SYSTEM = 110;

    const GROUP_MAP = [
        self::GROUP_FOODCOOP => 'Foodcoop and contact',
        self::GROUP_PICKUP_DAY => 'Pickup day and delivery rhythm',
        self::GROUP_ORDERS => 'Orders',
        self::GROUP_PRODUCTS => 'Products',
        self::GROUP_PAYMENTS => 'Credit and payments',
        self::GROUP_INVOICES => 'Invoices and taxes',
        self::GROUP_MEMBERS => 'Members and registration',
        self::GROUP_SELF_SERVICE => 'Self-service',
        self::GROUP_WEBSITE => 'Website and design',
        self::GROUP_NETWORK => 'Network module',
        self::GROUP_SYSTEM => 'System',
    ];

    /**
     * @return array<int, string>
     */
    public static function getGroupOptions(): array
    {
        $groups = self::GROUP_MAP;
        ksort($groups);
        return array_map(static fn (string $label): string => __($label), $groups);
    }

    protected function _getText(): string
    {
        return __('Configuration_text_' . $this->name);
    }

    protected function _getSubtext(): string
    {

        $subtextKey = 'Configuration_subtext_' . $this->name;

        if (__($subtextKey) == $subtextKey) {
            return '';
        }

        return __($subtextKey);

    }

    protected function _getFulltext(): string
    {
        $subtextIncludingWrapper = '';
        if ($this->subtext != '') {
            $subtextIncludingWrapper = '<br /><div class="small">' . $this->subtext . '</div>';
        }
        return $this->text . $subtextIncludingWrapper;
}

}
