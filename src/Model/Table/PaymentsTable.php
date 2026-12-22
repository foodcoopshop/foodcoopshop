<?php
declare(strict_types=1);

namespace App\Model\Table;

use stdClass;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\Core\Configure;
use App\Model\Entity\Payment;
use App\Model\Entity\Customer;
use Cake\Validation\Validator;
use Cake\ORM\Query\SelectQuery;
use Cake\Database\Expression\QueryExpression;
use App\Model\Traits\NumberRangeValidatorTrait;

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
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\Payment>
 */
class PaymentsTable extends AppTable
{

    use NumberRangeValidatorTrait;

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->belongsTo('Customers', [
            'foreignKey' => 'id_customer'
        ]);
        $this->belongsTo('Manufacturers', [
            'foreignKey' => 'id_manufacturer'
        ]);
        $this->belongsTo('CreatedByCustomers', [
            'className' => 'Customers',
            'foreignKey' => 'created_by'
        ]);
        $this->belongsTo('ChangedByCustomers', [
            'className' => 'Customers',
            'foreignKey' => 'changed_by'
        ]);
    }

    public function validationEdit(Validator $validator): Validator
    {
        return $this->getNumberRangeValidator($validator, 'approval', -1, 1);
    }

    public function validationAdd(Validator $validator): Validator
    {
        $validator->notEmptyString('amount', __('Please_enter_a_number.'));
        $validator->numeric('amount', __('Please_enter_a_correct_number.'));
        $validator->greaterThanOrEqual('amount', 0.01, __('The_amount_(money)_needs_to_be_greater_than_0.'));
        $validator->allowEmptyDate('date_add');
        $validator->add('date_add', 'allowed-only-today-or-before', [
            'rule' => function ($value, $context) {
                if ($value instanceof Date) {
                    $formattedValue = $value->format(Configure::read('DateFormat.DatabaseAlt'));
                }
                if (is_string($value)) {
                    $formattedValue = date(Configure::read('DateFormat.DatabaseAlt'), strtotime($value));
                }
                if (isset($formattedValue)) {
                    if ($formattedValue == '1970-01-01') {
                        return false;
                    }
                    if ($formattedValue > Configure::read('app.timeHelper')->getCurrentDateForDatabase()) {
                        return false;
                    }
                }
                return true;
            },
            'message' => __('The date has a wrong format is in the past.'),
        ]);

        return $validator;
    }

    public function validationAddSuperadmin(Validator $validator): Validator
    {
        $validator = $this->validationAdd($validator);
        $validator->remove('amount', 'greaterThanOrEqual');
        return $validator;
    }

    public function validationCsvImportUpload(Validator $validator): Validator
    {
        $validator = $this->validationAdd($validator);
        $validator->requirePresence('amount', true, __('Please_enter_a_correct_amount.'));
        $validator->requirePresence('date', true, __('Please_enter_a_correct_date.'));
        return $validator;
    }

    public function validationCsvImportSave(Validator $validator): Validator
    {
        $validator = $this->validationAdd($validator);
        $validator->requirePresence('id_customer', true, __('Please_select_a_customer.'));
        $validator->greaterThan('id_customer', 0, __('Please_select_a_customer.'));
        return $validator;
    }

    public function isAlreadyImported(string $transactionText, string $date): bool
    {
        $alreadyImported = $this->find('all', conditions: [
            'date_transaction_add' => new DateTime($date),
            'status' => APP_ON,
        ])
        ->where(function ($exp, $query) use ($transactionText) {
            return $exp->or([
                'transaction_text' => $transactionText,
                // as I found no way to restore the � in the database, I made a workaround:
                // the or condition is needed for the case that the transaction text contains a �
                // which was the case until june 2023 when BankingReader->csvHasIsoFormat was introduced
                'REPLACE(transaction_text, "�", "") =' => str_replace(
                    ['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß'],
                    [ '',  '',  '',  '',  '',  '',  ''],
                    $transactionText,
                ),
            ]);
        })->count() > 0;

        return $alreadyImported;
    }

    /**
     * @return array<string, int|string>
     */
    private function getManufacturerDepositConditions(?int $manufacturerId = null): array
    {
        $conditions = [
            'Payments.status' => APP_ON,
            'Payments.id_customer' => 0,
        ];
        if (!is_null($manufacturerId)) {
            $conditions['Payments.id_manufacturer'] = $manufacturerId;
        }
        $conditions['Payments.type'] = Payment::TYPE_DEPOSIT;
        return $conditions;
    }

    /**
     * @return SelectQuery<\App\Model\Entity\Payment>
     */
    public function getManufacturerDepositsByMonth(?int $manufacturerId, string $monthAndYear): SelectQuery
    {
        $paymentSum = $this->find('all',
        conditions: $this->getManufacturerDepositConditions($manufacturerId),
        order: [
            'Payments.date_add' => 'DESC',
        ]);
        /** @var SelectQuery<\App\Model\Entity\Payment> $paymentSum */
        $paymentSum->where(function (QueryExpression $exp) use ($monthAndYear) {
            return $exp->eq('DATE_FORMAT(Payments.date_add, \'%Y-%c\')', $monthAndYear);
        });
        return $paymentSum;
    }

    /**
     * @return list<array{YearWeek: string, SumAmount: float|int|string}>
     */
    public function getManufacturerDepositSumByCalendarWeekAndType(string $type): array
    {
        if (!in_array($type, [Payment::TEXT_EMPTY_GLASSES, Payment::TEXT_MONEY])) {
            throw new \Exception('wrong type: was ' . $type);
        }
        $conditions = $this->getManufacturerDepositConditions();
        $conditions['Payments.text'] = $type;

        $query = $this->find('all', conditions: $conditions);

        $formattedDate = 'DATE_FORMAT(Payments.date_add, "%Y-%u")';
        $query->select([
            'YearWeek' => $formattedDate,
            'SumAmount' => $query->func()->sum('Payments.amount'),
        ]);
        $query->groupBy($formattedDate);
        $result = $query->toArray();

        return $result;
    }

    /**
     * @return list<\App\Model\Entity\Payment>
     */
    public function getCustomerDepositNotBilled(int $customerId): array
    {
        $payments = $this->find('all', conditions: [
            'Payments.status' => APP_ON,
            '(Payments.invoice_id IS NULL OR Payments.invoice_id = 0)',
            'Payments.type' => Payment::TYPE_DEPOSIT,
            'Payments.id_manufacturer' => 0,
            'Payments.id_customer' => $customerId,
        ])->toArray();
        return $payments;
    }

    /**
     * @return list<array{YearWeek: string, SumAmount: float|int|string}>
     */
    public function getCustomerDepositSumByCalendarWeek(): array
    {
        $query = $this->find('all', conditions: [
            'Payments.status' => APP_ON,
            'Payments.type' => Payment::TYPE_DEPOSIT,
            'Payments.id_manufacturer' => 0,
        ]);
        $formattedDate = 'DATE_FORMAT(Payments.date_add, "%Y-%u")';
        $query->select([
            'YearWeek' => $formattedDate,
            'SumAmount' => $query->func()->sum('Payments.amount'),
        ]);
        $query->groupBy($formattedDate);
        $result = $query->toArray();

        return $result;
    }

    public function getManufacturerDepositMoneySum(): float|int
    {

        $conditions = $this->getManufacturerDepositConditions();
        $conditions['Payments.text'] = Payment::TEXT_MONEY;

        $query = $this->find('all', conditions: $conditions);

        $query->select(['sumManufacturerMoneyDeposit' => $query->func()->sum('Payments.amount')]);
        $query->groupBy('Payments.text');
        $result = $query->toArray();

        if (isset($result[0])) {
            return $result[0]->sumManufacturerMoneyDeposit;
        }

        return 0;
    }

    /**
     * @return list<array{sumDepositReturned: float|int|string, monthAndYear?: string}>
     */
    public function getMonthlyDepositSumByManufacturer(int $manufacturerId, bool $groupByMonth): array
    {

        $conditions = $this->getManufacturerDepositConditions($manufacturerId);

        $query = $this->find('all',
        conditions: $conditions,
        order: $groupByMonth ? ['monthAndYear' => 'DESC'] : ['Payments.date_add' => 'DESC'],
        group: $groupByMonth ? 'monthAndYear' : null);

        $query->select(
            ['sumDepositReturned' => $query->func()->sum('Payments.amount')],
        );
        if ($groupByMonth) {
            $query->select(
                ['monthAndYear' => 'DATE_FORMAT(Payments.date_add, \'%Y-%c\')'],
            );
        }

        return $query->toArray();
    }

    /**
     * @param \App\Model\Entity\Payment[] $payments
     */
    public function onInvoiceCancellation(array $payments): void
    {
        foreach($payments  as $payment) {
            $payment->invoice_id = null;
            $this->save($payment);
        }
    }

    public function linkReturnedDepositWithInvoice(stdClass|Customer $data, int $invoiceId): void
    {
        foreach($data->returned_deposit['entities'] as $payment) {
            // important to get a fresh payment entity as amount field could be changed for cancellation invoices
            $payment = $this->get($payment->id);
            $payment->invoice_id = $invoiceId;
            $this->save($payment);
        }
    }

    public function getSum(int $customerId, int $type): float
    {
        $sumMap = $this->getSumByCustomerIdsAndType([$customerId], $type);
        return $sumMap[$customerId] ?? 0.0;
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, float>
     */
    public function getSumByCustomerIdsAndType(array $customerIds, int $type): array
    {
        return $this->getSumByCustomerIdsAndTypes($customerIds, [$type])[$type];
    }

    /**
     * @param list<int> $customerIds
     * @param list<int> $types
     * @return array<int, array<int, float>> type => customer id => sum
     */
    public function getSumByCustomerIdsAndTypes(array $customerIds, array $types): array
    {
        $sumMap = array_fill_keys($types, []);
        if (empty($customerIds)) {
            return $sumMap;
        }

        $query = $this->find('all', conditions: [
            $this->aliasField('id_customer IN') => $customerIds,
            $this->aliasField('id_manufacturer') => 0,
            $this->aliasField('status') => APP_ON,
            $this->aliasField('type IN') => $types,
        ]);
        $query->select([
            $this->aliasField('id_customer'),
            $this->aliasField('type'),
            'SumAmount' => $query->func()->sum($this->aliasField('amount')),
        ]);
        $query->groupBy([
            $this->aliasField('id_customer'),
            $this->aliasField('type'),
        ]);

        foreach ($query->toArray() as $sum) {
            $sumMap[(int) $sum->type][(int) $sum->id_customer] = (float) $sum->SumAmount;
        }

        return $sumMap;
    }
}
