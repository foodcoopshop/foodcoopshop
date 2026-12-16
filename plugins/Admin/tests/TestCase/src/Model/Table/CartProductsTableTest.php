<?php
declare(strict_types=1);

use App\Test\TestCase\AppCakeTestCase;
use App\Test\Fixture\ProductsFixture;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 2.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
class CartProductsTableTest extends AppCakeTestCase
{

    public function testRemoveAttribute(): void
    {
        $cartProductsTable = $this->getTableLocator()->get('CartProducts');
        $result = $cartProductsTable->remove(1, ProductsFixture::ID_MILK, 10);
        $this->assertEquals(1, $result);
        $this->assertEquals([1, 2], $this->getRemainingCartProductIds());
    }

    public function testRemoveProductWhoseAttributeWasDeleted(): void
    {
        // the cart shows the product without attribute, so it is removed without attribute
        $cartProductsTable = $this->getTableLocator()->get('CartProducts');
        $result = $cartProductsTable->remove(1, ProductsFixture::ID_MILK, 0);
        $this->assertEquals(1, $result);
        $this->assertEquals([1, 2], $this->getRemainingCartProductIds());
    }

    /**
     * @return list<int>
     */
    private function getRemainingCartProductIds(): array
    {
        $cartProductsTable = $this->getTableLocator()->get('CartProducts');
        return $cartProductsTable->find('all', conditions: ['CartProducts.id_cart' => 1], order: ['CartProducts.id_cart_product' => 'ASC'])
            ->all()->extract('id_cart_product')->toList();
    }

}
