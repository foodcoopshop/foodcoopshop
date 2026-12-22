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
use App\Model\Entity\Customer;
use Cake\ORM\TableRegistry;

?>
<div id="customers-list">
    <?php
    $this->element('addScript', [
        'script' => Configure::read('app.jsNamespace') . ".Datepicker.init('input.datepicker');".
            Configure::read('app.jsNamespace') . ".Admin.init();" .
            Configure::read('app.jsNamespace') . ".ModalCustomerStatusEdit.init();" .
            Configure::read('app.jsNamespace') . ".ModalCustomerGroupEdit.init();" .
            Configure::read('app.jsNamespace') . ".Helper.initTooltip('.customer-details-read-button, .customer-comment-edit-button, .customer-email-button, .feedback-button');" .
            Configure::read('app.jsNamespace') . ".ModalCustomerCommentEdit.init();"
    ]);
    ?>

    <div class="filter-container">
        <?php echo $this->Form->create(null, ['type' => 'get']); ?>
            <?php echo $this->Form->control('active', ['type' => 'select', 'label' => '', 'options' => $this->MyHtml->getActiveStates(), 'default' => isset($active) ? $active : '']); ?>
            <?php
                if (Configure::read('appDb.FCS_MEMBER_FEE_PRODUCTS') != '') {
                    echo $this->Form->control('year', [
                        'type' => 'select',
                        'label' => '',
                        'empty' => __('Member_fee') . ' - ' . __('Show_all_years'),
                        'options' => $years,
                        'default' => $year != '' ? $year : ''
                    ]);
                }
                if (Configure::read('appDb.FCS_NEWSLETTER_ENABLED')) {
                    echo $this->Form->control('newsletter', [
                        'type' => 'select',
                        'label' => '',
                        'empty' => __('Newsletter'),
                        'options' => $this->Html->getYesNoArray(),
                        'default' => $newsletter,
                    ]);
                }
                if (Configure::read('appDb.FCS_MEMBER_TYPES_ENABLED')) {
                    echo $this->Form->control('member_type', [
                        'type' => 'select',
                        'label' => '',
                        'empty' => __('Member type'),
                        'options' => Customer::getMemberTypeOptions(),
                        'default' => $memberType,
                    ]);
                }
                if (Customer::getEnabledInfoChannels() !== []) {
                    echo $this->Form->control('info_channel', [
                        'type' => 'select',
                        'label' => '',
                        'empty' => __('Info channel'),
                        'options' => Customer::getInfoChannelOptions(),
                        'default' => $infoChannel,
                    ]);
                }
            ?>
            <div class="right">
                <?php
                    echo $this->element('customerList/moreDropdown', [
                        'helperLink' => $this->Html->getDocsUrl(__('docs_route_members')),
                    ]);
                ?>
            </div>
        <?php echo $this->Form->end(); ?>
    </div>

<?php

echo '<table class="list">';
echo '<tr class="sort">';
echo $this->element('rowMarker/rowMarkerAll', [
    'enabled' => true
]);
echo '<th>' . $this->Paginator->sort('Customers.id_customer', 'ID') . '</th>';
echo '<th class="stretch">' . $this->Paginator->sort('CustomerNameForOrder', __('Name')) . '</th>';
echo '<th>' . $this->Paginator->sort('Customers.id_default_group', __('Group')) . '</th>';
echo '<th class="center no-wrap">' . $this->Paginator->sort('Customers.email', __('Email')) . '</th>';
echo '<th class="center">' . $this->Paginator->sort('Customers.active', __('Status')) . '</th>';
if (Configure::read('app.htmlHelper')->paymentIsCashless()) {
    echo '<th class="right">' . $this->Paginator->sort('credit_balance',  __('Credit'), ['direction' => 'desc']) . '</th>';
}
if (Configure::read('app.emailOrderReminderEnabled')) {
    echo '<th class="center">' . $this->Paginator->sort('Customers.email_order_reminder_enabled',  __('Order_reminder')) . '</th>';
}
if (Configure::read('app.htmlHelper')->paymentIsCashless()) {
    echo '<th class="center">' . $this->Paginator->sort('Customers.check_credit_reminder_enabled',  __('Check_credit_reminder')) . '</th>';
}
if (Configure::read('appDb.FCS_NEWSLETTER_ENABLED')) {
    echo '<th class="center">' . $this->Paginator->sort('Customers.newsletter_enabled',  __('Newsletter')) . '</th>';
}
if (Customer::getEnabledInfoChannels() !== []) {
    echo '<th class="center">' . $this->Paginator->sort('Customers.info_channel', __('Info channel')) . '</th>';
}
if (Configure::read('appDb.FCS_MEMBER_TYPES_ENABLED')) {
    echo '<th class="center">' . $this->Paginator->sort('Customers.member_type', __('Member type')) . '</th>';
}
if (Configure::read('appDb.FCS_USER_FEEDBACK_ENABLED') && $identity->isSuperadmin()) {
    echo '<th class="center">' . $this->Paginator->sort('Feedbacks.modified',  __('Feedback')) . '</th>';
}
echo '<th>' . $this->Paginator->sort('Customers.date_add',  __('Register_date')) . '</th>';
echo '<th>' . $this->Paginator->sort('last_pickup_day',  __('Last_pickup_day'), ['direction' => 'desc']) . '</th>';
if (Configure::read('appDb.FCS_MEMBER_FEE_PRODUCTS') != '') {
    echo '<th class="right">' . $this->Paginator->sort('member_fee', __('Member_fee')) . '</th>';
}
if (Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
    echo '<th>' . $this->Paginator->sort('Customers.shopping_price', __('Prices')) . '</th>';
}
echo '<th class="center">'.__('Comment_abbreviation').'</th>';
echo '</tr>';

$i = 0;
$sumOrderReminders = 0;
$sumCreditReminders = 0;
$sumNewsletter = 0;
$sumFeedback = 0;
$sumFeedbackNotApproved = 0;
foreach ($customers as $customer) {
    $i ++;

    echo '<tr class="data" data-customer-id="'.$customer->id_customer.'"';
    if (Customer::getEnabledInfoChannels() !== []) {
        echo ' data-mobile="' . h($customer->address_customer->phone_mobile) . '"';
    }
    echo '>';

    echo $this->element('rowMarker/rowMarker', [
        'show' => true
    ]);

    echo '<td>';
    echo $customer->id_customer;
    echo '</td>';

    echo '<td class="name">';

        echo '<div class="td-spanned">';

        $customerName = $this->Html->getNameRespectingIsDeleted($customer);

        if ($identity->isSuperadmin()) {
            echo $this->Html->link(
                '<i class="fas fa-pencil-alt ok"></i>',
                $this->Slug->getCustomerEdit($customer->id_customer),
                [
                    'class' => 'btn btn-outline-light edit-link',
                    'title' => __('Edit'),
                    'escape' => false
                ]
            );
        }
        if ($customer->different_pickup_day_count <= 2) {
            $customerName = '<i class="fas fa-carrot" title="'.__('Newbie_has_{0}_orders.', [
                $customer->different_pickup_day_count,
            ]).'"></i> ' . $customerName;
        }

        if ($lastOrderYear === false) {
            $customerLink = $customerName;
        } else {
            $customerLink = $this->Html->link($customerName, '/admin/order-details?&pickupDay[]='.Configure::read('app.timeHelper')->formatToDateShort($lastOrderYear . '-01-01').'&pickupDay[]=' . Configure::read('app.timeHelper')->formatToDateShort($lastOrderYear . '-12-31') . '&customerId=' . $customer->id_customer . '&sort=OrderDetails.pickup_day&direction=desc', [
                'title' => __('Show_orders_from_{0}', [$this->Html->getNameRespectingIsDeleted($customer)]),
                'escape' => false
            ]);
        }
        echo '<span class="name">' . $customerLink . '</span>';

        echo '<div class="customer-details-wrapper right">';
            $imageSrc = $this->Html->getCustomerImageSrc($customer->id_customer, 'small');
            $imageExists = ! preg_match('/de-default-small_default/', $imageSrc);
            $fontawesomeClass = 'far';
            if ($imageExists) {
                $fontawesomeClass = 'fas';
                $imageSrc = $this->Html->privateImage($imageSrc);
                $customerDetails = '<div style="height:270px;">';
                $customerDetails .= $this->Html->getCustomerAddress($customer);
                $customerDetails .= '<br /><img style="margin-top:10px;" class="no-max-width" height="200" src="'.$imageSrc.'" />';
                $customerDetails .= '</div>';
            } else {
                $customerDetails = $this->Html->getCustomerAddress($customer);
            }
            echo '<i class="'.$fontawesomeClass.' fa-address-card ok fa-lg customer-details-read-button" title="'.h($customerDetails).'"></i>';
        echo '</div>';

        echo '</div>';

    echo '</td>';

    echo '<td>';

    if ($identity->getGroupId() >= $customer->id_default_group) {
        echo '<div class="table-cell-wrapper group">';
        echo $this->Html->link(
            '<i class="fas fa-pencil-alt ok"></i>',
            'javascript:void(0);',
            [
                'class' => 'btn btn-outline-light customer-group-edit-button',
                'title' => __('Change_group'),
                'escape' => false
            ]
        );
        echo '<span>' . $this->Html->getGroupName($customer->id_default_group) . '</span>';
        echo '</div>';
    } else {
        echo $this->Html->getGroupName($customer->id_default_group);
    }
    echo '<span class="group-for-dialog">' . $customer->id_default_group . '</span>';
    echo '</td>';

    echo '<td class="center">';
        $classes = ['far fa-envelope ok fa-lg customer-email-button'];
        $title = h($customer->email);
        if ($customer->activate_email_code != null) {
            $classes[] = 'not-activated';
            $title .= '<br /><br />' . __('This_email_address_is_not_yet_activated_you_can_activate_it_here_{0}.', [
                $this->Slug->getActivateEmailAddress($customer->activate_email_code),
            ]);
        }

        echo '<i class="'.join(' ', $classes).'" data-email="'.h($customer->email).'" title="'.h($title).'"></i>';
    echo '</td>';

    echo '<td class="center">';

    $changeStatusAllowed = $identity->getGroupId() >= $customer->id_default_group;
    if (!$changeStatusAllowed) {
        echo '<i class="fas ' . ($customer->active ? 'fa-check-circle ok' : 'fa-minus-circle not-ok') . '"></i>';
    }

    if ($changeStatusAllowed && $customer->active == 1) {
        echo $this->Html->link(
            '<i class="fas fa-check-circle ok"></i>',
            'javascript:void(0);',
            [
                'class' => 'btn btn-outline-light set-state-to-inactive change-active-state',
                'id' => 'change-active-state-' . $customer->id_customer,
                'title' => __('deactivate'),
                'escape' => false
            ]
        );
    }

    if ($changeStatusAllowed && $customer->active == 0 && is_null($customer->activate_email_code)) {
        echo $this->Html->link(
            '<i class="fas fa-minus-circle not-ok"></i>',
            'javascript:void(0);',
            [
                'class' => 'btn btn-outline-light set-state-to-active change-active-state',
                'id' => 'change-active-state-' . $customer->id_customer,
                'title' => __('activate'),
                'escape' => false
            ]
        );
    }

    echo '</td>';

    if ($this->Html->paymentIsCashless()) {
        $negativeClass = $customer->credit_balance < 0 ? 'negative' : '';
        echo '<td class="right ' . $negativeClass . '">';

        if ($identity->isSuperadmin()) {
            $creditBalanceHtml = '<span class="'.$negativeClass.'">' . $this->Number->formatAsCurrency($customer->credit_balance);
            echo $this->Html->link(
                $creditBalanceHtml,
                $this->Slug->getCreditBalance($customer->id_customer),
                [
                    'class' => 'btn btn-outline-light with-text',
                    'title' => __('Show_credit'),
                    'escape' => false
                ]
            );
        } else {
            if ($customer->credit_balance != 0) {
                echo $this->Number->formatAsCurrency($customer->credit_balance);
            }
        }

        echo '</td>';
    }

    if (Configure::read('app.emailOrderReminderEnabled')) {
        echo '<td align="center">';
        if ($customer->email_order_reminder_enabled) {
            echo '<i class="fas fa-check-circle ok"></i>';
            $sumOrderReminders++;
        }
        echo '</td>';
    }

    if ($this->Html->paymentIsCashless()) {
        echo '<td align="center">';
        if ($customer->check_credit_reminder_enabled) {
            echo '<i class="fas fa-check-circle ok"></i>';
            $sumCreditReminders++;
        }
        echo '</td>';
    }

    if (Configure::read('appDb.FCS_NEWSLETTER_ENABLED')) {
        echo '<td align="center">';
        if ($customer->newsletter_enabled) {
            echo '<i class="fas fa-check-circle ok"></i>';
            $sumNewsletter++;
        }
        echo '</td>';
    }

    if (Customer::getEnabledInfoChannels() !== []) {
        echo '<td class="center">' . h(Customer::CHANNEL_TYPE_MAP[$customer->info_channel] ?? '') . '</td>';
    }
    if (Configure::read('appDb.FCS_MEMBER_TYPES_ENABLED')) {
        echo '<td class="center">' . h(Customer::getMemberTypeOptions()[$customer->member_type ?? 0] ?? '') . '</td>';
    }

    if (Configure::read('appDb.FCS_USER_FEEDBACK_ENABLED') && $identity->isSuperadmin()) {
        echo '<td align="center">';
        if (!empty($customer->feedback)) {
            $feedbacksTable = TableRegistry::getTableLocator()->get('Feedbacks');
            $approved = $feedbacksTable->isApproved($customer->feedback);
            $tooltipContent = __('created') . ': ' . $customer->feedback->created->i18nFormat($this->Time->getI18Format('DateNTimeShort2')) . '<br />';
            $tooltipContent .= __('changed') . ': ' . $customer->feedback->modified->i18nFormat($this->Time->getI18Format('DateNTimeShort2'));
            echo $this->Html->link(
                '<i class="fas fa-heart '.(!$approved ? 'not-ok' : 'ok').'"></i>',
                $this->Slug->getFeedbackForm($customer->id_customer),
                [
                    'class' => 'btn btn-outline-light feedback-button',
                    'escape' => false,
                    'title' => $tooltipContent,
                ],
            );
            $sumFeedback++;
            if (!$approved) {
                $sumFeedbackNotApproved++;
            }
        } else {
            $tooltipContent = __('Create_feedback_for_{0}.', [
                $customer->name_without_manufacturer_check,
            ]);
            echo $this->Html->link(
                '<i class="far fa-heart ok"></i>',
                $this->Slug->getFeedbackForm($customer->id_customer),
                [
                    'class' => 'btn btn-outline-light feedback-button',
                    'escape' => false,
                    'title' => $tooltipContent,
                ],
            );
        }
        echo '</td>';
    }

    echo '<td>';
    echo $customer->date_add->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateShort'));
    echo '</td>';

    echo '<td>';
        if (!empty($customer->last_pickup_day)) {
            echo $customer->last_pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('DateShort'));
        }
    echo '</td>';

    if (Configure::read('appDb.FCS_MEMBER_FEE_PRODUCTS') != '') {
        echo '<td class="right">';
            echo $this->Number->formatAsCurrency($customer->member_fee);
        echo '</td>';
    }

    if (Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
        echo '<td>';
            if ($customer->shopping_price == Customer::PURCHASE_PRICE) {
                echo __('Purchase_price_abbreviation');
            }
            if ($customer->shopping_price == Customer::ZERO_PRICE) {
                echo __('Zero_price_abbreviation');
            }
        echo '</td>';
    }

    echo '<td class="center">';
        $commentText = $customer->address_customer->comment != '' ? $customer->address_customer->comment : __('Add_comment');
        echo $this->Html->link(
            '<i class="fas fa-comment-dots ok"></i>',
            'javascript:void(0);',
            [
                'class' => 'btn btn-outline-light customer-comment-edit-button' . ($customer->address_customer->comment == '' ? ' btn-disabled' : ''),
                'title' => h($commentText),
                'originalTitle' => h($commentText),
                'escape' => false
            ]
        );
    echo '</td>';

    echo '</tr>';
}

echo '<tr>';
echo '<td colspan="6"><b>' . $i . '</b> '.__('{0,plural,=1{record} other{records}}', $i).'</td>';
$colspan = 3;
if ($this->Html->paymentIsCashless()) {
    echo '<td></td>';
}
if (Configure::read('app.emailOrderReminderEnabled')) {
    echo '<td align="center"><b>' . $sumOrderReminders . '</b></td>';
}
if ($this->Html->paymentIsCashless()) {
    echo '<td align="center"><b>' . $sumCreditReminders . '</b></td>';
}
if (Configure::read('appDb.FCS_NEWSLETTER_ENABLED')) {
    echo '<td align="center"><b>' . $sumNewsletter . '</b></td>';
}
if (Configure::read('appDb.FCS_MEMBER_TYPES_ENABLED')) {
    echo '<td></td>';
}
if (Customer::getEnabledInfoChannels() !== []) {
    echo '<td></td>';
}
if (Configure::read('appDb.FCS_USER_FEEDBACK_ENABLED') && $sumFeedback > 0) {
    echo '<td align="center"><b>' . $sumFeedback . ($sumFeedbackNotApproved > 0 ? ' (' . $sumFeedbackNotApproved . ')' : ''). '</b></td>';
} else {
    $colspan++;
}
if (Configure::read('appDb.FCS_MEMBER_FEE_PRODUCTS') != '') {
    $colspan++;
}
if (Configure::read('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS')) {
    $colspan++;
}
echo '<td colspan="'.$colspan.'"></td>';
echo '</tr>';

echo '</table>';

echo '<div class="sc"></div>';

echo '<div class="hide">';
    echo $this->Form->control('selectGroupId', [
        'type' => 'select',
        'label' => '',
        'options' => $this->Html->getAuthDependentGroups($identity->getGroupId())
    ]);
echo '</div>';

?>
    <div class="sc"></div>
</div>
