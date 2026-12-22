<?php
declare(strict_types=1);

use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestEmailTransport;
use Cake\I18n\Date;
use App\Model\Entity\Customer;
use Psr\Http\Message\ResponseInterface;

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
class CustomersFrontendControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use EmailTrait;
    use LoginTrait;

    /**
     * @var array<string, mixed>
     */
    protected array $registrationDataEmpty = [
        'Customers' => [
            'firstname' => '',
            'lastname' => '',
            'email_order_reminder_enabled' => 1,
            'terms_of_use_accepted_date_checkbox' => 0,
            'id_default_group' => Customer::GROUP_SUPERADMIN, //must not be applied!
            'active' => APP_ON, // must not be applied!
            'address_customer' => [
                'email' => '',
                'address1' => '',
                'address2' => '',
                'postcode' => '',
                'city' => '',
                'phone_mobile' => '',
                'phone' => ''
            ]
        ]
    ];

    private function setUpProfileImageTests(): string
    {
        $profileImageSrcFileAndPath = WWW_ROOT . 'img/tests/test-image.jpg';
        $profileImageTargetFilename = Configure::read('test.customerId') . '-small.jpg';
        copy($profileImageSrcFileAndPath, Configure::read('app.customerImagesDir') . '/' . $profileImageTargetFilename);
        return $profileImageTargetFilename;
    }

    private function tearDownProfileImageTests(string $profileImageTargetFilename): void
    {
        unlink(Configure::read('app.customerImagesDir') . '/' . $profileImageTargetFilename);

    }

    public function testMaxlengthAttributeExistsInRegistrationPage(): void
    {
        $this->get($this->Slug->getLogin());
        $this->assertResponseContains('maxlength="32"');
    }

    public function testRegistrationInfoChannelsHiddenByDefault(): void
    {
        $this->get($this->Slug->getLogin());
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="Customers[info_channel]"');
    }

    public function testRegistrationMemberTypeVisibility(): void
    {
        $this->get($this->Slug->getLogin());
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="Customers[member_type]"');

        $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', '1');
        $this->get($this->Slug->getLogin());
        $this->assertResponseOk();
        $this->assertResponseContains('name="Customers[member_type]"');
        $this->assertResponseContains('<option value="" selected="selected">---</option>');
    }

    public function testMemberTypeOptionalWhenDisabled(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->newEntity([], ['validate' => 'edit',]);
        $this->assertEmpty($customer->getError('member_type'));
    }

    public function testMemberTypeValidation(): void
    {
        $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', '1');
        $customersTable = $this->getTableLocator()->get('Customers');
        foreach ([[], ['member_type' => null,], ['member_type' => '',], ['member_type' => 0,], ['member_type' => 3,],] as $data) {
            $customer = $customersTable->newEntity($data, ['validate' => 'edit',]);
            $this->assertNotEmpty($customer->getError('member_type'));
        }
        foreach (array_keys(Customer::MEMBER_TYPE_MAP) as $memberType) {
            $customer = $customersTable->newEntity(['member_type' => (string) $memberType,], ['validate' => 'edit',]);
            $this->assertEmpty($customer->getError('member_type'));
        }
    }

    public function testRegistrationMemberTypesSaved(): void
    {
        $this->changeConfiguration('FCS_MEMBER_TYPES_ENABLED', '1');
        $this->registrationDataEmpty['antiSpam'] = 4;
        foreach (array_keys(Customer::MEMBER_TYPE_MAP) as $memberType) {
            $data = $this->registrationDataEmpty;
            $data['Customers']['member_type'] = $memberType;
            $customer = $this->saveAndCheckValidCustomer($data, 'new-member-' . $memberType . '@mailinator.com');
            $this->assertSame($memberType, $customer->member_type);
        }
    }

    public function testRegistrationInfoChannelVisibilityMatchesConfiguration(): void
    {
        foreach (['', '1', '2', '3', '1,2,3',] as $channels) {
            $this->changeConfiguration('FCS_INFO_CHANNELS', $channels);
            $this->get($this->Slug->getLogin());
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

    public function testRegistrationInfoChannelNoneByDefault(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->get($this->Slug->getLogin());
        $this->assertResponseOk();
        $this->assertResponseContains('<option value="0" selected="selected">---</option>');
    }

    public function testRegistrationInfoChannelsDefaultOff(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->registrationDataEmpty['antiSpam'] = 4;
        $customer = $this->saveAndCheckValidCustomer($this->registrationDataEmpty, 'new-info-member@mailinator.com');
        $this->assertEquals(0, $customer->info_channel);
        $this->assertNull($customer->member_type);
    }

    public function testRegistrationInfoChannelsOptIn(): void
    {
        $this->changeConfiguration('FCS_INFO_CHANNELS', '1,2,3');
        $this->registrationDataEmpty['antiSpam'] = 4;
        $data = $this->registrationDataEmpty;
        $data['Customers']['info_channel'] = 3;
        $customer = $this->saveAndCheckValidCustomer($data, 'new-info-member@mailinator.com');
        $this->assertEquals(3, $customer->info_channel);
    }

    public function testProfileImagePrivacyForGuests(): void
    {
        $profileImageTargetFilename = $this->setUpProfileImageTests();
        $imageSrc = '/photos/profile-images/customers/' . $profileImageTargetFilename;
        $this->get($imageSrc);
        $this->assertResponseCode(404);
        $this->tearDownProfileImageTests($profileImageTargetFilename);
    }

    public function testProfileImagePrivacyForManufacturers(): void
    {
        $profileImageTargetFilename = $this->setUpProfileImageTests();
        $imageSrc = '/photos/profile-images/customers/' . $profileImageTargetFilename;
        $this->loginAsMeatManufacturer();
        $this->get($imageSrc);
        $this->assertResponseCode(404);
        $this->tearDownProfileImageTests($profileImageTargetFilename);
    }

    public function testProfileImagePrivacyForSuperadmins(): void
    {
        $profileImageTargetFilename = $this->setUpProfileImageTests();
        $imageSrc = '/photos/profile-images/customers/' . $profileImageTargetFilename;
        $this->loginAsSuperadmin();
        $this->get($imageSrc);
        $this->assertResponseOk();
        $this->assertContentType('image/jpeg');
        $this->tearDownProfileImageTests($profileImageTargetFilename);
    }

    public function testProfileImagePrivacyForDeletedMember(): void
    {
        $this->resetCustomerCreditBalance();
        $profileImageTargetFilename = $this->setUpProfileImageTests();
        $imageSrc = '/photos/profile-images/customers/' . $profileImageTargetFilename;

        $this->loginAsSuperadmin();
        $this->ajaxPost('/admin/customers/delete/' . Configure::read('test.customerId'), [
            'referer' => '/'
        ]);

        $this->get($imageSrc);
        $this->assertResponseCode(404);
    }

    public function testNewPasswordRequestWithWrongEmail(): void
    {
        $this->doPostNewPasswordRequest('this-is-no-email-address');
        $this->assertResponseContains('Die E-Mail-Adresse ist nicht gültig.');
    }

    public function testNewPasswordRequestWithNonExistingEmail(): void
    {
        $this->doPostNewPasswordRequest('no-member-of-this-foodcoop@mailinator.com');
        $this->assertFlashMessage('Falls diese E-Mail-Adresse zu einem aktiven Mitgliedskonto gehört, haben wir dir soeben den Aktivierungslink für dein neues Passwort gesendet.');
        $this->runAndAssertQueue();
        $this->assertMailCount(0);
    }

    public function testActivateNewPasswordWithExpiredCode(): void
    {
        $this->doPostNewPasswordRequest(Configure::read('test.loginEmailCustomer'));
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('email') => Configure::read('test.loginEmailCustomer')
            ]
        )->first();
        $customersTable->updateAll([
            'activate_new_password_code_created' => DateTime::now()->subHours(25),
        ], ['id_customer' => $customer->id_customer]);

        $this->get($this->Slug->getActivateNewPassword($customer->activate_new_password_code));
        $this->assertFlashMessage('Dein neues Passwort wurde bereits aktiviert oder der Aktivierungscode war nicht gültig.');
        $this->assertEquals($customer->passwd, $customersTable->get($customer->id_customer)->passwd);
    }

    public function testNewPasswordRequestWithValidEmail(): void
    {
        $this->doPostNewPasswordRequest(Configure::read('test.loginEmailCustomer'));
        $this->assertFlashMessage('Falls diese E-Mail-Adresse zu einem aktiven Mitgliedskonto gehört, haben wir dir soeben den Aktivierungslink für dein neues Passwort gesendet.');

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('email') => Configure::read('test.loginEmailCustomer')
            ]
        )->first();

        $this->get($this->Slug->getActivateNewPassword('non-existing-code'));
        $this->assertFlashMessage('Dein neues Passwort wurde bereits aktiviert oder der Aktivierungscode war nicht gültig.');

        $this->get($this->Slug->getActivateNewPassword($customer->activate_new_password_code));
        $this->assertFlashMessage('Du hast dein neues Passwort erfolgreich aktiviert, es wurde dir soeben per E-Mail geschickt.');

        $this->runAndAssertQueue();
        $this->assertMailSubjectContainsAt(0, 'Neues Passwort für FoodCoop Test');
        $this->assertMailContainsHtmlAt(0, 'Bitte klicke auf folgenden Link, um dein neues Passwort zu aktivieren');
        $this->assertMailSentToAt(0, Configure::read('test.loginEmailCustomer'));

        preg_match_all('/href="([^"]+)"/', TestEmailTransport::getMessages()[0]->getBodyHtml(), $matches);
        $activationLink = str_replace(Configure::read('App.fullBaseUrl'), '', $matches[1][1]);
        $this->get($activationLink);
        $this->runAndAssertQueue();

        preg_match_all('/\<b\>(.*)\<\/b\>/', TestEmailTransport::getMessages()[1]->getBodyHtml(), $matches);
        $plainTextPassword = $matches[1][0];
        $this->post($this->Slug->getLogin(), [
            'email' => Configure::read('test.loginEmailCustomer'),
            'passwd' => $plainTextPassword,
        ]);
        $this->assertSessionHasKey('Auth');
        $this->assertResponseCode(302); // if password is wrong, response code is 200 (sic!)
    }

    private function doPostNewPasswordRequest(string $email): void
    {
        $this->post($this->Slug->getNewPasswordRequest(), [
            'Customers' => [
                'email' => $email,
            ]
        ]);
    }

    private function addValidRegistrationData(): void
    {
        $customers = $this->registrationDataEmpty['Customers'] ?? null;
        $this->assertIsArray($customers);
        $addressCustomer = $customers['address_customer'] ?? null;
        $this->assertIsArray($addressCustomer);

        $addressCustomer['email'] = 'fcs-demo-mitglied@mailinator.com';
        $addressCustomer['postcode'] = 'ABCDEF';
        $addressCustomer['phone_mobile'] = 'adsfkjasfasfdasfajaaa';
        $addressCustomer['phone'] = '897++asdf+d';

        $customers['address_customer'] = $addressCustomer;
        $this->registrationDataEmpty['Customers'] = $customers;
    }

    public function testRegistrationSpamProtection(): void
    {
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertFlashMessage('S-p-a-m-!');
    }

    public function testRegistrationValidationEmptyData(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertResponseContains('Bitte gib deine E-Mail-Adresse an.');
        $this->assertResponseContains('Bitte gib deinen Vornamen an.');
        $this->assertResponseContains('Bitte gib deinen Nachnamen an.');
        $this->assertResponseContains('Bitte gib deine Straße und Nummer an.');
        $this->assertResponseContains('Bitte gib deinen Ort an.');
        $this->assertResponseContains('Bitte gib deine Handynummer an.');
    }

    public function testRegistrationValidationWrongData(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertResponseContains('Ein anderes Mitglied oder ein anderer Hersteller verwendet diese E-Mail-Adresse bereits.');
        $this->assertResponseContains('Die PLZ ist nicht gültig.');
        $this->assertResponseContains('Die Handynummer ist nicht gültig.');
        $this->assertResponseContains('Die Telefonnummer ist nicht gültig.');
        $this->assertResponseContains('Bitte akzeptiere die Nutzungsbedingungen.');
    }

    public function testRegistrationValidationWithCompanyWrongDataA(): void
    {
        $customers = $this->registrationDataEmpty['Customers'] ?? null;
        $this->assertIsArray($customers);
        $customers['is_company'] = true;
        $this->registrationDataEmpty['Customers'] = $customers;
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertResponseContains('Ein anderes Mitglied oder ein anderer Hersteller verwendet diese E-Mail-Adresse bereits.');
        $this->assertResponseContains('Bitte gib deinen Vornamen an.');
        $this->assertResponseNotContains('Bitte gib deinen Nachnamen an.');
        $this->assertResponseContains('Die PLZ ist nicht gültig.');
        $this->assertResponseContains('Die Handynummer ist nicht gültig.');
        $this->assertResponseContains('Die Telefonnummer ist nicht gültig.');
        $this->assertResponseContains('Bitte akzeptiere die Nutzungsbedingungen.');
    }

    public function testRegistrationWithTooShortCompanyName(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();
        $customers = $this->registrationDataEmpty['Customers'] ?? null;
        $this->assertIsArray($customers);
        $customers['is_company'] = true;
        $customers['firstname'] = 'Firm';
        $this->registrationDataEmpty['Customers'] = $customers;
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertResponseContains('Bitte gib mindestens 5 Zeichen ein.');
        // invalid firstname is not set in entity, DebugKit reads all virtual fields
        $this->assertSame('', $this->viewVariable('customer')->name);

        $customers['is_company'] = false;
        $this->registrationDataEmpty['Customers'] = $customers;
        $this->addCustomer($this->registrationDataEmpty);
        $this->assertResponseNotContains('Bitte gib mindestens 5 Zeichen ein.');
    }

    public function testRegistrationWithCompanyUserActive(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();
        $customers = $this->registrationDataEmpty['Customers'] ?? null;
        $this->assertIsArray($customers);
        $customers['is_company'] = true;
        $this->registrationDataEmpty['Customers'] = $customers;
        $email = 'new-foodcoopshop-member-1@mailinator.com';
        $this->saveAndCheckValidCustomer($this->registrationDataEmpty, $email, 'Firma');
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('email') => $email,
            ],
        )->first();
        $this->assertTrue((bool) $customer->is_company);
    }

    public function testRegistrationUserNotActive(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();
        $email = 'new-foodcoopshop-member-1@mailinator.com';

        $this->changeConfiguration('FCS_DEFAULT_NEW_MEMBER_ACTIVE', 0);
        $this->saveAndCheckValidCustomer($this->registrationDataEmpty, $email);

        $this->runAndAssertQueue();
        $this->assertMailSubjectContainsAt(0, 'Willkommen');
        $this->assertMailContainsHtmlAt(0, 'war erfolgreich!');
        $this->assertMailContainsHtmlAt(0, 'Dein Mitgliedskonto ist zwar erstellt, aber noch nicht aktiviert.');
        $this->assertMailSentToAt(0, $email);

        $this->assertMailSubjectContainsAt(1, 'Neue Registrierung: John Doe');
        $this->assertMailContainsHtmlAt(1, 'Es gab gerade eine neue Registrierung: <b>John Doe</b>');
        $this->assertMailSentToAt(1, 'fcs-demo-superadmin@mailinator.com');

    }

    public function testRegistrationUserActive(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();

        $this->changeConfiguration('FCS_DEFAULT_NEW_MEMBER_ACTIVE', 1);
        $email = 'new-foodcoopshop-member-2@mailinator.com';
        $customer = $this->saveAndCheckValidCustomer($this->registrationDataEmpty, $email);

        $this->runAndAssertQueue();
        $this->assertMailSubjectContainsAt(0, 'Willkommen');
        $this->assertMailContainsHtmlAt(0, 'war erfolgreich!');
        $this->assertMailContainsHtmlAt(0, 'Bitte bestätige deine E-Mail-Adresse:');
        $this->assertMailSentToAt(0, $email);

        $this->assertMailSubjectContainsAt(1, 'Neue Registrierung: John Doe');
        $this->assertMailContainsHtmlAt(1, 'Es gab gerade eine neue Registrierung: <b>John Doe</b>');
        $this->assertMailSentToAt(1, 'fcs-demo-superadmin@mailinator.com');

        $this->assertNotNull($customer->activate_email_code);

        // try to activate user with wrong activation code
        $this->get(Configure::read('app.slugHelper')->getActivateEmailAddress('adfasdfaa'));
        $this->assertFlashMessage('Deine E-Mail-Adresse wurde bereits aktiviert oder der Aktivierungscode war nicht gültig.');

        // try to activate user with correct activation code
        $this->get(Configure::read('app.slugHelper')->getActivateEmailAddress($customer->activate_email_code));
        $this->runAndAssertQueue();

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('email') => $email,
            ],
        )->first();
        $this->assertNull($customer->activate_email_code);
        $this->assertEquals(true, (bool) $customer->active);

        $this->assertMailSubjectContainsAt(2, 'Deine E-Mail-Adresse wurde erfolgreich aktiviert.');
        $this->assertMailContainsAttachment('Nutzungsbedingungen.pdf');

        $this->assertFlashMessage('Deine E-Mail-Adresse wurde erfolgreich aktiviert, dein Passwort wurde dir soeben zugeschickt.');

    }

    public function testRegistrationIgnoresProtectedFieldsOnTopLevel(): void
    {
        $this->registrationDataEmpty['antiSpam'] = 4;
        $this->addValidRegistrationData();

        // protected fields outside of "Customers" are merged by the marshaller and must not be applied either
        $this->registrationDataEmpty['id_default_group'] = Customer::GROUP_SUPERADMIN;
        $this->registrationDataEmpty['active'] = APP_ON;
        $this->registrationDataEmpty['shopping_price'] = Customer::ZERO_PRICE;

        $email = 'new-foodcoopshop-member-3@mailinator.com';
        $customer = $this->saveAndCheckValidCustomer($this->registrationDataEmpty, $email);
        $this->assertEquals(Customer::SELLING_PRICE, $customer->shopping_price);
    }

    public function testRegistrationIgnoresAddressKeys(): void
    {
        $addressesTable = $this->getTableLocator()->get('Addresses');
        $getForeignAddress = fn() => $addressesTable->find('all',
            conditions: [
                $addressesTable->aliasField('id_customer') => Configure::read('test.superadminId'),
            ],
        )->firstOrFail();
        $foreignAddress = $getForeignAddress();

        $data = $this->registrationDataEmpty;
        $data['antiSpam'] = 4;
        $data['Customers']['address_customer']['id_address'] = $foreignAddress->id_address;
        $data['Customers']['address_customer']['id_customer'] = $foreignAddress->id_customer;
        $data['Customers']['address_customer']['id_manufacturer'] = 4;

        // json requests skip the form protection component, so added fields reach the controller
        $this->_securityToken = false;
        $this->configRequest([
            'headers' => [
                'Accept' => 'application/json',
            ],
        ]);
        $customer = $this->saveAndCheckValidCustomer($data, 'new-foodcoopshop-member-4@mailinator.com');

        $this->assertFalse($customer->isManufacturer());
        $this->assertNotEquals($foreignAddress->id_address, $customer->address_customer->id_address);
        $this->assertEquals($customer->id_customer, $customer->address_customer->id_customer);
        $this->assertEquals(0, $customer->address_customer->id_manufacturer);
        $this->assertEquals($foreignAddress->toArray(), $getForeignAddress()->toArray());
    }

    public function testRegistrationEmailOutsideOfValidatedAddressIsIgnored(): void
    {
        $manufacturerEmail = Configure::read('test.loginEmailVegetableManufacturer');
        $customersTable = $this->getTableLocator()->get('Customers');
        $customersCount = $customersTable->find()->where(['email' => $manufacturerEmail])->count();

        $email = 'new-foodcoopshop-member-5@mailinator.com';
        $this->postWithoutFormProtection($this->Slug->getRegistration(), [
            'email' => $manufacturerEmail,
            'antiSpam' => 4,
            'Customers' => [
                'firstname' => 'John',
                'lastname' => 'Doe',
                'terms_of_use_accepted_date_checkbox' => 1,
                'address_customer' => [
                    'email' => $email,
                    'address1' => 'Mainstreet 1',
                    'postcode' => '4644',
                    'city' => 'Scharnstein',
                    'phone_mobile' => '+436989898',
                ],
            ],
        ]);

        $this->assertEquals(1, $customersTable->find()->where(['email' => $email])->count());
        $this->assertEquals($customersCount, $customersTable->find()->where(['email' => $manufacturerEmail])->count());
    }

    public function testLoginPageEscapesRedirectWhenSignedIn(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getLogin("/');alert(1);//"));
        $this->assertResponseOk();
        $this->assertResponseNotContains("init('/');alert(1);//')");
        $this->assertResponseContains('ModalLogout.init("\\/\\u0027);alert(1);\\/\\/");');
    }

    public function testLogoutRedirectsOnlyToLocalPaths(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getLogout('/neue-produkte'));
        $this->assertRedirect('/neue-produkte');

        foreach (['https://example.com', '//example.com', '/\\example.com'] as $redirect) {
            $this->loginAsCustomer();
            $this->get($this->Slug->getLogout($redirect));
            $this->assertRedirect('/');
        }
    }

    public function testLogoutShowsFlashMessageWhenLoggedIn(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getLogout());
        $this->assertRedirect('/');
        $this->assertFlashMessage('Du hast dich erfolgreich abgemeldet.');
    }

    public function testLogoutShowsNoFlashMessageWhenNotLoggedIn(): void
    {
        $this->get($this->Slug->getLogout());
        $this->assertRedirect('/');
        $this->assertEmpty($_SESSION['Flash']['flash'] ?? null);
    }

    public function testLoginPageWithOutputStringReplacements(): void
    {
        Configure::write('app.outputStringReplacements',
           include(APP . 'Services/OutputFilter/config/de_DE/memberClientConfig.php'),
        );
        $this->get($this->Slug->getLogin());
        $this->assertResponseContains('Kundenkonto erstellen');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveAndCheckValidCustomer(array $data, string $email, string $customerFirstname = 'John'): Customer
    {

        $customerLastname = '<b>Doe</b>';
        $customerCity = 'Scharnstein';
        $customerAddressEmail = $email;
        $customerAddress1 = 'Mainstreet 1';
        $customerAddress2 = 'Door 4';
        $customerPostcode = '4644';
        $customerPhoneMobile = '+436989898';
        $customerPhone = '07659856565';

        $customers = $data['Customers'] ?? null;
        $this->assertIsArray($customers);
        $addressCustomer = $customers['address_customer'] ?? null;
        $this->assertIsArray($addressCustomer);

        $customers['firstname'] = '  ' . $customerFirstname . '  ';
        $customers['lastname'] = $customerLastname;
        $customers['terms_of_use_accepted_date_checkbox'] = 1;
        $addressCustomer['email'] = $customerAddressEmail;
        $addressCustomer['city'] = $customerCity;
        $addressCustomer['address1'] = $customerAddress1;
        $addressCustomer['address2'] = $customerAddress2;
        $addressCustomer['postcode'] = $customerPostcode;
        $addressCustomer['phone_mobile'] = $customerPhoneMobile;
        $addressCustomer['phone'] = $customerPhone;

        $customers['address_customer'] = $addressCustomer;
        $data['Customers'] = $customers;

        $this->addCustomer($data);

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('email') => $customerAddressEmail,
            ],
            contain: [
                'AddressCustomers',
            ]
        )->first();


        // check customer record
        $this->assertEquals(false, (bool) $customer->active);
        $this->assertEquals(Customer::GROUP_MEMBER, $customer->id_default_group);
        $this->assertEquals($customerAddressEmail, $customer->email);
        $this->assertEquals($customerFirstname, $customer->firstname);
        $this->assertEquals('Doe', $customer->lastname);
        $this->assertEquals(1, $customer->email_order_reminder_enabled);
        $this->assertEquals(date('Y-m-d'), $customer->terms_of_use_accepted_date->i18nFormat(Configure::read('DateFormat.Database')));

        // check address record
        $this->assertEquals($customerFirstname, $customer->address_customer->firstname);
        $this->assertEquals('Doe', $customer->address_customer->lastname);
        $this->assertEquals($customerAddressEmail, $customer->address_customer->email);
        $this->assertEquals($customerAddress1, $customer->address_customer->address1);
        $this->assertEquals($customerAddress2, $customer->address_customer->address2);
        $this->assertEquals($customerCity, $customer->address_customer->city);
        $this->assertEquals($customerPostcode, $customer->address_customer->postcode);
        $this->assertEquals($customerPhoneMobile, $customer->address_customer->phone_mobile);
        $this->assertEquals($customerPhone, $customer->address_customer->phone);

        return $customer;
    }

    public function testDeleteWithNotYetBilledOrdersAndNotEqualPayments(): void
    {

        $this->loginAsSuperadmin();
        $this->ajaxPost('/admin/customers/delete/' . Configure::read('test.superadminId'), [
            'referer' => '/'
        ]);
        $response = $this->getJsonDecodedResponse();
        $this->assertRegExpWithUnquotedString('<ul><li>Anzahl der Bestellungen, die noch nicht mit dem Hersteller verrechnet wurden: 3.</li><li>Das Guthaben beträgt 92,02 €. Es muss 0 betragen.</li>', $response->msg);
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('id_customer') => Configure::read('test.customerId'),
            ]
        )->first();
        $this->assertNotEmpty($customer);
    }

    public function testDeleteWithNotApprovedPayments(): void
    {

        $paymentsTable = $this->getTableLocator()->get('Payments');
        $paymentId = 1;
        $paymentsTable->save(
            $paymentsTable->patchEntity(
                $paymentsTable->get($paymentId),
                [
                    'date_add' => new Date(),
                    'approval' => APP_OFF
                ]
            )
        );

        $this->loginAsSuperadmin();
        $this->ajaxPost('/admin/customers/delete/' . Configure::read('test.superadminId'), [
            'referer' => '/'
        ]);
        $response = $this->getJsonDecodedResponse();
        $this->assertRegExpWithUnquotedString('<li>Anzahl der nicht bestätigten Guthaben-Aufladungen in den letzten 2 Jahren: 1.</li>', $response->msg);
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('id_customer') => Configure::read('test.customerId'),
            ]
        )->first();
        $this->assertNotEmpty($customer);
    }

    public function testDeleteOk(): void
    {
        $this->resetCustomerCreditBalance();
        $this->loginAsSuperadmin();
        $this->ajaxPost('/admin/customers/delete/' . Configure::read('test.customerId'), [
            'referer' => '/'
        ]);
        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
            conditions: [
                $customersTable->aliasField('id_customer') => Configure::read('test.customerId'),
            ]
        )->first();
        $this->assertEmpty($customer);

        $shoppingListsTable = $this->getTableLocator()->get('ShoppingLists');
        $this->assertCount(0, $shoppingListsTable->find('ownedBy', customerId: Configure::read('test.customerId'))->all());
        $this->assertCount(0, $shoppingListsTable->ShoppingListProducts->find()->where(['shopping_list_id' => \App\Test\Fixture\ShoppingListsFixture::ID_CUSTOMER_WEEKLY])->all());
    }

    public function testLogin(): void
    {
        // 1) login
        $userEmail = Configure::read('test.loginEmailSuperadmin');
        $this->post($this->Slug->getLogin(), [
            'email' => $userEmail,
            'passwd' => Configure::read('test.loginPassword'),
            'remember_me' => true
        ]);

        $this->assertSession(Configure::read('test.superadminId'), 'Auth');

        // 5) logout
        $this->logout();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function addCustomer(array $data): ResponseInterface
    {
        $this->post($this->Slug->getRegistration(), $data);
        return $this->_response;
    }
}
