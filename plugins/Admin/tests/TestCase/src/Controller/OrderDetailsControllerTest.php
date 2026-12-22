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
            'editProductPrice' => ['productPrice' => '66', 'editPriceReason' => '', 'sendEmailToCustomer' => 0],
            'editProductAmount' => ['productAmount' => 1, 'editAmountReason' => ''],
            'editProductQuantity' => ['productQuantity' => 66, 'doNotChangePrice' => 0],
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

    public function testEditOwnOrderDetailAsCustomerIsAllowed(): void
    {
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $orderDetail = $orderDetailsTable->get(1);
        $orderDetail->id_customer = Configure::read('test.customerId');
        $orderDetailsTable->saveOrFail($orderDetail);

        $this->loginAsCustomer();
        $this->ajaxPost('/admin/order-details/editProductPrice', [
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
            '/admin/order-details/editProductsPickedUp/',
            [
                'customerIds' => $customerIds,
                'pickupDay' => $pickupDay,
                'state' => $state,
            ]
        );
        return $this->getJsonDecodedResponse();
    }

}