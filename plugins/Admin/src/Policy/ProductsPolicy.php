<?php
declare(strict_types=1);

namespace Admin\Policy;

use Cake\Http\ServerRequest;
use Authorization\Policy\RequestPolicyInterface;
use Cake\Core\Configure;
use Authorization\Policy\ResultInterface;
use Authorization\IdentityInterface;
use Cake\ORM\TableRegistry;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
class ProductsPolicy implements RequestPolicyInterface
{

    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool|ResultInterface
    {

        if ($identity === null) {
            return false;
        }

        if ($identity->isCustomer() && $request->getParam('action') != 'ajaxGetProductsForDropdown') {
            return false;
        }

        if (!$this->productAttributeBelongsToProduct($request) || !$this->compositeProductIdsAreValid($request)) {
            return false;
        }

        switch ($request->getParam('action')) {
            case 'myImport':
                return $identity->isManufacturer();
            case 'generateProductCards':
                return Configure::read('appDb.FCS_SELF_SERVICE_MODE_FOR_STOCK_PRODUCTS_ENABLED') && ($identity->isSuperadmin() || $identity->isAdmin());
            case 'ajaxEditPurchasePrice':
            case 'ajaxCalculateSellingPriceWithSurcharge':
                return Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED') && ($identity->isSuperadmin() || $identity->isAdmin());
            case 'import':
            case 'export':
                return $identity->isSuperadmin() || $identity->isAdmin();
            case 'ajaxEditPrice':
            case 'ajaxEditDeposit':
            case 'ajaxEditTax':
                if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
                    if ($identity->isSuperadmin() || $identity->isAdmin()) {
                        if ((!empty($request->getData('productId')) && !$this->productExists($request))
                            || !$this->manufacturerIsProductOwner($identity, $request)) {
                            return false;
                        }
                        return true;
                    }
                } else {
                    if ($identity->isSuperadmin() || $identity->isAdmin() || $identity->isManufacturer()) {
                        if ((!empty($request->getData('productId')) && !$this->productExists($request))
                            || !$this->manufacturerIsProductOwner($identity, $request)) {
                            return false;
                        }
                        return true;
                    }
                }
                return false;
            case 'ajaxChangePricesByPercentage':
                if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
                    return false;
                }
                if (!($identity->isSuperadmin() || $identity->isAdmin() || $identity->isManufacturer())) {
                    return false;
                }
                return $this->manufacturerIsProductOwner($identity, $request);
            case 'ajaxDuplicate': 
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if (!$this->manufacturerIsProductOwner($identity, $request)) {
                    return false;
                }
                return true;
            case 'index':
            case 'ajaxAdd':
            case 'ajaxGetProductsForDropdown':
                return true;
            default:
                if (!empty($request->getData('productId')) && !$this->productExists($request)) {
                    return false;
                }
                if ($identity->isSuperadmin() || $identity->isAdmin()) {
                    return true;
                }
                if (!$this->manufacturerIsProductOwner($identity, $request)) {
                    return false;
                }
                return true;
        }

    }

    protected function productAttributeBelongsToProduct(ServerRequest $request): bool
    {
        switch ($request->getParam('action')) {
            case 'ajaxEditProductAttribute':
                $productId = $request->getData('productId');
                $productAttributeId = $request->getData('productAttributeId');
                break;
            case 'editDefaultAttribute':
                $productId = $request->getParam('pass')[0] ?? null;
                $productAttributeId = $request->getParam('pass')[1] ?? null;
                break;
            default:
                return true;
        }
        if (!is_numeric($productId) || !is_numeric($productAttributeId)) {
            return false;
        }
        $productAttributesTable = TableRegistry::getTableLocator()->get('ProductAttributes');
        return $productAttributesTable->exists([
            'ProductAttributes.id_product' => (int) $productId,
            'ProductAttributes.id_product_attribute' => (int) $productAttributeId,
        ]);
    }

    protected function compositeProductIdsAreValid(ServerRequest $request): bool
    {
        $productsTable = TableRegistry::getTableLocator()->get('Products');
        foreach (['productId', 'productIds', 'objectId'] as $field) {
            foreach ((array) $request->getData($field) as $compositeProductId) {
                if (!is_scalar($compositeProductId) || !$productsTable->isAttributeOfProduct((string) $compositeProductId)) {
                    return false;
                }
            }
        }
        return true;
    }

    protected function productExists(ServerRequest $request): bool
    {
        $productTable = TableRegistry::getTableLocator()->get('Products');
        $ids = $productTable->getProductIdAndAttributeId($request->getData('productId'));
        $productId = $ids['productId'];
        $product = $productTable->find('all',
            conditions: [
                'Products.id_product' => $productId,
            ]
        )->first();
        return !empty($product);
    }

    protected function manufacturerIsProductOwner(IdentityInterface $identity, ServerRequest $request): bool
    {
        if (!$identity->isManufacturer()) {
            return true;
        }

        $productTable = TableRegistry::getTableLocator()->get('Products');

        // all passed ids need to be checked, an action may use any of them
        $productIds = [];
        // param productIds is passed via ajaxCall
        if (!empty($request->getData('productIds'))) {
            foreach ((array) $request->getData('productIds') as $productId) {
                if (!is_scalar($productId)) {
                    return false;
                }
                $productIds[] = $productTable->getProductIdAndAttributeId($productId)['productId'];
            }
        }
        // param productId and objectId are passed via ajaxCall
        foreach (['productId', 'objectId'] as $field) {
            if (!empty($request->getData($field))) {
                if (!is_scalar($request->getData($field))) {
                    return false;
                }
                $productIds[] = $productTable->getProductIdAndAttributeId($request->getData($field))['productId'];
            }
        }
        // param productId is passed as first argument of url
        if (!empty($request->getParam('pass')[0])) {
            $productIds[] = (int) $request->getParam('pass')[0];
        }
        if (empty($productIds)) {
            return false;
        }

        foreach (array_unique($productIds) as $productId) {
            $product = $productTable->find('all',
                conditions: [
                    'Products.id_product' => $productId
                ]
            )->first();
            if (empty($product) || $product->id_manufacturer != $identity->getManufacturerId()) {
                return false;
            }
        }

        return true;

    }

}