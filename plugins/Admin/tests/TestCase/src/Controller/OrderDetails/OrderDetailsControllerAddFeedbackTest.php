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

class OrderDetailsControllerAddFeedbackTest extends OrderDetailsControllerTestCase
{

    public string $orderDetailFeedback = 'Product tasted <i>great</i>! <b>Thank you</b>!<img src="/test.jpg"></img>';
    public string $sanitizedOrderDetailFeedback = 'Product tasted <i>great</i>! <b>Thank you</b>!<img src="/test.jpg" alt="test.jpg" />';
    public int $orderDetailId = 1;

    public function setUp(): void
    {
        parent::setUp();
        $this->changeConfiguration('FCS_FEEDBACK_TO_PRODUCTS_ENABLED', 1);
    }

    public function testAddFeedbackWithWrongOrderDetailId(): void
    {
        $this->loginAsSuperadmin();
        $this->addFeedbackToOrderDetail(0, '');
        $this->assertResponseCode(500);
        $this->assertResponseContains('orderDetail not found');
        $this->assertJsonError();
    }

    public function testAddFeedbackWithEmptyFeedback(): void
    {
        $this->loginAsSuperadmin();
        $response = $this->addFeedbackToOrderDetail($this->orderDetailId, '');
        $this->assertRegExpWithUnquotedString('Bitte gib dein Feedback ein.', $response->msg);
        $this->assertJsonError();
    }

    public function testAddFeedbackAsSuperadmin(): void
    {
        $this->changeManufacturer(5, 'anonymize_customers', 1);
        $this->loginAsSuperadmin();
        $this->addFeedbackToOrderDetail($this->orderDetailId, $this->orderDetailFeedback);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailCount(1);
        $mailIndex = 0;
        $this->assertMailSentToAt($mailIndex, Configure::read('test.loginEmailVegetableManufacturer'));
        $this->assertMailContainsHtmlAt($mailIndex, $this->sanitizedOrderDetailFeedback);
        $this->assertMailSubjectContainsAt($mailIndex, 'Demo Superadmin hat ein Feedback zum Produkt "Artischocke : Stück" verfasst.');
    }

    public function testAddFeedbackIsSanitized(): void
    {
        $this->loginAsSuperadmin();
        $feedback = '<b onclick="alert(1)">bold</b><br><img src="/test.jpg" onerror="alert(1)">&lt;script&gt;alert(1)&lt;/script&gt;<script>alert(1)</script>';
        $expectedFeedback = '<b>bold</b><br /><img src="/test.jpg" alt="test.jpg" />&lt;script&gt;alert(1)&lt;/script&gt;';
        $this->addFeedbackToOrderDetail($this->orderDetailId, $feedback);
        $this->assertJsonOk();
        $this->runAndAssertQueue();
        $this->assertMailContainsHtmlAt(0, $expectedFeedback);
        $orderDetailFeedback = $this->getTableLocator()->get('OrderDetailFeedbacks')->find()->firstOrFail();
        $this->assertEquals($expectedFeedback, $orderDetailFeedback->text);
        $actionLog = $this->getTableLocator()->get('ActionLogs')->find()->where(['type' => 'order_detail_feedback_added'])->firstOrFail();
        $this->assertStringContainsString('<div class="changed">' . $expectedFeedback . ' </div>', $actionLog->text);
    }

    public function testAddFeedbackAsCustomerForbidden(): void
    {
        $this->loginAsCustomer();
        $this->addFeedbackToOrderDetail($this->orderDetailId, $this->orderDetailFeedback);
        $this->assertAccessDeniedFlashMessage();
    }

    public function testAddFeedbackAsManufacturerForbidden(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->addFeedbackToOrderDetail($this->orderDetailId, $this->orderDetailFeedback);
        $this->assertAccessDeniedFlashMessage();
    }

    public function testAddFeedbackAsCustomerOk(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetailsTable->save(
            $orderDetailsTable->patchEntity(
                $orderDetailsTable->get($this->orderDetailId),
                [
                    'id_customer' => Configure::read('test.customerId')
                ]
            )
        );

        $this->loginAsCustomer();
        $this->addFeedbackToOrderDetail($this->orderDetailId, $this->orderDetailFeedback);
        $this->assertJsonOk();

        $this->runAndAssertQueue();
        $this->assertMailCount(1);
        $mailIndex = 0;
        $this->assertMailSentToAt($mailIndex, Configure::read('test.loginEmailVegetableManufacturer'));
        $this->assertMailContainsHtmlAt($mailIndex, $this->sanitizedOrderDetailFeedback);
        $this->assertMailSubjectContainsAt($mailIndex, 'Demo Mitglied hat ein Feedback zum Produkt "Artischocke : Stück" verfasst.');
    }

    public function testSetElFinderUploadPathAsCustomer(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetailsTable->updateAll(['id_customer' => Configure::read('test.customerId')], ['id_order_detail' => 1]);
        $this->loginAsCustomer();

        $this->ajaxPost('/admin/order-details/ajaxSetElFinderUploadPath/1');
        $this->assertJsonOk();

        $this->ajaxPost('/admin/order-details/ajaxSetElFinderUploadPath/2');
        $this->assertAccessDeniedFlashMessage();
    }

    private function addFeedbackToOrderDetail(int $orderDetailId, string $orderDetailFeedback): ?object
    {
        $this->ajaxPost(
            '/admin/order-details/ajaxAddFeedback/',
            [
                'orderDetailId' => $orderDetailId,
                'orderDetailFeedback' => $orderDetailFeedback,
            ]
        );
        return $this->getJsonDecodedResponse();
    }


}