<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Component\StringComponent;
use App\Services\PdfWriter\TermsOfUsePdfWriterService;
use App\Mailer\AppMailer;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventInterface;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Http\Exception\NotFoundException;
use App\Services\OrderCustomerService;
use App\Controller\Traits\RenewAuthSessionTrait;
use App\Services\SanitizeService;
use App\Services\TwoFactorAuth\TwoFactorAuthService;
use App\Services\TwoFactorAuth\VerificationResult;
use App\Model\Entity\Customer;
use Cake\Http\Response;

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
class CustomersController extends FrontendController
{

    use RenewAuthSessionTrait;

    const ACTIVATE_NEW_PASSWORD_CODE_VALID_HOURS = 24;

    private function isPostRequestToLoginPage(): bool
    {
        return $this->request->is('post') && $this->request->getParam('_matchedRoute') == Configure::read('app.slugHelper')->getLogin();
    }

    public function beforeFilter(EventInterface $event): void
    {

        // when login page is opened in two tabs, sometimes form protection is triggered (sessionId changes after login)
        // therefore simply disable it (on post). attention, registration is processed on same action, but not same url
        if ($this->isPostRequestToLoginPage()) {
            $this->formProtectionEnabled = false;
        }

        parent::beforeFilter($event);

        $this->Authentication->allowUnauthenticated([
            'login',
            'logout',
            'twoFactorAuth',
            'requestTwoFactorAuthReset',
            'confirmTwoFactorAuthReset',
            'registration',
            'registrationSuccessful',
            'newPasswordRequest',
            'activateNewPassword',
            'activateEmailAddress',
            'profileImage',
        ]);

    }

    public function profileImage(): Response
    {
        if ($this->identity === null || $this->identity->isManufacturer() || empty($this->request->getParam('imageSrc'))) {
            throw new NotFoundException('image not found');
        }

        // customer exists check (if customer was deleted and somehow files were not deleted)
        $customerId = explode('-', $this->request->getParam('imageSrc'));
        $customerId = $customerId[0];
        $extension = strtolower(pathinfo($this->request->getParam('imageSrc'), PATHINFO_EXTENSION));

        $customersTable = $this->getTableLocator()->get('Customers');
        $customersTable->get($customerId); // throws an error if customer does not exist

        $this->request = $this->request->withParam('_ext', $extension);
        $filename = basename($this->request->getParam('imageSrc'));
        $imagePath = Configure::read('app.customerImagesDir') . DS . $filename;
        if (!file_exists($imagePath)) {
            throw new NotFoundException('image not found');
        }

        $mimeType = mime_content_type($imagePath);
        if ($mimeType === false || !str_starts_with($mimeType, 'image/')) {
            throw new NotFoundException('image not found');
        }

        $this->set('imagePath', $imagePath);

        $response = $this->response->withType($mimeType);
        $response = $response->withStringBody(file_get_contents($imagePath));
        return $response;
    }

    private function generateTermsOfUsePdf(): string
    {
        $pdfWriter = new TermsOfUsePdfWriterService();
        return $pdfWriter->writeAttachment();
    }

    public function acceptUpdatedTermsOfUse(): ?Response
    {

        if (!$this->getRequest()->is('post')) {
            return $this->redirect('/');
        }

        $this->set('title_for_layout', __('Accept_terms_of_use'));

        $customersTable = $this->getTableLocator()->get('Customers');
        $patchedEntity = $customersTable->patchEntity(
            $customersTable->get($this->identity->getId()),
            [
                'Customers' => [
                    'terms_of_use_accepted_date_checkbox' => $this->getRequest()->getData('Customers.terms_of_use_accepted_date_checkbox'),
                    'terms_of_use_accepted_date' => date('Y-m-d'),
                ]
            ],
            ['validate' => 'termsOfUse']
        );

        $errors = $patchedEntity->getErrors();
        if (isset($errors['terms_of_use_accepted_date'])) {
            $this->Flash->error($errors['terms_of_use_accepted_date']['equals']);
        }

        if (empty($errors)) {
            $customersTable->save($patchedEntity);
            $this->Flash->success(__('Accepting_the_terms_of_use_have_been_saved.'));
            $this->renewAuthSession();
            return $this->redirect($this->referer());
        }

        return null;
    }

    public function activateEmailAddress(): ?Response
    {
        $emailActivationCode = h($this->getRequest()->getParam('pass')[0]);

        if (!isset($emailActivationCode)) {
            throw new RecordNotFoundException('activation code not passed');
        }

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all',
        conditions: [
            'Customers.activate_email_code' => $emailActivationCode,
        ],
        contain: [
            'AddressCustomers',
        ])->first();

        if (empty($customer)) {
            $this->Flash->success(__('Your_email_address_was_already_activated_or_the_activation_code_was_not_valid.'));
        } else {
            $customer->activate_email_code = null;
            $customer->active = 1;
            $customersTable->save($customer);

            $newPassword = $customersTable->setNewPassword($customer->id_customer);

            $email = new AppMailer();
            $email->viewBuilder()->setTemplate('email_address_activated');
            $email->setTo($customer->email)
            ->setSubject(__('Your_email_address_has_been_activated_successfully.'))
            ->setViewVars([
                'identity' => $this->identity,
                'data' => $customer,
                'newPassword' => $newPassword,
            ]);

            if (Configure::read('app.termsOfUseEnabled')) {
                $email->addAttachments([__('Filename_Terms-of-use').'.pdf' => ['data' => $this->generateTermsOfUsePdf(), 'mimetype' => 'application/pdf']]);
            }
            $email->addToQueue();

            $this->Flash->success(__('Your_email_address_has_been_activated_successfully._Your_password_has_been_sent_to_you.'));
        }

        return $this->redirect('/');

    }

    public function newPasswordRequest(): ?Response
    {
        $this->set([
            'title_for_layout' => __('Request_new_password')
        ]);

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->newEntity([]);

        if (!empty($this->getRequest()->getData())) {

            // no spam protected email output in input field
            $this->protectEmailAddresses = false;

            $sanitizeService = new SanitizeService();
            $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->trimRecursive($this->getRequest()->getData())));
            $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->stripTagsAndPurifyRecursive($this->getRequest()->getData())));

            $customer = $customersTable->patchEntity(
                $customer,
                $this->getRequest()->getData(),
                [
                    'validate' => 'newPasswordRequest'
                ]
            );

            if ($customer->hasErrors()) {
                $this->Flash->error(__('Errors_while_saving!'));
            } else {

                // same response for unknown, inactive and active accounts to avoid revealing who is a member
                $entity = $customersTable->find('all', conditions: [
                    'Customers.email' => $this->getRequest()->getData('Customers.email'),
                    'Customers.active' => APP_ON,
                ])->first();

                if (!empty($entity)) {
                    $activateNewPasswordCode = StringComponent::createRandomString(12);
                    $entity->activate_new_password_code = $activateNewPasswordCode;
                    $entity->activate_new_password_code_created = DateTime::now();
                    $customersTable->save($entity);

                    // send email
                    $email = new AppMailer();
                    $email->viewBuilder()->setTemplate('new_password_request_successful');
                    $email->setSubject(__('New_password_request_for_{0}', [Configure::read('appDb.FCS_APP_NAME')]))
                        ->setTo($entity->email)
                        ->setViewVars([
                            'activateNewPasswordCode' => $activateNewPasswordCode,
                            'customer' => $entity,
                        ]);
                    $email->addToQueue();
                }

                $this->Flash->success(__('If this email address belongs to an active account, we sent you the activation link for your new password.'));

                return $this->redirect('/');
            }
        }

        $this->set('customer', $customer);
        return null;
    }

    public function activateNewPassword(): ?Response
    {
        $activateNewPasswordCode = h($this->getRequest()->getParam('pass')[0]);

        if (!isset($activateNewPasswordCode)) {
            throw new RecordNotFoundException('activate new password code not passed');
        }

        $customersTable = $this->getTableLocator()->get('Customers');
        $customer = $customersTable->find('all', conditions: [
            'Customers.activate_new_password_code' => $activateNewPasswordCode,
            'Customers.activate_new_password_code_created >' => DateTime::now()->subHours(self::ACTIVATE_NEW_PASSWORD_CODE_VALID_HOURS),
        ])->first();

        if (empty($customer)) {
            $this->Flash->success(__('Your_new_password_was_already_activated_or_the_activation_code_was_not_valid.'));
        } else {

            $newPassword = StringComponent::createRandomString(12);
            $patchedEntity = $customersTable->patchEntity(
                $customer,
                [
                    'passwd' => (new DefaultPasswordHasher())->hash($newPassword),
                    'tmp_new_passwd' => null,
                    'activate_new_password_code' => null,
                    'activate_new_password_code_created' => null,
                ],
                [
                    'accessibleFields' => [
                        'passwd' => true,
                        'tmp_new_passwd' => true,
                        'activate_new_password_code' => true,
                        'activate_new_password_code_created' => true,
                    ],
                ]
            );
            $customersTable->save($patchedEntity);
            $this->Flash->success(__('Your_new_password_was_successfully_activated_and_sent_to_you.'));

            // send email
            $email = new AppMailer();
            $email->viewBuilder()->setTemplate('new_password_activation_successful');
            $email->setSubject(__('New_password_for_{0}', [Configure::read('appDb.FCS_APP_NAME')]))
                ->setTo($customer->email)
                ->setViewVars([
                    'newPassword' => $newPassword,
                    'customer' => $customer,
                ]);
            $email->addToQueue();

        }

        return $this->redirect('/');
    }

    public function login(): ?Response
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $title = __('Sign_in');

        $enableRegistrationForm = true;

        // after  failed login attempt the registration form would not work becaus of missing security token
        if ($this->isPostRequestToLoginPage()) {
            $enableRegistrationForm = false;
        }

        $enableBarCodeLogin = false;
        $enableSelfServiceLoginAsCustomerButton = false;

        if (Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED')
            && (OrderCustomerService::isSelfServiceMode())
            ) {
                $this->viewBuilder()->setLayout('self_service');
                $title = __('Sign_in_for_self_service');
                $enableRegistrationForm = false;
                $enableBarCodeLogin = true;
                $enableSelfServiceLoginAsCustomerButton = true;
            }
        $this->set('enableRegistrationForm', $enableRegistrationForm);
        $this->set('enableBarCodeLogin', $enableBarCodeLogin);
        $this->set('enableSelfServiceLoginAsCustomerButton', $enableSelfServiceLoginAsCustomerButton);

        $this->set('title_for_layout', $title);

        if ($this->getRequest()->is('post')) {
            // no spam protected email output in input field when login or registration fails
            $this->protectEmailAddresses = false;
        }

        /**
         * login start
         */
        if ($this->getRequest()->getUri()->getPath() == Configure::read('app.slugHelper')->getLogin()) {

            if ($this->getRequest()->is('post')) {
                $result = $this->Authentication->getResult();
                if ($result->isValid()) {
                    $target = $this->Authentication->getLoginRedirect() ?? Configure::read('app.slugHelper')->getHome();
                    return $this->redirect($target);
                } else {
                    $errorMessageSigningInFailed = __('Signing_in_failed_account_inactive_or_password_wrong?');
                    if (Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED')
                        && OrderCustomerService::isSelfServiceMode()
                        && !empty(Configure::read('app.selfServiceLoginCustomers'))) {
                            $errorMessageSigningInFailed .= '</br></br>'.__('Signing_in_failed_info_click_location_button_for_self_service');
                    }
                    $this->Flash->error($errorMessageSigningInFailed);
                }
            }

        }

        /**
         * registration start
         */
        $customer = $customersTable->newEntity([]);

        if ($this->getRequest()->getUri()->getPath() == Configure::read('app.slugHelper')->getRegistration()) {
            // prevent spam: http://stackoverflow.com/questions/8472/practical-non-image-based-captcha-approaches?lq=1
            if (!empty($this->getRequest()->getData()) && ($this->getRequest()->getData('antiSpam') == '' || $this->getRequest()->getData('antiSpam') < 3)) {
                $this->Flash->error('S-p-a-m-!');
                Log::write('error', 'potential registration spam attack');
                return $this->redirect('/');
            }

            if ($this->identity !== null) {
                $this->Flash->error(__('You_are_already_signed_in.'));
                return $this->redirect(Configure::read('app.slugHelper')->getLogin());
            }

            if (! empty($this->getRequest()->getData())) {

                $sanitizeService = new SanitizeService();
                $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->trimRecursive($this->getRequest()->getData())));
                $this->setRequest($this->getRequest()->withParsedBody($sanitizeService->stripTagsAndPurifyRecursive($this->getRequest()->getData())));

                $this->setRequest($this->getRequest()->withData('Customers.email', $this->getRequest()->getData('Customers.address_customer.email')));
                $this->setRequest($this->getRequest()->withData('Customers.address_customer.firstname', $this->getRequest()->getData('Customers.firstname')));
                $this->setRequest($this->getRequest()->withData('Customers.address_customer.lastname', $this->getRequest()->getData('Customers.lastname')));

                $customer = $customersTable->patchEntity(
                    $customer,
                    $this->getRequest()->getData(),
                    [
                        'validate' => 'registration',
                        'associated' => [
                            'AddressCustomers'
                        ]
                    ]
                );

                // protected fields (see Customer::$_accessible) are set explicitly
                $newPassword = StringComponent::createRandomString(12);
                $customer->active = APP_OFF;
                $customer->id_default_group = Customer::GROUP_MEMBER;
                $customer->terms_of_use_accepted_date = date('Y-m-d');
                $customer->passwd = (new DefaultPasswordHasher())->hash($newPassword);
                if (Configure::read('appDb.FCS_DEFAULT_NEW_MEMBER_ACTIVE')) {
                    $customer->activate_email_code = StringComponent::createRandomString(12);
                }

                if ($customer->hasErrors()) {
                    $this->Flash->error(__('Errors_while_saving!'));
                } else {
                    $customer->email = $customer->address_customer->email;
                    $newCustomer = $customersTable->save(
                        $customer,
                        [
                            'associated' => [
                                'AddressCustomers'
                            ]
                        ]
                    );

                    $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
                    $fullname = $this->getRequest()->getData('Customers.firstname') . ' ' . $this->getRequest()->getData('Customers.lastname');
                    if (Configure::read('app.customerMainNamePart') == 'lastname') {
                        $fullname = $this->getRequest()->getData('Customers.lastname') . ' ' . $this->getRequest()->getData('Customers.firstname');
                    }
                    if ($this->getRequest()->getData('Customers.is_company')) {
                        $fullname = $this->getRequest()->getData('Customers.firstname');
                    }
                    $message = __('{0}_created_an_account.', [$fullname]);

                    $actionLogsTable->customSave('customer_registered', $newCustomer->id_customer, $newCustomer->id_customer, 'customers', $message);

                    // START send confirmation email to customer
                    $email = new AppMailer();
                    if (Configure::read('appDb.FCS_DEFAULT_NEW_MEMBER_ACTIVE')) {
                        $template = 'customer_registered_active';
                    } else {
                        $template = 'customer_registered_inactive';
                    }
                    $email->viewBuilder()->setTemplate($template);
                    $email->setTo($this->getRequest()->getData('Customers.address_customer.email'))
                        ->setSubject(__('Welcome'))
                        ->setViewVars([
                        'identity' => $this->identity,
                        'data' => $newCustomer,
                        'newsletterCustomer' => $newCustomer,
                        'newPassword' => $newPassword
                        ]);
                    $email->addToQueue();
                    // END send confirmation email to customer

                    // START send notification email
                    if (! empty(Configure::read('appDb.FCS_REGISTRATION_NOTIFICATION_EMAILS'))) {
                        $email = new AppMailer();
                        $email->viewBuilder()->setTemplate('customer_registered_notification');
                        $email->setTo(explode(',', Configure::read('appDb.FCS_REGISTRATION_NOTIFICATION_EMAILS')))
                            ->setSubject(__('New_registration_{0}', [$newCustomer->firstname . ' ' . $newCustomer->lastname]))
                            ->setViewVars([
                            'identity' => $this->identity,
                                'data' => $newCustomer
                            ])
                            ->addToQueue();
                    }
                    // END

                    $this->Flash->success(__('Your_registration_was_successful.'));
                    return $this->redirect(Configure::read('app.slugHelper')->getRegistrationSuccessful());
                }
            }
        }
        $this->set('customer', $customer);
        return null;
    }

    /**
     * second step of the login, see TwoFactorAuthMiddleware
     */
    public function twoFactorAuth(): ?Response
    {
        $redirect = $this->getRequest()->getQuery('redirect');
        $target = StringComponent::isLocalRedirectPath($redirect) ? $redirect : Configure::read('app.slugHelper')->getHome();

        /** @var Customer|null $customer */
        $customer = $this->getRequest()->getAttribute(TwoFactorAuthService::REQUEST_ATTRIBUTE_PENDING_CUSTOMER);
        if ($customer === null) {
            // not signed in or code was already entered
            return $this->redirect($this->identity === null ? Configure::read('app.slugHelper')->getLogin() : $target);
        }

        if (OrderCustomerService::isSelfServiceModeByUrl()) {
            $this->viewBuilder()->setLayout('self_service');
        }
        $this->set('title_for_layout', __('Two-factor authentication'));
        $this->set('redirect', $target);

        if (!$this->getRequest()->is('post')) {
            return null;
        }

        $code = $this->getRequest()->getData('code');
        $result = (new TwoFactorAuthService())->verify($customer->id_customer, is_string($code) ? $code : '');
        if ($result !== VerificationResult::Valid) {
            $this->Flash->error($result->getErrorMessage());
            return null;
        }

        $session = $this->getRequest()->getSession();
        $session->renew();
        $session->write(TwoFactorAuthService::SESSION_KEY_VERIFIED_CUSTOMER_ID, $customer->id_customer);
        if ($this->getRequest()->getData('trust_device')) {
            $this->response = $this->response->withCookie(
                (new TwoFactorAuthService())->createTrustedDeviceCookie($customer, $customer->two_factor_auth),
            );
        }
        return $this->redirect($target);
    }

    /**
     * eg. if the smartphone was lost, only possible after signing in with the password
     */
    public function requestTwoFactorAuthReset(): Response
    {
        $this->getRequest()->allowMethod(['post']);
        /** @var Customer|null $customer */
        $customer = $this->getRequest()->getAttribute(TwoFactorAuthService::REQUEST_ATTRIBUTE_PENDING_CUSTOMER);
        if ($customer === null) {
            return $this->redirect(Configure::read('app.slugHelper')->getLogin());
        }
        (new TwoFactorAuthService())->sendResetEmail($customer);
        $this->Flash->success(__('We have sent you an email with a link for disabling two-factor authentication.'));
        $redirect = $this->getRequest()->getQuery('redirect');
        return $this->redirect(Configure::read('app.slugHelper')->getTwoFactorAuth(is_string($redirect) ? $redirect : ''));
    }

    /**
     * needs to be confirmed with a button, some email programs open links automatically
     */
    public function confirmTwoFactorAuthReset(string $resetCode): ?Response
    {
        $twoFactorAuthService = new TwoFactorAuthService();
        $isPost = $this->getRequest()->is('post');
        $customer = $isPost ? $twoFactorAuthService->disableByResetCode($resetCode) : $twoFactorAuthService->getCustomerByResetCode($resetCode);
        if ($customer === null) {
            $this->Flash->error(__('The link is not valid any more. Please sign in and request a new one.'));
            return $this->redirect(Configure::read('app.slugHelper')->getHome());
        }
        if ($isPost) {
            $this->Flash->success(__('Two-factor authentication has been disabled.') . ' ' . __('You can now sign in with your password only.'));
            return $this->redirect(Configure::read('app.slugHelper')->getHome());
        }
        $this->set('title_for_layout', __('Disable two-factor authentication'));
        $this->set('customer', $customer);
        $this->set('resetCode', $resetCode);
        // url contains the code
        $this->response = $this->response->withDisabledCache()->withHeader('Referrer-Policy', 'no-referrer');
        return null;
    }

    public function registrationSuccessful(): void
    {
        $this->set('title_for_layout', __('Account_created_successfully'));

        $blogPostsTable = $this->getTableLocator()->get('BlogPosts');
        $blogPosts = $blogPostsTable->findBlogPosts(null, true);
        $this->set('blogPosts', $blogPosts);
    }

    private function emptyCartOnSelfServiceLogout(): void
    {

        if ($this->identity !== null && $this->identity->isSelfServiceLoginCustomer() && OrderCustomerService::isSelfServiceModeByUrl()) {
            $cart = $this->cartService->getCart();
            if ($cart->hasProducts()) {
                $email = new AppMailer();
                $email->viewBuilder()->setTemplate('self_service_cart_emptied');
                $email->setTo(Configure::read('appDb.FCS_APP_EMAIL'))
                    ->setSubject(__('User logged out and cart was emptied'))
                    ->setViewVars([
                        'cart' => $cart,
                        'productsByPickupDay' => $cart->getProductsGroupedByPickupDay(),
                        'identity' => $this->identity,
                    ]);
                $email->addToQueue();
            }

            $this->cartService->emptyCart();
        }

    }

    public function logout(): Response
    {

        $wasLoggedIn = $this->identity !== null;

        $this->emptyCartOnSelfServiceLogout();

        $this->getRequest()->getSession()->destroy();
        if ($wasLoggedIn) {
            $this->Flash->success(__('You_have_been_signed_out.'));
        }

        $this->Authentication->logout();
        $redirectUrl = '/';
        $redirect = $this->request->getQuery('redirect');
        if (StringComponent::isLocalRedirectPath($redirect)) {
            $redirectUrl = $redirect;
        }
        return $this->redirect($redirectUrl);

    }
}
