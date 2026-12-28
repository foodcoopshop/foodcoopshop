<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 2.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use App\Test\TestCase\OrderDetailsControllerTestCase;
use Cake\Core\Configure;
use Cake\TestSuite\TestEmailTransport;
use App\Model\Entity\OrderDetail;

class OrderDetailsControllerEditPickupDayTest extends OrderDetailsControllerTestCase
{

    public function testEditPickupDayAsSuperadminNoOrderDetailIds(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->editPickupDayOfOrderDetails([], '2018-01-01', 'asdf', true, true);
        $this->assertRegExpWithUnquotedString('error - no order detail id passed', $response->msg);
        $this->assertJsonError();
    }

    public function testEditPickupDayAsSuperadminWrongOrderDetailIds(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->editPickupDayOfOrderDetails([200,40], '2018-01-01', 'asdf', true, true);
        $this->assertRegExpWithUnquotedString('error - order details wrong', $response->msg);
        $this->assertJsonError();
    }

    public function testEditPickupDayAsSuperadminOk(): void
    {
        $this->loginAsSuperadmin();
        $reason = 'this is the reason';
        $orderDetailIds = [$this->orderDetailIdA, $this->orderDetailIdB];
        $newPickupDay = '2018-09-07';
        $this->editPickupDayOfOrderDetails($orderDetailIds, $newPickupDay, $reason, true, true);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailContainsHtmlAt(0, $reason);
        $this->assertMailContainsHtmlAt(0, 'Neuer Abholtag : <b>Freitag, 07.09.2018</b>');
        $this->assertMailContainsHtmlAt(0, 'Alter Abholtag: Freitag, 02.02.2018');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailSuperadmin'));
        $this->assertMailSubjectContainsAt(0, 'Der Abholtag deiner Bestellung wurde geändert auf: Freitag, 07.09.2018');
        $this->assertChangedOrderDetails($orderDetailIds, $newPickupDay, OrderDetail::STATE_OPEN);
    }

    public function testEditPickupDayAsSuperadminOkIsSubscribeNewsletterLinkAddedToMail(): void
    {
        $this->changeConfiguration('FCS_NEWSLETTER_ENABLED', 1);
        $this->changeCustomer(Configure::read('test.superadminId'), 'newsletter_enabled', 0);
        $this->loginAsSuperadmin();
        $orderDetailIds = [$this->orderDetailIdA, $this->orderDetailIdB];
        $newPickupDay = '2018-09-07';
        $reason = 'this is the reason';
        $this->editPickupDayOfOrderDetails($orderDetailIds, $newPickupDay, $reason, true, true);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailContainsAt(0, 'Du kannst unseren Newsletter <a href="' . Configure::read('App.fullBaseUrl') . '/admin/customers/profile">im Admin-Bereich unter "Meine Daten"</a> abonnieren.');
        $this->assertChangedOrderDetails($orderDetailIds, $newPickupDay, OrderDetail::STATE_OPEN);
    }

    public function testEditPickupDayAsSuperadminWithoutEmailsOk(): void
    {
        $this->loginAsSuperadmin();
        $reason = 'this is the reason';
        $orderDetailIds = [$this->orderDetailIdA, $this->orderDetailIdB];
        $newPickupDay = '2018-09-07';
        $this->editPickupDayOfOrderDetails($orderDetailIds, $newPickupDay, $reason, false, true);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailCount(0);
        $this->assertChangedOrderDetails($orderDetailIds, $newPickupDay, OrderDetail::STATE_OPEN);
    }

    public function testEditPickupDayAsSuperadminWithoutResetOrderState(): void
    {
        $this->loginAsSuperadmin();
        $reason = '';
        $orderDetailIds = [$this->orderDetailIdA, $this->orderDetailIdB];
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');

        foreach($orderDetailIds as $orderDetailId) {
            $orderDetailsTable->save(
                $orderDetailsTable->patchEntity(
                    $orderDetailsTable->get($orderDetailId),
                    [
                        'order_state' => OrderDetail::STATE_ORDER_LIST_SENT_TO_MANUFACTURER,
                    ]
                )
            );
        }
        $newPickupDay = '2018-09-07';
        $this->editPickupDayOfOrderDetails($orderDetailIds, $newPickupDay, $reason, false, false);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailCount(0);
        $this->assertChangedOrderDetails($orderDetailIds, $newPickupDay, OrderDetail::STATE_ORDER_LIST_SENT_TO_MANUFACTURER);
    }

    public function testEditPickupDayAsSuperadminNoReasonEmailsOk(): void
    {
        $this->loginAsSuperadmin();
        $reason = '';
        $this->editPickupDayOfOrderDetails([$this->orderDetailIdA, $this->orderDetailIdB], '2018-09-07', $reason, true, true);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailCount(1);
        $email = TestEmailTransport::getMessages()[0];
        $this->assertDoesNotMatchRegularExpressionWithUnquotedString('Warum wurde der Abholtag geändert?', $email->getBodyHtml());
    }

    public function testEditPickupDayReasonIsSanitized(): void
    {
        $this->loginAsSuperadmin();
        $orderDetailIds = [$this->orderDetailIdA, $this->orderDetailIdB];
        $reasons = [
            '<b onclick="alert(1)">bold</b> <img src=x onerror=alert(1)><script>alert(1)</script>text' => '<b>bold</b> text',
            '&lt;img src=x onerror=alert(1)&gt; text' => '&lt;img src=x onerror=alert(1)&gt; text',
        ];
        $i = 0;
        foreach ($reasons as $reason => $expectedReason) {
            $this->editPickupDayOfOrderDetails($orderDetailIds, '2018-09-07', $reason, true, false);
            $this->assertJsonOk();
            $this->runAndAssertQueue();
            $this->assertMailContainsHtmlAt($i, '<b>"' . $expectedReason . '"</b>');
            $actionLogs = $this->getTableLocator()->get('ActionLogs')->find()
                ->where(['type' => 'order_detail_pickup_day_changed'])
                ->orderByAsc('id')
                ->all()
                ->toList();
            $this->assertStringContainsString('<b>"' . $expectedReason . '"</b>', $actionLogs[$i]->text);
            $i++;
        }
    }

    /**
     * @param array<int|string> $orderDetailIds
     */
    private function editPickupDayOfOrderDetails(array $orderDetailIds, string $pickupDay, string $reason, bool $sendEmail, bool $resetOrderState): ?object
    {
        $this->ajaxPost(
            '/admin/order-details/ajaxEditPickupDay/',
            [
                'orderDetailIds' => $orderDetailIds,
                'pickupDay' => $pickupDay,
                'editPickupDayReason' => $reason,
                'sendEmail' => $sendEmail,
                'resetOrderState' => $resetOrderState,
            ]
        );
        return $this->getJsonDecodedResponse();
    }

    /**
     * @param array<int|string> $orderDetailIds
     */
    private function assertChangedOrderDetails(array $orderDetailIds, string $newPickupDay, int $orderState): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetails = $orderDetailsTable->find()->where([
            'OrderDetails.id_order_detail IN' => $orderDetailIds,
        ]
        )->toArray();
        foreach($orderDetails as $orderDetail) {
            $this->assertEquals($newPickupDay, $orderDetail->pickup_day->i18nFormat(Configure::read('DateFormat.Database')));
            $this->assertEquals($orderState, $orderDetail->order_state);
        }
    }

}