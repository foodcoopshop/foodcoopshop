<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Traits\ProductCacheClearAfterSaveAndDeleteTrait;
use Cake\Core\Configure;
use Cake\Validation\Validator;
use Cake\ORM\Query\SelectQuery;
use App\Model\Entity\Category;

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
 * 
 * @extends \App\Model\Table\AppTable<\App\Model\Entity\Category>
 * @mixin \Cake\ORM\Behavior\TreeBehavior
 */
class CategoriesTable extends AppTable
{

    use ProductCacheClearAfterSaveAndDeleteTrait;

    /**
     * @var array<int, string>
     */
    private array $flattenedArray = [];

    public function initialize(array $config): void
    {
        $this->setTable('category');
        $this->addBehavior('Tree', [
            'left' => 'nleft',
            'right' => 'nright',
            'parent' => 'id_parent'
        ]);
        parent::initialize($config);
        $this->setPrimaryKey('id_category');
        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('name', __('Please_enter_a_name.'));
        return $validator;
    }

    /**
     * @return list<int>
     */
    private function getChildrenIds(Category $category): array
    {
        $childrenIds = [];
        if (!empty($category->children)) {
            foreach($category->children as $child) {
                $childrenIds[] = $child->id_category;
                if (!empty($child->children)) {
                    $childrenIds = array_merge($childrenIds, $this->getChildrenIds($child));
                }
            }
        }
        return $childrenIds;

    }

    /**
     * @param list<\App\Model\Entity\Category> $categories
     * @return array<int, string>
     */
    private function flattenNestedArrayWithChildren(array $categories, bool $renderParentIdAndChildrenIdContainers, string $separator = ''): array
    {
        foreach ($categories as $category) {
            $statusString = '';
            if (! $category->active) {
                $statusString = ' ('.__('offline').')';
            }

            $parentIdString = '';
            $childrenIdsString = '';
            if ($renderParentIdAndChildrenIdContainers) {
                if ($category->id_parent > 0) {
                    $parentIdString = '<span class="parent-id hide">' . $category->id_parent . '</span>';
                }
                $childrenIds = $this->getChildrenIds($category);
                if (count($childrenIds) > 0) {
                    $childrenIdsString = '<span class="children-ids hide">' . join(',', $childrenIds) . '</span>';
                }
            }
            $this->flattenedArray[$category->id_category] = $separator . $category->name . $statusString . $parentIdString . $childrenIdsString;
            if (!empty($category->children)) {
                $this->flattenNestedArrayWithChildren($category->children, $renderParentIdAndChildrenIdContainers, str_repeat('-',
                $this->getBehavior('Tree')->getLevel($category) // @phpstan-ignore-line
                 + 1) . ' ');
            }
        }

        return $this->flattenedArray;
    }

    /**
     * @param array<int, int>|null $productCounts product count per category id, null hides the counts
     * @return list<array{name: string, slug: string, children: list<mixed>}> 
     */
    public function getForMenu(?array $productCounts = null): array
    {
        $conditions = [
            $this->aliasField('active') => APP_ON,
        ];
        $categories = $this->getThreaded($conditions);
        $categorieForMenu = $this->prepareTreeResultForMenu($categories, $productCounts);
        return $categorieForMenu;
    }

    public function getExcludeCondition(): string
    {
        return $this->aliasField('id_category') . ' NOT IN(1, 2, ' . Configure::read('app.categoryAllProducts') . ')';
    }

    /**
     * @param array<int|string, mixed> $conditions
     * @return SelectQuery<\App\Model\Entity\Category>
     */
    public function getThreaded(array $conditions = []): SelectQuery
    {
        $conditions = array_merge($conditions, [
            $this->getExcludeCondition()
        ]);

        $categories = $this->find('threaded',
            parentField: 'id_parent',
            conditions: $conditions,
            order: [
                $this->aliasField('name') => 'ASC',
            ],
        );
        /** @var SelectQuery<\App\Model\Entity\Category> $categories */
        return $categories;
    }

    /**
     * @param array<int, int>|null $productCounts product count per category id, null hides the counts
     * @return array<int, string>
     */
    public function getForSelect(
        ?int $excludeCategoryId=null,
        bool $showOfflineCategories=true,
        bool $renderParentIdAndChildrenIdContainers=false,
        ?array $productCounts=null,
        ): array
    {
        $conditions = [];
        if ($excludeCategoryId) {
            $conditions[] = 'Categories.id_category != ' . $excludeCategoryId;
        }
        if (!$showOfflineCategories) {
            $conditions['Categories.active'] = APP_ON;
        }
        $categories = $this->getThreaded($conditions)->toArray();

        $flattenedCategories = $this->flattenNestedArrayWithChildren($categories, $renderParentIdAndChildrenIdContainers, '');

        $flattenedCategories = array_map(function($category) {
            return html_entity_decode($category);
        }, $flattenedCategories);

        if ($productCounts !== null) {
            foreach($flattenedCategories as $categoryId => $category) {
                $flattenedCategories[$categoryId] .= ' (' . ($productCounts[$categoryId] ?? 0) . ')';
            }
        }

        return $flattenedCategories;
    }

    /**
     * @param SelectQuery<\App\Model\Entity\Category> $items
     * @param array<int, int>|null $productCounts
     * @return list<array{name: string, slug: string, children: list<mixed>}> 
     */
    public function prepareTreeResultForMenu(SelectQuery $items, ?array $productCounts = null): array
    {
        $itemsForMenu = [];
        /** @var \App\Model\Entity\Category $item */
        foreach ($items as $index => $item) {
            $itemsForMenu[] = $this->buildItemForTree($item, $index, $productCounts);
        }
        return $itemsForMenu;
    }

    /**
     * @param array<int, int>|null $productCounts
     * @return array{name: string, slug: string, children: list<array{name: string, slug: string, children: list<mixed>}>}
     */
    private function buildItemForTree(Category $category, int $index, ?array $productCounts = null): array
    {
        $name = $category->name;
        if ($productCounts !== null) {
            $name .= ' <span class="additional-info"> (' . ($productCounts[$category->id_category] ?? 0) . ')</span>';
        }
        $tmpMenuItem = [
            'name' => $name,
            'slug' => Configure::read('app.slugHelper')->getCategoryDetail($category->id_category, $category->name),
            'children' => []
        ];
        if (! empty($category->children)) {
            /** @var \App\Model\Entity\Category $child */
            foreach ($category->children as $index => $child) {
                $tmpMenuItem['children'][] = $this->buildItemForTree($child, $index, $productCounts);
            }
        }

        return $tmpMenuItem;
    }
}
