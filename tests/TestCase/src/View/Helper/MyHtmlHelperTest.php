<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 2.5.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
use App\Model\Entity\Customer;
use App\Test\TestCase\AppCakeTestCase;
use App\View\Helper\MyHtmlHelper;
use Cake\Core\Configure;
use PHPUnit\Framework\Attributes\DataProvider;
use App\View\AppView;

class MyHtmlHelperTest extends AppCakeTestCase
{

    protected MyHtmlHelper $MyHtmlHelper;

    public function setUp(): void
    {
        parent::setUp();
        $this->MyHtmlHelper = new MyHtmlHelper(new AppView());
    }

    public function testAnonymizeCustomerNameNormal(): void
    {
        $name = 'Demo Admin';
        $id = 1;
        $result = 'D.A. - ID 1';
        $this->assertEquals($result, $this->MyHtmlHelper->anonymizeCustomerName($name, $id));
    }

    public function testAnonymizeCustomerNameAdvanced(): void
    {
        $name = 'Demo-Marie Test Admin';
        $id = 1;
        $result = 'D.T.A. - ID 1';
        $this->assertEquals($result, $this->MyHtmlHelper->anonymizeCustomerName($name, $id));
    }
    
    #[DataProvider('removeTimestampFromFileDataProvider')]
    public function testRemoveTimestampFromFile(string $filename, string $result): void
    {
        $this->assertEquals($result, $this->MyHtmlHelper->removeTimestampFromFile($filename));
    }

    public function testGetGroupNameReturnsSelfServiceLabelWhenInvoicesDisabled(): void
    {
        Configure::write('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS', 0);
        $this->assertEquals(
            __('Self_service_customer'),
            $this->MyHtmlHelper->getGroupName(Customer::GROUP_SELF_SERVICE_CUSTOMER),
        );
    }

    public function testGetGroupNameReturnsEmptyStringForUnknownGroup(): void
    {
        $this->assertSame('', $this->MyHtmlHelper->getGroupName(999));
    }

    public function testGetGroupsExcludesSelfServiceWhenInvoicesDisabled(): void
    {
        Configure::write('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS', 0);
        $this->assertArrayNotHasKey(Customer::GROUP_SELF_SERVICE_CUSTOMER, $this->MyHtmlHelper->getGroups());
    }

    public function testGetGroupsContainsSelfServiceWhenInvoicesEnabled(): void
    {
        Configure::write('appDb.FCS_SEND_INVOICES_TO_CUSTOMERS', 1);
        $this->assertArrayHasKey(Customer::GROUP_SELF_SERVICE_CUSTOMER, $this->MyHtmlHelper->getGroups());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function removeTimestampFromFileDataProvider(): array
    {
        return [
            'correct-timestamp' => [
                'asdf.jpg?1539847477',
                'asdf.jpg',
            ],
            'no-timestamp' => [
                'asdf.jpg',
                'asdf.jpg',
            ],
            'invalid-timestamp' => [
                'asdf.jpg?adfs',
                'asdf.jpg',
            ],
        ];
    }

}
