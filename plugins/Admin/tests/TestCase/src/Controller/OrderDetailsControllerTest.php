<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 3.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use App\Model\Entity\OrderDetail;
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;

class OrderDetailsControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testAccessIndexIsCustomerAllowedToViewOwnOrdersTrue(): void
    {
        Configure::write('app.isCustomerAllowedToViewOwnOrders', true);
        $this->loginAsCustomer();
        $this->get($this->Slug->getOrderDetailsList());
        $this->assertResponseOk();
    }

    public function testAccessIndexIsCustomerAllowedToViewOwnOrdersFalse(): void
    {
        Configure::write('app.isCustomerAllowedToViewOwnOrders', false);
        $this->loginAsCustomer();
        $this->get($this->Slug->getOrderDetailsList());
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditProductsPickedUp(): void
    {
        $this->loginAsSuperadmin();
        $result = $this->editProductsPickedUp([Configure::read('test.superadminId')], '2018-02-02', APP_ON);
        $this->assertEquals(1, $result->result->products_picked_up);
    }

    public function testEditForeignOrderDetailWithAdditionalOwnOrderDetailIdIsForbidden(): void
    {
        $ownOrderDetailId = 1;
        $foreignOrderDetailId = 2;
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $ownOrderDetail = $orderDetailsTable->get($ownOrderDetailId);
        $ownOrderDetail->id_customer = Configure::read('test.customerId');
        $orderDetailsTable->saveOrFail($ownOrderDetail);
        $oldForeignOrderDetail = $orderDetailsTable->get($foreignOrderDetailId);

        $actions = [
            'ajaxEditProductPrice' => ['productPrice' => '66', 'editPriceReason' => '', 'sendEmailToCustomer' => 0],
            'ajaxEditProductAmount' => ['productAmount' => 1, 'editAmountReason' => ''],
            'ajaxEditProductQuantity' => ['productQuantity' => 66, 'doNotChangePrice' => 0],
        ];
        // order detail 1 belongs to customer and to a product of vegetable manufacturer, order detail 2 to neither of them
        foreach (['loginAsCustomer', 'loginAsVegetableManufacturer'] as $login) {
            $this->$login();
            foreach ($actions as $action => $data) {
                foreach ([$ownOrderDetailId, [$ownOrderDetailId]] as $orderDetailIds) {
                    $this->ajaxPost('/admin/order-details/' . $action, $data + [
                        'orderDetailId' => $foreignOrderDetailId,
                        'orderDetailIds' => $orderDetailIds,
                    ]);
                    $this->assertAccessDeniedFlashMessage();
                    $this->assertEquals($oldForeignOrderDetail->toArray(), $orderDetailsTable->get($foreignOrderDetailId)->toArray());
                }
            }
        }
    }

    public function testEditOwnOrderDetailWithNegativePriceAsCustomerIsForbidden(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetailsTable->updateAll(['id_customer' => Configure::read('test.customerId')], ['id_order_detail' => 1]);
        $oldPrice = $orderDetailsTable->get(1)->total_price_tax_incl;

        $this->loginAsCustomer();
        foreach (['-50', '-0,01'] as $price) {
            $this->ajaxPost('/admin/order-details/ajaxEditProductPrice', [
                'orderDetailId' => 1,
                'productPrice' => $price,
                'editPriceReason' => '',
                'sendEmailToCustomer' => 0,
            ]);
            $this->assertEquals('Der Preis ist nicht gültig.', $this->getJsonDecodedResponse()->msg);
            $this->assertEquals($oldPrice, $orderDetailsTable->get(1)->total_price_tax_incl);
        }
    }

    public function testEditBilledOrderDetailAsCustomerAndManufacturerIsForbidden(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $actions = [
            'ajaxEditProductPrice' => ['orderDetailId' => 1, 'productPrice' => '5', 'editPriceReason' => '', 'sendEmailToCustomer' => 0],
            'ajaxEditProductAmount' => ['orderDetailId' => 1, 'productAmount' => 1, 'editAmountReason' => ''],
            'ajaxEditProductQuantity' => ['orderDetailId' => 1, 'productQuantity' => 5, 'doNotChangePrice' => 0],
            'ajaxEditPickupDay' => ['orderDetailIds' => [1], 'pickupDay' => '2018-09-07', 'editPickupDayReason' => '', 'sendEmail' => 0, 'resetOrderState' => 1],
            'ajaxDelete' => ['orderDetailIds' => [1], 'cancellationReason' => 'reason'],
        ];
        foreach ([OrderDetail::STATE_BILLED_CASHLESS, OrderDetail::STATE_BILLED_CASH] as $orderState) {
            $orderDetailsTable->updateAll(
                ['id_customer' => Configure::read('test.customerId'), 'order_state' => $orderState],
                ['id_order_detail' => 1],
            );
            $oldOrderDetail = $orderDetailsTable->get(1);
            foreach (['loginAsCustomer', 'loginAsVegetableManufacturer'] as $login) {
                $this->$login();
                foreach ($actions as $action => $data) {
                    $this->ajaxPost('/admin/order-details/' . $action, $data);
                    $this->assertAccessDeniedFlashMessage();
                    $this->assertEquals($oldOrderDetail->toArray(), $orderDetailsTable->get(1)->toArray());
                }
            }
        }
    }

    public function testEditPickupDayOfSentOrderDetailAsCustomerIsAllowed(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetailsTable->updateAll(
            ['id_customer' => Configure::read('test.customerId'), 'order_state' => OrderDetail::STATE_ORDER_LIST_SENT_TO_MANUFACTURER],
            ['id_order_detail' => 1],
        );
        $this->loginAsCustomer();
        $this->ajaxPost('/admin/order-details/ajaxEditPickupDay', [
            'orderDetailIds' => [1],
            'pickupDay' => '2018-09-07',
            'editPickupDayReason' => '',
            'sendEmail' => 0,
            'resetOrderState' => 1,
        ]);
        $this->assertJsonOk();
        $this->assertEquals(OrderDetail::STATE_OPEN, $orderDetailsTable->get(1)->order_state);
    }

    public function testEditOwnOrderDetailAsCustomerIsAllowed(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetail = $orderDetailsTable->get(1);
        $orderDetail->id_customer = Configure::read('test.customerId');
        $orderDetailsTable->saveOrFail($orderDetail);

        $this->loginAsCustomer();
        $this->ajaxPost('/admin/order-details/ajaxEditProductPrice', [
            'orderDetailId' => 1,
            'productPrice' => '2,50',
            'editPriceReason' => '',
            'sendEmailToCustomer' => 0,
        ]);
        $this->assertJsonOk();
        $this->assertEquals(2.5, $orderDetailsTable->get(1)->total_price_tax_incl);
    }

    /**
     * @param array<int|string> $customerIds
     */
    private function editProductsPickedUp(array $customerIds, string $pickupDay, int $state): ?object
    {
        $this->ajaxPost(
            '/admin/order-details/ajaxEditProductsPickedUp/',
            [
                'customerIds' => $customerIds,
                'pickupDay' => $pickupDay,
                'state' => $state,
            ]
        );
        return $this->getJsonDecodedResponse();
    }

}