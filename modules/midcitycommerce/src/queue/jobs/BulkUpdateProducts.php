<?php

namespace modules\midcitycommerce\queue\jobs;

use Craft;
use craft\elements\Category;
use craft\queue\BaseJob;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductsService;
use modules\midcitycommerce\models\ProductBulkEdit;
use modules\midcitycommerce\services\BulkEditService;

class BulkUpdateProducts extends BaseJob
{
    // /**
    //  * @var Category The category that was moved
    //  */
    // public Category $category;

    
    /**
     * @var int[] The product ids to update
     */
    public array $productIds;
    
    /**
     * @var array update data
     */
    public array $data;



    public function execute($queue): void
    {
        error_log('start');
        $productIds = $this->productIds;
        $data = $this->data;

        error_log(json_encode($productIds));
        error_log(json_encode($data));

        $editService = new BulkEditService();

        // we're going to edit the productIds array - so keep a copy for our final bulkEdit storage
        $storedProductIds = $productIds;

        // track all of our ids so we can see which mc numbers get skipped
        // remaining allIds values will become "skipped"
        $allIds = [];
        $updatedIds = [];
        foreach($productIds as $id) {
            $allIds["_$id"] = true;
        }
        
        $batchSize = 50;
        $total = count($productIds);
        $batchCount = 0;
        while ( count($productIds) ) {
            error_log('batch');

            // remove a batch of numbers from our product ids
            $ids = array_splice($productIds, 0, $batchSize);

            // find any matches
            $products = Product::find()
                ->orderBy('id')
                ->productId($ids)
                ->all();

            foreach($products as $i => $product) {
                // if any do not correctly update, we're throwing an error
                // if (!$editService->updateProduct($product, $data)) throw new \Error('failed to update some products');

                // UPDATE - if they don't correctly update, just consider the product to be 'skipped'
                if (!$editService->updateProduct($product, $data)) continue;

                // save the product id in our updated list, and remove the MC number from allIds
                $updatedIds[] = $product->id;
                unset($allIds["_$product->productId"]);


                $progress = $batchCount * $batchSize + $i;

                $this->setProgress(
                    $queue,
                    $progress / $total,
                    Craft::t('app', '{step, number} of {total, number} products updated', [
                        'step' => $progress + 1,
                        'total' => $total,
                    ])
                );
            }

            $batchCount++;

        }

        // loop through remaining allIds keys, extract values, and save to skipped array
        $mcSkipped = [];
        foreach($allIds as $id => $val) {
            $mcSkipped[] = str_replace('_', '', $id);
        }

        $config = [
            'mcInput' => $storedProductIds,
            'itemsUpdatedIds' => $updatedIds,
            'mcSkipped' => $mcSkipped,
        ];

        if ( isset($data['notice']) ) $config['notice'] = $data['notice'];
        if ( isset($data['permissionTags']) ) $config['permissionTagIds'] = $data['permissionTags'];
        
        $config['permissionTagsMethod'] = $data['permissionTagsMethod'] ?? null;


        // save record of updates
        $bulkEditHistory = new ProductBulkEdit($config);
        $editService->saveBulkEdit($bulkEditHistory);

        return;

    }

    protected function defaultDescription(): string
    {
        return Craft::t('app', 'Bulk Update Products');
    }
}