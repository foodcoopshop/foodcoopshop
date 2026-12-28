<?php
declare(strict_types=1);

namespace Admin\Traits\Products;

use App\Model\Entity\Product;
use App\Model\Table\DepositProductsTable;
use App\Model\Table\PurchasePriceProductsTable;
use App\Model\Table\StockAvailablesTable;
use App\Model\Table\UnitProductsTable;
use Cake\Http\Response;
use Cake\I18n\DateTime;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.2.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Martin Hatlauf <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
trait DuplicateTrait
{

    private const DUPLICATE_HAS_ONE_ASSOCIATIONS = [
        'StockAvailables' => ['stock_available', StockAvailablesTable::ORIGINAL_PRIMARY_KEY],
        'UnitProducts' => ['unit_product', UnitProductsTable::ORIGINAL_PRIMARY_KEY],
        'DepositProducts' => ['deposit_product', DepositProductsTable::ORIGINAL_PRIMARY_KEY],
    ];

    public function ajaxDuplicate(): ?Response
    {
        $this->request = $this->request->withParam('_ext', 'json');
        $this->set([
            'status' => 1,
            'msg' => 'ok',
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'msg']);

        $productIds = (array) $this->getRequest()->getData('productIds');
        $copyAmount = max(1, (int) $this->getRequest()->getData('copyAmount'));

        $srcProducts = $this->getCopyableProducts($productIds);
        if (empty($srcProducts)) {
            $this->Flash->success(__('No copyable products were found.'));
            return null;
        }

        $productsTable = $this->getTableLocator()->get('Products');
        $copies = [];
        foreach ($srcProducts as $srcProduct) {
            $firstCopyIndex = $this->getNextCopyIndex($srcProduct);
            for ($i = 0; $i < $copyAmount; $i++) {
                $copy = $productsTable->saveOrFail($this->buildProductCopy($srcProduct, $firstCopyIndex + $i));
                $this->copyPurchasePrice($srcProduct->id_product, $copy->id_product);
                $copies[] = $copy;
            }
        }

        $copiesForActionLog = array_map(
            fn(Product $copy) => '<b>' . $copy->name . '</b>: ID ' . $copy->id_product,
            $copies,
        );

        $this->getRequest()->getSession()->write('highlightedRowId', $copies[0]->id_product);
        $message = __('{0,plural,=1{Product was copied successfully.} other{Products were copied successfully.}}', [count($srcProducts)]);
        $this->Flash->success($message);

        $actionLogsTable = $this->getTableLocator()->get('ActionLogs');
        $actionLogsTable->customSave('product_copied', $this->identity->getId(), 0, 'products', $message . '<br />' . join('<br />', $copiesForActionLog));

        return null;
    }

    /**
     * @param array<mixed> $productIds
     * @return list<Product>
     */
    private function getCopyableProducts(array $productIds): array
    {
        $productsTable = $this->getTableLocator()->get('Products');
        $srcProducts = [];
        foreach ($productIds as $productId) {
            if ($productsTable->ProductAttributes->exists(['id_product' => $productId])) {
                continue;
            }
            $srcProduct = $productsTable->find('all',
                conditions: [
                    $productsTable->aliasField('id_product') => $productId,
                ],
                contain: [...array_keys(self::DUPLICATE_HAS_ONE_ASSOCIATIONS), 'CategoryProducts'],
            )->first();
            if ($srcProduct !== null) {
                $srcProducts[] = $srcProduct;
            }
        }
        return $srcProducts;
    }

    private function getNextCopyIndex(Product $srcProduct): int
    {
        $productsTable = $this->getTableLocator()->get('Products');
        return $productsTable->find('all',
            conditions: [
                $productsTable->aliasField('name LIKE') => __('{0} - copy {1}', [
                    $srcProduct->name,
                    '%',
                ]),
                $productsTable->aliasField('active IN') => [APP_ON, APP_OFF],
            ],
        )->count() + 1;
    }

    private function buildProductCopy(Product $srcProduct, int $copyIndex): Product
    {
        $data = $srcProduct->toArray();
        unset($data['id_product'], $data['created'], $data['modified']);

        $data['name'] = __('{0} - copy {1}', [
            $srcProduct->name,
            $copyIndex,
        ]);
        $data['new'] = DateTime::now();
        $data['active'] = APP_OFF;

        foreach (self::DUPLICATE_HAS_ONE_ASSOCIATIONS as [$property, $originalPrimaryKey]) {
            if (!empty($data[$property])) {
                unset($data[$property][$originalPrimaryKey], $data[$property]['id_product']);
            }
        }

        $data['category_products'] = array_map(
            fn(array $categoryProduct) => ['id_category' => $categoryProduct['id_category']],
            $data['category_products'] ?? [],
        );

        $associated = array_fill_keys(
            [...array_keys(self::DUPLICATE_HAS_ONE_ASSOCIATIONS), 'CategoryProducts'],
            ['validate' => false],
        );

        return $this->getTableLocator()->get('Products')->newEntity($data, [
            'associated' => $associated,
            'validate' => false,
        ]);
    }

    private function copyPurchasePrice(int $srcProductId, int $copyProductId): void
    {
        $purchasePriceProductsTable = $this->getTableLocator()->get('PurchasePriceProducts');
        $srcPurchasePrice = $purchasePriceProductsTable->find('all',
            conditions: [
                'product_id' => $srcProductId,
                'product_attribute_id' => 0,
            ],
        )->first();

        if ($srcPurchasePrice === null) {
            return;
        }

        $data = $srcPurchasePrice->toArray();
        unset($data[PurchasePriceProductsTable::ORIGINAL_PRIMARY_KEY]);
        $data['product_id'] = $copyProductId;

        $purchasePriceProductsTable->saveOrFail(
            $purchasePriceProductsTable->newEntity($data, ['validate' => false])
        );
    }

}
