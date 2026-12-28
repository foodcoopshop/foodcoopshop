<?php
declare(strict_types=1);

namespace Admin\Traits\Customers;

use App\Model\Entity\Customer;
use App\Services\TwoFactorAuth\TwoFactorAuthService;
use App\Services\TwoFactorAuth\VerificationResult;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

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
trait TwoFactorAuthTrait
{

    public function twoFactorAuth(): ?Response
    {
        $this->set('title_for_layout', __('Two-factor authentication'));
        // page contains secrets
        $this->response = $this->response->withDisabledCache();

        $twoFactorAuthService = new TwoFactorAuthService();
        $session = $this->getRequest()->getSession();
        $twoFactorAuth = $twoFactorAuthService->getByCustomerId($this->identity->getId());
        $this->set('twoFactorAuth', $twoFactorAuth);

        if ($twoFactorAuth !== null) {
            if ($this->getRequest()->is('post')) {
                return $this->redirect(Configure::read('app.slugHelper')->getTwoFactorAuthSettings());
            }
            return null;
        }

        // the secret must not change until it is confirmed with a valid code
        $secret = $session->read(TwoFactorAuthService::SESSION_KEY_PENDING_SECRET);
        if (!is_string($secret)) {
            $secret = $twoFactorAuthService->createSecret();
            $session->write(TwoFactorAuthService::SESSION_KEY_PENDING_SECRET, $secret);
        }

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->get($this->identity->getId());

        if ($this->getRequest()->is('post')) {
            $password = $this->getRequest()->getData('password');
            if (!is_string($password) || !(new DefaultPasswordHasher())->check($password, $customer->passwd)) {
                $this->Flash->error(__('The password is wrong.'));
            } else {
                if ($twoFactorAuthService->enable($customer->id_customer, $secret, $this->getTwoFactorAuthCode())) {
                    $session->delete(TwoFactorAuthService::SESSION_KEY_PENDING_SECRET);
                    $session->write(TwoFactorAuthService::SESSION_KEY_VERIFIED_CUSTOMER_ID, $customer->id_customer);
                    (new TwoFactorAuthService())->logChange(__('{0} has enabled two-factor authentication.', ['<b>' . $this->identity->name . '</b>']), $customersTable->get($this->identity->getId()), $this->identity->getId());
                    $this->Flash->success(__('Two-factor authentication has been enabled.'));
                    return $this->redirect(Configure::read('app.slugHelper')->getTwoFactorAuthSettings());
                }
                $this->Flash->error(VerificationResult::Invalid->getErrorMessage());
            }
        }

        $this->set('secret', $secret);
        $this->set('qrCode', $twoFactorAuthService->getQrCodeAsDataUri($secret, $customer->email));
        return null;
    }

    public function disableTwoFactorAuth(): Response
    {
        $this->getRequest()->allowMethod(['post']);
        if ($this->verifyTwoFactorAuthCode()) {
            $customersTable = $this->getTableLocator()->get('Customers');
            (new TwoFactorAuthService())->disable($this->identity->getId());
            $this->getRequest()->getSession()->delete('TwoFactorAuth');
            (new TwoFactorAuthService())->logChange(__('{0} has disabled two-factor authentication.', ['<b>' . $this->identity->name . '</b>']), $customersTable->get($this->identity->getId()), $this->identity->getId());
            $this->Flash->success(__('Two-factor authentication has been disabled.'));
        }
        return $this->redirect(Configure::read('app.slugHelper')->getTwoFactorAuthSettings());
    }

    /**
     * for signed in users without access to their app (eg. on a trusted device)
     */
    public function requestTwoFactorAuthReset(): Response
    {
        $this->getRequest()->allowMethod(['post']);
        $customersTable = $this->getTableLocator()->get('Customers');
        (new TwoFactorAuthService())->sendResetEmail($customersTable->get($this->identity->getId(), contain: ['AddressCustomers']));
        $this->Flash->success(__('We have sent you an email with a link for disabling two-factor authentication.'));
        return $this->redirect(Configure::read('app.slugHelper')->getTwoFactorAuthSettings());
    }

    /**
     * for superadmins, if a member or manufacturer has lost the smartphone and has no access to the emails
     */
    public function resetTwoFactorAuth(int $customerId): Response
    {
        $this->getRequest()->allowMethod(['post']);
        if ($this->identity->getId() === $customerId) {
            throw new ForbiddenException('own two-factor authentication can only be disabled with a valid code');
        }

        $customersTable = $this->getTableLocator()->get('Customers');
        /** @var Customer $customer */
        $customer = $customersTable->get($customerId);
        (new TwoFactorAuthService())->disable($customerId);

        $message = __('The two-factor authentication of {0} has been reset.', ['<b>' . $customer->name . '</b>']);
        (new TwoFactorAuthService())->logChange($message, $customer, $this->identity->getId());
        $this->Flash->success($message);
        return $this->redirect($this->referer());
    }

    private function getTwoFactorAuthCode(): string
    {
        $code = $this->getRequest()->getData('code');
        return is_string($code) ? $code : '';
    }

    private function verifyTwoFactorAuthCode(): bool
    {
        $result = (new TwoFactorAuthService())->verify($this->identity->getId(), $this->getTwoFactorAuthCode());
        if ($result !== VerificationResult::Valid) {
            $this->Flash->error($result->getErrorMessage());
            return false;
        }
        return true;
    }

}
