<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Controller\Component\StringComponent;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.1.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
class Cart extends AppEntity
{

    /**
     * fields that must never be set via mass assignment (newEntity / patchEntity with request data)
     * set them explicitly or use the "accessibleFields" option
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
        'id_cart' => false,
        'id_customer' => false,
        'cart_type' => false,
        'status' => false,
    ];

    const TYPE_WEEKLY_RHYTHM = 1;
    const TYPE_INSTANT_ORDER = 2;
    const TYPE_SELF_SERVICE  = 3;

    const SELF_SERVICE_PAYMENT_TYPE_CASH   = 1;
    const SELF_SERVICE_PAYMENT_TYPE_CREDIT = 2;

    /**
     * the products of the cart with calculated prices (see CartsTable::getCart()),
     * also passed as json to the cart in the frontend
     * @var list<array<string, mixed>>
     */
    public array $products = [];

    public function hasProducts(): bool
    {
        return !empty($this->products);
    }

    /**
     * @param int|string $productId composite id, eg. "60-10" for attributes
     * @return array<string, mixed>|null
     */
    public function getProduct(int|string $productId): ?array
    {
        foreach ($this->products as $product) {
            if ($product['productId'] == $productId) {
                return $product;
            }
        }
        return null;
    }

    public function getProductSum(): float
    {
        return $this->sum('price');
    }

    public function getDepositSum(): float
    {
        return $this->sum('deposit');
    }

    public function getTaxSum(): float
    {
        return $this->sum('tax');
    }

    public function getProductAndDepositSum(): float
    {
        return $this->getProductSum() + $this->getDepositSum();
    }

    /**
     * @return array{products: list<array<string, mixed>>, productSum: float, depositSum: float, taxSum: float, amountSum: int, totalSum: float}
     */
    public function getFrontendData(): array
    {
        return [
            'products' => $this->products,
            'productSum' => $this->getProductSum(),
            'depositSum' => $this->getDepositSum(),
            'taxSum' => $this->getTaxSum(),
            'amountSum' => (int) array_sum(array_column($this->products, 'amount')),
            'totalSum' => $this->getProductAndDepositSum(),
        ];
    }

    public function hasProductsWithQuantityInUnits(): bool
    {
        return in_array(true, array_column($this->products, 'usesQuantityInUnits'), true);
    }

    /**
     * @return array<int, string> manufacturer names indexed by manufacturer id
     */
    public function getManufacturerNames(): array
    {
        return array_column($this->products, 'manufacturerName', 'manufacturerId');
    }

    /**
     * @return array<string, array{depositSum: float, productSum: float, products: list<array<string, mixed>>}>
     */
    public function getProductsGroupedByPickupDay(?string $customerSelectedPickupDay = null): array
    {
        $products = $this->products;
        usort($products, fn($a, $b) =>
            [StringComponent::slugify($a['manufacturerName']), StringComponent::slugify($a['productName'])]
            <=>
            [StringComponent::slugify($b['manufacturerName']), StringComponent::slugify($b['productName'])]
        );

        $result = [];
        foreach ($products as $product) {
            $pickupDay = $customerSelectedPickupDay ?? $product['pickupDay'];
            $result[$pickupDay] ??= ['depositSum' => 0, 'productSum' => 0, 'products' => []];
            $result[$pickupDay]['depositSum'] += $product['deposit'];
            $result[$pickupDay]['productSum'] += $product['price'];
            $result[$pickupDay]['products'][] = $product;
        }
        return $result;
    }

    private function sum(string $field): float
    {
        return (float) array_sum(array_column($this->products, $field));
    }

}
