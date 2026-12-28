<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\View;
use Cake\View\Helper;
use Cake\Core\Configure;
use App\Model\Entity\Customer;
use Authentication\IdentityInterface;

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
class MenuHelper extends Helper
{

    /**
     * @param View $View
     */
    public function __construct(View $View, array $config = [])
    {
        $this->helpers[] = 'MyHtml';
        parent::__construct($View, $config);
    }

    /**
     * @param array<string, mixed> $array
     * @param array<string, mixed> $options
     */
    public function render(array $array, array $options): string
    {
        $tmpMenu = '<ul id="'.$options['id'].'" class="'.$options['class'].'">';
        if (!empty($options['header'])) {
            $tmpMenu .= '<li class="header">'.$options['header'].'</li>';
        }
        foreach ($array as $index => $item) {
            $tmpMenu .= $this->buildMenuItem($item);
        }
        if (!empty($options['footer'])) {
            $tmpMenu .= '<li class="footer">'.$options['footer'].'</li>';
        }
        $tmpMenu .= '</ul>';
        return $tmpMenu;
    }

    /**
     * @param list<object> $pages
     * @return list<array{name:string, slug:string, children:list<array{name:string, slug:string}>}>
     */
    public function buildPageMenu(array $pages): array
    {

        $menu = [];
        foreach ($pages as $page) {
            $children = [];
            if (!empty($page->children)) {
                foreach ($page->children as $childPage) {
                    if ($childPage->extern_url != '') {
                        $slug = $childPage->extern_url;
                    } else {
                        $slug = Configure::read('app.slugHelper')->getPageDetail($childPage->id_page, $childPage->title);
                    }
                    $children[] = [
                        'name' => $childPage->title,
                        'slug' => $slug
                    ];
                }
            }
            if ($page->extern_url != '') {
                $slug = $page->extern_url;
            } else {
                $slug = Configure::read('app.slugHelper')->getPageDetail($page->id_page, $page->title);
            }
            $menu[] = [
                'name' => $page->title,
                'slug' => $slug,
                'children' => $children
            ];
        }
        return $menu;
    }

    /**
     * @param array{name:string, slug:string, options:array<string, mixed>|null, children:list<array{name:string, slug:string, options?:array<string, mixed>, children?:list<array{name:string, slug:string}>}>|null} $item
     */
    private function buildMenuItem(array $item): string
    {

        $liClass = [];
        $liClass = $item['options']['class'] ?? [];
        if (!empty($item['children'])) {
            $liClass[] = 'has-children';
            $liClass[] = 'has-icon';
        }
        $tmpMenuItem = '<li' . (!empty($liClass) ? ' class="' . join(' ', $liClass).'"' : '').'>';

        if (!empty($item['options']['content'])) {
                $tmpMenuItem .= $item['options']['content'];
            } else {
                $tmpMenuItem .= $this->renderMenuElement(
                    $item['slug'],
                    $item['name'],
                    $item['options']['style'] ?? '',
                    $item['options']['class'] ?? [],
                    $item['options']['fa-icon'] ?? '',
                    $item['options']['data-element-selector'] ?? '',
                );
            }

            if (!empty($item['children'])) {
                $tmpMenuItem .= '<ul>';
                foreach ($item['children'] as $index => $child) {
                    $tmpMenuItem .= $this->buildMenuItem($child);
                }
                $tmpMenuItem .= '</ul>';
            }

        $tmpMenuItem .= '</li>';

        return $tmpMenuItem;
    }

    /**
     * @param list<string> $class
     */
    private function renderMenuElement(string $slug, string $name, string $style = '', array $class = [], string $fontAwesomeIconClass = '', string $dataElementSelector = '', string $content = ''): string
    {

        if ($style != '') {
            $style = ' style="'.$style.'"';
        }
        if ($slug != '/' && preg_match('`' . preg_quote($slug, '`') . '`', $_SERVER['REQUEST_URI'])) {
            $applyActiveClass = true;

            // START hack: sometimes two menu items are selected, because of same url
            if ((   $name == __('Members')  && preg_match('/(profile|changePassword|twoFactorAuth|credit_balance_sum)/',$_SERVER['REQUEST_URI']))
                || ($name == __('News') && preg_match('/'.__('route_manufacturer_list').'/', $_SERVER['REQUEST_URI']))
                || ($name == __('Activities') && preg_match('/order_detail_cancelled|payment_deposit_customer_added/', $_SERVER['REQUEST_URI']))) {
                     $applyActiveClass = false;
            }

            if ($applyActiveClass) {
                $class[] = 'active';
            }
        }

        if ($slug == $_SERVER['REQUEST_URI']) {
            $class[] = 'active';
        }

        if ($fontAwesomeIconClass != '') {
            $class[] = 'has-icon';
        }

        $fontAwesomeIconString = '<i class="fas ' . $fontAwesomeIconClass . '"></i>';

        if (preg_match('/far /', $fontAwesomeIconClass)) {
            $fontAwesomeIconString = str_replace('fas ', 'far ', $fontAwesomeIconString);
        }

        $labelString = $name !== '' ? '<span class="menu-item-label">' . $name . '</span>' : '';

        $naviElement = $this->MyHtml->link(
            $fontAwesomeIconString . $labelString,
            $slug,
            [
                'class' => $class,
                'escape' => false,
                'title' => h(strip_tags($name)),
                'style' => $style !== '' ? $style : null,
                'data-element-selector' => $dataElementSelector !== '' ? $dataElementSelector : null,
            ],
        );

        return $naviElement;
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}|array{}
     */
    public function getAuthMenuElement(?IdentityInterface $identity): array
    {
        $menuElement = [];
        if ($identity !== null) {
            $userName = $identity->getAbbreviatedUserName();
            if ($identity->isManufacturer()) {
                $userName = $identity->getManufacturerName();
            }
            if ($this->getView()->getPlugin() != '') {
                $menuElement = ['slug' => 'javascript:void(0);', 'name' => __('Sign_out') . '<br /><span>'.$userName.'</span>', 'options' => ['fa-icon' => 'fa-fw ok fa-sign-out-alt', 'class' => ['logout-button']]];
            } else {
                $menuElement = ['slug' => 'javascript:void(0);', 'name' => __('Sign_out'), 'options' => ['fa-icon' => 'fa-fw ok fa-sign-out-alt', 'class' => ['logout-button']]];
            }
        } else {
            if ($this->getView()->getPlugin() == '') {
                $menuElement = ['slug' => Configure::read('app.slugHelper')->getLogin(), 'name' => __('Sign_in'), 'options' => ['fa-icon' => 'ok fa-fw fa-user']];
            }
        }
        return $menuElement;
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}|array{}
     */
    public function getPaymentProductMenuElement(): array
    {
        if (Configure::read('app.htmlHelper')->paymentIsCashless()) {
            return [
                'slug' => Configure::read('app.slugHelper')->getMyCreditBalance(),
                'name' => __('Credit'),
                'options' => [
                    'fa-icon' => 'fa-wallet ok',
                ],
            ];
        }
        return [];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}|array{}
     */
    public function getMyFeedbackMenuElement(?IdentityInterface $identity): array
    {
        if (Configure::read('appDb.FCS_USER_FEEDBACK_ENABLED') && $identity !== null) {
            return [
                'slug' => Configure::read('app.slugHelper')->getMyFeedbackForm(),
                'name' => __('Feedback'),
                'options' => [
                    'fa-icon' => 'fa-heart ok',
                ],
            ];
        }
        return [];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getOrderDetailsGroupByCustomerMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getOrderDetailsList().'?groupBy=customer',
            'name' => __('Orders'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-shopping-cart',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getChangedOrderedProductsMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getActionLogsList().'/index/?types[]=order_detail_cancelled&types[]=order_detail_product_price_changed&types[]=order_detail_product_quantity_changed&types[]=order_detail_product_amount_changed&types[]=order_detail_customer_changed',
            'name' => __('Order_adaptions'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-times',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getCustomerProfileMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getCustomerProfile(),
            'name' => __('My_data'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-home',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getActionLogsMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getActionLogsList(),
            'name' => __('Activities'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-eye',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getChangePasswordMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getChangePassword(),
            'name' => __('Change_password'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-key',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getTwoFactorAuthMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getTwoFactorAuthSettings(),
            'name' => __('Two-factor authentication'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-shield-halved',
            ],
        ];
    }

    /**
     * @return array{slug:string,name:string,options?:array<string, mixed>}
     */
    public function getMyInvoicesMenuElement(): array
    {
        return [
            'slug' => Configure::read('app.slugHelper')->getMyInvoices(),
            'name' => __('My_invoices'),
            'options' => [
                'fa-icon' => 'fa-fw ok fa-file-invoice',
            ],
        ];
    }

    /**
     * @return list<array{slug:string,name:string,options?:array<string, mixed>,children?:list<array{name:string,slug:string,options?:array<string, mixed>,children?:list<array{name:string,slug:string}>}>}>
     */
    public function getCustomerMenuElements(Customer|IdentityInterface|null $identity): array
    {

        $menu = [];

        $paymentProductMenuElement = $this->getPaymentProductMenuElement();
        $orderDetailsGroupedByCustomerMenuElement = $this->getOrderDetailsGroupByCustomerMenuElement();
        $changedOrderedProductsMenuElement = $this->getChangedOrderedProductsMenuElement();
        $myFeedbackMenuElement = $this->getMyFeedbackMenuElement($identity);
        $customerProfileMenuElement = $this->getCustomerProfileMenuElement();
        $actionLogsMenuElement = $this->getActionLogsMenuElement();
        $changePasswordMenuElement = $this->getChangePasswordMenuElement();
        $myInvoicesMenuElement = $this->getMyInvoicesMenuElement();

        if (Configure::read('app.isCustomerAllowedToViewOwnOrders')) {
            $orderDetailsGroupedByCustomerMenuElement['children'][] = $changedOrderedProductsMenuElement;
            $menu[] = $orderDetailsGroupedByCustomerMenuElement;
        }
        if (!empty($myFeedbackMenuElement)) {
            $customerProfileMenuElement['children'][] = $myFeedbackMenuElement;
        }
        $menu[] = $customerProfileMenuElement;
        if (! empty($paymentProductMenuElement)) {
            $menu[]= $paymentProductMenuElement;
        }
        if (Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
            $menu[] = $myInvoicesMenuElement;
        }
        $menu[] = $changePasswordMenuElement;
        if ($identity !== null && !$identity->isSelfServiceLoginCustomer()) {
            $menu[] = $this->getTwoFactorAuthMenuElement();
        }
        $menu[] = $actionLogsMenuElement;

        return $menu;

    }

}
