<?php
declare(strict_types=1);

namespace App\Model\Table;

use stdClass;
use Cake\I18n\Date;
use Cake\Core\Configure;
use Cake\Routing\Router;
use App\Model\Entity\Cart;
use Cake\ORM\TableRegistry;
use App\Model\Entity\Customer;
use Cake\Validation\Validator;
use Cake\ORM\Query\SelectQuery;
use App\Model\Entity\OrderDetail;
use App\Services\DeliveryRhythmService;
use Cake\Database\Expression\QueryExpression;
use App\Model\Traits\ProductCacheClearAfterSaveAndDeleteTrait;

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
 *
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\OrderDetail>
 */
class OrderDetailsTable extends AppTable
{

    use ProductCacheClearAfterSaveAndDeleteTrait;

    public function initialize(array $config): void
    {
        $this->setTable('order_detail');
        parent::initialize($config);
        $this->setPrimaryKey('id_order_detail');

        $this->belongsTo('Customers', [
            'foreignKey' => 'id_customer'
        ]);
        $this->hasOne('OrderDetailFeedbacks', [
            'foreignKey' => 'id_order_detail'
        ]);
        $this->belongsTo('PickupDayEntities', [
            'className' => 'PickupDays', // field has same name and would clash
            'foreignKey' => [
                'id_customer'
            ]
        ]);
        $this->belongsTo('Products', [
            'foreignKey' => 'product_id',
            'joinType' => 'INNER'
        ]);
        $this->belongsTo('ProductAttributes', [
            'foreignKey' => 'product_attribute_id'
        ]);
        $this->hasOne('OrderDetailUnits', [
            'foreignKey' => 'id_order_detail'
        ]);
        $this->hasOne('OrderDetailPurchasePrices', [
            'foreignKey' => 'id_order_detail'
        ]);
        $this->belongsTo('CartProducts', [
            'foreignKey' => 'id_cart_product'
        ]);
        $this->addBehavior('Timestamp');
    }

    public function validationPickupDay(Validator $validator): Validator
    {
        $validator->notEquals('pickup_day', '1970-01-01', __('The_pickup_day_is_not_valid.'));
        return $validator;
    }

    public function validationName(Validator $validator): Validator
    {
        $validator->notEmptyString('product_name', __('Please_enter_a_name.'));
        return $validator;
    }

    /**
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function getOrderDetailsForDeliveryNotes(int|string $manufacturerId, string $dateFrom, string $dateTo): SelectQuery
    {
        $query = $this->find('all',
        conditions: [
            'Products.id_manufacturer' => $manufacturerId,
        ],
        contain: [
            'Products.Manufacturers.AddressManufacturers',
            'OrderDetailPurchasePrices',
            'OrderDetailUnits',
        ],
        order: [
            'ProductName' => 'ASC',
        ]);
        /** @var SelectQuery<\App\Model\Entity\OrderDetail> $query */
        $query->where(function (QueryExpression $exp) use ($dateFrom, $dateTo) {
            $exp->gte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($dateFrom));
            $exp->lte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($dateTo));
            return $exp;
        });
        $query->select([
            'SumAmount' => $query->func()->sum('OrderDetails.product_amount'),
            'ProductName' => 'OrderDetails.product_name',
            'SumWeight' => $query->func()->sum('OrderDetailUnits.product_quantity_in_units'),
            'Unit' => 'OrderDetailUnits.unit_name',
            'SumPurchasePriceNet' => $query->func()->sum('ROUND(OrderDetailPurchasePrices.total_price_tax_excl, 2)'),
            'SumPurchasePriceTax' => $query->func()->sum('OrderDetailPurchasePrices.tax_total_amount'),
            'PurchasePriceTaxRate' => 'OrderDetailPurchasePrices.tax_rate',
            'SumPurchasePriceGross' => $query->func()->sum('OrderDetailPurchasePrices.total_price_tax_incl'),
        ]);
        $query->groupBy([
            'OrderDetails.product_name',
            'OrderDetailPurchasePrices.tax_rate',
            'OrderDetailUnits.unit_name',
        ]);
        return $query;
    }

    private function getLastOrFirstOrderYear(string $manufacturerId, string $sort): ?OrderDetail
    {
        $conditions = [];
        if ($manufacturerId != 'all') {
            $conditions['Products.id_manufacturer'] = $manufacturerId;
        }
        $orderDetail = $this->find('all',
        conditions: $conditions,
        order: [
            'OrderDetails.pickup_day' => $sort,
        ],
        contain: [
            'Products',
        ])->first();
        return $orderDetail;
    }

    public function getFirstOrderYear(string $manufacturerId = 'all'): int|false
    {
        $orderDetail = $this->getLastOrFirstOrderYear($manufacturerId, 'ASC');
        if (empty($orderDetail)) {
            return false;
        }
        return (int) $orderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Year'));
    }

    public function getLastOrderYear(string $manufacturerId = 'all'): int|false
    {
        $orderDetail = $this->getLastOrFirstOrderYear($manufacturerId, 'DESC');
        if (empty($orderDetail)) {
            return false;
        }
        return (int) $orderDetail->pickup_day->i18nFormat(Configure::read('app.timeHelper')->getI18Format('Year'));
    }

    public function getFirstDayOfLastOrderMonth(string $manufacturerId = 'all'): string|false
    {
        $orderDetail = $this->getLastOrFirstOrderYear($manufacturerId, 'DESC');
        if (empty($orderDetail)) {
            return false;
        }
        return $orderDetail->pickup_day->i18nFormat('Y-MM') . '-01';
    }

    /**
     * @param SelectQuery<\App\Model\Entity\OrderDetail> $query
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function addLastMonthsCondition(SelectQuery $query, string $firstDayOfLastOrderMonth, int $lastMonths): SelectQuery
    {
        $lastMonths--;
        $query->where(function (QueryExpression $exp) use ($firstDayOfLastOrderMonth, $lastMonths) {
            return $exp->add('OrderDetails.pickup_day >= DATE_SUB("' . $firstDayOfLastOrderMonth . '", INTERVAL ' . $lastMonths . ' MONTH)');
        });
        return $query;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, array<int, float>> product id => product attribute id (0 if the product has no attributes) => ordered amount
     */
    public function getTotalAmountsByProductIds(string $pickupDay, array $productIds): array
    {

        if ($pickupDay == 'delivery-rhythm-triggered-delivery-break' || empty($productIds)) {
            return [];
        }

        $query = $this->find('all', conditions: [
            'OrderDetails.pickup_day' => $pickupDay,
            'OrderDetails.product_id IN' => $productIds,
        ]);
        $query->select([
            'OrderDetails.product_id',
            'OrderDetails.product_attribute_id',
            'SumAmount' => $query->func()->sum('OrderDetails.product_amount'),
        ]);
        $query->groupBy([
            'OrderDetails.product_id',
            'OrderDetails.product_attribute_id',
        ]);

        $result = [];
        foreach ($query->toArray() as $orderDetail) {
            $result[$orderDetail->product_id][$orderDetail->product_attribute_id] = (float) $orderDetail->SumAmount;
        }
        return $result;
    }

    /**
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function getOrderDetailsForOrderListPreview(string $pickupDay): SelectQuery
    {
        $query = $this->find('all',
        conditions: [
            'OrderDetails.pickup_day' => $pickupDay,
        ],
        contain: [
            'Products',
        ]);
        /** @var SelectQuery<\App\Model\Entity\OrderDetail> $query */
        return $query;
    }

    public function getMemberFee(int $customerId, int $year): float|int
    {
        $memberFeeMap = $this->getMemberFeeByCustomerIds([$customerId], $year);
        return $memberFeeMap[$customerId] ?? 0;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, float>
     */
    public function getMemberFeeByCustomerIds(array $customerIds, int $year): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $productIds = Configure::read('appDb.FCS_MEMBER_FEE_PRODUCTS');
        if ($productIds == '') {
            return [];
        }

        $conditions = [
            'OrderDetails.id_customer IN' => $customerIds,
            'OrderDetails.product_id IN' => explode(',', $productIds),
        ];
        $query = $this->find('all', conditions: $conditions);
        if ($year !== 0) {
            $query->where(function (QueryExpression $exp) use ($year) {
                return $exp->eq('DATE_FORMAT(OrderDetails.pickup_day, \'%Y\')', $year);
            });
        }
        $query->select([
            'OrderDetails.id_customer',
            'SumPriceIncl' => $query->func()->sum('OrderDetails.total_price_tax_incl'),
        ]);
        $query->groupBy('OrderDetails.id_customer');

        $memberFeeMap = [];
        foreach ($query->toArray() as $result) {
            $memberFeeMap[(int) $result->id_customer] = (float) $result->SumPriceIncl;
        }

        return $memberFeeMap;
    }

    /**
     * @param array<string, list<int>> $pickupDaysWithSendOrderListWeekdays pickup day => send order list weekdays of products (not used if customer can select pickup day)
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function getOrderDetailsForSendingOrderLists(string $pickupDay, array $pickupDaysWithSendOrderListWeekdays, string $cronjobRunDay, bool $customerCanSelectPickupDay): SelectQuery
    {
        $query = $this->find('all', contain: [
            'Products.Manufacturers',
            'Products.StockAvailables',
            'ProductAttributes.StockAvailables'
        ]);
        /** @var SelectQuery<\App\Model\Entity\OrderDetail> $query */
        $query->where(['OrderDetails.order_state' => OrderDetail::STATE_OPEN]);
        $query->where(['IF(Manufacturers.include_stock_products_in_order_lists = 0, (Products.is_stock_product = 0 OR Manufacturers.stock_management_enabled = 0), 1)']);

        if ($customerCanSelectPickupDay) {
            $query->where(['OrderDetails.pickup_day' => $pickupDay]);
        } else {
            $query->where(function ($exp, $query) use ($cronjobRunDay, $pickupDaysWithSendOrderListWeekdays) {
                $conditions = [];
                foreach($pickupDaysWithSendOrderListWeekdays as $pickupDay => $sendOrderListWeekdays) {
                    if (empty($sendOrderListWeekdays)) {
                        continue;
                    }
                    $conditions[] = $query->expr()->and([
                        'Products.delivery_rhythm_type <> "individual"',
                        $query->expr()->in('Products.delivery_rhythm_send_order_list_weekday', $sendOrderListWeekdays),
                        $query->expr()->eq('OrderDetails.pickup_day', (string) $pickupDay),
                    ]);
                }
                return $exp->or([
                    ...$conditions,
                    $query->expr()->and([
                        'Products.delivery_rhythm_type = "individual"',
                        $query->expr()->eq('Products.delivery_rhythm_send_order_list_day', $cronjobRunDay),
                        'OrderDetails.pickup_day = Products.delivery_rhythm_first_delivery_day',
                    ]),
                ]);
            });
        }
        return $query;
    }

    /**
     * @param list<\App\Model\Entity\OrderDetail> $orderDetails
     * @return array<string, array{sum_price_excl: float|int, sum_tax: float|int, sum_price_incl: float|int}>
     */
    public function getTaxSums(array $orderDetails): array
    {
        $taxRates = [];
        $defaultArray = [
            'sum_price_excl' => 0,
            'sum_tax' => 0,
            'sum_price_incl' => 0,
        ];
        foreach($orderDetails as $orderDetail) {
            $taxRate = Configure::read('app.numberHelper')->formatTaxRate($orderDetail->tax_rate);
            if (!isset($taxRates[$taxRate])) {
                $taxRates[$taxRate] = $defaultArray;
            }
            $taxRates[$taxRate]['sum_price_excl'] += $orderDetail->total_price_tax_excl;
            $taxRates[$taxRate]['sum_tax'] += $orderDetail->tax_total_amount;
            $taxRates[$taxRate]['sum_price_incl'] += $orderDetail->total_price_tax_incl;
        }

        return $taxRates;
    }


    public function getDepositTax(string|float $depositGross, string|float $amount, string|float $taxRate): float
    {
        $depositGrossPerPiece = round($depositGross / $amount, 2);
        $depositTax = $depositGrossPerPiece - round($depositGrossPerPiece / (1 + $taxRate / 100), 2);
        $depositTax = $depositTax * $amount;
        return $depositTax;
    }

    public function getDepositNet(string|float $depositGross, string|float $amount, string|float $taxRate): float
    {
        $depositNet = $depositGross - $this->getDepositTax($depositGross, $amount, $taxRate);
        return $depositNet;
    }


    /**
     * @return array<string, string>
     */
    public function getLastOrderDetailsForDropdown(int $customerId): array
    {

        $ordersToLoad = 3;

        $foundOrders = 0;
        $result = [];

        $deliveryRhythmService = new DeliveryRhythmService();
        $currentDay = Configure::read('app.timeHelper')->getCurrentDay();
        $orderPeriodFirstDay = strtotime($deliveryRhythmService->getOrderPeriodFirstDay($currentDay));
        $orderPeriodLastDay = strtotime($deliveryRhythmService->getOrderPeriodLastDay($currentDay));

        // one query for all order periods instead of one query per week
        $orderDetailsCounts = $this->getOrderDetailsCountsByCreatedDay((int) date('Y') - 1 . '-01-01', $customerId);

        $i = 1;
        while(!empty($orderDetailsCounts) && $foundOrders < $ordersToLoad) {

            $dateFrom = strtotime('- '.$i * 7 . 'day', $orderPeriodFirstDay);
            $dateTo = strtotime('- '.$i * 7 . 'day', $orderPeriodLastDay);

            // stop trying to search for valid orders if year is two years ago
            // one year is not enough for usage in first weeks of january
            if (date('Y', $dateFrom) == date('Y') - 2) {
                break;
            }

            $orderDetailsCount = array_sum(array_filter(
                $orderDetailsCounts,
                fn(string $day): bool => $day >= date('Y-m-d', $dateFrom) && $day <= date('Y-m-d', $dateTo),
                ARRAY_FILTER_USE_KEY,
            ));

            if ($orderDetailsCount > 0) {
                $deliveryDay = Configure::read('app.timeHelper')->formatToDateShort(date('Y-m-d', $deliveryRhythmService->getDeliveryDay($dateTo)));
                $result[$deliveryDay] = __('Pickup_day') . ' ' . $deliveryDay . ' - ' . __('{0,plural,=1{1_product} other{#_products}}', [$orderDetailsCount]);
                $foundOrders++;
            }

            $i++;

        }

        return $result;

    }

    /**
     * @return array<int|string, mixed>
     */
    private function getFutureOrdersConditions(int $customerId): array
    {
        return [
            'OrderDetails.id_customer' => $customerId,
            'OrderDetails.pickup_day > CURDATE()'
        ];
    }

    /**
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function getFutureOrdersByCustomerId(int $customerId): SelectQuery
    {
        $futureOrders = $this->find('all',
        conditions: $this->getFutureOrdersConditions($customerId),
        order: [
            'OrderDetails.product_id' => 'ASC',
            'OrderDetails.pickup_day' => 'ASC',
        ]);
        /** @var SelectQuery<\App\Model\Entity\OrderDetail> $futureOrders */
        return $futureOrders;
    }

    /**
     * @return list<\App\Model\Entity\OrderDetail>
     */
    public function getGroupedFutureOrdersByCustomerId(int $customerId): array
    {
        $query = $this->find('all',
        fields: ['OrderDetails.pickup_day'],
        conditions: $this->getFutureOrdersConditions($customerId),
        order: [
            'OrderDetails.pickup_day' => 'ASC'
        ]);
        $query->select(
            ['orderDetailsCount' => $query->func()->count('OrderDetails.pickup_day')]
        );
        $query->groupBy('OrderDetails.pickup_day');
        return $query->toArray();
    }

    /**
     * @param list<int> $oldOrderStates
     * @param list<int> $orderDetailIds
     */
    public function updateOrderState(
        ?string $dateFrom,
        ?string $dateTo,
        array $oldOrderStates,
        int $newOrderState,
        int $manufacturerId,
        array $orderDetailIds = [],
        ): void
    {

        // update with condition on association does not work with ->update or ->updateAll
        $orderDetails = $this->find('all',
        conditions: [
            'Products.id_manufacturer' => $manufacturerId,
        ],
        contain: [
            'Products',
        ])
        ->where(function (QueryExpression $exp) use ($oldOrderStates) {
            return $exp->in('OrderDetails.order_state', $oldOrderStates);
        });

        if (!empty($orderDetailIds)) {
            $orderDetails->where(function (QueryExpression $exp) use ($orderDetailIds) {
                return $exp->in('OrderDetails.id_order_detail', $orderDetailIds);
            });
        } else {
            $orderDetails->where(function (QueryExpression $exp) use ($dateFrom, $dateTo) {
                $exp->gte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($dateFrom));
                $exp->lte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($dateTo));
                return $exp;
            });
        }

        foreach($orderDetails as $orderDetail) {
            $orderDetail->order_state = $newOrderState;
            $this->save($orderDetail);
        }

    }

    /**
     * returns the order details of the order period that belongs to the given delivery day
     * (delivery day is formatted like the keys of getLastOrderDetailsForDropdown())
     *
     * @return list<\App\Model\Entity\OrderDetail>
     */
    public function getOrderDetailsForDeliveryDayAndCustomerId(string $deliveryDay, int $customerId): array
    {
        $formattedDeliveryDay = strtotime($deliveryDay);
        $deliveryRhythmService = new DeliveryRhythmService();
        $timeHelper = Configure::read('app.timeHelper');
        $dateFrom = strtotime($timeHelper->formatToDbFormatDate($deliveryRhythmService->getOrderPeriodFirstDayByDeliveryDay($formattedDeliveryDay)));
        $dateTo = strtotime($timeHelper->formatToDbFormatDate($deliveryRhythmService->getOrderPeriodLastDayByDeliveryDay($formattedDeliveryDay)));
        return $this->getOrderDetailQueryForPeriodAndCustomerId($dateFrom, $dateTo, $customerId);
    }

    /**
     * @return array<string, int> created day (Y-m-d) => number of order details of finished weekly rhythm carts
     */
    private function getOrderDetailsCountsByCreatedDay(string $dateFrom, int $customerId): array
    {
        $this->joinOnlyFinishedWeeklyRhythmCarts();

        $query = $this->find('all',
        conditions: [
            'OrderDetails.id_customer' => $customerId,
            'OrderDetails.created >=' => $dateFrom . ' 00:00:00',
        ],
        contain: [
            'CartProducts.Carts',
            'Products',
        ]);
        $createdDay = 'DATE_FORMAT(OrderDetails.created, \'%Y-%m-%d\')';
        $query->select([
            'created_day' => $createdDay,
            'order_details_count' => $query->func()->count('OrderDetails.id_order_detail'),
        ]);
        $query->groupBy($createdDay);

        $result = [];
        foreach ($query->disableHydration()->toArray() as $row) {
            $result[$row['created_day']] = (int) $row['order_details_count'];
        }
        return $result;
    }

    private function joinOnlyFinishedWeeklyRhythmCarts(): void
    {
        $cartsAssociation = $this->getAssociation('CartProducts')->getAssociation('Carts');
        $cartsAssociation->setJoinType('INNER');
        $cartsAssociation->setConditions([
            'Carts.cart_type' => Cart::TYPE_WEEKLY_RHYTHM,
            'Carts.status' => APP_OFF,
        ]);
    }

    /**
     * @return list<\App\Model\Entity\OrderDetail>
     */
    public function getOrderDetailQueryForPeriodAndCustomerId(int $dateFrom, int $dateTo, int $customerId): array
    {
        $this->joinOnlyFinishedWeeklyRhythmCarts();

        $orderDetails = $this->find('all',
        conditions: [
            'OrderDetails.id_customer' => $customerId,
        ],
        fields: [
            'OrderDetails.id_order_detail',
            'OrderDetails.product_id',
            'OrderDetails.product_attribute_id',
            'OrderDetails.product_amount',
        ],
        order: [
            'OrderDetails.created' => 'DESC',
        ],
        contain: [
            'CartProducts.Carts',
            'Products.Manufacturers',
        ])->where(function (QueryExpression $exp) use ($dateFrom, $dateTo) {
            $exp->gte('DATE_FORMAT(OrderDetails.created, \'%Y-%m-%d\')', Configure::read('app.timeHelper')->formatToDbFormatDate(date('Y-m-d', $dateFrom)));
            $exp->lte('DATE_FORMAT(OrderDetails.created, \'%Y-%m-%d\')', Configure::read('app.timeHelper')->formatToDbFormatDate(date('Y-m-d', $dateTo)));
            return $exp;
        })->toArray();

        return $orderDetails;
    }

    public function deleteOrderDetail(OrderDetail $orderDetail): void
    {
        $this->delete($orderDetail);

        if (!empty($orderDetail->order_detail_unit)) {
            $orderDetailUnitsTable = TableRegistry::getTableLocator()->get('OrderDetailUnits');
            $orderDetailUnitsTable->delete($orderDetail->order_detail_unit);
        }

        if (!empty($orderDetail->order_detail_purchase_price)) {
            $orderDetailPurchasePricesTable = TableRegistry::getTableLocator()->get('OrderDetailPurchasePrices');
            $orderDetailPurchasePricesTable->delete($orderDetail->order_detail_purchase_price);
        }

    }

    /**
     * @return list<array{sumDepositDelivered: float|int|string, monthAndYear?: string, Year?: string}>
     */
    public function getDepositSum(int|string|false $manufacturerId, int|string|false $groupBy): array
    {
        $query = $this->find();
        $query->select(['sumDepositDelivered' => $query->func()->sum('OrderDetails.deposit')]);
        $query->leftJoinWith('Products');
        
        if ($manufacturerId > 0) {
            $query->where(['Products.id_manufacturer' => $manufacturerId]);
        }
        
        // Date filter condition
        $depositForManufacturersStartDate = Configure::read('app.depositForManufacturersStartDate');
        $query->where(function (QueryExpression $exp) use ($depositForManufacturersStartDate) {
            return $exp->gte('OrderDetails.pickup_day', $depositForManufacturersStartDate);
        });
        
        // Add grouping and ordering based on parameter
        if ($groupBy == 'month') {
            $query->select(['monthAndYear' => 'DATE_FORMAT(OrderDetails.pickup_day, \'%Y-%c\')'])
                  ->groupBy('monthAndYear')
                  ->orderBy(['monthAndYear' => 'DESC']);
        } elseif ($groupBy == 'year') {
            $query->select(['Year' => 'DATE_FORMAT(OrderDetails.pickup_day, \'%Y\')'])
                  ->groupBy('Year')
                  ->orderBy(['Year' => 'DESC']);
        } else {
            $query->orderBy(['OrderDetails.pickup_day' => 'DESC']);
        }
        
        return $query->toArray();
    }

    public function getOpenOrderDetailSum(int|string $manufacturerId, string $dateFrom): float|int
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        $query = $this->find('all',
        conditions: [
            $productsTable->aliasField('id_manufacturer') => $manufacturerId,
            $this->aliasField('order_state NOT IN') => [OrderDetail::STATE_BILLED_CASHLESS, OrderDetail::STATE_BILLED_CASH],
            $this->aliasField('pickup_day') => Configure::read('app.timeHelper')->formatToDbFormatDate($dateFrom),
        ],
        contain: ['Products']);
        $query->select([
            'sumOrderDetail' => $query->func()->sum($this->aliasField('total_price_tax_incl')),
        ])
        ->groupBy($productsTable->aliasField('id_manufacturer'));

        $orderDetails = $query->toArray();
        if (isset($orderDetails[0])) {
            return $orderDetails[0]->sumOrderDetail;
        } else {
            return 0;
        }
    }

    /**
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    private function prepareSumProduct(int|string $customerId): SelectQuery
    {
        $query = $this->find('all', conditions: [
            'OrderDetails.id_customer' => $customerId,
        ])
        ->where(function (QueryExpression $exp) {
            return $exp->in('OrderDetails.order_state', OrderDetail::ORDER_STATES_CASHLESS);
        });
        /** @var SelectQuery<\App\Model\Entity\OrderDetail> $query */
        return $query;
    }

    public function getDifferentPickupDayCountByCustomerId(int|string $customerId): int
    {
        $countMap = $this->getDifferentPickupDayCountByCustomerIds([(int) $customerId]);
        return $countMap[(int) $customerId] ?? 0;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, int>
     */
    public function getDifferentPickupDayCountByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $query = $this->find('all', conditions: [
            'OrderDetails.id_customer IN' => $customerIds,
        ]);
        $query->select([
            'OrderDetails.id_customer',
            'different_pickup_day_count' => $query->func()->count('DISTINCT(OrderDetails.pickup_day)'),
        ]);
        $query->groupBy('OrderDetails.id_customer');

        $countMap = [];
        foreach ($query->toArray() as $result) {
            $countMap[(int) $result->id_customer] = (int) $result->different_pickup_day_count;
        }

        return $countMap;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, Date>
     */
    public function getLastPickupDayByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $query = $this->find('all', conditions: [
            'OrderDetails.id_customer IN' => $customerIds,
        ]);
        $query->select([
            'id_customer' => 'OrderDetails.id_customer',
            'max_pickup_day' => $query->func()->max('OrderDetails.pickup_day', ['date']),
        ]);
        $query->groupBy(['OrderDetails.id_customer']);

        $results = $query->disableHydration();

        $lastPickupDayMap = [];
        foreach ($results as $row) {
            $lastPickupDayMap[(int) $row['id_customer']] = $row['max_pickup_day'];
        }

        return $lastPickupDayMap;
    }

    /**
     * @return list<array{SumTotalPaid: float|int|string, SumDeposit: float|int|string, MonthAndYear: string}>
     */
    public function getMonthlySumProductByCustomer(int|string $customerId): array
    {
        $query = $this->prepareSumProduct($customerId);
        $query->groupBy('MonthAndYear');
        $query->select([
            'SumTotalPaid' => $query->func()->sum('OrderDetails.total_price_tax_incl'),
            'SumDeposit' => $query->func()->sum('OrderDetails.deposit'),
            'MonthAndYear' => 'DATE_FORMAT(OrderDetails.pickup_day, \'%Y-%c\')'
        ]);
        return $query->toArray();
    }

    /**
     * @return SelectQuery<\App\Model\Entity\OrderDetail>
     */
    public function getMonthlySumProductByManufacturer(int|string $manufacturerId, ?string $year): SelectQuery
    {
        $conditions = [];
        if ($manufacturerId != 'all') {
            $conditions['Products.id_manufacturer'] = $manufacturerId;
        } else {
            // do not show any non-associated products that might be found in database
            $conditions[] = 'Products.id_manufacturer > 0';
        }

        $query = $this->find('all',
        conditions: $conditions,
        contain: [
            'Products',
        ]);
        if ($year != '') {
            /** @var SelectQuery<\App\Model\Entity\OrderDetail> $query */
            $query->where(function (QueryExpression $exp) use ($year) {
                return $exp->eq('DATE_FORMAT(OrderDetails.pickup_day, \'%Y\')', $year);
            });
        }

        $query->groupBy('MonthAndYear');
        $query->select([
            'SumTotalPaid' => $query->func()->sum('OrderDetails.total_price_tax_incl'),
            'MonthAndYear' => 'DATE_FORMAT(OrderDetails.pickup_day, \'%Y-%c\')',
        ]);
        return $query;
    }

    public function getSumProduct(int|string $customerId): float
    {
        $sumMap = $this->getSumProductByCustomerIds([(int) $customerId]);
        return $sumMap[(int) $customerId] ?? 0.0;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, float>
     */
    public function getSumProductByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $query = $this->find('all', conditions: [
            'OrderDetails.id_customer IN' => $customerIds,
        ]);
        $query->where(['OrderDetails.order_state IN' => OrderDetail::ORDER_STATES_CASHLESS]);
        $query->select([
            'OrderDetails.id_customer',
            'SumTotalPaid' => $query->func()->sum('OrderDetails.total_price_tax_incl'),
        ]);
        $query->groupBy('OrderDetails.id_customer');

        $sumMap = [];
        foreach ($query->toArray() as $result) {
            $sumMap[(int) $result->id_customer] = (float) $result->SumTotalPaid;
        }

        return $sumMap;
    }

    public function getSumDeposit(int $customerId): float
    {
        $sumMap = $this->getSumDepositByCustomerIds([$customerId]);
        return $sumMap[$customerId] ?? 0.0;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, float>
     */
    public function getSumDepositByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $query = $this->find('all', conditions: [
            'OrderDetails.id_customer IN' => $customerIds,
        ]);
        $query->where(['OrderDetails.order_state IN' => OrderDetail::ORDER_STATES_CASHLESS]);
        $query->where(function (QueryExpression $exp) {
            return $exp->gte('DATE_FORMAT(OrderDetails.created, \'%Y-%m-%d\')', Configure::read('app.depositPaymentCashlessStartDate'));
        });
        $query->select([
            'OrderDetails.id_customer',
            'SumTotalDeposit' => $query->func()->sum('OrderDetails.deposit'),
        ]);
        $query->groupBy('OrderDetails.id_customer');

        $sumMap = [];
        foreach ($query->toArray() as $result) {
            $sumMap[(int) $result->id_customer] = (float) $result->SumTotalDeposit;
        }

        return $sumMap;
    }

    public function getVariableMemberFeeReducedPrice(float $price, int $variableMemberFee): float
    {
        return $price * (100 - $variableMemberFee) / 100;
    }

    /**
     * @param list<\App\Model\Entity\OrderDetail> $orderDetails
     * @return list<array<string, mixed>>
     */
    public function prepareOrderDetailsGroupedByProduct(array $orderDetails): array
    {
        $preparedOrderDetails = [];
        foreach ($orderDetails as $orderDetail) {
            $preparedOrderDetail = [];
            if (!empty($orderDetail->order_detail_unit)) {
                $preparedOrderDetail['unit_name'] = $orderDetail->order_detail_unit->unit_name;
            }
            $preparedOrderDetail['sum_price'] = $orderDetail->sum_price;
            $preparedOrderDetail['sum_price_net'] = $orderDetail->sum_price_net;
            $preparedOrderDetail['sum_amount'] = $orderDetail->sum_amount;
            $preparedOrderDetail['sum_deposit'] = $orderDetail->sum_deposit;
            $preparedOrderDetail['sum_units'] = $orderDetail->sum_units;
            $preparedOrderDetail['product_id'] = $orderDetail->product_id;
            $preparedOrderDetail['name'] = $orderDetail->product->name;
            $preparedOrderDetail['manufacturer_id'] = $orderDetail->product->id_manufacturer;
            $preparedOrderDetail['manufacturer_name'] = $orderDetail->product->manufacturer->name;
            $preparedOrderDetails[] = $preparedOrderDetail;
        }

        return $preparedOrderDetails;
    }

    /**
     * @param list<\App\Model\Entity\OrderDetail> $orderDetails
     * @return list<array<string, mixed>>
     */
    public function prepareOrderDetailsGroupedByManufacturer(array $orderDetails): array
    {
        $preparedOrderDetails = [];
        $manufacturersTable = TableRegistry::getTableLocator()->get('Manufacturers');
        foreach ($orderDetails as $orderDetail) {
            $preparedOrderDetail = [];
            $preparedOrderDetail['sum_price'] = $orderDetail->sum_price;
            $preparedOrderDetail['sum_price_net'] = $orderDetail->sum_price_net;
            $preparedOrderDetail['sum_amount'] = $orderDetail->sum_amount;
            $preparedOrderDetail['sum_deposit'] = $orderDetail->sum_deposit;
            $variableMemberFee = $manufacturersTable->getOptionVariableMemberFee($orderDetail->product->manufacturer->variable_member_fee);
            $preparedOrderDetail['variable_member_fee'] = $variableMemberFee;
            $preparedOrderDetail['manufacturer_id'] = $orderDetail->product->id_manufacturer;
            $preparedOrderDetail['name'] = $orderDetail->product->manufacturer->name;
            $preparedOrderDetails[] = $preparedOrderDetail;
        }

        foreach($preparedOrderDetails as &$pod) {
            $pod['reduced_price'] = $this->getVariableMemberFeeReducedPrice($pod['sum_price'], $pod['variable_member_fee']);
        }

        return $preparedOrderDetails;
    }

    /**
     * @param list<\App\Model\Entity\OrderDetail> $orderDetails
     * @return list<array<string, mixed>>
     */
    public function prepareOrderDetailsGroupedByCustomer(array $orderDetails): array
    {
        $preparedOrderDetails = [];
        foreach ($orderDetails as $orderDetail) {
            $preparedOrderDetail = [];
            $preparedOrderDetail['sum_price'] = $orderDetail->sum_price;
            $preparedOrderDetail['sum_price_net'] = $orderDetail->sum_price_net;
            $preparedOrderDetail['sum_amount'] = $orderDetail->sum_amount;
            $preparedOrderDetail['sum_deposit'] = $orderDetail->sum_deposit;
            $preparedOrderDetail['order_detail_count'] = $orderDetail->order_detail_count;
            $preparedOrderDetail['customer_id'] = $orderDetail->id_customer;
            $preparedOrderDetail['name'] = Configure::read('app.htmlHelper')->getNameRespectingIsDeleted($orderDetail->customer);
            $preparedOrderDetail['email'] = '';
            if ($orderDetail->customer) {
                $preparedOrderDetail['email'] = $orderDetail->customer->email;
            }
            $productsPickedUp = false;
            if (!empty($orderDetail->pickup_day_entity)) {
                $preparedOrderDetail['comment'] = $orderDetail->pickup_day_entity->comment;
                $preparedOrderDetail['products_picked_up_tmp'] = $orderDetail->pickup_day_entity->products_picked_up;
            }
            if (isset($preparedOrderDetail['products_picked_up_tmp']) && $preparedOrderDetail['products_picked_up_tmp']) {
                $productsPickedUp = true;
                $preparedOrderDetail['row_class'] = ['selected'];
            }
            $preparedOrderDetail['products_picked_up'] = $productsPickedUp;
            unset($preparedOrderDetail['products_picked_up_tmp']);
            $preparedOrderDetails[] = $preparedOrderDetail;
        }

        foreach($preparedOrderDetails as &$orderDetail) {
            $orderDetail['different_pickup_day_count'] = $this->getDifferentPickupDayCountByCustomerId($orderDetail['customer_id']);
        }
        return $preparedOrderDetails;
    }

    /**
     * @param \App\Model\Entity\OrderDetail[] $orderDetails
     */
    public function onInvoiceCancellation(array $orderDetails): void
    {
        foreach($orderDetails as $orderDetail) {
            $orderDetail->order_state = OrderDetail::STATE_OPEN;
            $orderDetail->id_invoice = null;
            $this->save($orderDetail);
        }
    }

    public function updateOrderDetails(stdClass|Customer $data, int|string $invoiceId): void
    {
        foreach($data->active_order_details as $orderDetail) {
            // important to get a fresh order detail entity as price fields could be changed for cancellation invoices
            $orderDetail = $this->get($orderDetail->id_order_detail);
            $orderDetail->order_state = Configure::read('app.htmlHelper')->getOrderStateBilled();
            $orderDetail->id_invoice = $invoiceId;
            $this->save($orderDetail);
        }
    }

    /**
     * @param array<int, string> $pickupDay
     * @param array<string>|string $categoryIds
     * @return array<string, mixed>
     */
    public function getOrderDetailParams(
        int|string $manufacturerId,
        int|string $productId,
        int|string $customerId,
        array $pickupDay,
        int|string $orderDetailId,
        float|string $deposit,
        float|string|null $taxRate,
        array|string $categoryIds = '',
        ): array
    {
        $conditions = [];

        $identity = Router::getRequest()->getAttribute('identity');

        $exp = new QueryExpression();
        if (count($pickupDay) == 2) {
            $conditions[] = $exp->gte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($pickupDay[0]));
            $conditions[] = $exp->lte('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($pickupDay[1]));
        } else {
            $conditions[] = $exp->eq('OrderDetails.pickup_day', Configure::read('app.timeHelper')->formatToDbFormatDate($pickupDay[0]));
        }

        if ($productId != '') {
            $conditions['OrderDetails.product_id'] = $productId;
        }

        if ($orderDetailId != '') {
            $conditions['OrderDetails.id_order_detail'] = $orderDetailId;
        }

        if ($deposit != '') {
            $conditions[] = 'OrderDetails.deposit > 0';
        }

        if ($taxRate !== '' && $taxRate !== null) {
            $conditions['OrderDetails.tax_rate'] = (float) $taxRate;
        }

        $contain = [
            'Customers',
            'Products.Manufacturers.AddressManufacturers',
            'OrderDetailUnits',
            'OrderDetailFeedbacks',
        ];

        if (Configure::read('appDb.FCS_SAVE_STORAGE_LOCATION_FOR_PRODUCTS')) {
            $contain[] = 'Products.StorageLocations';
        }

        if ($customerId != '') {
            $conditions['OrderDetails.id_customer'] = $customerId;
        }

        if ($manufacturerId != '') {
            $conditions['Products.id_manufacturer'] = $manufacturerId;
        }

        if ($categoryIds != '') {
            $categoryProductsTable = TableRegistry::getTableLocator()->get('CategoryProducts');
            $subQuery = $categoryProductsTable->find()
                ->select([$categoryProductsTable->aliasField('id_product')])
                ->where([$categoryProductsTable->aliasField('id_category IN') => $categoryIds])
                ->where([$categoryProductsTable->aliasField('id_product = Products.id_product')]);
            $conditions[] = function ($exp) use ($subQuery) {
                return $exp->exists($subQuery);
            };
        }

        // override params that manufacturer is not allowed to change
        if ($identity !== null && $identity->isManufacturer()) {
            $conditions['Products.id_manufacturer'] = $identity->getManufacturerId();
            if ($customerId != '') {
                unset($conditions['OrderDetails.id_customer']);
            }
        }

        // customers are only allowed to see their own data
        if ($identity !== null && $identity->isCustomer()) {
            $conditions['OrderDetails.id_customer'] = $identity->getId();
        }

        $odParams = [
            'conditions' => $conditions,
            'contain' => $contain
        ];

        return $odParams;
    }

}
