<?php

namespace modules\midcitycommerce\console\controllers;

use Craft;
use craft\console\Controller;
use craft\elements\Category;
use craft\elements\Entry;
use craft\helpers\Console;
use craft\helpers\Db;
use craft\helpers\Queue;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductSpecificationIndexService;
use modules\customapi\services\ProductsService;
use modules\eclipse\services\EclipseService;
use yii\console\ExitCode;
use yii\db\Expression;

/**
 * 
 */
class ProductImportController extends Controller {

    public $defaultAction = 'help';

    // additional options
    public $test = false;
    public $override = false;
    public $strict = false;
    public $confirmValues = false;


    public function options($actionID): array
    {
        return array_merge(
            parent::options($actionID),
            ['test', 'override', 'strict', 'confirmValues']
        );
    }

    /**
     * Import pricing units from eclipse
     * Run with the following command: php craft commerce/product-import/uoms <initialOffset>
     */
    public function actionUoms(int $initialOffset = 0): int {

        $this->stdout("UOMS\n", Console::FG_GREEN);
        $es = new EclipseService();
        
        // create new row
        $field = Craft::$app->fields->getFieldByHandle('pricingUnits');
        $uomEntryType = Craft::$app->entries->getEntryTypeByHandle('pricingUnitsBlock');
        $typeId = $uomEntryType->id;

        $offset = $initialOffset;
        $limit = 100;
        $total = Product::find()->count();
        while($offset <= $total) {

            $products = Product::find()
                ->orderBy('id')
                ->limit($limit)
                ->offset($offset)
                ->select('productId')
                ->asArray()
                ->column();

            $this->stdout('offset: ' . $offset . ',  count: ' . count($products) . "\n", Console::FG_GREEN);
            $this->stdout(count($products) . "\n", Console::FG_GREEN);

            $data = $es->productSearch($products, $limit);
            
            
            foreach($data->results as $prod) {
                
                $entry = Product::find()->productId($prod->id)->one();

                $this->stdout($prod->id . ": " . ($entry ? "found $entry->id" : "n/a"), Console::FG_GREEN);

                if (!$entry) continue;

                // remove old blocks
                $oldBlocks = Entry::find()
                    ->field($field)
                    ->owner($entry)
                    ->all();

                foreach($oldBlocks as $block) {
                    Craft::$app->elements->deleteElementById($block->id);
                }


                // loop through uoms
                foreach($prod->uoms as $uom) {
                    // create new super table block
                    $block = new Entry();
                    $block->typeId = $typeId;
                    $block->setOwner($entry);
                    $block->fieldId = $field->id;

                    $block->setFieldValue('unit', $uom->uom);
                    $block->setFieldValue('qty', $uom->uomQty);
                    // increment stays null by default

                    Craft::$app->elements->saveElement($block);
                }

                $this->stdout(" updated uoms...", Console::FG_GREEN);

                $entry->upc = $prod->upc;
                Craft::$app->elements->saveElement($entry);

                    
                $this->stdout(" saved!\n", Console::FG_GREEN);
            }

            $offset += $limit;
        }

        return ExitCode::OK;
    }

    // /**
    //  * Override feedMe import and divide into chunks
    //  * Run with the following command: php craft commerce/product-import/import-csv
    //  */
    // public function actionImportCsv(): int
    // {
    //     $this->stdout("run csv import");
    //     $feed = FeedMe::$plugin->feeds->getFeedById(4);
    //     $feedData = $feed->getFeedData();
    //     $totalItems = count($feedData);
    //     $this->stdout($totalItems);
    //     // $chunkedFeedData = array_chunk($feedData, $this->chunkSize);
    //     // $steps = count($chunkedFeedData);

    //     // foreach ($chunkedFeedData as $index => $chunk) {
    //     //     $step = $index + 1;
    //     //     $chunkCount = count($chunk);
    //     //     $offset = $index * $chunkCount;

    //     //     Queue::push(new FeedImport([
    //     //         'feed' => $feed,
    //     //         'limit' => $chunkCount,
    //     //         'offset' => $offset,
    //     //         'continueOnError' => $this->continueOnError,
    //     //         'description' => "Running $feed->name step $step of $steps"
    //     //     ]));
    //     // }

    //     return ExitCode::OK;
    // }


    /**
     * Import categories from .csv file
     * file should be filepath from storage folder (ex. 'feeds/categories.csv')
     * Run with the following command: php craft commerce/product-import/categories <file>
     */
    public function actionCategories(string $file): int {
        $this->stdout("\nDeleting categories...\n");

        $productTypeGroup = Craft::$app->getCategories()->getGroupByHandle('productType');

        $categories = Category::find()
            ->group($productTypeGroup)
            ->status(null)
            ->all();
        $total = count($categories);

        foreach($categories as $category) {
            Craft::$app->elements->deleteElement($category);
        }

        $this->stdout("\nDone Deleting $total categories\n", Console::FG_RED);

        $this->stdout("\nImport categories...");

        $filepath = Craft::getAlias("@storage/$file");
        $this->stdout("\n$filepath\n", Console::FG_CYAN);

        if (($handle = fopen($filepath, "r")) == FALSE) {
            $this->stdout("\nCould not read file", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $row = -1;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $row++;

            // remove first row
            if ($row <= 0) continue;

            // make sure we have at least one category and keyword
            if (empty($data[0]) || empty($data[3])) continue;

            // category variable will store the final child category
            $category = null;
            foreach([$data[0], $data[1], $data[2]] as $i => $categoryName) {
                if (!$categoryName) continue;

                $foundCategory = Category::find()
                    ->group($productTypeGroup)
                    ->title($categoryName)
                    ->level($i+1)
                    ->one();

                if (!$foundCategory) {
                    // create new category
                    $foundCategory = new Category([
                        'title' => $categoryName,
                        'groupId' => $productTypeGroup?->id,
                    ]);

                    if ($category) {
                        $foundCategory->setParent($category);
                    }

                    // save new category
                    Craft::$app->elements->saveElement($foundCategory);
                }

                $category = $foundCategory;
            }

            $category->categoryKeyword = $data[3];
            Craft::$app->elements->saveElement($category);

        }
        fclose($handle);

        $this->stdout("\n\nCategory Import Complete", Console::FG_GREEN);

        $this->stdout("\nApplying product categories to products...\n", Console::FG_GREEN);
        $total = Product::find()
            ->status(null)
            ->count();

        Console::startProgress(0, $total);

        $ps = new ProductsService();

        $batchsize = 200;
        $offset = 0;
        $complete = 0;

        while($offset < $total) {
            $products = Product::find()
                ->status(null)
                ->limit($batchsize)
                ->offset($offset)
                ->all();
    
            foreach( $products as $product ) {
                $product->setFieldValue('productType', []);
                $ps->updateProductType($product);
                Craft::$app->elements->saveElement($product);
                $complete++;
                Console::updateProgress($complete, $total);
            }
            $offset += $batchsize;
        }

        Console::endProgress();
        $this->stdout("\n\nDONE", Console::FG_GREEN);

        return ExitCode::OK;

    }

    /**
     * Set category featured images based on products
     * Run with the following command: php craft commerce/product-import/set-category-images
     */
    public function actionSetCategoryImages(): int {

        $this->stdout("import category featured images\n");

        $productTypeGroup = Craft::$app->getCategories()->getGroupByHandle('productType');

        $categories = Category::find()
            ->group($productTypeGroup)
            // ->cache()
            ->all();

        foreach( $categories as $category ) {
            if ($category->productFeaturedImage->one()) continue;

            $product = Product::find()
                ->productType($category)
                ->productFeaturedImage(':notempty:')
                ->one();

            if (!$product) continue;

            $this->stdout("image id: " . $product->productFeaturedImage->one()?->id . "\n", Console::FG_GREEN);
            
            $category->setFieldValue('productFeaturedImage', [$product->productFeaturedImage->one()?->id]);


            if(Craft::$app->elements->saveElement($category)) {
                $this->stdout("set featured image for category $category->title\n", Console::FG_GREEN);
            } else {
                throw new \Exception("Couldn't save category: " . print_r($category->getErrors(), true));
            }

        }

        $this->stdout("\ncomplete!\n", Console::FG_GREEN);

        return ExitCode::OK;
    }


    /**
     * Find all products with no featured image set - prints a list of IDs
     * Run with the following command: php craft commerce/product-import/get-no-image-products
     */
    public function actionGetNoImageProducts(): int {

        // TODO : TEST THIS
        $this->stdout("\nFinding products...\n");

        $products = Product::find()
            ->productFeaturedImage(":empty:")
            ->select('productId')
            ->asArray()
            ->column();

            
        $this->stdout("\nproduct ids:\n" . json_encode($products) . "\n", Console::FG_GREEN);
        $this->stdout("\nTotal Without Images: " . count($products) . "\n");


        return ExitCode::OK;
    }



    /**
     * Count how many products have no search size
     * Run with the following command: php craft commerce/product-import/count-empty-size-search
     */
    public function actionCountEmptySizeSearch(): int {

        $searchPattern = '\\d+\\"';  // Double escape backslashes for MySQL

        // Construct the regex search condition
        $regexCondition = new Expression("elements_sites.title REGEXP :pattern", [':pattern' => $searchPattern]);


        $total = Product::find()
            ->specification("_search_size", [])
            // ->andWhere($regexCondition)
            // ->andWhere(Db::parseParam('elements_sites.title', '"', 'LIKE'))
            ->count();
        $this->stdout("TOTAL: " . $total . "\n", Console::FG_GREEN);

        return ExitCode::OK;
    }


    /**
     * Add additional specs to size search, for products that have it missing
     * Run with the following command: php craft commerce/product-import/update-size-search <specToAdd>
     * Supports options "test", "override", "strict", "confirm-values"
     */
    public function actionUpdateSizeSearch(string $specToAdd): int {
        if (!$specToAdd || $specToAdd == "Search Size") {
            $this->stdout("\nInvalid spec value", Console::FG_RED);
            return ExitCode::USAGE;
        }

        $this->stdout("\n");

        if ($specToAdd == 'title') {

            $searchPattern = '\\d+\\"';  // Double escape backslashes for MySQL
            // Construct the regex search condition
            $regexCondition = new Expression("elements_sites.title REGEXP :pattern", [':pattern' => $searchPattern]);

            $productQuery = Product::find()
                // ->andWhere(Db::parseParam('elements_sites.title', '"', 'LIKE'));
                ->andWhere($regexCondition);
        } else {
            $productQuery = Product::find()
                ->specification($specToAdd, [":notempty:"]);
        }

        if ($this->test) {
            $this->stdout("Test mode enabled", Console::BG_RED);
            $this->stdout("\n\n");
        } else {
            // CONFIRM before running this
            $testQuery = clone $productQuery;

            if ($this->override) {
                $total = $testQuery->count();
                $override = $testQuery->specification("Search Size", [':notempty:'])->count();

                $confirmMessage = "Are you sure you want to override the search size attribute to match '$specToAdd'?\nThis will update $total products, overriding $override existing search size specs, and cannot be undone.\n\n";
            } else {
                $total = $testQuery->specification("Search Size", [])->count();

                $confirmMessage = "Are you sure you want to apply '$specToAdd' as a new search size?\nThis will apply to $total products, and cannot be undone.\n\n";

            }

            if ( !$this->confirm($confirmMessage) ) {
                return ExitCode::TEMPFAIL;
            }
            $this->stdout("\n");
        }

        if (!$this->override) {
            // only get products missing a search size
            $productQuery->specification("Search Size", []);
        }

        // if ($this->test) {
        //     // print the first five product ids
        //     $clonedQuery = clone $productQuery;
        //     $firstFive = $clonedQuery->limit(5)->all();

        //     foreach($firstFive as $prod) {
        //         $this->stdout("product id: " . $prod->id . "\n", Console::FG_GREEN);
        //     }
        // }


        $total = $productQuery->count();
        $updated = 0;
        foreach( $productQuery->all() as $index => $prod ) {

            $this->stdout("product id: " . $prod->id . "\n", Console::FG_GREEN);

            // don't find and update values if in test mode
            if ($this->test) continue;


            $newSpecsTable = $prod->specifications;
            $value = null;
            $searchSizeIndex = null;

            // Find attribute, and search size row
            if ($specToAdd == 'title') {
                $value = $prod->title;

                $value = preg_replace("/(?<=[\d+\s*])inch/", "\"", strtolower($value)); //standardize 'inch' vs '"'
                $value = preg_replace("/(?<=[\d+\s*])in\b/", "\"", strtolower($value)); //standardize 'in' with space following or at end of text
                preg_match("/\b[\d|\/|\-|\.|\s]*\d+\s*\"/", $value, $matches); //find length measurements

                if (count($matches)) {
                    $str = $matches[0];
                    //==== replace .5, .25, or .75 with fraction ====//
                    // start of string
                    $str = preg_replace("/^0?\.5/", "1/2", $str);
                    $str = preg_replace("/^0?\.25/", "1/4", $str);
                    $str = preg_replace("/^0?\.75/", "3/4", $str);

                    // not start of string
                    $str = str_replace(".5", "-1/2", $str);
                    $str = str_replace(".25", "-1/4", $str);
                    $str = str_replace(".75", "-3/4", $str);
                    //================================================//

                    // remove any lingering spaces before "
                    $str = preg_replace("/\s*\"/", "\"", $str);
                    $str = trim($str);
                    $value = $str;
                }

            } else {
                foreach($newSpecsTable as $i => $row) {
                    if ($row['col1'] == $specToAdd ) {
                        $value = $row['col2'];
                    } elseif ($row['col1'] == 'Search Size') {
                        $searchSizeIndex = $i;
                    }
                    if ($value && $searchSizeIndex !== null) break;
                }
            }

            // attribute not found, or is empty
            if (!$value) continue;

            // process attribute
            $newValue = $this->parseSearchSizeAttribute($value);
            // error_log($newValue);

            if ($specToAdd == 'title') $value = $prod->title;

            if ($this->confirmValues && !$this->confirm("Confirm setting search size '$value' => '$newValue'?")) {
                continue;
            }

            if ($searchSizeIndex !== null) {
                $newSpecsTable[$searchSizeIndex]['col2'] = $newValue;
            } else {
                // add new row
                $newSpecsTable[] = [
                    'col1' => "Search Size",
                    'col2' => $newValue,
                    'col3' => true,
                ];

            }

            // save attribute
            $prod->setFieldValue('specifications', $newSpecsTable);
            Craft::$app->elements->saveElement($prod);
            $updated++;

        }

        if ($this->test) {
            $this->stdout("TOTAL: $total products found\n", Console::FG_GREEN);
        } else {

            $this->stdout("TOTAL: $updated products updated out of $total found\n", Console::FG_GREEN);
        }

        
        // $searchSize = '3x4';

        // // go lowercase
        // $searchSize = strtolower($searchSize);

        // // split by "x", take first
        // $searchSize = explode('x', $searchSize)[0];

        // // TODO regex method to get standardized size
        // $searchSize = str_replace(['in', 'inch', 'ft'], ["\"", "\"", "'"], $searchSize);
        // $searchSize = preg_replace("/[a-zA-Z|\s]/", '', $searchSize); // remove all letters and whitespace

        // if size string is now empty, continue
        // if (!$searchSize) continue;

        // if (preg_match("/[\d]$/", $searchSize)) {
        //     // ends with digit - add unit '"' for inches
        //     $searchSize .= '"';
        // }
        
        // TODO - save searchSize

        return ExitCode::OK;
    }


    /**
     * Rebuild new search size field with values from title and specs table
     * Run with the following command: php craft commerce/product-import/rebuild-search-size
     * Supports: "override"
     */
    public function actionRebuildSearchSize() {

        $psis = new ProductSpecificationIndexService();

        $productQuery = Product::find();


        // CONFIRM before running this
        $testQuery = clone $productQuery;

        if ($this->override) {
            $total = $testQuery->count();
            $override = $testQuery->specification("_search_size", [':notempty:'])->count();

            $confirmMessage = "Are you sure you want to override the search size field for all products?\nThis will update $total products, overriding $override existing search size entries, and cannot be undone.\n\n";
        } else {
            $total = $testQuery->specification("_search_size", [])->count();

            $confirmMessage = "Are you sure you want to rebuild the search size field?\nThis will apply to $total products, and cannot be undone.\n\n";
        }

        if ( !$this->confirm($confirmMessage) ) {
            return ExitCode::TEMPFAIL;
        }
        $this->stdout("\n");

        if (!$this->override) {
            // only get products missing a search size
            $productQuery->specification("_search_size", []);
        }

        $total = $productQuery->count();
        $updated = 0;

        $limit = 200;
        $productIds = $productQuery->select('id')->asArray()->column();

        while($productIds) {
            $ids = array_splice($productIds, 0, $limit);
            $products = Product::find()->id($ids)->all();

            foreach( $products as $index => $prod ) {
                // check title first
                $searchSizes = $psis->findAndParseSearchSizes($prod->title . " " . $prod->titleOverride, true);
    
                $this->stdout("product id: " . $prod->id . " title: " . $prod->displayTitle . "\n", Console::FG_GREEN);
    
                // Find attribute, and search size row
                foreach($prod->specifications as $i => $row) {
                    if ($row['col1'] == 'Search Size') {
                        $searchSizes[] = $this->parseSearchSizeAttribute( $row['col2'] );
                    } elseif (in_array($row['col1'], [
                        'Duct Size',
                        'Length',
                        'Width',
                        'Fitting Size',
                        'Nominal Pipe Size',
                        'Size A',
                        'Size B',
                        'Size C',
                        'Pipe Size',
                        'Hole Diameter',
                        'Tube Size'
                    ])) {
                        foreach( $psis->findAndParseSearchSizes($row['col2']) as $size ) {
                            $searchSizes[] = $size;
                        }
                    }
                }
                $searchSizes = array_unique($searchSizes);
                $this->stdout( (json_encode($searchSizes)) . "\n" );
                // save attribute
                $prod->setFieldValue('searchSizes', join(", ", $searchSizes));
                Craft::$app->elements->saveElement($prod);
                $updated++;
            }

            $this->stdout("Fetching more products...\n");

            unset($products);
        }


        $this->stdout("TOTAL: $updated products updated out of $total found\n", Console::FG_GREEN);

        return ExitCode::OK;

    }

    // /**
    //  * Delete all existing products
    //  * Run with the following command: php craft commerce/product-import/delete-all
    //  */
    // public function actionDeleteAll(): int
    // {
        
    //     if ( !$this->confirm("Are you sure you want to delete all products? This cannot be undone.") ) {
    //         return ExitCode::TEMPFAIL;
    //     }


    //     $this->stdout("deleting products...\n", Console::FG_RED);
    //     $products = Product::find()->status(null)->all();

    //     foreach ($products as $product) {
    //         Craft::$app->elements->deleteElement($product);
    //     }

    //     $this->stdout("complete!\n", Console::FG_GREEN);
    //     $this->stdout("\nIt is recommended that you run garbage collection to clear old values from the database.\n",);
    //     $this->stdout("To do so, run the command: php craft gc --delete-all-trashed=1\n",);

    //     return ExitCode::OK;
    // }

    /**
     * Output description to terminal
     * Run with the following command: php craft commerce/product-import/help
     */
    public function actionHelp(): int
    {
        $this->stdout("****************************\n", Console::FG_GREEN);
        $this->stdout("Product Import Command\n", Console::FG_GREEN);
        $this->stdout("****************************\n\n", Console::FG_GREEN);
        $this->stdout("Options:\n\n", Console::FG_GREEN);

        $this->stdout("uoms: php craft commerce/product-import/uoms <\?initialOffset>\n", Console::FG_GREEN);
        $this->stdout("  -imports pricing uoms from eclipse for all craft product entries\n\n", Console::FG_GREEN);

        $this->stdout("categories: php craft commerce/product-import/categories <\?file>\n", Console::FG_GREEN);
        $this->stdout("  -Import categories from csv file. Supply source file path from storage directory.\n\n", Console::FG_GREEN);

        $this->stdout("set-category-images: php craft commerce/product-import/set-category-images\n", Console::FG_GREEN);
        $this->stdout("  -set featured images on any categories that do not have a featured image. Use the first found related product in the category.\n\n", Console::FG_GREEN);

        $this->stdout("get-no-image-products: php craft commerce/product-import/get-no-image-products\n", Console::FG_GREEN);
        $this->stdout("  -get a list of product ids that have no featured image\n\n", Console::FG_GREEN);

        // $this->stdout("import-csv: php craft commerce/product-import/import-csv\n", Console::FG_GREEN);
        // $this->stdout("  -runs the feedme csv import and divides the csv file into chunks\n\n", Console::FG_GREEN);

        $this->stdout("rebuild-search-size: php craft commerce/product-import/rebuild-search-size\n", Console::FG_GREEN);
        $this->stdout("  -rebuild new search size field with values from title and specs table\n\n", Console::FG_GREEN);

        // $this->stdout("delete-all: php craft commerce/product-import/delete-all\n", Console::FG_GREEN);
        // $this->stdout("  -quickly delete all products\n\n", Console::FG_GREEN);

        $this->stdout("count-empty-size-search: php craft commerce/product-import/count-empty-size-search\n", Console::FG_GREEN);
        $this->stdout("  -count how many products have no size search attribute\n\n", Console::FG_GREEN);

        $this->stdout("update-size-search: php craft commerce/product-import/update-size-search\n", Console::FG_GREEN);
        $this->stdout("  -add specs to size search\n\n", Console::FG_GREEN);

        return ExitCode::OK;
    }


    // private methods
    /**
     * Take the raw search attribute, sanitize, and return
     */
    private function parseSearchSizeAttribute(string $value): string {
        // error_log("original: $value");
        if (str_starts_with($value, "#")) return $value;


        if ($this->strict) {
            // require " or 'in' after number. If there are additional dimensions separated with an x, skip those.
            $pattern = "/(\d+\-?\d*\/\d+|\d+\.?\d*)(?:\s|\d|x|\.|\/|\.|\-)*(?:in|\")/i";
        } else {
            // match ##-##/## OR ##.##
            $pattern = "/(\d+\-?\d*\/\d+|\d+\.?\d*)/i";
        }
        preg_match_all($pattern, $value, $matches, PREG_SET_ORDER);

        if (!count($matches)) {
            // error_log("SKIP");
            return '';
        }

        $sizeText = $matches[0][1];

        //==== replace .5, .25, or .75 with fraction ====//
        // start of string
        $sizeText = preg_replace("/^0?\.5/", "1/2", $sizeText);
        $sizeText = preg_replace("/^0?\.25/", "1/4", $sizeText);
        $sizeText = preg_replace("/^0?\.75/", "3/4", $sizeText);

        // not start of string
        $sizeText = preg_replace("/\.5$/", "-1/2", $sizeText);
        $sizeText = preg_replace("/\.25$/", "-1/4", $sizeText);
        $sizeText = preg_replace("/\.75$/", "-3/4", $sizeText);
        //================================================//

        return $sizeText . '"';
    }
}