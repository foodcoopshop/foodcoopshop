<?php
declare(strict_types=1);

use App\Services\EpcQrCodeService;
use PHPUnit\Framework\TestCase;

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
class EpcQrCodeServiceTest extends TestCase
{

    public function testGetPayloadContainsMemberName(): void
    {
        $payload = (new EpcQrCodeService())->getPayload('FoodCoop', 'AT61 1904 3002 3457 3201', '', 'Demo Mitglied');
        $this->assertSame("BCD\n002\n1\nSCT\n\nFoodCoop\nAT611904300234573201\n\n\n\nDemo Mitglied", $payload);
    }

    public function testGetPayloadWithBic(): void
    {
        $payload = (new EpcQrCodeService())->getPayload('FoodCoop', 'AT611904300234573201', 'rzooat2l736', 'Demo Mitglied');
        $this->assertSame("BCD\n002\n1\nSCT\nRZOOAT2L736\nFoodCoop\nAT611904300234573201\n\n\n\nDemo Mitglied", $payload);
    }

    public function testGetPayloadWithAmount(): void
    {
        $payload = (new EpcQrCodeService())->getPayload('FoodCoop', 'AT611904300234573201', '', 'Demo Mitglied', 100);
        $this->assertSame("BCD\n002\n1\nSCT\n\nFoodCoop\nAT611904300234573201\nEUR100.00\n\n\nDemo Mitglied", $payload);
    }

    public function testGetPayloadWithoutIban(): void
    {
        $this->assertNull((new EpcQrCodeService())->getPayload('FoodCoop', '', '', 'Demo Mitglied'));
    }

    public function testGetPng(): void
    {
        $this->assertStringStartsWith("\x89PNG", (new EpcQrCodeService())->getPng('BCD'));
    }

}
