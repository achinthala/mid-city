<?php

namespace modules\customapi\queue\jobs;

use Craft;
use craft\elements\Category;
use craft\queue\BaseJob;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;

class UpdateProductCategories extends BaseJob
{
    /**
     * @var Category The category that was moved
     */
    public Category $category;


    public function execute($queue): void
    {
        if (!$this->category) {
            error_log("A category is required!");
            return;
        }

        $ps = new ProductsService();

        $productIds = Product::find()
            ->productType($this->category)
            ->ids();

        $total = count($productIds);
        $batchSize = 50;

        foreach( array_chunk($productIds, $batchSize) as $i => $ids ) {

            $products = Product::find()
                ->id($ids)
                ->all();

            foreach ($products as $j => $product) {

                $ps->updateProductType($product);
                
                Craft::$app->elements->saveElement($product, true, true);

                $progress = $i * $batchSize + $j;

                $this->setProgress(
                    $queue,
                    $progress / $total,
                    Craft::t('app', '{step, number} of {total, number} products updated', [
                        'step' => $progress + 1,
                        'total' => $total,
                    ])
                );

            }

            unset($products);
            gc_collect_cycles();
        }
        

        error_log("$total products updated.");

    }

    protected function defaultDescription(): string
    {
        return Craft::t('app', 'Update product type field in products after a category is moved');
    }
}