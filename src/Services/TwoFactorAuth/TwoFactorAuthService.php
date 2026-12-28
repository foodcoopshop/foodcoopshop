<?php
declare(strict_types=1);

namespace App\Services\TwoFactorAuth;

use App\Mailer\AppMailer;
use App\Model\Entity\Customer;
use App\Model\Entity\TwoFactorAuth;
use App\Model\Table\ActionLogsTable;
use App\Model\Table\TwoFactorAuthsTable;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;
use RobThree\Auth\TwoFactorAuth as Totp;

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
class TwoFactorAuthService
{

    public const string SESSION_KEY_VERIFIED_CUSTOMER_ID = 'TwoFactorAuth.verifiedCustomerId';
    public const string SESSION_KEY_BARCODE_CUSTOMER_ID = 'TwoFactorAuth.barcodeCustomerId';
    public const string SESSION_KEY_PENDING_SECRET = 'TwoFactorAuth.pendingSecret';

    /** request attribute, contains the customer that still needs to enter the code */
    public const string REQUEST_ATTRIBUTE_PENDING_CUSTOMER = 'twoFactorAuthPendingCustomer';

    public const string TRUSTED_DEVICE_COOKIE_NAME = 'TwoFactorAuthTrustedDevice';
    public const int TRUSTED_DEVICE_DAYS = 30;

    public const int MAX_FAILED_ATTEMPTS = 5;
    public const int LOCK_MINUTES = 15;

    public const int RESET_CODE_VALID_HOURS = 1;
    private const int RESET_EMAIL_INTERVAL_MINUTES = 5;

    private TwoFactorAuthsTable $twoFactorAuthsTable;

    public function __construct()
    {
        /** @var TwoFactorAuthsTable $twoFactorAuthsTable */
        $twoFactorAuthsTable = TableRegistry::getTableLocator()->get('TwoFactorAuths');
        $this->twoFactorAuthsTable = $twoFactorAuthsTable;
    }

    public function getByCustomerId(int $customerId): ?TwoFactorAuth
    {
        return $this->twoFactorAuthsTable->find('all', conditions: ['TwoFactorAuths.id_customer' => $customerId])->first();
    }

    public function isEnabled(int $customerId): bool
    {
        return $this->getByCustomerId($customerId) !== null;
    }

    public function createSecret(): string
    {
        return $this->getTotp()->createSecret();
    }

    public function getQrCodeAsDataUri(string $secret, string $email): string
    {
        return $this->getTotp()->getQRCodeImageAsDataUri($this->getIssuer() . ':' . $email, $secret);
    }

    /**
     * @return bool false if the code was wrong
     */
    public function enable(int $customerId, string $secret, string $code): bool
    {
        $timeslice = $this->getMatchingTimeslice($secret, $this->normalizeCode($code));
        if ($timeslice === null) {
            return false;
        }
        $twoFactorAuth = $this->twoFactorAuthsTable->newEmptyEntity();
        $twoFactorAuth->id_customer = $customerId;
        $twoFactorAuth->secret = $this->encrypt($secret);
        $twoFactorAuth->last_used_timeslice = $timeslice;
        $this->twoFactorAuthsTable->saveOrFail($twoFactorAuth);
        return true;
    }

    public function disable(int $customerId): void
    {
        $this->twoFactorAuthsTable->deleteAll(['id_customer' => $customerId]);
    }

    /**
     * sends a link for disabling two-factor authentication (eg. if the smartphone was lost)
     * must only be called if the customer was authenticated with the password
     */
    public function sendResetEmail(Customer $customer): void
    {
        $twoFactorAuth = $this->getByCustomerId($customer->id_customer);
        if ($twoFactorAuth === null
            || $twoFactorAuth->reset_code_created > DateTime::now()->subMinutes(self::RESET_EMAIL_INTERVAL_MINUTES)) {
            // the link that has just been sent is still valid
            return;
        }

        $resetCode = bin2hex(random_bytes(32));
        $twoFactorAuth->reset_code = $this->hashResetCode($resetCode);
        $twoFactorAuth->reset_code_created = DateTime::now();
        $this->twoFactorAuthsTable->saveOrFail($twoFactorAuth);

        $email = new AppMailer(false); // the link must not be sent to the bcc backup address
        $email->viewBuilder()->setTemplate('two_factor_auth_reset_request');
        $email->setSubject(__('Disable two-factor authentication'))
            ->setTo($customer->email)
            ->setViewVars([
                'customer' => $customer,
                'resetCode' => $resetCode,
            ])
            ->addToQueue();
    }

    public function getCustomerByResetCode(string $resetCode): ?Customer
    {
        /** @var TwoFactorAuth|null $twoFactorAuth */
        $twoFactorAuth = $this->twoFactorAuthsTable->find('all',
            conditions: [
                'TwoFactorAuths.reset_code' => $this->hashResetCode($resetCode),
                'TwoFactorAuths.reset_code_created >' => DateTime::now()->subHours(self::RESET_CODE_VALID_HOURS),
                'Customers.active' => APP_ON,
            ],
            contain: [
                'Customers.AddressCustomers',
            ],
        )->first();
        return $twoFactorAuth?->customer;
    }

    public function disableByResetCode(string $resetCode): ?Customer
    {
        $customer = $this->getCustomerByResetCode($resetCode);
        if ($customer === null) {
            return null;
        }
        $this->disable($customer->id_customer);
        $this->logChange(
            __('{0} has disabled two-factor authentication with the link in the email.', ['<b>' . $customer->name . '</b>']),
            $customer,
            $customer->id_customer,
        );

        $email = new AppMailer();
        $email->viewBuilder()->setTemplate('two_factor_auth_reset_successful');
        $email->setSubject(__('Two-factor authentication has been disabled.'))
            ->setTo($customer->email)
            ->setViewVars([
                'customer' => $customer,
            ])
            ->addToQueue();

        return $customer;
    }

    public function logChange(string $message, Customer $changedCustomer, int $changedBy): void
    {
        /** @var ActionLogsTable $actionLogsTable */
        $actionLogsTable = TableRegistry::getTableLocator()->get('ActionLogs');
        if ($changedCustomer->isManufacturer()) {
            $actionLogsTable->customSave('manufacturer_two_factor_auth_changed', $changedBy, $changedCustomer->getManufacturerId(), 'manufacturers', $message);
            return;
        }
        $actionLogsTable->customSave('customer_two_factor_auth_changed', $changedBy, $changedCustomer->id_customer, 'customers', $message);
    }

    /**
     * every code of the authenticator app can only be used once
     * the record is locked to avoid that parallel requests use the same code or bypass the limit of failed attempts
     */
    public function verify(int $customerId, string $code): VerificationResult
    {
        $code = $this->normalizeCode($code);
        return $this->twoFactorAuthsTable->getConnection()->transactional(function () use ($customerId, $code): VerificationResult {
            $twoFactorAuth = $this->twoFactorAuthsTable->find('all', conditions: ['TwoFactorAuths.id_customer' => $customerId])
                ->epilog('FOR UPDATE')
                ->first();
            if ($twoFactorAuth === null) {
                return VerificationResult::Invalid;
            }
            return $this->useCode($twoFactorAuth, $code);
        });
    }

    private function useCode(TwoFactorAuth $twoFactorAuth, string $code): VerificationResult
    {
        if ($twoFactorAuth->locked_until !== null) {
            if ($twoFactorAuth->locked_until > DateTime::now()) {
                return VerificationResult::Locked;
            }
            $twoFactorAuth->locked_until = null;
            $twoFactorAuth->failed_attempts = 0;
        }

        $secret = $this->decrypt($twoFactorAuth->secret);
        if ($secret === null) {
            Log::error('two factor secret of customer ' . $twoFactorAuth->id_customer . ' could not be decrypted, was Security.salt changed?');
        }
        $timeslice = $secret === null ? null : $this->getMatchingTimeslice($secret, $code);

        if ($timeslice === null) {
            $twoFactorAuth->failed_attempts++;
            $isLocked = $twoFactorAuth->failed_attempts >= self::MAX_FAILED_ATTEMPTS;
            if ($isLocked) {
                $twoFactorAuth->locked_until = DateTime::now()->addMinutes(self::LOCK_MINUTES);
            }
            $this->twoFactorAuthsTable->saveOrFail($twoFactorAuth);
            return $isLocked ? VerificationResult::Locked : VerificationResult::Invalid;
        }

        if ($timeslice <= $twoFactorAuth->last_used_timeslice) {
            return VerificationResult::AlreadyUsed;
        }

        $twoFactorAuth->last_used_timeslice = $timeslice;
        $twoFactorAuth->failed_attempts = 0;
        // smartphone is available, a previously requested link is not needed any more
        $twoFactorAuth->reset_code = null;
        $twoFactorAuth->reset_code_created = null;
        $this->twoFactorAuthsTable->saveOrFail($twoFactorAuth);
        return VerificationResult::Valid;
    }

    /**
     * the cookie gets invalid as soon as the password is changed or two-factor authentication is set up again
     */
    public function createTrustedDeviceCookie(Customer $customer, TwoFactorAuth $twoFactorAuth): CookieInterface
    {
        $expires = DateTime::now()->addDays(self::TRUSTED_DEVICE_DAYS);
        return Cookie::create(
            self::TRUSTED_DEVICE_COOKIE_NAME,
            $expires->getTimestamp() . '.' . $this->getTrustedDeviceSignature($customer, $twoFactorAuth, $expires->getTimestamp()),
            [
                'expires' => $expires,
                'path' => '/',
                'httponly' => true,
                'secure' => str_starts_with((string) Configure::read('App.fullBaseUrl'), 'https://'),
                'samesite' => CookieInterface::SAMESITE_LAX,
            ],
        );
    }

    public function isTrustedDevice(Customer $customer, TwoFactorAuth $twoFactorAuth, mixed $cookieValue): bool
    {
        if (!is_string($cookieValue) || preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $cookieValue, $matches) !== 1) {
            return false;
        }
        $expires = (int) $matches[1];
        return $expires > DateTime::now()->getTimestamp()
            && hash_equals($this->getTrustedDeviceSignature($customer, $twoFactorAuth, $expires), $matches[2]);
    }

    private function getTrustedDeviceSignature(Customer $customer, TwoFactorAuth $twoFactorAuth, int $expires): string
    {
        $data = join('|', [$customer->id_customer, $expires, $twoFactorAuth->secret, $customer->passwd]);
        return hash_hmac('sha256', $data, $this->getKey('trusted-device'));
    }

    /**
     * the code of the previous and of the next 30 seconds is accepted too
     */
    private function getMatchingTimeslice(string $secret, string $code): ?int
    {
        $timeslice = 0;
        $isValid = $this->getTotp()->verifyCode($secret, $code, 1, DateTime::now()->getTimestamp(), $timeslice);
        return $isValid ? $timeslice : null;
    }

    private function getTotp(): Totp
    {
        return new Totp(new QrCodeProvider(), $this->getIssuer());
    }

    private function getIssuer(): string
    {
        $appName = html_entity_decode((string) Configure::read('appDb.FCS_APP_NAME'));
        return trim(str_replace(':', ' ', $appName));
    }

    private function normalizeCode(string $code): string
    {
        return (string) preg_replace('/[\s-]/', '', $code);
    }

    private function hashResetCode(string $resetCode): string
    {
        return hash_hmac('sha256', $resetCode, $this->getKey('reset-code'));
    }

    private function encrypt(string $secret): string
    {
        return base64_encode(Security::encrypt($secret, $this->getKey('secret')));
    }

    private function decrypt(string $encryptedSecret): ?string
    {
        return Security::decrypt((string) base64_decode($encryptedSecret), $this->getKey('secret'));
    }

    private function getKey(string $purpose): string
    {
        return hash_hmac('sha256', 'two-factor-auth-' . $purpose, Security::getSalt());
    }

}
