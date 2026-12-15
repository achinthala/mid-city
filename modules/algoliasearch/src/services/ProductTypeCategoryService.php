<?php

namespace modules\algoliasearch\services;

use Craft;
use craft\base\Component;
use craft\elements\Category;
use modules\customapi\elements\Product;

/**
 * Product type category helpers shared by the Algolia CSV feed and InstantSearch facets.
 *
 * Matches {@see \modules\customapi\services\ProductSpecificationIndexService}: only leaf
 * categories (no children) are indexed for filtering.
 */
class ProductTypeCategoryService extends Component
{
    /**
     * Leaf product-type category IDs assigned to a product (string ids for Algolia facets).
     *
     * @return list<string>
     */
    public function leafIdsForProduct(Product $product): array
    {
        $categories = $product->productType->all();
        if (!is_array($categories)) {
            $categories = iterator_to_array($categories, false);
        }

        $ids = [];
        foreach ($categories as $cat) {
            if (!$cat instanceof Category) {
                continue;
            }
            if ($cat->children->count() > 0) {
                continue;
            }
            $id = (int) $cat->id;
            if ($id > 0) {
                $ids[] = (string) $id;
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);

        return $ids;
    }

    /**
     * Comma-separated leaf category ids for Algolia CSV import (`category_id` string[] attribute).
     *
     * Plain ids (not JSON) so Connectors can split on comma into a facet array. Example: `3076174` or `3075988,3076148`.
     */
    public function formatLeafIdsForCsv(Product $product): string
    {
        return implode(',', $this->leafIdsForProduct($product));
    }

    /**
     * JSON array of leaf category titles for Algolia CSV import.
     *
     * In Algolia CSV connector column mapping, set type **json** (not string). Example cell value:
     * `["Boiler Controls","Water Heater Parts & Accessories"]`
     */
    public function formatLeafLabelsForCsv(Product $product): string
    {
        $labels = $this->leafLabelsForProduct($product);
        if ($labels === []) {
            return '';
        }

        return json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<string>
     */
    public function leafLabelsForProduct(Product $product): array
    {
        $labels = [];
        foreach ($this->leafCategoriesForProduct($product) as $cat) {
            $title = trim((string) $cat->title);
            if ($title !== '') {
                $labels[] = $title;
            }
        }

        $labels = array_values(array_unique($labels));
        sort($labels, SORT_NATURAL | SORT_FLAG_CASE);

        return $labels;
    }

    /**
     * Single leaf category title (deepest assigned). Prefer {@see formatLeafLabelsForCsv} for Algolia facets.
     *
     * Example: `PVC Pressure Fittings`
     */
    public function formatPrimaryCategoryLabelForCsv(Product $product): string
    {
        $leaf = $this->primaryLeafCategory($product);
        if (!$leaf instanceof Category) {
            return '';
        }

        return trim((string) $leaf->title);
    }

    /**
     * @return list<Category>
     */
    public function leafCategoriesForProduct(Product $product): array
    {
        $categories = $product->productType->all();
        if (!is_array($categories)) {
            $categories = iterator_to_array($categories, false);
        }

        $leaves = [];
        foreach ($categories as $cat) {
            if (!$cat instanceof Category) {
                continue;
            }
            if ($cat->children->count() > 0) {
                continue;
            }
            $leaves[] = $cat;
        }

        return $leaves;
    }

    /**
     * Deepest leaf in the product type tree (used for primary category label).
     */
    public function primaryLeafCategory(Product $product): ?Category
    {
        $leaves = $this->leafCategoriesForProduct($product);
        if ($leaves === []) {
            return null;
        }

        usort($leaves, static fn (Category $a, Category $b): int => ((int) $b->level) <=> ((int) $a->level));

        return $leaves[0];
    }
}
