<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Authenticator\AppBarCodeFormAuthenticator;
use App\Model\Entity\Customer;
use App\Model\Entity\Payment;
use App\Services\TwoFactorAuth\TwoFactorAuthService;
use Authentication\Authenticator\StatelessInterface;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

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
 *
 * customers with enabled two-factor authentication cannot access any page until the code was entered,
 * no matter how they were authenticated (session, login form or "stay signed in" cookie)
 *
 * exceptions:
 * - api requests (http basic): no session is created and entering a code is not possible
 * - login with member card (barcode): only the self-service can be used
 */
class TwoFactorAuthMiddleware implements MiddlewareInterface
{

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        assert($request instanceof ServerRequest);
        $customer = $request->getAttribute('identity');
        if (!$customer instanceof Customer || $customer->two_factor_auth === null) {
            return $handler->handle($request);
        }

        $authenticator = $request->getAttribute('authentication')->getAuthenticationProvider();
        if ($authenticator instanceof StatelessInterface) {
            return $handler->handle($request);
        }

        $session = $request->getSession();
        if ($session->read(TwoFactorAuthService::SESSION_KEY_VERIFIED_CUSTOMER_ID) === $customer->getId()) {
            return $handler->handle($request);
        }

        if ($authenticator instanceof AppBarCodeFormAuthenticator) {
            $session->write(TwoFactorAuthService::SESSION_KEY_BARCODE_CUSTOMER_ID, $customer->getId());
            return $handler->handle($request);
        }

        if ($this->isAllowedWithoutCode($request)) {
            return $handler->handle($request);
        }

        if ($this->isAction($request, 'Customers', ['confirmTwoFactorAuthReset'])) {
            // the code in the link is sufficient
            return $handler->handle($this->withoutIdentity($request, $customer));
        }

        if ($session->read(TwoFactorAuthService::SESSION_KEY_BARCODE_CUSTOMER_ID) === $customer->getId()) {
            if ($this->isSelfServiceRequest($request, $customer)) {
                return $handler->handle($request);
            }
            $message = __('You are signed in with your member card and can only use the self-service. Please sign out and sign in with your password.');
            if (!$request->is('json') && !$request->is('ajax')) {
                $request->getFlash()->error($message);
            }
            return $this->deny($request, $message, Configure::read('app.slugHelper')->getSelfService());
        }

        $twoFactorAuthService = new TwoFactorAuthService();
        if ($twoFactorAuthService->isTrustedDevice(
            $customer,
            $customer->two_factor_auth,
            $request->getCookie(TwoFactorAuthService::TRUSTED_DEVICE_COOKIE_NAME),
        )) {
            $session->write(TwoFactorAuthService::SESSION_KEY_VERIFIED_CUSTOMER_ID, $customer->getId());
            return $handler->handle($request);
        }

        if ($this->isAction($request, 'Customers', ['twoFactorAuth', 'requestTwoFactorAuthReset'])) {
            return $handler->handle($this->withoutIdentity($request, $customer));
        }

        return $this->deny(
            $request,
            __('Please enter the code of your authenticator app.'),
            Configure::read('app.slugHelper')->getTwoFactorAuth($this->getRedirectTarget($request)),
        );
    }

    /**
     * the page must be rendered as if the customer was not signed in
     */
    private function withoutIdentity(ServerRequest $request, Customer $customer): ServerRequest
    {
        $request = $request
            ->withoutAttribute('identity')
            ->withAttribute(TwoFactorAuthService::REQUEST_ATTRIBUTE_PENDING_CUSTOMER, $customer);
        Router::setRequest($request);
        return $request;
    }

    private function isAllowedWithoutCode(ServerRequest $request): bool
    {
        // DebugKit is only loaded in debug mode, its toolbar is an iframe on every page
        return $request->getParam('plugin') === 'DebugKit'
            || $this->isAction($request, 'Customers', ['logout'])
            || $this->isAction($request, 'Localized', ['renderAsJsFile']);
    }

    private function isSelfServiceRequest(ServerRequest $request, Customer $customer): bool
    {
        if ($this->isAction($request, 'SelfService', ['index'])
            || $this->isAction($request, 'Carts', ['ajaxAdd', 'ajaxRemove', 'generateRightOfWithdrawalInformationPdf'])) {
            return true;
        }
        // returning deposit is possible in self-service
        return $this->isAction($request, 'Payments', ['ajaxAddCustomerPayment'], 'Admin')
            && (int) $request->getData('type') === Payment::TYPE_DEPOSIT
            && (int) ($request->getParam('pass')[0] ?? 0) === $customer->getId();
    }

    /**
     * @param list<string> $actions
     */
    private function isAction(ServerRequest $request, string $controller, array $actions, ?string $plugin = null): bool
    {
        return $request->getParam('plugin') === $plugin
            && $request->getParam('prefix') === null
            && $request->getParam('controller') === $controller
            && in_array($request->getParam('action'), $actions, true);
    }

    private function getRedirectTarget(ServerRequest $request): string
    {
        if ($this->isAction($request, 'Customers', ['login'])) {
            return (string) $request->getQuery('redirect', '');
        }
        return $request->is('get') ? $request->getRequestTarget() : '';
    }

    private function deny(ServerRequest $request, string $message, string $redirectUrl): Response
    {
        if ($request->is('json') || $request->is('ajax')) {
            return (new Response())
                ->withStatus(403)
                ->withType('json')
                ->withStringBody((string) json_encode(['status' => 0, 'msg' => $message]));
        }
        return (new Response())
            ->withStatus(302)
            ->withLocation(Router::url($redirectUrl, true));
    }

}
