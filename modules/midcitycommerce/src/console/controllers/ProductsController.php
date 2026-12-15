<?php

namespace modules\midcitycommerce\console\controllers;

use Carbon\Carbon;
use Craft;
use craft\console\Controller;
use craft\elements\Category;
use craft\elements\Entry;
use craft\helpers\Console;
use modules\customapi\elements\Product;
use modules\eclipse\services\EclipseService;
use yii\console\ExitCode;


/**
 * 
 */
class ProductsController extends Controller {

    public $defaultAction = 'help';


    /**
     * Log a test message
     */
    public function actionTest(): int {

        $this->stdout("\nTest Message\n", Console::FG_GREEN);

        return ExitCode::OK;
    }


    /**
     * Move products from one category to another
     * Run with the following command: php craft commerce/products/migrate-category <fromId> <toId>
     * example: php craft commerce/products/migrate-category 89575 98102
     * @param   int|string  $originalCat
     * @param   int|string  $newCat
     */
    public function actionMigrateCategory(int $originalId, int $newId = 0): int {


        if ($this->interactive && !$this->confirm("NOTE: Product categories are automatically assigned based on PDD keywords now. This method should no longer be used for product category migration, as categories may get overridden by keywords. Products can now have multiple categories assigned to them, but this method will override any additional categories and set ONLY the category provided.\nAre you sure you want to proceed?")) {
            $this->stdout('Aborted.' . PHP_EOL, Console::FG_YELLOW);
            return ExitCode::OK;
        }

        $oldCat = Category::findOne(['id' => $originalId]);
        $newCat = Category::findOne(['id' => $newId]);

        if (!$oldCat) {
            $this->stdout("\nCould not find old category with id: $originalId\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }
        if (!$newCat) {
            $this->stdout("\nCould not find old category with id: $newId\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("\nFound Old Category: " . $oldCat->slug . "\n", Console::FG_GREEN);
        $this->stdout("\nFound New Category: " . $newCat->slug . "\n", Console::FG_GREEN);

        $products = Product::find()
            ->productType($oldCat)
            ->all();
        
        $this->stdout("\nFound Products: " . count($products) . "\n", Console::FG_GREEN);

        error_log("migrating products from category $originalId to $newId");
        foreach($products as $prod) {

            //  TODO Categories - do we reassign, or just add a category? Is this tool still helpful?

            // reassign category
            $prod->setFieldValue('productType', [$newCat->id]);

            // save product
            if (!Craft::$app->elements->saveElement($prod) ) {
                $this->stdout("\nError saving product with id: $prod->id - $prod->displayTitle\n", Console::FG_GREEN);
                return ExitCode::UNSPECIFIED_ERROR;
            }

            error_log($prod->id);
        }
        error_log('complete');

        $this->stdout("\nSuccessfully migrated " . count($products) . " products!\n", Console::FG_GREEN);

        return ExitCode::OK;
    }


    /**
     * Find and log all product ids and titles with any pricing units with qty > 1
     * Run with the following command: php craft commerce/products/find-with-pricing-units
     */
    public function actionFindWithPricingUnits() {

        $this->stdout("Searching for pricingUnits blocks...\n", Console::FG_GREEN);

        $field = Craft::$app->fields->getFieldByHandle('pricingUnits');


        $totalBlocks = Entry::find()
            ->field($field)
            ->qty('> 1')
            ->count();

        $this->stdout("total: " . $totalBlocks . "\n", Console::FG_GREEN);

        $parentIds = Entry::find()
            ->field($field)
            ->qty('> 1')
            ->select('ownerId')
            ->asArray()
            ->column();

        $this->stdout("total product ids: " . count(array_unique($parentIds)) . "\n", Console::FG_GREEN);
        
        $totalLiveProducts = Product::find()
            ->id(array_unique($parentIds))
            ->status('live')
            ->count();

        $this->stdout("total enabled products: " . $totalLiveProducts . "\n", Console::FG_GREEN);

        $blocks = Entry::find()
            ->field($field)
            ->qty('1')
            ->unit('bx')
            // ->limit(10)
            ->all();


        $total = 0;
        foreach($blocks as $block) {
            // $this->stdout("id: $block->ownerId \n", Console::FG_GREEN);
            $prod = Product::find()
                ->id($block->ownerId)
                ->one();
            if (!$prod || $prod->pricingUnits->count() <= 1) continue;
            $total++;
            $this->stdout("id: $block->ownerId  --  mc: $prod->productId \n", Console::FG_GREEN);
        }
        $this->stdout("total: $total \n", Console::FG_GREEN);





        // $blocks = Entry::find()
        //     ->field($field)
        //     ->qty('> 1')
        //     ->all();

        // $units = [];

        // foreach($blocks as $block) {
        //     if (!isset($units[$block->unit])) $units[$block->unit] = 0;
        //     $units[$block->unit]++;
        // }

        // foreach($units as $u => $v) {
        //     $this->stdout("unit: $u  -  count: $v \n", Console::FG_GREEN);
        // }


        // $products = Product::find()
        //     ->select(['id', 'title'])
        //     ->id($parentIds)
        //     ->all();

        // foreach ($products as $product) {

        // }

        // $uomBlocks = Entry::find()
        //     ->field($field)
        //     ->limit(10)
        //     ->qty('NOT 1')
        //     ->all();

        // foreach($uomBlocks as $block) {
        //     $this->stdout("Block: id=$block->id  owner=$block->ownerId  qty=$block->qty \n", Console::FG_GREEN);
        //     $owner = $block->getOwner();
        //     $this->stdout("owner: " . $owner?->title . "\n", Console::FG_GREEN);
        // }
        $this->stdout("END", Console::FG_GREEN);

    }

    /**
     * Pull keywords from specs table and move them to keywords field
     * Run with the following command: php craft commerce/products/migrate-keywords <limit> <batchsize>
     */
    public function actionMigrateKeywords(int $limit = 0, int $batchSize = 200): int {
        $startTime = Carbon::now();        

        if ($limit < 1) $limit = 999999;
        $offset = 0;

        while ($offset % $batchSize == 0 && $offset <= $limit) {

            $products = Product::find()
                ->orderBy('id')
                ->limit($batchSize)
                ->offset($offset)
                ->all();


            // migrate here
            foreach($products as $product) {

                $keywords = [];

                // loop through specifications
                foreach($product->specifications as $row) {
                    if (empty($row['name']) || empty($row['value'])) continue;
                    if ( !str_contains( strtolower($row['name']), 'keyword' ) ) continue;
                    $keywords[] = $row['value'];
                }
                $keywords = join(" ", $keywords);

                $product->setFieldValue('keywords', $keywords);

                // save and update search index                
                Craft::$app->elements->saveElement($product, true, true);

                $this->stdout("id: $product->id - title: $product->title \n keywords: $keywords\n", Console::FG_GREEN);
            }

            
            if (count($products) < $batchSize) {
                break;
            }

            $offset += count($products);
        }
        $totalTime = Carbon::now()->diffInMinutes($startTime);
        $this->stdout("\n$offset products updated!", Console::FG_GREEN);
        $this->stdout("\ntook $totalTime minutes", Console::FG_GREEN);



        $this->stdout("END", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /**
     * Delete all disabled products from the inventory
     * Run with the following command: php craft commerce/products/remove-disabled-products <batchsize>
     */
    public function actionRemoveDisabledProducts(int $batchSize = 500): int {
        $total = 0;

        while(true) {
            $this->stdout("\nDeleting batch of $batchSize disabled products ... ");

            $products = Product::find()
                ->status('disabled')
                ->limit($batchSize)
                ->all();

            if (!count($products)) break;
    
            $total += count($products);
            foreach($products as $product) {
                Craft::$app->elements->deleteElement($product);
            }

            $this->stdout("$total done", Console::FG_GREEN);
        }

        $this->stdout("\nFinished cleanup. Removed $total disabled products.", Console::FG_GREEN);

        return ExitCode::OK;
    }


    /**
     * Pull keywords from eclipse into product specs table
     * Run with the following command: php craft commerce/products/sync-eclipse-keywords <limit> <batchsize>
     */
    public function actionSyncEclipseKeywords(int $limit = 0, int $batchSize = 200): int {
        $startTime = Carbon::now();        

        if ($limit < 1) $limit = 999999;
        $offset = 0;
        $updated = 0;

        while ($offset % $batchSize == 0 && $offset < $limit) {

            $products = Product::find()
                ->orderBy('id')
                ->limit($batchSize)
                ->offset($offset)
                ->all();


            // loop products, find empty ones
            $productsToUpdate = ['_' => null];
            $productIds = [];
            foreach($products as $product) {
                if (empty($product->keywords)) {
                    $productsToUpdate[$product->productId] = $product;
                    $productIds[] = $product->productId;
                }
            }

            $this->stdout("\nproduct ids: " . json_encode($productIds), Console::FG_GREEN);

            if (!$productIds) {
                $offset += count($products);
                continue;
            }

            $es = new EclipseService();
            $data = $es->productSearch($productIds, count($productIds));
            $eclipseProducts = $data->results;

            foreach( $eclipseProducts ?? [] as $eclipse_prod ) {
                $this->stdout("\neclipse product: " . $eclipse_prod->id, Console::FG_GREEN);

                $product = $productsToUpdate[$eclipse_prod->id] ?? null;
                if (!$product) continue;

                // sanitize
                $e_keywords = $eclipse_prod->keywords ?? '';
                $e_keywords = explode(",", $e_keywords);
                $e_keywords = array_filter($e_keywords, function($kw) {
                    $kw = trim($kw);
                    if (empty($kw)) return false;
                    if (strtolower($kw) == 'webready') return false;
                    return true;
                });
                if (empty($e_keywords)) continue;
                $this->stdout("\neclipse keywords: " . ($eclipse_prod->keywords ?? ''), Console::FG_GREEN);
                $this->stdout("\nformatted: " . json_encode($e_keywords), Console::FG_GREEN);

                $keywords = $product->keywords;

                // only add words if not already in keywords field
                foreach($e_keywords as $word) {
                    if (!str_contains($keywords, $word)) $keywords .= " $word";
                }

                $product->setFieldValue('keywords', $keywords);

                // save and update search index                
                // Craft::$app->elements->saveElement($product, true, true);

                $this->stdout("id: $product->id - title: $product->title \n keywords: $keywords\n", Console::FG_GREEN);
                $updated++;
            }

            
            if (count($products) < $batchSize) {
                break;
            }

            $offset += count($products);
        }
        

        $totalTime = Carbon::now()->diffInMinutes($startTime);
        $this->stdout("\n$updated products updated!", Console::FG_GREEN);
        $this->stdout("\ntook $totalTime minutes\n", Console::FG_GREEN);



        $this->stdout("END", Console::FG_GREEN);
        return ExitCode::OK;
    }


    // public function actionFindCategory($id) {
    //     $category = Category::find()
    //         ->id($id)
    //         ->one();
        
    //     if (!$category) {
    //         $this->stdout("Could not find category $id\n", Console::FG_RED);
    //         return ExitCode::UNSPECIFIED_ERROR;
    //     }

    //     $products = Product::find()
    //         ->productType($category)
    //         ->all();

    //     foreach ($category->getAncestors() as $parent) {
    //         $this->stdout( "$parent->id: $parent->title\n", Console::FG_BLUE);
    //     }

    //     foreach ($products as $product) {
    //         $this->stdout("$product->productId\n", Console::FG_GREEN);
    //         $product->setFieldValue('productType', [$category->id]);
    //         Craft::$app->elements->saveElement($product, true, true);
    //     }

    //     $this->stdout(count($products) . " products found.\n", Console::FG_GREEN);
    // }


    /**
     * Output description to terminal
     * Run with the following command: php craft commerce/products/help
     */
    public function actionHelp(): int
    {
        $this->stdout("****************************\n", Console::FG_GREEN);
        $this->stdout("Mid-City Products Commands\n", Console::FG_GREEN);
        $this->stdout("****************************\n\n", Console::FG_GREEN);
        $this->stdout("Options:\n\n", Console::FG_GREEN);

        $this->stdout("test: php craft commerce/products/test <\?initialOffset>\n", Console::FG_GREEN);
        $this->stdout("  -log a test message to console\n\n", Console::FG_GREEN);


        $this->stdout("migrate-category: php craft commerce/products/migrate-category <\?fromCategoryId> <\?toCategoryId>\n", Console::FG_GREEN);
        $this->stdout("  -migrate all products with one product type to another product type, by providing product category IDs\n\n", Console::FG_GREEN);
        
        $this->stdout("migrate-keywords: php craft commerce/products/migrate-keywords <limit> <batchsize>\n", Console::FG_GREEN);
        $this->stdout("  -migrate keyword specs from in the product specs table to their own keywords field\n\n", Console::FG_GREEN);
        
        $this->stdout("remove-disabled-products: php craft commerce/products/remove-disabled-products <batchsize>\n", Console::FG_GREEN);
        $this->stdout("  -remove all disabled products from inventory\n\n", Console::FG_GREEN);
        
        $this->stdout("sync-eclipse-keywords: php craft commerce/products/sync-eclipse-keywords <limit> <batchsize>\n", Console::FG_GREEN);
        $this->stdout("  -pull keywords from eclipse into product specs table\n\n", Console::FG_GREEN);

        $this->stdout("find-with-pricing-units: php craft commerce/products/find-with-pricing-units\n", Console::FG_GREEN);
        $this->stdout("  -Find and log all product ids and titles with any pricing units with qty > 1\n\n", Console::FG_GREEN);


        return ExitCode::OK;
    }
}