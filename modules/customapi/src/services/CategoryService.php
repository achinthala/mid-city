<?php

namespace modules\customapi\services;

use Craft;
use craft\elements\Category;
use craft\helpers\Queue;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use modules\customapi\queue\jobs\UpdateProductCategories;
use yii\base\Component;


/**
 *  Category Service
 */
class CategoryService extends Component
{

    /**
     * @param   Category    $category
     * @param   bool        $queue  optional - whether to use the Craft Queue. default = false 
     */
    public function updateRelatedProducts(Category $category, bool $queue = false) {

        
        if ($queue) {
            $job = new UpdateProductCategories([
                'category' => $category,
            ]);
            Queue::push($job);
            return;
        }

        $results = $this->_update_products_job($category);
        error_log(count($results) . " products updated.");
    }

    /**
     * @param   Category    $category
     */
    private function _update_products_job(Category $category): array {

        $ps = new ProductsService();

        $productIds = Product::find()
            ->productType($this->category)
            ->ids();

        $batchSize = 50;

        foreach( array_chunk($productIds, $batchSize) as $ids ) {

            $products = Product::find()
                ->id($ids)
                ->all();

            foreach ($products as $product) {
                $ps->updateProductType($product);
                Craft::$app->elements->saveElement($product, true, true);
            }

            unset($products);
            gc_collect_cycles();
        }
        

        return $productIds;
    }

}