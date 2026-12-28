<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.4.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Payment;
use App\Services\TwoFactorAuth\QrCodeProvider;
use App\Services\TwoFactorAuth\TwoFactorAuthService;
use App\Services\TwoFactorAuth\VerificationResult;
use App\Test\TestCase\AppCakeTestCase;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestEmailTransport;
use RobThree\Auth\TwoFactorAuth as Totp;

class TwoFactorAuthTest extends AppCakeTestCase
{

    use EmailTrait;

    private TwoFactorAuthService $service;
    private string $secret;

    public function setUp(): void
    {
        parent::setUp();
        DateTime::setTestNow(DateTime::now());
        $this->service = new TwoFactorAuthService();
        $this->secret = $this->service->createSecret();
    }

    public function tearDown(): void
    {
        DateTime::setTestNow(null);
        parent::tearDown();
    }

    private function getCode(?string $secret = null): string
    {
        return (new Totp(new QrCodeProvider()))->getCode($secret ?? $this->secret, DateTime::now()->getTimestamp());
    }

    private function getWrongCode(): string
    {
        $totp = new Totp(new QrCodeProvider());
        $i = 0;
        do {
            $code = str_pad((string) $i++, 6, '0', STR_PAD_LEFT);
        } while ($totp->verifyCode($this->secret, $code, 2, DateTime::now()->getTimestamp()));
        return $code;
    }

    private function travelMinutes(int $minutes): void
    {
        DateTime::setTestNow(DateTime::now()->addMinutes($minutes));
    }

    /**
     * enables two-factor authentication and waits until a new code is available
     */
    private function enable(int $customerId): void
    {
        $this->assertTrue($this->service->enable($customerId, $this->secret, $this->getCode()));
        $this->travelMinutes(2);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function doLogin(array $data = [], string $redirect = ''): void
    {
        $this->post($this->Slug->getLogin($redirect), [
            'email' => Configure::read('test.loginEmailSuperadmin'),
            'passwd' => Configure::read('test.loginPassword'),
        ] + $data);
        $this->keepSession();
    }

    /**
     * integration tests start every request with the configured session only
     */
    private function keepSession(): void
    {
        $this->_session = [];
        $this->session([
            'Auth' => $this->getSession()->read('Auth'),
            'TwoFactorAuth' => $this->getSession()->read('TwoFactorAuth') ?? [],
        ]);
    }

    private function getSuperadminId(): int
    {
        return (int) Configure::read('test.superadminId');
    }

    public function testVerify(): void
    {
        $customerId = $this->getSuperadminId();
        $this->assertSame(VerificationResult::Invalid, $this->service->verify($customerId, $this->getCode()));
        $this->assertFalse($this->service->enable($customerId, $this->secret, $this->getWrongCode()));
        $this->assertFalse($this->service->isEnabled($customerId));

        $code = $this->getCode();
        $this->assertTrue($this->service->enable($customerId, $this->secret, $code));
        $this->assertSame(VerificationResult::AlreadyUsed, $this->service->verify($customerId, $code));

        $twoFactorAuth = $this->service->getByCustomerId($customerId);
        $this->assertStringNotContainsString($this->secret, $twoFactorAuth->secret);
        $this->assertSame([], array_intersect(['secret', 'reset_code'], array_keys($twoFactorAuth->toArray())));

        $this->travelMinutes(1);
        $code = $this->getCode();
        // clock of the smartphone is up to 30 seconds slow
        DateTime::setTestNow(DateTime::now()->addSeconds(30));
        $this->assertSame(VerificationResult::Valid, $this->service->verify($customerId, ' ' . substr($code, 0, 3) . ' ' . substr($code, 3)));
        $this->assertSame(VerificationResult::AlreadyUsed, $this->service->verify($customerId, $code));
        $this->travelMinutes(2);
        $this->assertSame(VerificationResult::Invalid, $this->service->verify($customerId, $code));
        foreach (['', 'abc', str_repeat('1', 100)] as $invalidCode) {
            $this->assertSame(VerificationResult::Invalid, $this->service->verify($customerId, $invalidCode));
        }
    }

    public function testLockAfterTooManyFailedAttempts(): void
    {
        $customerId = $this->getSuperadminId();
        $this->enable($customerId);
        for ($i = 1; $i < TwoFactorAuthService::MAX_FAILED_ATTEMPTS; $i++) {
            $this->assertSame(VerificationResult::Invalid, $this->service->verify($customerId, $this->getWrongCode()));
        }
        $this->assertSame(VerificationResult::Locked, $this->service->verify($customerId, $this->getWrongCode()));
        $this->assertSame(VerificationResult::Locked, $this->service->verify($customerId, $this->getCode()));
        $this->travelMinutes(TwoFactorAuthService::LOCK_MINUTES + 1);
        $this->assertSame(VerificationResult::Invalid, $this->service->verify($customerId, $this->getWrongCode()));
        $this->assertSame(VerificationResult::Valid, $this->service->verify($customerId, $this->getCode()));
        $this->assertSame(0, $this->service->getByCustomerId($customerId)->failed_attempts);
    }

    public function testLoginWithoutTwoFactorAuth(): void
    {
        $this->doLogin();
        $this->assertRedirect($this->Slug->getHome());
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
    }

    public function testNothingIsAccessibleWithoutCode(): void
    {
        $this->enable($this->getSuperadminId());
        $this->doLogin([], '/admin/customers/profile');
        $this->assertRedirect($this->Slug->getTwoFactorAuth('/admin/customers/profile'));

        foreach (['/', $this->Slug->getCustomerProfile(), $this->Slug->getTwoFactorAuthSettings(), $this->Slug->getLogin(), '/admin/configurations?a=b'] as $url) {
            $this->get($url);
            $this->assertRedirect($this->Slug->getTwoFactorAuth($url === $this->Slug->getLogin() ? '' : $url), $url);
        }
        foreach ([$this->Slug->getTwoFactorAuthDisable(), $this->Slug->getTwoFactorAuthSettingsRequestReset(), $this->Slug->getChangePassword()] as $url) {
            $this->post($url, ['code' => $this->getCode()]);
            $this->assertRedirect($this->Slug->getTwoFactorAuth(), $url);
        }
        $this->assertTrue($this->service->isEnabled($this->getSuperadminId()));

        $this->ajaxPost('/warenkorb/ajaxAdd/', ['productId' => 346, 'amount' => 1]);
        $this->assertResponseCode(403);
        $this->assertJsonError();

        $this->configRequest(['headers' => []]);
        $this->get('/js/localized-javascript.js');
        $this->assertResponseOk();
    }

    public function testLoginWithCode(): void
    {
        $this->enable($this->getSuperadminId());
        $this->doLogin();

        $url = $this->Slug->getTwoFactorAuth('/admin/customers/profile');
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('Zwei-Faktor-Authentifizierung');
        $this->assertResponseContains('autocomplete="one-time-code"');
        $this->assertResponseNotContains('Demo Superadmin');

        $this->post($url, ['code' => $this->getWrongCode()]);
        $this->assertResponseOk();
        $this->assertResponseContains('Der Code ist nicht gültig.');
        $this->keepSession();

        $this->post($url, ['code' => $this->getCode()]);
        $this->assertRedirect('/admin/customers/profile');
        $this->assertCookieNotSet(TwoFactorAuthService::TRUSTED_DEVICE_COOKIE_NAME);
        $this->keepSession();

        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
        $this->get($url);
        $this->assertRedirect('/admin/customers/profile');
    }

    public function testHintOnLoginPage(): void
    {
        $url = $this->Slug->getLogin($this->Slug->getTwoFactorAuthSettings());
        $this->get($this->Slug->getLogin());
        $this->assertResponseContains('href="' . $url . '"');
        $this->assertResponseContains('Konto zusätzlich schützen (2FA)');

        $this->get($url);
        $this->assertResponseContains('Bitte melde dich an, um die Zwei-Faktor-Authentifizierung einzurichten.');

        foreach (['Customer', 'Admin', 'Superadmin', 'VegetableManufacturer'] as $role) {
            $this->_session = [];
            $this->post($url, [
                'email' => Configure::read('test.loginEmail' . $role),
                'passwd' => Configure::read('test.loginPassword'),
            ]);
            $this->assertRedirect($this->Slug->getTwoFactorAuthSettings());
        }
    }

    public function testExternalRedirectIsIgnored(): void
    {
        $this->enable($this->getSuperadminId());
        $this->doLogin();
        $this->post($this->Slug->getTwoFactorAuth('//example.com'), ['code' => $this->getCode()]);
        $this->assertRedirect($this->Slug->getHome());
    }

    /**
     * allows running the queue multiple times within a test
     * its rate limit compares the time of the test (which is in the future) with the time of the database
     */
    private function runQueue(): void
    {
        $this->getTableLocator()->remove('Queue.QueuedJobs');
        $this->runAndAssertQueue();
    }

    private function getResetUrlFromEmail(string $recipient, int $index = 0): string
    {
        $this->runQueue();
        $this->assertMailSentToAt($index, $recipient);
        $this->assertMailSubjectContainsAt($index, 'Zwei-Faktor-Authentifizierung deaktivieren');
        $message = TestEmailTransport::getMessages()[$index];
        $this->assertSame([], $message->getBcc());
        $found = preg_match('`href="([^"]+/2fa/reset/[0-9a-f]{64})"`', $message->getBodyHtml(), $matches);
        assert($found === 1);
        return str_replace(Configure::read('App.fullBaseUrl'), '', $matches[1]);
    }

    public function testResetByEmail(): void
    {
        $this->changeConfiguration('FCS_BACKUP_EMAIL_ADDRESS_BCC', 'backup@example.com');
        $customerId = $this->getSuperadminId();
        $email = Configure::read('test.loginEmailSuperadmin');
        $this->enable($customerId);

        // not possible without password
        $this->post($this->Slug->getTwoFactorAuthRequestReset());
        $this->assertRedirect($this->Slug->getLogin());
        $this->assertNull($this->service->getByCustomerId($customerId)->reset_code);

        $this->doLogin();
        $this->get($this->Slug->getTwoFactorAuthRequestReset());
        $this->assertNull($this->service->getByCustomerId($customerId)->reset_code);
        $this->post($this->Slug->getTwoFactorAuthRequestReset('/admin/customers/profile'));
        $this->assertRedirect($this->Slug->getTwoFactorAuth('/admin/customers/profile'));
        // only one email within a few minutes
        $this->post($this->Slug->getTwoFactorAuthRequestReset());
        $url = $this->getResetUrlFromEmail($email);
        $this->assertMailCount(1);
        $this->assertStringNotContainsString($this->service->getByCustomerId($customerId)->reset_code, $url);

        // link is opened in a different browser, opening does not change anything
        $this->_session = [];
        $this->get($url);
        $this->assertResponseOk();
        $this->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertResponseContains('wirklich deaktivieren?');
        $this->assertTrue($this->service->isEnabled($customerId));

        $this->post(substr($url, 0, -1) . (str_ends_with($url, '0') ? '1' : '0'));
        $this->assertTrue($this->service->isEnabled($customerId));

        $this->post($url);
        $this->assertRedirect($this->Slug->getHome());
        $this->assertFalse($this->service->isEnabled($customerId));
        $this->assertSessionNotHasKey('Auth');
        $this->assertSame(1, $this->getTableLocator()->get('ActionLogs')->find('all', conditions: ['type' => 'customer_two_factor_auth_changed'])->count());
        $this->runQueue();
        $this->assertMailCount(2);
        $this->assertMailSentToAt(1, $email);
        $this->assertMailSubjectContainsAt(1, 'Die Zwei-Faktor-Authentifizierung wurde deaktiviert.');

        // link can only be used once, also if two-factor authentication is enabled again
        $this->enable($customerId);
        $this->post($url);
        $this->assertFlashMessage('Der Link ist nicht mehr gültig. Bitte melde dich an und fordere einen neuen an.');
        $this->assertTrue($this->service->isEnabled($customerId));
    }

    public function testResetLinkWhileSignedInWithoutCode(): void
    {
        $this->enable($this->getSuperadminId());
        $this->doLogin();
        $this->post($this->Slug->getTwoFactorAuthRequestReset());
        $url = $this->getResetUrlFromEmail(Configure::read('test.loginEmailSuperadmin'));
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseNotContains('Demo Superadmin');
        $this->post($url);
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();
    }

    public function testResetLinkExpiresAndIsRemovedByValidCode(): void
    {
        $customerId = $this->getSuperadminId();
        $this->enable($customerId);
        $customer = $this->getTableLocator()->get('Customers')->get($customerId, contain: ['AddressCustomers']);
        $this->service->sendResetEmail($customer);
        $url = $this->getResetUrlFromEmail($customer->email);
        $this->travelMinutes(59);
        $this->get($url);
        $this->assertResponseOk();
        $this->travelMinutes(2);
        $this->post($url);
        $this->assertTrue($this->service->isEnabled($customerId));

        $this->service->sendResetEmail($customer);
        $url = $this->getResetUrlFromEmail($customer->email, 1);
        $this->assertSame(VerificationResult::Valid, $this->service->verify($customerId, $this->getCode()));
        $this->post($url);
        $this->assertTrue($this->service->isEnabled($customerId));
    }

    public function testResetByEmailInSettingsAsManufacturer(): void
    {
        $customerId = (int) Configure::read('test.vegetableManufacturerId');
        $this->enable($customerId);
        $this->session([
            'Auth' => $customerId,
            'TwoFactorAuth' => ['verifiedCustomerId' => $customerId],
        ]);
        $this->post($this->Slug->getTwoFactorAuthSettingsRequestReset());
        $this->assertRedirect($this->Slug->getTwoFactorAuthSettings());
        $this->post($this->getResetUrlFromEmail(Configure::read('test.loginEmailVegetableManufacturer')));
        $this->assertFalse($this->service->isEnabled($customerId));
        $this->assertSame(1, $this->getTableLocator()->get('ActionLogs')->find('all', conditions: ['type' => 'manufacturer_two_factor_auth_changed'])->count());
    }

    /**
     * api of the network module only needs email and password
     */
    public function testApiWithBasicAuthDoesNotNeedCode(): void
    {
        $this->enable((int) Configure::read('test.vegetableManufacturerId'));
        $credentials = ['username' => Configure::read('test.loginEmailVegetableManufacturer'), 'password' => Configure::read('test.loginPassword')];
        $this->configRequest(['environment' => ['PHP_AUTH_USER' => $credentials['username'], 'PHP_AUTH_PW' => $credentials['password']]]);
        $this->get('/api/getProducts.json');
        $this->assertResponseOk();
        $this->assertNotEmpty($this->getJsonDecodedResponse()->app);
        $this->assertSessionNotHasKey('Auth');
    }

    public function testApiStillNeedsPassword(): void
    {
        $this->enable((int) Configure::read('test.vegetableManufacturerId'));
        $this->configRequest(['environment' => ['PHP_AUTH_USER' => Configure::read('test.loginEmailVegetableManufacturer'), 'PHP_AUTH_PW' => 'wrong']]);
        $this->get('/api/getProducts.json');
        $this->assertResponseCode(401);
    }

    public function testCodePageWithoutLogin(): void
    {
        $this->get($this->Slug->getTwoFactorAuth());
        $this->assertRedirect($this->Slug->getLogin());
    }

    public function testVerifiedSessionIsOnlyValidForSameCustomer(): void
    {
        $this->enable($this->getSuperadminId());
        $this->session([
            'Auth' => $this->getSuperadminId(),
            'TwoFactorAuth' => ['verifiedCustomerId' => (int) Configure::read('test.adminId')],
        ]);
        $this->get($this->Slug->getCustomerProfile());
        $this->assertRedirect($this->Slug->getTwoFactorAuth($this->Slug->getCustomerProfile()));
    }

    public function testTrustedDevice(): void
    {
        $customerId = $this->getSuperadminId();
        $this->enable($customerId);
        $this->doLogin();
        $this->post($this->Slug->getTwoFactorAuth(), ['code' => $this->getCode(), 'trust_device' => '1']);
        $response = $this->_response;
        assert($response instanceof Response);
        $cookie = $response->getCookieCollection()->get(TwoFactorAuthService::TRUSTED_DEVICE_COOKIE_NAME);
        $this->assertTrue($cookie->isHttpOnly());
        $cookieValue = $cookie->getValue();
        $this->assertIsString($cookieValue);

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->get($customerId);
        $twoFactorAuth = $this->service->getByCustomerId($customerId);
        $this->assertTrue($this->service->isTrustedDevice($customer, $twoFactorAuth, $cookieValue));
        $this->assertFalse($this->service->isTrustedDevice($customersTable->get(Configure::read('test.adminId')), $twoFactorAuth, $cookieValue));
        foreach ([null, '', [], '9' . $cookieValue, $cookieValue . '0'] as $invalidValue) {
            $this->assertFalse($this->service->isTrustedDevice($customer, $twoFactorAuth, $invalidValue));
        }

        $this->_session = [];
        $this->session(['Auth' => $customerId]);
        $this->cookie(TwoFactorAuthService::TRUSTED_DEVICE_COOKIE_NAME, $cookieValue);
        $this->get($this->Slug->getCustomerProfile());
        $this->assertResponseOk();

        // password change invalidates the cookie
        $customersTable->updateAll(['passwd' => 'changed'], ['id_customer' => $customerId]);
        $this->assertFalse($this->service->isTrustedDevice($customersTable->get($customerId), $twoFactorAuth, $cookieValue));

        $this->travelMinutes(TwoFactorAuthService::TRUSTED_DEVICE_DAYS * 24 * 60 + 1);
        $this->assertFalse($this->service->isTrustedDevice($customer, $twoFactorAuth, $cookieValue));
    }

    public function testBarcodeLoginOnlyAllowsSelfService(): void
    {
        $this->changeConfiguration('FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED', 1);
        $customerId = $this->getSuperadminId();
        $this->enable($customerId);
        $this->post($this->Slug->getLogin($this->Slug->getSelfService()), ['barcode' => Configure::read('test.superadminBarCode')]);
        $this->assertRedirect($this->Slug->getSelfService());
        $this->keepSession();

        $this->get($this->Slug->getSelfService());
        $this->assertResponseOk();

        foreach (['/', $this->Slug->getCustomerProfile(), $this->Slug->getTwoFactorAuth()] as $url) {
            $this->get($url);
            $this->assertRedirect($this->Slug->getSelfService(), $url);
        }
        $this->ajaxPost('/admin/payments/ajaxAddCustomerPayment/' . $customerId, ['amount' => 1, 'type' => Payment::TYPE_PRODUCT]);
        $this->assertResponseCode(403);
        $this->ajaxPost('/admin/payments/ajaxAddCustomerPayment/' . Configure::read('test.customerId'), ['amount' => 1, 'type' => Payment::TYPE_DEPOSIT]);
        $this->assertResponseCode(403);
        $this->ajaxPost('/admin/payments/ajaxAddCustomerPayment/' . $customerId, ['amount' => 1, 'type' => Payment::TYPE_DEPOSIT]);
        $this->assertJsonOk();
    }

    public function testEnableAndDisableInAdmin(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $url = $this->Slug->getTwoFactorAuthSettings();
        $this->loginAsCustomer();
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('data:image/png;base64,');
        $this->assertHeaderContains('Cache-Control', 'no-store');
        $secret = $this->getSession()->read(TwoFactorAuthService::SESSION_KEY_PENDING_SECRET);
        $this->assertResponseContains(join(' ', str_split($secret, 4)));
        $this->keepSession();

        $this->post($url, ['password' => 'wrong', 'code' => $this->getCode($secret)]);
        $this->assertResponseContains('Das Passwort ist leider falsch.');
        $this->post($url, ['password' => Configure::read('test.loginPassword'), 'code' => 'abc']);
        $this->assertResponseContains('Der Code ist nicht gültig.');
        $this->assertFalse($this->service->isEnabled($customerId));

        $this->post($url, ['password' => Configure::read('test.loginPassword'), 'code' => $this->getCode($secret)]);
        $this->assertRedirect($url);
        $this->assertTrue($this->service->isEnabled($customerId));
        $this->keepSession();

        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseNotContains('data:image/png;base64,');

        $this->post($this->Slug->getTwoFactorAuthDisable(), ['code' => 'abc']);
        $this->assertTrue($this->service->isEnabled($customerId));
        $this->travelMinutes(1);
        $this->post($this->Slug->getTwoFactorAuthDisable(), ['code' => $this->getCode($secret)]);
        $this->assertFalse($this->service->isEnabled($customerId));

        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $this->assertSame(2, $actionLogsTable->find('all', conditions: ['type' => 'customer_two_factor_auth_changed'])->count());
    }

    public function testManufacturerCanOpenSettings(): void
    {
        $this->loginAsVegetableManufacturer();
        $this->get($this->Slug->getTwoFactorAuthSettings());
        $this->assertResponseOk();
    }

    public function testResetBySuperadmin(): void
    {
        $customerId = (int) Configure::read('test.customerId');
        $manufacturerCustomerId = (int) Configure::read('test.vegetableManufacturerId');
        $this->enable($customerId);
        $this->enable($manufacturerCustomerId);

        $this->loginAsAdmin();
        $this->post('/admin/customers/resetTwoFactorAuth/' . $customerId);
        $this->assertTrue($this->service->isEnabled($customerId));

        $this->loginAsSuperadmin();
        $this->get('/admin/customers/resetTwoFactorAuth/' . $customerId);
        $this->assertTrue($this->service->isEnabled($customerId));
        $this->get($this->Slug->getCustomerEdit($customerId));
        $this->assertResponseContains('reset-two-factor-auth-button');
        $this->get($this->Slug->getManufacturerEdit(5));
        $this->assertResponseContains('reset-two-factor-auth-button');

        $this->post('/admin/customers/resetTwoFactorAuth/' . $customerId);
        $this->assertFalse($this->service->isEnabled($customerId));
        $this->post('/admin/customers/resetTwoFactorAuth/' . $manufacturerCustomerId);
        $this->assertFalse($this->service->isEnabled($manufacturerCustomerId));
        $this->get($this->Slug->getCustomerEdit($customerId));
        $this->assertResponseNotContains('reset-two-factor-auth-button');
    }

    public function testSuperadminCannotResetOwn(): void
    {
        $customerId = $this->getSuperadminId();
        $this->enable($customerId);
        $this->session([
            'Auth' => $customerId,
            'TwoFactorAuth' => ['verifiedCustomerId' => $customerId],
        ]);
        $this->post('/admin/customers/resetTwoFactorAuth/' . $customerId);
        $this->assertResponseCode(403);
        $this->assertTrue($this->service->isEnabled($customerId));
    }

}
