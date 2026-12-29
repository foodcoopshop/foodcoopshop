<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.3
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use App\Services\DeliveryRhythmService;
use App\Services\PickupDayExceptionService;
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\AssertPagesForErrorsTrait;
use App\Test\TestCase\Traits\LoginTrait;

class ConfigurationsControllerTest extends AppCakeTestCase
{

    use AssertPagesForErrorsTrait;
    use AppIntegrationTestTrait;
    use LoginTrait;

    /**
     * needs to login as superadmin and logs user out automatically
     * @param string|array<string> $newValue
     */
    protected function changeConfigurationEditForm(string $configKey, string|array $newValue): void
    {
        $this->loginAsSuperadmin();
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        $configuration = $configurationsTable->find('all',
            conditions: [
                'Configurations.active' => APP_ON,
                'Configurations.name' => $configKey
            ]
        )->first();
        $this->post('/admin/configurations/edit/'.$configuration->name, [
           'Configurations' => [
               'value' => $newValue,
           ],
           'referer' => '/'
        ]);
    }

    public function testConfigurationEditFormFcsAppNameEmpty(): void
    {
        $this->changeConfigurationEditForm('FCS_APP_NAME', '');
        $this->assertResponseContains('Bitte gib den Namen der Foodcoop an.');
    }

    public function testConfigurationEditFormFcsAppNameNotEnoughChars(): void
    {
        $this->changeConfigurationEditForm('FCS_APP_NAME', 'Bla');
        $this->assertResponseContains('Die Anzahl der Zeichen muss zwischen 5 und 255 liegen.');
    }

    public function testConfigurationEditFormFcsBankAccountIbanNormalized(): void
    {
        $this->changeConfigurationEditForm('FCS_BANK_ACCOUNT_IBAN', 'at61 1904 3002 3457 3201');
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        $configuration = $configurationsTable->find('all', conditions: ['Configurations.name' => 'FCS_BANK_ACCOUNT_IBAN'])->first();
        $this->assertEquals('AT611904300234573201', $configuration->value);
    }

    public function testConfigurationEditFormFcsBankAccountIbanInvalid(): void
    {
        $this->changeConfigurationEditForm('FCS_BANK_ACCOUNT_IBAN', 'AT65 5645 4154 8748 8999');
        $this->assertResponseContains('Bitte gib einen gültigen IBAN ein.');
    }

    public function testConfigurationEditFormFcsBankAccountBicInvalid(): void
    {
        $this->changeConfigurationEditForm('FCS_BANK_ACCOUNT_BIC', 'ABC87878');
        $this->assertResponseContains('Bitte gib einen gültigen BIC ein.');
    }

    public function testConfigurationEditFormFcsRegistrationEmailTextStripTags(): void
    {
        $configurationName = 'FCS_REGISTRATION_EMAIL_TEXT';
        $newValue = '<b>HalloHallo</b>';
        $this->changeConfigurationEditForm($configurationName, $newValue);
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        $configuration = $configurationsTable->find('all',
            conditions: [
                'Configurations.name' => $configurationName
            ]
        )->first();
        $this->assertEquals($configuration->value, $newValue, 'html tags stripped');
    }

    public function testConfigurationEditFormFcsAppNameStripTags(): void
    {
        $this->changeConfigurationEditForm('FCS_APP_NAME', '<b>HalloHallo</b>');
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        $configuration = $configurationsTable->find('all',
            conditions: [
                'Configurations.name' => 'FCS_APP_NAME'
            ]
        )->first();
        $this->assertEquals($configuration->value, 'HalloHallo', 'html tags not stripped');
    }

    public function testConfigurationEditFormRegistrationNotificationEmailsRemoveWhitspace(): void
    {
        $this->changeConfigurationEditForm('FCS_REGISTRATION_NOTIFICATION_EMAILS', ' office@rothauer-it.com, office@foodcoopshop.com ');
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        $configuration = $configurationsTable->find('all',
            conditions: [
                'Configurations.name' => 'FCS_REGISTRATION_NOTIFICATION_EMAILS'
            ]
        )->first();
        $this->assertEquals($configuration->value, 'office@rothauer-it.com,office@foodcoopshop.com');
    }

    public function testConfigurationEditFormAccountingEmails(): void
    {
        $newValue = 'accounting-one@example.com,accounting-two@example.com';
        $this->changeConfigurationEditForm('FCS_ACCOUNTING_EMAIL', ' accounting-one@example.com , accounting-two@example.com ');
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');

        $configuration = $this->getTableLocator()->get('Configurations')->get('FCS_ACCOUNTING_EMAIL');
        $this->assertSame($newValue, $configuration->value);
    }

    public function testConfigurationEditFormAccountingEmailsRejectsInvalidAddress(): void
    {
        $this->changeConfigurationEditForm('FCS_ACCOUNTING_EMAIL', 'accounting@example.com,invalid');
        $this->assertResponseContains('Mindestens eine E-Mail-Adresse ist nicht gültig. Mehrere mit Komma trennen.');
    }

    public function testConfigurationEditFormBackupEmailAddressBccRemoveWhitespace(): void
    {
        $this->changeConfigurationEditForm('FCS_BACKUP_EMAIL_ADDRESS_BCC', ' backup-one@example.com , backup-two@example.com ');
        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');

        $configuration = $this->getTableLocator()->get('Configurations')->get('FCS_BACKUP_EMAIL_ADDRESS_BCC');
        $this->assertSame('backup-one@example.com,backup-two@example.com', $configuration->value);
    }

    public function testShowProductsForGuestsEnabledAndLoggedOut(): void
    {
        $this->changeConfiguration('FCS_SHOW_PRODUCTS_FOR_GUESTS', 1);
        $this->assertShowProductForGuestsEnabledOrLoggedIn($this->getTestUrlsForShowProductForGuests(), false);
    }

    public function testConfigurationEditFormFcsGlobalDeliveryBreak(): void
    {
        $this->changeConfigurationEditForm('FCS_NO_DELIVERY_DAYS_GLOBAL', ['2018-02-02','2018-02-09']);
        $this->assertResponseContains('Für die folgenden Liefertag(e) sind bereits Bestellungen vorhanden: 02.02.2018 (3x).');
    }

    public function testPickupDayExceptionsRenderedFormWithAddedAndRemovedRow(): void
    {
        $name = PickupDayExceptionService::CONFIGURATION_NAME;
        $rows = $this->getPickupDayExceptionRows();
        $this->changeConfiguration($name, (string) json_encode([$rows[0]]));
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getConfigurationEdit($name));

        $this->postRenderedForm($this->Slug->getConfigurationEdit($name), 'configurationEditForm', function (array $data) use ($rows): array {
            $this->assertSame($rows[0], $data['Configurations']['value'][0]);
            unset($data['Configurations']['value'][0]);
            $data['Configurations']['value'][2] = $rows[1];
            return $data;
        });

        $this->assertFlashMessage('Die Einstellung wurde erfolgreich geändert.');
        $this->assertSame(json_encode([$rows[1]]), $this->getTableLocator()->get('Configurations')->get($name)->value);
    }

    public function testPickupDayExceptionsRenderedFormRejectsUnknownField(): void
    {
        $name = PickupDayExceptionService::CONFIGURATION_NAME;
        $this->loginAsSuperadmin();
        $this->get($this->Slug->getConfigurationEdit($name));

        $this->postRenderedForm($this->Slug->getConfigurationEdit($name), 'configurationEditForm', function (array $data): array {
            $data['Configurations']['type'] = 'text';
            return $data;
        });

        $this->assertResponseCode(400);
        $this->assertSame('json', $this->getTableLocator()->get('Configurations')->get($name)->type);
    }

    /**
     * @return list<array{original_pickup_day: string, pickup_day: string, order_possible_until: string}>
     */
    private function getPickupDayExceptionRows(): array
    {
        $service = new PickupDayExceptionService();
        $days = array_slice(array_keys((new DeliveryRhythmService())->getNextWeeklyDeliveryDays()), 2, 2);
        return array_map(fn(string $day): array => [
            'original_pickup_day' => $day,
            'pickup_day' => $service->addDays($day, -1),
            'order_possible_until' => $service->addDays($day, -3),
        ], $days);
    }

    public function testShowProductsForGuestsDisabledAndLoggedIn(): void
    {
        $this->loginAsSuperadmin();
        $this->assertShowProductForGuestsEnabledOrLoggedIn($this->getTestUrlsForShowProductForGuests(), true);
    }

    public function testShowProductsForGuestsDisabledAndLoggedOut(): void
    {
        $this->logout();
        foreach ($this->getTestUrlsForShowProductForGuests() as $url) {
            $this->get($url);
            $this->assertRedirectToLoginPage();
        }
    }

    /**
     * @return list<string>
     */
    private function getTestUrlsForShowProductForGuests(): array
    {
        return [
            $this->Slug->getCategoryDetail(16, 'Fleischprodukte'),
            $this->Slug->getProductDetail(339, 'Kartoffel')
        ];
    }

    /**
     * @param string[] $testUrls
     */
    private function assertShowProductForGuestsEnabledOrLoggedIn(array $testUrls, bool $expectPrice): void
    {
        $this->assertPagesForErrors($testUrls);
        foreach ($testUrls as $url) {
            $this->get($url);
            $priceRegExp = '<span class="price pc-tip" tabindex="0" title=';
            $priceAssertFunction = 'assertRegExpWithUnquotedString';
            if (!$expectPrice) {
                $priceAssertFunction = 'assertDoesNotMatchRegularExpressionWithUnquotedString';
            }
            $this->{$priceAssertFunction}($priceRegExp, $this->_getBodyAsString(), 'price expected: ' . $expectPrice);
        }
    }
}
