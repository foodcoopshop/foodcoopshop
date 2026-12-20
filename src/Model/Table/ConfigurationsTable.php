<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use App\Model\Traits\MultipleEmailsRuleTrait;
use App\Model\Traits\NoDeliveryDaysOrdersExistTrait;
use App\Model\Traits\ProductCacheClearAfterSaveAndDeleteTrait;
use Cake\Validation\Validator;
use App\Model\Traits\NumberRangeValidatorTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\Event\EventInterface;
use ArrayObject;
use App\Controller\Component\StringComponent;
use App\Services\BankAccountService;
use Cake\Routing\Router;
use App\Services\PickupDayExceptionService;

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
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\Configuration>
 */
class ConfigurationsTable extends AppTable
{

    use NumberRangeValidatorTrait;
    use MultipleEmailsRuleTrait;
    use NoDeliveryDaysOrdersExistTrait;
    use ProductCacheClearAfterSaveAndDeleteTrait;

    public function initialize(array $config): void
    {
        $this->setTable('configuration');
        parent::initialize($config);
        $this->setPrimaryKey('name');
    }

    /**
     * @param EventInterface<\App\Model\Table\ConfigurationsTable> $event
     * @param ArrayObject<string, mixed> $data
     * @param ArrayObject<string, mixed> $options
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        $request = Router::getRequest();
        $configurationName = $request?->getParam('pass')[0] ?? '';
        if (in_array($configurationName , ['FCS_REGISTRATION_NOTIFICATION_EMAILS', 'FCS_ACCOUNTING_EMAIL', 'FCS_BACKUP_EMAIL_ADDRESS_BCC',])) {
            $data['value'] = StringComponent::removeWhitespace($data['value']);
        }
        if (in_array($configurationName , ['FCS_BANK_ACCOUNT_IBAN', 'FCS_BANK_ACCOUNT_BIC',]) && isset($data['value'])) {
            $data['value'] = BankAccountService::normalize((string) $data['value']);
        }
    }

    public function getVersion(): string
    {
        $versionFileWithPath = ROOT . DS . 'VERSION.txt';
        if (!file_exists($versionFileWithPath)) {
            throw new \Exception('version file not found: ' . $versionFileWithPath);
        }
        $file = fopen($versionFileWithPath, "r");
        $version = fgets($file);
        return $version;
    }

    public function validationFcsFacebookUrl(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->urlWithProtocol('value', __('Please_enter_a_valid_internet_address.'));
        return $validator;
    }

    public function validationFcsInstagramUrl(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->urlWithProtocol('value', __('Please_enter_a_valid_internet_address.'));
        return $validator;
    }

    public function validationFcsAppEmail(Validator $validator): Validator
    {
        $validator->notEmptyString('value', __('Please_enter_an_email_address.'));
        $validator->email('value', true, __('The_email_address_is_not_valid.'));
        return $validator;
    }

    public function validationFcsAccountingEmail(Validator $validator): Validator
    {
        $validator->notEmptyString('value', __('Please_enter_an_email_address.'));
        $validator->add('value', 'multipleEmails', [
            'rule' => 'ruleMultipleEmails',
            'provider' => 'table',
            'message' => __('At_least_one_email_is_not_valid._Please_separate_multiple_with_comma.')
        ]);
        return $validator;
    }

    public function validationFcsRegistrationNotificationEmails(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'multipleEmails', [
            'rule' => 'ruleMultipleEmails',
            'provider' => 'table',
            'message' => __('At_least_one_email_is_not_valid._Please_separate_multiple_with_comma.')
        ]);
        return $validator;
    }

    public function validationFcsBackupEmailAddressBcc(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'multipleEmails', [
            'rule' => 'ruleMultipleEmails',
            'provider' => 'table',
            'message' => __('At_least_one_email_is_not_valid._Please_separate_multiple_with_comma.')
        ]);
        return $validator;
    }

    public function validationFcsMinimalCreditBalance(Validator $validator): Validator
    {
        $validator->numeric('value', __('Decimals_are_not_allowed.'));
        $validator = $this->getNumberRangeValidator($validator, 'value', -1000, 1000);
        return $validator;
    }

    public function validationFcsCheckCreditBalanceLimit(Validator $validator): Validator
    {
        $validator->numeric('value', __('Decimals_are_not_allowed.'));
        $validator = $this->getNumberRangeValidator($validator, 'value', -100, 500);
        return $validator;
    }

    public function validationFcsNoDeliveryDaysGlobal(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'noDeliveryDaysOrdersExist', [
            'provider' => 'table',
            'rule' => 'noDeliveryDaysOrdersExist'
        ]);
        return $validator;
    }

    public function validationFcsPickupDayExceptions(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'pickupDayExceptions', [
            'rule' => fn($value) => implode('<br />', (new PickupDayExceptionService())->validate((string) $value)) ?: true,
        ]);
        return $validator;
    }

    public function validationFcsNewsletterEnabled(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsMemberTypesEnabled(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsInfoChannels(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'channels', [
            'rule' => static function (string $value): bool {
                return array_diff(explode(',', $value), ['1', '2', '3',]) === [];
            },
            'message' => __('The info channel is not valid.'),
        ]);
        return $validator;
    }

    public function validationFcsShowProductsForGuests(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsSaveStorageLocationForProducts(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsUserFeedbackEnabled(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsShowProductPriceForGuests(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsDefaultNewMemberActive(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsShowFoodcoopshopBacklink(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsFeedbackToProductsEnabled(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsOrderCommentEnabled(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsAllowOrdersForDeliveryRhythmOneOrTwoWeeksOnlyInWeekBeforeDelivery(Validator $validator): Validator
    {
        return $this->getBooleanValidator($validator, 'value');
    }

    public function validationFcsProductAvailabilityLow(Validator $validator): Validator
    {
        $validator->numeric('value', __('Decimals_are_not_allowed.'));
        return $this->getNumberRangeValidator($validator, 'value', 0, 50);
    }

    public function validationFcsDaysShowProductAsNew(Validator $validator): Validator
    {
        $validator->numeric('value', __('Decimals_are_not_allowed.'));
        return $this->getNumberRangeValidator($validator, 'value', 0, 60);
    }

    public function validationFcsCashlessPaymentAddType(Validator $validator): Validator
    {
        $values = array_keys(Configure::read('app.configurationHelper')->getCashlessPaymentAddTypeOptions());
        return $validator->inList('value', $values, __('The_following_values_are_valid:') . ' ' . implode(', ', $values));
    }

    public function validationFcsBlogPostsOnProductPages(Validator $validator): Validator
    {
        $values = array_keys(Configure::read('app.configurationHelper')->getBlogPostsOnProductPagesOptions());
        return $validator->inList('value', $values, __('The_following_values_are_valid:') . ' ' . implode(', ', $values));
    }

    public function validationFcsFontHeaderPromoTitle(Validator $validator): Validator
    {
        $values = array_keys(Configure::read('app.configurationHelper')->getFontDropdownOptions());
        return $validator->inList('value', $values, __('The_following_values_are_valid:') . ' ' . implode(', ', $values));
    }

    public function validationFcsFontBlockHeading(Validator $validator): Validator
    {
        $values = array_keys(Configure::read('app.configurationHelper')->getFontDropdownOptions());
        return $validator->inList('value', $values, __('The_following_values_are_valid:') . ' ' . implode(', ', $values));
    }

    public function validationFcsAppName(Validator $validator): Validator
    {
        $validator->notEmptyString('value', __('Please_enter_the_name_of_the_foodcoop.'));
        $validator = $this->getLengthBetweenValidator($validator, 'value', 5, 255);
        return $validator;
    }

    public function validationFcsBankAccountHolder(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        return $this->getLengthBetweenValidator($validator, 'value', 0, 70);
    }

    public function validationFcsBankAccountIban(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'iban', [
            'rule' => 'iban',
            'message' => __('Please_enter_a_valid_IBAN.'),
        ]);
        return $validator;
    }

    public function validationFcsBankAccountBic(Validator $validator): Validator
    {
        $validator->allowEmptyString('value');
        $validator->add('value', 'validFormat', [
            'rule' => ['custom', BIC_REGEX],
            'message' => __('Please_enter_a_valid_BIC.'),
        ]);
        return $validator;
    }

    private function getLengthBetweenValidator(Validator $validator, string $field, int $min, int $max): Validator
    {
        $message = __('The_amount_of_characters_needs_to_be_between_{0}_and_{1}.', [$min, $max]);
        $validator->lengthBetween($field, [$min, $max], $message);
        return $validator;
    }

    /**
     * @param array<int|string, mixed> $customConditions
     * @return SelectQuery<\App\Model\Entity\Configuration>
     */
    public function getConfigurations(array $customConditions = []): SelectQuery
    {
        $conditions = array_merge([
            $this->aliasField('active') => APP_ON,
        ], $customConditions);

        $configurations = $this->find('all',
            conditions: $conditions,
            order: [
                $this->aliasField('position') => 'ASC',
            ],
        );
        /** @var SelectQuery<\App\Model\Entity\Configuration> $configurations */
        return $configurations;
    }

    public function loadConfigurations(): void
    {
        $configurations = $this->getConfigurations();
        foreach ($configurations as $configuration) {
            Configure::write('appDb.' . $configuration->name, $configuration->value);
        }
    }
}
