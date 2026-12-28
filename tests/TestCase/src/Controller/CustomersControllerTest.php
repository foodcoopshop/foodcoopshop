<?php
declare(strict_types=1);

/**
 *
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use App\Model\Entity\Address;
use App\Model\Entity\Customer;
use App\Model\Entity\Payment;
use Authentication\PasswordHasher\DefaultPasswordHasher;

class CustomersControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testExportCustomers(): void
    {
        $this->loginAsSuperadmin();
        $this->get('/admin/customers/export?active=1');

        $this->assertResponseOk();
        $this->assertResponseContains('Id;Name;PLZ;Ort;"Straße + Nummer";Adresszusatz;Handy;Telefon;Gruppe;E-Mail;Status;Guthaben;Bestell-Erinnerung;Guthaben-Erinnerung;Reg.-Datum;"Letzter Abholtag";Kommentar');
        $this->assertResponseContains('87;"Demo Mitglied";4644;Scharnstein;"Demostrasse 4";;0664/000000000;;Mitglied;fcs-demo-mitglied@mailinator.com;1;100.000,00;1;1;02.12.2014;;');
    }

    public function testInfoChannelsDisplayedInConfigurations(): void
    {
        $this->loginAsSuperadmin();
        foreach (['1,2,3' => 'WhatsApp, Signal, SMS', '2' => 'Signal', '' => 'Keiner',] as $channels => $label) {
            $this->changeConfiguration('FCS_INFO_CHANNELS', (string) $channels);
            $this->get('/admin/configurations');
            $this->assertResponseOk();
            $this->assertResponseContains('<td>' . $label . '</td>');
        }
    }

    public function testMemberTypeFilter(): void
    {
        $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', '1');
        $this->changeCustomer(Configure::read('test.customerId'), 'member_type', Customer::MEMBER_TYPE_ACTIVE);
        $this->changeCustomer(Configure::read('test.adminId'), 'member_type', Customer::MEMBER_TYPE_PASSIVE);
        $this->loginAsSuperadmin();

        $this->get('/admin/customers?member_type=' . Customer::MEMBER_TYPE_ACTIVE);
        $this->assertResponseOk();
        $this->assertResponseContains('name="member_type"');
        $this->assertResponseContains('Customers.member_type');
        $this->assertResponseContains('<td class="center">' . Customer::getMemberTypeOptions()[Customer::MEMBER_TYPE_ACTIVE] . '</td>');
        $this->assertResponseContains('data-customer-id="87"');
        $this->assertResponseNotContains('data-customer-id="88"');
        $this->assertResponseNotContains('data-customer-id="92"');

        $this->get('/admin/customers?member_type=' . Customer::MEMBER_TYPE_PASSIVE);
        $this->assertResponseOk();
        $this->assertResponseContains('<td class="center">' . Customer::getMemberTypeOptions()[Customer::MEMBER_TYPE_PASSIVE] . '</td>');
        $this->assertResponseContains('data-customer-id="88"');
        $this->assertResponseNotContains('data-customer-id="87"');

        $this->get('/admin/customers?sort=Customers.member_type&direction=desc');
        $this->assertResponseOk();
        $this->assertResponseRegExp('/data-customer-id="88".*data-customer-id="87"/s');

        foreach (['', 'invalid', '0', '3',] as $value) {
            $this->get('/admin/customers?member_type=' . $value);
            $this->assertResponseOk();
            $this->assertResponseContains('data-customer-id="87"');
            $this->assertResponseContains('data-customer-id="88"');
            $this->assertResponseContains('data-customer-id="92"');
        }
    }

    public function testMemberTypeFilterDisabledByDefault(): void
    {
        $this->loginAsSuperadmin();
        $this->get('/admin/customers?member_type=' . Customer::MEMBER_TYPE_ACTIVE);
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="member_type"');
        $this->assertResponseNotContains('Customers.member_type');
        $this->assertResponseContains('data-customer-id="87"');
        $this->assertResponseContains('data-customer-id="88"');
        $this->assertResponseContains('data-customer-id="92"');
    }

    public function testMemberTypesEditableInOwnProfile(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="Customers[member_type]"');

        $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', '1');
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
        $this->assertResponseContains('name="Customers[member_type]"');
        $data = [
            'Customers' => [
                'firstname' => 'Demo',
                'lastname' => 'Mitglied',
                'address_customer' => ['email' => Configure::read('test.loginEmailCustomer'),],
            ],
            'referer' => '/',
        ];
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = Configure::read('test.customerId');
        foreach (Customer::getMemberTypeOptions() as $memberType => $label) {
            $data['Customers']['member_type'] = $memberType;
            $this->post($this->Slug->getCustomerProfile(), $data);
            $this->assertResponseCode(302);
            $this->assertSame($memberType, $customersTable->get($customerId)->member_type);
            $this->get($this->Slug->getCustomerProfile());
            $this->assertResponseContains('<option value="' . $memberType . '" selected="selected">' . $label . '</option>');
        }
        foreach (['', 0, 3,] as $value) {
            $data['Customers']['member_type'] = $value;
            $this->post($this->Slug->getCustomerProfile(), $data);
            $this->assertResponseCode(200);
            $this->assertSame(Customer::MEMBER_TYPE_PASSIVE, $customersTable->get($customerId)->member_type);
            $this->assertResponseContains($value === '' ? 'Bitte wähle eine Mitgliedsart aus.' : 'Die Mitgliedsart ist nicht gültig.');
        }
        unset($data['Customers']['member_type']);
        $this->post($this->Slug->getCustomerProfile(), $data);
        $this->assertResponseContains('Bitte wähle eine Mitgliedsart aus.');
        $this->assertSame(Customer::MEMBER_TYPE_PASSIVE, $customersTable->get($customerId)->member_type);
    }

    public function testMemberTypesDisplayedInConfigurations(): void
    {
        $this->loginAsSuperadmin();
        foreach (['0' => __('no'), '1' => __('yes'),] as $value => $label) {
            $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', (string) $value);
            $this->get('/admin/configurations');
            $this->assertResponseOk();
            $this->assertResponseContains('Mitgliedsart: Aktiv / Passiv');
            $this->assertResponseContains('<td>' . $label . '</td>');
        }
    }

    public function testMemberTypesConfigurationValidation(): void
    {
        $configurationsTable = $this->getTableLocator()->get('Configurations');
        foreach ([
            'fcsMemberTypesEnabled',
            'fcsNewsletterEnabled',
            'fcsShowProductsForGuests',
            'fcsSaveStorageLocationForProducts',
            'fcsUserFeedbackEnabled',
            'fcsShowProductPriceForGuests',
            'fcsDefaultNewMemberActive',
            'fcsShowFoodcoopshopBacklink',
            'fcsFeedbackToProductsEnabled',
            'fcsOrderCommentEnabled',
            'fcsAllowOrdersForDeliveryRhythmOneOrTwoWeeksOnlyInWeekBeforeDelivery',
        ] as $validatorName) {
            $validator = $configurationsTable->getValidator($validatorName);
            foreach ([0, 1, '0', '1',] as $value) {
                $this->assertEmpty($validator->validate(['value' => $value,]));
            }
            foreach ([-1, 2, 'invalid', '', null,] as $value) {
                $this->assertNotEmpty($validator->validate(['value' => $value,]));
            }
        }
    }

    public function testInfoChannelColumnsAndFilters(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->changeCustomer(Configure::read('test.customerId'), 'info_channel', 2);
        $this->changeCustomer(Configure::read('test.adminId'), 'info_channel', 1);
        $this->loginAsSuperadmin();
        $this->get('/admin/customers?info_channel=2');
        $this->assertResponseOk();
        $this->assertResponseContains('Customers.info_channel');
        $this->assertResponseContains('name="info_channel"');
        $this->assertResponseContains('<td class="center">Signal</td>');
        $this->assertResponseContains('data-customer-id="87"');
        $this->assertResponseNotContains('data-customer-id="88"');
        $this->assertResponseNotContains('data-customer-id="92"');

        $this->get('/admin/customers?info_channel=1&sort=Customers.info_channel&direction=desc');
        $this->assertResponseOk();
        $this->assertResponseContains('data-customer-id="88"');
        $this->assertResponseNotContains('data-customer-id="87"');
        $this->assertResponseNotContains('data-customer-id="92"');

        $this->get('/admin/customers?info_channel=0');
        $this->assertResponseOk();
        $this->assertResponseNotContains('<td class="center">Keiner</td>');
        $this->assertResponseContains('<option value="0" selected="selected">---</option>');
        $this->assertResponseContains('data-customer-id="92"');
        $this->assertResponseNotContains('data-customer-id="87"');
        $this->assertResponseNotContains('data-customer-id="88"');

        $this->get('/admin/customers?info_channel=');
        $this->assertResponseOk();
        $this->assertResponseContains('data-customer-id="87"');
        $this->assertResponseContains('data-customer-id="88"');
        $this->assertResponseContains('data-customer-id="92"');
    }

    public function testInfoChannelHiddenWhenNoChannelsConfigured(): void
    {
        $this->loginAsSuperadmin();
        $this->get('/admin/customers?info_channel=1');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Customers.info_channel');
        $this->assertResponseNotContains('name="info_channel"');
        $this->assertResponseNotContains('btn-clipboard-mobile');
        $this->assertResponseContains('data-customer-id="87"');

        $this->changeConfiguration('FCS_INFO_CHANNELS', '3');
        $this->get('/admin/customers');
        $this->assertResponseOk();
        $this->assertResponseContains('Customers.info_channel');
        $this->assertResponseContains('name="info_channel"');
        $this->assertResponseContains('btn-clipboard-mobile');
        $this->assertResponseContains('data-mobile="0664/000000000"');
    }

    public function testProfileInfoChannelVisibilityMatchesConfiguration(): void
    {
        $this->loginAsCustomer();
        foreach (['', '1', '2', '3', '1,2,3',] as $channels) {
            $this->changeConfiguration('FCS_INFO_CHANNELS', $channels);
            $this->get($this->Slug->getCustomerProfile());
            $this->assertResponseOk();
            if ($channels === '') {
                $this->assertResponseNotContains('name="Customers[info_channel]"');
                continue;
            }
            $this->assertResponseContains('name="Customers[info_channel]"');
            foreach (Customer::CHANNEL_TYPE_MAP as $channel => $label) {
                $option = '<option value="' . $channel . '">' . $label . '</option>';
                if (in_array((string) $channel, explode(',', $channels), true)) {
                    $this->assertResponseContains($option);
                } else {
                    $this->assertResponseNotContains($option);
                }
            }
        }
    }

    public function testInfoChannelsEditableInOwnProfile(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->loginAsCustomer();
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
        $this->assertResponseContains('name="Customers[info_channel]"');

        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = Configure::read('test.customerId');
        $data = [
            'Customers' => [
                'firstname' => 'Demo',
                'lastname' => 'Mitglied',
                'info_channel' => 2,
                'address_customer' => ['email' => Configure::read('test.loginEmailCustomer'),],
            ],
            'referer' => '/',
        ];
        $this->post($this->Slug->getCustomerProfile(), $data);
        $this->assertResponseCode(302);
        $customer = $customersTable->get($customerId);
        $this->assertEquals(2, $customer->info_channel);

        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseContains('<option value="2" selected="selected">Signal</option>');
        foreach ([1, 3, 0,] as $channel) {
            $data['Customers']['info_channel'] = $channel;
            $this->post($this->Slug->getCustomerProfile(), $data);
            $this->assertResponseCode(302);
            $this->assertEquals($channel, $customersTable->get($customerId)->info_channel);
        }

        $this->changeConfiguration('FCS_INFO_CHANNELS', '1');
        $data['Customers']['info_channel'] = 2;
        $this->post($this->Slug->getCustomerProfile(), $data);
        $this->assertResponseContains('Der Infokanal ist nicht gültig.');
        $this->assertEquals(0, $customersTable->get($customerId)->info_channel);
    }

    public function testInfoChannelDescriptionsInProfile(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->loginAsCustomer();
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
    }

    public function testGetCustomersForDropdownAsSuperadminWithAllManufacturers(): void
    {
        $this->loginAsSuperadmin();
        $this->ajaxGet('/admin/customers/ajaxGetCustomersForDropdown/1');
        $response = $this->getJsonDecodedResponse();
        $expectedDropdownData = json_decode(json_encode([
            ['value' => '', 'text' => 'alle Mitglieder'],
            ['label' => 'Mitglieder: aktiv', 'options' => [
                ['value' => '88', 'text' => 'Demo Admin'],
                ['value' => '87', 'text' => 'Demo Mitglied'],
                ['value' => '92', 'text' => 'Demo Superadmin'],
            ]],
            ['label' => 'Hersteller: aktiv', 'options' => [
                ['value' => '91', 'text' => 'Demo Fleisch-Hersteller'],
                ['value' => '89', 'text' => 'Demo Gemüse-Hersteller'],
                ['value' => '90', 'text' => 'Demo Milch-Hersteller'],
            ]],
            ['label' => 'Mitglieder: inaktiv', 'options' => [
                ['value' => '93', 'text' => 'Demo SB-Kunde'],
            ]],
        ]));
        $this->assertEquals($expectedDropdownData, $response->dropdownData);
    }

    public function testGetCustomersForDropdownAsCustomerWithAllManufacturers(): void
    {
        $this->loginAsCustomer();
        $this->ajaxGet('/admin/customers/ajaxGetCustomersForDropdown/1');
        $response = $this->getJsonDecodedResponse();
        $expectedDropdownData = json_decode(json_encode([
            ['value' => '', 'text' => 'alle Mitglieder'],
            ['label' => 'Mitglieder: aktiv', 'options' => [
                ['value' => '87', 'text' => 'Demo Mitglied'],
            ]],
        ]));
        $this->assertEquals($expectedDropdownData, $response->dropdownData);
    }

    public function testGetCustomersForDropdownAsManufacturerIsForbidden(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->ajaxGet('/admin/customers/ajaxGetCustomersForDropdown/1');
        $this->assertAccessDeniedFlashMessage();
    }

    public function testEditGroupAsSuperadmin(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $this->loginAsSuperadmin();
        $customerId = Configure::read('test.customerId');
        $this->ajaxPost('/admin/customers/ajaxEditGroup', [
            'customerId' => $customerId,
            'groupId' => Customer::GROUP_ADMIN,
        ]);
        $customer = $customersTable->find('all',
            conditions: [
                'Customers.id_customer' => $customerId,
            ],
        )->first();
        $this->assertEquals(Customer::GROUP_ADMIN, $customer->id_default_group);
    }

    public function testEditGroupAsAdmin(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $this->loginAsAdmin();
        $customerId = Configure::read('test.customerId');
        $this->ajaxPost('/admin/customers/ajaxEditGroup', [
            'customerId' => $customerId,
            'groupId' => Customer::GROUP_SUPERADMIN,
        ]);
        $customer = $customersTable->find('all',
            conditions: [
                'Customers.id_customer' => $customerId,
            ],
        )->first();
        $this->assertEquals(Customer::GROUP_MEMBER, $customer->id_default_group);
    }

    public function testEditAndChangeStatusOfSuperadminAsAdminIsForbidden(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $superadminId = (int) Configure::read('test.superadminId');
        $oldSuperadmin = $customersTable->get($superadminId, contain: ['AddressCustomers']);
        $this->loginAsAdmin();

        $this->get($this->Slug->getCustomerEdit($superadminId));
        $this->assertAccessDeniedFlashMessage();
        $this->post($this->Slug->getCustomerEdit($superadminId), $this->getProfileData('New City', 'new-superadmin@mailinator.com', []));
        $this->assertAccessDeniedFlashMessage();
        foreach (['/0/0', '/1/1'] as $params) {
            $this->post('/admin/customers/changeStatus/' . $superadminId . $params);
            $this->assertAccessDeniedFlashMessage();
        }

        $superadmin = $customersTable->get($superadminId, contain: ['AddressCustomers']);
        $this->assertEquals($oldSuperadmin->toArray(), $superadmin->toArray());
        $this->assertEquals($oldSuperadmin->passwd, $superadmin->passwd);

        $this->get('/admin/customers');
        $this->assertResponseOk();
        $this->assertResponseNotContains('change-active-state-' . $superadminId);
        $this->assertResponseContains('change-active-state-' . Configure::read('test.customerId'));
    }

    public function testEditAndChangeStatusAsAdminIsAllowedForSameAndLowerGroups(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = (int) Configure::read('test.customerId');
        $this->loginAsAdmin();

        foreach ([Customer::GROUP_MEMBER, Customer::GROUP_ADMIN] as $groupId) {
            $customersTable->updateAll(['id_default_group' => $groupId], ['id_customer' => $customerId]);
            $city = 'New City ' . $groupId;
            $this->post($this->Slug->getCustomerEdit($customerId), $this->getProfileData($city, Configure::read('test.loginEmailCustomer'), []));
            $customer = $customersTable->get($customerId, contain: ['AddressCustomers']);
            $this->assertEquals($city, $customer->address_customer->city);

            foreach ([0, 1] as $status) {
                $this->post('/admin/customers/changeStatus/' . $customerId . '/' . $status . '/0');
                $this->assertEquals($status, (int) $customersTable->get($customerId)->active);
            }
        }
    }

    public function testChangeStatusOfSuperadminAsSuperadmin(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = (int) Configure::read('test.customerId');
        $customersTable->updateAll(['id_default_group' => Customer::GROUP_SUPERADMIN], ['id_customer' => $customerId]);
        $this->loginAsSuperadmin();
        $this->post('/admin/customers/changeStatus/' . $customerId . '/0/0');
        $this->assertEquals(0, (int) $customersTable->get($customerId)->active);
    }

    public function testCustomerEdit(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $this->loginAsSuperadmin();
        $data = [
            'Customers' => [
                'firstname' => 'John',
                'lastname' => 'Doe',
                'address_customer' => [
                    'email' => Configure::read('test.loginEmailSuperadmin'),
                    'postcode' => 5555,
                    'city' => 'Demo City',
                    'phone_mobile' => '06604343434',
                    'phone' => '06604343434',
                    'address2' => 'Top 2',
                ],
            ],
            'referer' => '/',
        ];
        $this->post($this->Slug->getCustomerEdit(Configure::read('test.superadminId')), $data);

        $customer = $customersTable->find('all',
            conditions: [
                'Customers.id_customer' => Configure::read('test.superadminId'),
            ],
            contain: [
                'AddressCustomers',
            ],
        )->first();

        $this->assertEquals($data['Customers']['firstname'], $customer->firstname);
        $this->assertEquals($data['Customers']['lastname'], $customer->lastname);
        $this->assertEquals($data['Customers']['address_customer']['email'], $customer->email);
        $this->assertEquals($data['Customers']['address_customer']['postcode'], $customer->address_customer->postcode);
        $this->assertEquals($data['Customers']['address_customer']['address2'], $customer->address_customer->address2);
        $this->assertEquals($data['Customers']['address_customer']['city'], $customer->address_customer->city);
        $this->assertEquals($data['Customers']['address_customer']['phone'], $customer->address_customer->phone);
        $this->assertEquals($data['Customers']['address_customer']['phone_mobile'], $customer->address_customer->phone_mobile);

    }

    public function testChangePasswordNotOk(): void
    {

        $this->loginAsSuperadmin();

        $data = [
            'Customers' => [
                'passwd_old' => 'test',
                'passwd_1' => '1234567',
                'passwd_2' => '123',
            ],
        ];
        $this->post($this->Slug->getChangePassword(), $data);
        $this->assertResponseContains('Dein altes Passwort ist leider falsch.');
        $this->assertResponseContains('Die Passwörter stimmen nicht überein.');
        $this->assertResponseContains('Das Passwort muss aus mindestens 8 Zeichen bestehen.');

    }

    public function testChangePasswordWithoutValidOldPasswordIsForbidden(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = (int) Configure::read('test.customerId');
        $otherCustomerId = (int) Configure::read('test.adminId');
        // password of the other customer is known
        $customersTable->updateAll(['passwd' => (new DefaultPasswordHasher())->hash('known-password')], ['id_customer' => $otherCustomerId]);
        $oldPassword = $customersTable->get($customerId)->passwd;

        $newPasswords = ['passwd_1' => '12345678', 'passwd_2' => '12345678'];
        $wrongMessage = 'Dein altes Passwort ist leider falsch.';
        $requests = [
            [['Customers' => $newPasswords], 'Bitte gib dein altes Passwort ein.'],
            [['Customers' => ['passwd_old' => ''] + $newPasswords], 'Bitte gib dein altes Passwort ein.'],
            [['Customers' => ['passwd_old' => 'known-password', 'id_customer' => $otherCustomerId] + $newPasswords], $wrongMessage],
            [['Customers' => ['passwd_old' => 'known-password'] + $newPasswords, 'id_customer' => $otherCustomerId], $wrongMessage],
            [['Customers' => ['passwd_old' => 'foodcoopshop']], 'Bitte gib dein neues Passwort ein.'],
            [['Customers' => 'invalid'], 'Bitte gib dein altes Passwort ein.'],
            // validated and saved values must not differ
            [['Customers' => ['passwd_old' => 'foodcoopshop', 'passwd_1' => 'short', 'passwd_2' => 'short']] + $newPasswords, 'Das Passwort muss aus mindestens 8 Zeichen bestehen.'],
        ];
        $this->loginAsCustomer();
        foreach ($requests as [$data, $message]) {
            $this->postWithoutFormProtection($this->Slug->getChangePassword(), $data);
            $this->assertResponseOk();
            $this->assertResponseContains($message);
            $this->assertEquals($oldPassword, $customersTable->get($customerId)->passwd);
        }
    }

    public function testChangePasswordOk(): void
    {

        $this->loginAsSuperadmin();

        $customersTable = $this->getTableLocator()->get('Customers');
        $oldCustomer = $customersTable->find('all',
        conditions: [
            'Customers.id_customer' => Configure::read('test.superadminId'),
        ],
        )->first();

        $newPassword = '12345678';
        $data = [
            'Customers' => [
                'passwd_old' => 'foodcoopshop',
                'passwd_1' => $newPassword,
                'passwd_2' => $newPassword,
            ],
        ];
        $this->post($this->Slug->getChangePassword(), $data);
        $this->assertFlashMessage('Dein neues Passwort wurde erfolgreich gespeichert.');

        $newCustomer = $customersTable->find('all',
            conditions: [
                'Customers.id_customer' => Configure::read('test.superadminId'),
            ],
        )->first();

        $this->assertNotEquals($oldCustomer->passwd, $newCustomer->passwd);

    }

    public function testFormProtectionCannotBeDisabledWithJsonAcceptHeader(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = (int) Configure::read('test.customerId');
        $oldPassword = $customersTable->get($customerId)->passwd;

        $this->loginAsCustomer();
        $this->ajaxPost($this->Slug->getChangePassword(), [
            'Customers' => [
                'passwd_old' => 'foodcoopshop',
                'passwd_1' => '12345678',
                'passwd_2' => '12345678',
            ],
        ]);
        $this->assertResponseCode(400);
        $this->assertEquals($oldPassword, $customersTable->get($customerId)->passwd);
    }

    public function testAjaxPrefixIsUsedInJavascript(): void
    {
        $files = array_merge(
            glob(ROOT . '/webroot/js/{,modal/}*.js', GLOB_BRACE) ?: [],
            glob(ROOT . '/plugins/*/webroot/js/{,modal/}*.js', GLOB_BRACE) ?: [],
        );
        $urls = ['ajaxCall' => [], 'postForm' => []];
        foreach ($files as $file) {
            preg_match_all("~Helper\.(ajaxCall|postForm)\(\s*'(/(?:admin|network)/[a-z-]+/([\w-]+))~", (string) file_get_contents($file), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $urls[$match[1]][$match[2]] = $match[3];
            }
        }
        $this->assertNotEmpty($urls['ajaxCall']);
        $this->assertNotEmpty($urls['postForm']);
        foreach ($urls['ajaxCall'] as $url => $action) {
            $this->assertStringStartsWith('ajax', $action, $url);
        }
        foreach ($urls['postForm'] as $url => $action) {
            $this->assertStringStartsNotWith('ajax', $action, $url);
        }
    }

    public function testAjaxActionStillRequiresCsrfToken(): void
    {
        $this->loginAsSuperadmin();
        $this->_csrfToken = false;
        $this->ajaxPost('/admin/customers/ajaxEditComment/', [
            'customerId' => Configure::read('test.customerId'),
            'customerComment' => 'comment',
        ]);
        $this->assertResponseCode(403);
    }

    public function testChangePasswordIgnoresAdditionalFieldsAndAssociations(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $customersTable = $this->getTableLocator()->get('Customers');
        $paymentsTable = $this->getTableLocator()->get('Payments');
        $orderDetailsTable = $this->getTableLocator()->get('OrderDetails');
        $oldCustomer = $customersTable->get($customerId);
        $oldPaymentsCount = $paymentsTable->find()->count();
        $oldOrderDetail = $orderDetailsTable->find()->firstOrFail();
        $this->assertNotEquals($customerId, $oldOrderDetail->id_customer);

        $this->loginAsCustomer();
        $this->postWithoutFormProtection($this->Slug->getChangePassword(), [
            'Customers' => [
                'passwd_old' => 'foodcoopshop',
                'passwd_1' => '12345678',
                'passwd_2' => '12345678',
                'firstname' => '<script>alert(1)</script>',
                'email' => Configure::read('test.loginEmailVegetableManufacturer'),
                'payments' => [
                    ['type' => Payment::TYPE_PRODUCT, 'amount' => 9999, 'status' => APP_ON, 'approval' => APP_ON],
                ],
                'active_order_details' => [
                    ['id_order_detail' => $oldOrderDetail->id_order_detail, 'total_price_tax_incl' => 777],
                ],
            ],
            'id_customer' => $customerId,
        ]);
        $this->assertFlashMessage('Dein neues Passwort wurde erfolgreich gespeichert.');

        $newCustomer = $customersTable->get($customerId);
        $this->assertNotEquals($oldCustomer->passwd, $newCustomer->passwd);
        $this->assertEquals($oldCustomer->firstname, $newCustomer->firstname);
        $this->assertEquals($oldCustomer->email, $newCustomer->email);
        $this->assertEquals($oldPaymentsCount, $paymentsTable->find()->count());
        $newOrderDetail = $orderDetailsTable->get($oldOrderDetail->id_order_detail);
        $this->assertEquals($oldOrderDetail->id_customer, $newOrderDetail->id_customer);
        $this->assertEquals($oldOrderDetail->total_price_tax_incl, $newOrderDetail->total_price_tax_incl);
    }

    public function testProfileIgnoresAddressKeys(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $foreignAddress = $this->getAddressByEmail(Configure::read('test.loginEmailSuperadmin'));
        $ownAddress = $this->getAddressByEmail(Configure::read('test.loginEmailCustomer'));
        $keys = [
            'id_address' => $foreignAddress->id_address,
            'id_customer' => $foreignAddress->id_customer,
            'id_manufacturer' => 4,
        ];

        $this->loginAsCustomer();
        // the marshaller merges data nested in the table alias
        foreach ([$keys, ['AddressCustomers' => $keys]] as $i => $additionalData) {
            $city = 'New City ' . $i;
            $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $this->getProfileData($city, $ownAddress->email, $additionalData));
            $this->assertFlashMessage('Dein Profil wurde geändert.');

            $newOwnAddress = $this->getAddressByEmail($ownAddress->email);
            $this->assertEquals($city, $newOwnAddress->city);
            $this->assertEquals($ownAddress->id_address, $newOwnAddress->id_address);
            $this->assertEquals($customerId, $newOwnAddress->id_customer);
            $this->assertEquals(0, $newOwnAddress->id_manufacturer);
            $this->assertEquals($foreignAddress->toArray(), $this->getAddressByEmail($foreignAddress->email)->toArray());
        }
        $this->assertFalse($this->getTableLocator()->get('Customers')->get($customerId)->isManufacturer());
    }

    public function testProfileEmailOfManufacturerIsRejectedWithPassedAddressId(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $manufacturerEmail = Configure::read('test.loginEmailVegetableManufacturer');
        $manufacturerAddress = $this->getAddressByEmail($manufacturerEmail);

        $this->loginAsCustomer();
        $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $this->getProfileData('New City', $manufacturerEmail, [
            'id_address' => $manufacturerAddress->id_address,
        ]));

        $customer = $this->getTableLocator()->get('Customers')->get($customerId);
        $this->assertEquals(Configure::read('test.loginEmailCustomer'), $customer->email);
        $this->assertFalse($customer->isManufacturer());
    }

    /**
     * @param array<string, mixed> $additionalAddressData
     * @return array<string, mixed>
     */
    private function getProfileData(string $city, string $email, array $additionalAddressData): array
    {
        return [
            'Customers' => [
                'firstname' => 'Demo',
                'lastname' => 'Mitglied',
                'address_customer' => [
                    'email' => $email,
                    'address1' => 'Demostrasse 4',
                    'postcode' => '4644',
                    'city' => $city,
                    'phone_mobile' => '0664000000000',
                ] + $additionalAddressData,
            ],
            'referer' => '/',
        ];
    }

    private function getAddressByEmail(string $email): Address
    {
        $addressesTable = $this->getTableLocator()->get('Addresses');
        /** @var Address $address */
        $address = $addressesTable->find('all',
            conditions: [
                $addressesTable->aliasField('email') => $email,
            ],
        )->firstOrFail();
        return $address;
    }

    public function testEditCommentIsSanitized(): void
    {
        $this->loginAsAdmin();
        $customerId = (int) Configure::read('test.customerId');
        $this->ajaxPost('/admin/customers/ajaxEditComment/', [
            'customerId' => $customerId,
            'customerComment' => '<b onclick="alert(1)">bold</b><br><img src=x onerror=alert(1)>&lt;script&gt;alert(1)&lt;/script&gt;',
        ]);
        $this->assertJsonOk();
        $expectedComment = '<b>bold</b><br />&lt;script&gt;alert(1)&lt;/script&gt;';
        $address = $this->getTableLocator()->get('AddressCustomers')->find()->where(['id_customer' => $customerId])->firstOrFail();
        $this->assertEquals($expectedComment, $address->comment);
        $actionLog = $this->getTableLocator()->get('ActionLogs')->find()->where(['type' => 'customer_comment_changed'])->firstOrFail();
        $this->assertStringContainsString('<div class="changed">' . $expectedComment . ' </div>', $actionLog->text);
    }

    public function testProfileEmailOutsideOfValidatedAddressIsIgnored(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $customerEmail = Configure::read('test.loginEmailCustomer');
        $manufacturerEmail = Configure::read('test.loginEmailVegetableManufacturer');

        $this->loginAsCustomer();
        $ownAddress = $this->getProfileData('New City', $customerEmail, [])['Customers']['address_customer'];
        $requests = [
            ['email' => $manufacturerEmail] + $this->getProfileData('New City', $customerEmail, []),
            ['address_customer' => $ownAddress] + $this->getProfileData('New City', $manufacturerEmail, []),
            $this->getProfileData('New City', $manufacturerEmail, ['AddressCustomers' => $ownAddress]),
        ];
        foreach ($requests as $data) {
            $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $data);
            $customer = $this->getTableLocator()->get('Customers')->get($customerId);
            $this->assertEquals($customerEmail, $customer->email);
            $this->assertFalse($customer->isManufacturer());
        }
    }

    public function testProfileCompanyNameNeedsAtLeastFiveCharacters(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customerId = (int) Configure::read('test.customerId');
        $this->loginAsCustomer();
        $data = $this->getProfileData('New City', Configure::read('test.loginEmailCustomer'), []);

        $data['Customers']['is_company'] = 1;
        $data['Customers']['firstname'] = 'Firm';
        $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $data);
        $this->assertNotEquals('Firm', $customersTable->get($customerId)->firstname);

        // is_company was not submitted
        $customersTable->updateAll(['is_company' => 1], ['id_customer' => $customerId]);
        unset($data['Customers']['is_company']);
        $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $data);
        $this->assertNotEquals('Firm', $customersTable->get($customerId)->firstname);

        // firstname was not submitted
        $customersTable->updateAll(['is_company' => 0, 'firstname' => 'e'], ['id_customer' => $customerId]);
        unset($data['Customers']['firstname']);
        $data['Customers']['is_company'] = 1;
        $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $data);
        $this->assertFalse((bool) $customersTable->get($customerId)->is_company);

        $data['Customers']['firstname'] = 'Firma';
        $this->postWithoutFormProtection($this->Slug->getCustomerProfile(), $data);
        $customer = $customersTable->get($customerId);
        $this->assertEquals('Firma', $customer->firstname);
        $this->assertTrue((bool) $customer->is_company);
    }

}
