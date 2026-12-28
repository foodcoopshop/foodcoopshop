<?php
declare(strict_types=1);

use App\Command\SavedLocalizedJsAsStaticFileCommand;
use App\Model\Entity\Payment;
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\AssertPagesForErrorsTrait;
use App\Test\TestCase\Traits\LoginTrait;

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
class PagesControllerTest extends AppCakeTestCase
{

    use AssertPagesForErrorsTrait;
    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testAllPublicUrls(): void
    {
        $testUrls = [
            $this->Slug->getHome(),
            $this->Slug->getManufacturerList(),
            $this->Slug->getManufacturerDetail(4, 'Demo Fleisch-Hersteller'),
            $this->Slug->getBlogList(),
            $this->Slug->getBlogPostDetail(2, 'Demo Blog Artikel'),
            $this->Slug->getNewPasswordRequest(),
            $this->Slug->getPageDetail(3, 'Page'),
            $this->Slug->getLogin(),
            $this->Slug->getListOfAllergens(),
            $this->Slug->getTermsOfUse(),
            $this->Slug->getPrivacyPolicy(),
            SavedLocalizedJsAsStaticFileCommand::ROUTE,
        ];
        $this->assertPagesForErrors($testUrls);
    }

    public function testSearchInputInUserMenuEscapesKeyword(): void
    {
        $this->loginAsCustomer();
        $this->get($this->Slug->getHome() . '?keyword=' . urlencode('"><script>alert(1)</script>'));
        $this->assertResponseOk();
        $this->assertResponseNotContains('"><script>alert(1)</script>');
        $this->assertResponseContains('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"');
    }

    /**
     * test urls that are only available for superadmins and / users that are logged in
     */
    public function testAllSuperadminUrls(): void
    {
        $this->loginAsSuperadmin();

        $testUrls = [
            $this->Slug->getProductSearch('artischocke'),
            $this->Slug->getNewProducts(),
            $this->Slug->getRandomProducts(),
            $this->Slug->getAdminHome(),
            $this->Slug->getCartDetail(),
            $this->Slug->getCartFinished(1),
            $this->Slug->getOrderDetailsList(),
            $this->Slug->getOrderDetailsList().'?groupBy=customer&pickupDay[]=02.02.2018',
            $this->Slug->getOrderDetailsList().'?groupBy=manufacturer&pickupDay[]=02.02.2018',
            $this->Slug->getOrderDetailsList().'?groupBy=product&pickupDay[]=02.02.2018',
            $this->Slug->getOrderLists(),
            $this->Slug->getActionLogsList(),
            $this->Slug->getPagesListAdmin(),
            $this->Slug->getPageAdd(),
            $this->Slug->getPageEdit(3),
            $this->Slug->getDepositList(4),
            $this->Slug->getDepositOverviewDiagram(),
            $this->Slug->getDepositDetail(4, '2016-11'),
            $this->Slug->getCreditBalance(88),
            $this->Slug->getCreditBalanceSum(),
            $this->Slug->getChangePassword(),
            $this->Slug->getTwoFactorAuthSettings(),
            $this->Slug->getCustomerListAdmin(),
            $this->Slug->getCustomerProfile(),
            $this->Slug->getCustomerEdit(88),
            $this->Slug->getProductAdmin(),
            $this->Slug->getProductAdmin('all'),
            $this->Slug->getReport(Payment::TYPE_PRODUCT),
            $this->Slug->getReport(Payment::TYPE_PAYBACK),
            $this->Slug->getReport(Payment::TYPE_DEPOSIT),
            $this->Slug->getStockProducts(),
            $this->Slug->getMyCreditBalance(),
            $this->Slug->getPaymentEdit(1),
            $this->Slug->getBlogPostListAdmin(),
            $this->Slug->getBlogPostAdd(),
            $this->Slug->getBlogPostEdit(2),
            $this->Slug->getManufacturerAdmin(),
            $this->Slug->getManufacturerList(),
            $this->Slug->getManufacturerAdd(),
            $this->Slug->getManufacturerEdit(5),
            $this->Slug->getManufacturerEditOptions(5),
            $this->Slug->getAttributesList(),
            $this->Slug->getAttributeAdd(),
            $this->Slug->getAttributeEdit(33),
            $this->Slug->getCategoriesList(),
            $this->Slug->getCategoryAdd(),
            $this->Slug->getCategoryEdit(16),
            $this->Slug->getTaxesList(),
            $this->Slug->getTaxAdd(),
            $this->Slug->getTaxEdit(2),
            $this->Slug->getStatistics(),
            $this->Slug->getStatistics(4),
            $this->Network->getSyncDomainAdd(),
            $this->Network->getSyncDomainEdit(1),
            $this->Slug->getConfigurationsList(),
            $this->Slug->getConfigurationEdit('FCS_NO_DELIVERY_DAYS_GLOBAL'),
            $this->Slug->getCronjobsList(),
            $this->Slug->getCronjobEdit(1),
            $this->Slug->getProductImport(4),
            '/admin/configurations/changelog',
            $this->Slug->getStorageLocationsList(),
            $this->Slug->getStorageLocationAdd(),
            $this->Slug->getStorageLocationEdit(2),
        ];

        $this->assertPagesForErrors($testUrls);

        $this->logout();
    }

    /**
     * test urls that are only available for manufacturers or have different content
     */
    public function testAllManufacturerUrls(): void
    {
        $this->loginAsMeatManufacturer();

        $testUrls = [
            $this->Slug->getManufacturerMyOptions(),
            $this->Slug->getMyDepositList(),
            $this->Slug->getMyStatistics(),
            $this->Slug->getManufacturerProfile(),
            $this->Slug->getProductAdmin(),
            $this->Slug->getMyProductImport(),
        ];

        $this->assertPagesForErrors($testUrls);

        $this->logout();
    }

    public function testAllManufacturerUrlsAnonymized(): void
    {
        $this->changeManufacturer(4, 'anonymize_customers', 1);
        $this->loginAsMeatManufacturer();

        $testUrls = [
            $this->Slug->getOrderDetailsList() . '?pickupDay[]=02.02.2018',
        ];

        foreach ($testUrls as $url) {
            $this->get($url);
            $this->assertResponseNotContains('Demo Superadmin');
            $this->assertResponseContains('D.S. - ID 92');
        }

        $this->assertPagesForErrors($testUrls);
    }

    public function test404PagesLoggedOut(): void
    {
        $testUrls = [
            '/xxx',
            $this->Slug->getManufacturerDetail(4234, 'not valid manufacturer name'),
            $this->Slug->getPageDetail(4234, 'not valid page name'),
        ];
        $this->assertPagesFor404($testUrls);
    }

    /**
     * products and categories are not visible for guests in the test settings
     * to test the correct 404 page, a valid login is required
     */
    public function test404PagesLoggedIn(): void
    {
        $this->loginAsSuperadmin();
        $testUrls = [
            $this->Slug->getProductDetail(4234, 'not valid product name'),
            $this->Slug->getCategoryDetail(4234, 'not valid category name'),
            $this->Slug->getCategoryDetail(16, 'Fleischprodukte') . '?page=2',
            $this->Slug->getManufacturerDetail(4, 'Demo Fleisch-Hersteller') . '?page=2',
        ];
        $this->assertPagesFor404($testUrls);
        $this->logout();
    }

    public function testRedirectIfPage1(): void
    {
        $this->loginAsSuperadmin();
        $urls = [
            $this->Slug->getCategoryDetail(16, 'Fleischprodukte'),
            $this->Slug->getManufacturerDetail(4, 'Demo Fleisch-Hersteller'),
        ];
        foreach($urls as $url) {
            $this->get($url . '?page=1');
            $this->assertRedirectContains($url);
            $this->assertRedirectNotContains('?page=1');
        }
    }

    public function testPageDetailOnlinePublicLoggedOut(): void
    {
        $this->get($this->Slug->getPageDetail(3, 'Page'));
        $this->assertResponseCode(200);
    }

    public function testHomeMetadata(): void
    {
        $this->changeConfiguration('FCS_APP_NAME', 'Demo & Shop');
        $this->changeConfiguration('FCS_HOME_META_TITLE', 'Regional <food> & farms');
        $this->changeConfiguration('FCS_HOME_META_DESCRIPTION', 'Fresh "food" & more <daily>');

        $this->get($this->Slug->getHome());
        $this->assertResponseOk();
        $this->assertResponseContains('<title>Regional &lt;food&gt; &amp; farms</title>');
        $this->assertResponseContains('<meta name="title" content="Regional &lt;food&gt; &amp; farms">');
        $this->assertSame('Regional <food> & farms', $this->viewVariable('title_for_layout'));
        $this->assertSame('Regional <food> & farms', $this->viewVariable('metaTitle'));
        $this->assertResponseContains('<meta name="description" content="Fresh &quot;food&quot; &amp; more &lt;daily&gt;">');

        $this->get($this->Slug->getPageDetail(3, 'Page'));
        $this->assertResponseOk();
        $this->assertResponseNotContains('Regional &lt;food&gt;');
        $this->assertResponseNotContains('<meta name="description"');
    }

    public function testEmptyHomeMetadataUsesDefaultTitle(): void
    {
        $this->changeConfiguration('FCS_APP_NAME', 'Demo Shop');
        $this->get($this->Slug->getHome());
        $this->assertResponseOk();
        $this->assertResponseContains('<title>' . __('Welcome') . ' - Demo Shop</title>');
        $this->assertResponseContains('<meta name="title" content="' . __('Welcome') . ' - Demo Shop">');
        $this->assertSame(__('Welcome') . ' - Demo Shop', $this->viewVariable('title_for_layout'));
        $this->assertSame(__('Welcome') . ' - Demo Shop', $this->viewVariable('metaTitle'));
        $this->assertResponseNotContains('<meta name="description"');
    }

    public function testHomeBlocksVisibleOnlyForGuests(): void
    {
        $this->get($this->Slug->getHome());
        $this->assertResponseOk();
        $this->assertResponseContains('Demo block content');

        $this->loginAsSuperadmin();
        $this->get($this->Slug->getHome());
        $this->assertResponseOk();
        $this->assertResponseNotContains('Demo block content');
        $this->logout();
    }

    public function testPageDetailOfflinePublicLoggedOut(): void
    {
        $pageId = 3;
        $this->changePage($pageId, 0, 0);
        $this->get($this->Slug->getPageDetail($pageId, 'Page'));
        $this->assertResponseCode(404);
    }

    public function testPageDetailOnlinePrivateLoggedOut(): void
    {
        $pageId = 3;
        $this->changePage($pageId, 1);
        $this->get($this->Slug->getPageDetail($pageId, 'Page'));
        $this->assertAccessDeniedFlashMessage();
    }

    public function testPageDetailOnlinePrivateLoggedIn(): void
    {
        $this->loginAsCustomer();
        $pageId = 3;
        $this->changePage($pageId, 1);
        $this->get($this->Slug->getPageDetail($pageId, 'Page'));
        $this->assertResponseCode(200);
    }

    public function testPageDetailNonExistingLoggedOut(): void
    {
        $pageId = 30;
        $this->get($this->Slug->getPageDetail($pageId, 'Demo Page'));
        $this->assertResponseCode(404);
    }

    /**
     * @param array<string> $testPages
     */
    protected function assertPagesFor404(array $testPages): void
    {
        foreach ($testPages as $url) {
            $this->get($url);
            $this->assertResponseCode(404);
        }
    }

    protected function changePage(int $pageId, int $isPrivate = 0, int $active = 1): void
    {
        $pagesTable = $this->getTableLocator()->get('Pages');
        $page = $pagesTable->get($pageId);
        $page->active = $active;
        $page->is_private = $isPrivate;
        $pagesTable->save($page);
    }
}
