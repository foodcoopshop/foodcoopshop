<?php
declare(strict_types=1);

namespace App\Test\TestCase\Traits;

use Cake\Controller\Controller;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;

trait AppIntegrationTestTrait
{

    use IntegrationTestTrait;

    /**
     * @var array<string, array<string, string>>
     */
    private array $ajaxHeaders = [
        'headers' => [
            'X_REQUESTED_WITH' => 'XMLHttpRequest',
            'ACCEPT' => 'application/json',
        ],
    ];

    public function ajaxGet(string $url): void
    {
        $this->configRequest($this->ajaxHeaders);
        $this->get($url);
    }

    /**
     * sends no form tokens, same as foodcoopshop.Helper.ajaxCall
     * @param array<mixed> $data
     */
    public function ajaxPost(string $url, array $data = []): void
    {
        $securityToken = $this->_securityToken;
        $this->_securityToken = false;
        $this->configRequest($this->ajaxHeaders);
        try {
            $this->post($url, $data);
        } finally {
            $this->_securityToken = $securityToken;
        }
    }

    /**
     * @param array<mixed> $data
     */
    public function postWithoutFormProtection(string $url, array $data): void
    {
        $this->withoutFormProtection(fn() => $this->post($url, $data));
    }

    /**
     * disables the form protection to test if manipulated data is also rejected without it
     */
    public function withoutFormProtection(\Closure $callback): mixed
    {
        $disableFormProtection = function (EventInterface $event): void {
            $controller = $event->getSubject();
            if ($controller instanceof Controller && $controller->components()->has('FormProtection')) {
                $controller->components()->get('FormProtection')->setConfig('validate', false);
            }
        };
        EventManager::instance()->on('Controller.startup', ['priority' => 1], $disableFormProtection);
        try {
            return $callback();
        } finally {
            EventManager::instance()->off('Controller.startup', $disableFormProtection);
        }
    }

}
?>