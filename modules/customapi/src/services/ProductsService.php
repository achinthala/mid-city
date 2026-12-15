<?php

namespace modules\customapi\services;

use Carbon\Carbon;
use Craft;
use craft\base\FieldInterface;
use craft\elements\Asset;
use yii\base\Component;
use craft\elements\Category;
use craft\elements\Entry;
use modules\customapi\CustomApiModule;
use modules\customapi\elements\db\ProductQuery;
use modules\customapi\elements\Product;
use spacecatninja\imagerx\services\ImagerService;


/**
 *  Products Service
 *  @property ?Asset    $defaultProductImage
 */
class ProductsService extends Component
{
    const PAGE_SIZE_DEFAULT = 12;

    /**
     * @var ?Asset defaultProductImage
     */
    private $_defaultProductImage;

    /**
     * @var bool defaultProductImageLoaded
     */
    private $_defaultProductImageLoaded = false;

    // Public Methods
    // =========================================================================

    /**
     * @return Asset|null
     */
    public function getDefaultProductImage(): ?Asset
    {
        if (!$this->_defaultProductImageLoaded) {
            $globalSet = Craft::$app->getGlobals()->getSetByHandle('productSettings');
            $this->_defaultProductImage = $globalSet->productFeaturedImage->one();
            $this->_defaultProductImageLoaded = true;
        }

        return $this->_defaultProductImage;
    }

    /**
     * Expose the product query method to twig templates
     * @param   array   $criteria
     * @return  ProductQuery
     */
    public function find($criteria = []): ProductQuery
    {
        // apply buy line restrictions by default
        $query = Product::find()->filterRestrictedAccess();
        Craft::configure($query, $criteria);
        return $query;
    }

    /**
     * @param   array       $params     request params
     * @param   ?string[]   $filters    array of filter keys
     * @return  array       returns an array with two properties: 'filter_counts' and 'products'
     */
    public function getFilterOptionCounts(array $params, ?array $filters): array
    {
        $timing = [];
        $startTotal = Carbon::now();
        $catId = $params['productType'] ?? 'all';

        // Ensure that either a search param or category ID is provided
        if (!$catId || ($catId == 'all' && empty($params['q']))) {
            throw new \Exception("A category or search parameter is required to search for products.", 400);
        }

        // Only sanitize for Craft search - skip when Algolia will be used (faster)
        $algoliaService = Craft::$app->getModule('algolia-search')?->search;
        $willUseAlgolia = !empty($params['q']) && $algoliaService && $algoliaService->isAvailable();
        if (isset($params['q']) && !$willUseAlgolia) {
            $this->sanitizeQuery($params['q']);
        }

        // if a filters array is not passed, filter count calculation is unnecessary. Just run a query and paginate
        if (!$filters) {
            return [
                'products' => $this->filterProducts($params)
            ];
        }

        // keep track of whether we need to do some additional manipulating to sort by search scores
        $manipulateSearchScores = (empty($params['sortBy']) || $params['sortBy'] == 'closestMatch') && !empty($params['q']);
        $fixedOrder = false; //keep track of whether our ids to sort by are fixed



        $query = $this->getSpecsQueryFromParams($params);

        // $filterData:
        // Will be used to store filter results and quantities
        // begin with an associative array - get keys from filters
        $filterData = [];

        // what values are being searched for
        $searches = [];
        foreach ($filters as $key) {

            // populate filter keys
            $filterData[$key] = [];

            // get queries from search filters, ignore empty arrays
            $values = $query[str_replace(' ', '_', $key)] ?? null;
            if (!$values) continue;

            // sort searches so we can quickly insert them in the correct order later
            sort($values);

            // set results as an associative array for easy cross-checking
            $searches[$key] = $values;
        }

        // this assumes the category is passed as an ID
        $category = null;
        if ($catId && $catId != 'all') {
            $category = Category::find()->id((int) $catId)->one();
        }


        $searchScoreOrder = null;
        $partialQuery = $this->getPartialQuery($query);
        if (!$category && $catId != 'all') {
            // category not found - there are no matching products.
            $productIds = [];
        } else {
            // Try Algolia for keyword search
            $algoliaResult = null;
            $useAlgoliaForFilters = false;

            if (!empty($params['q']) && $algoliaService && $algoliaService->isAvailable()) {
                $t0 = Carbon::now();
                $algoliaResult = $algoliaService->getOrderedProductIdsAndFacets($params['q'], [
                    'category' => $category,
                    'hideRestricted' => !empty($params['hideRestricted']),
                    'partialQuery' => $partialQuery,
                ]);
                if (isset($params['debug']) && $params['debug'] === 'timing') {
                    $timing['algolia'] = Carbon::now()->diffInMilliseconds($t0);
                }

                if ($algoliaResult && !empty($algoliaResult['ids'])) {
                    $useAlgoliaForFilters = true;
                    $productIds = $algoliaResult['ids'];
                    $manipulateSearchScores = false;
                    // Ranking order must be Algolia (exact matches first)
                    $fixedOrder = true;
                }
            }

            if (!$useAlgoliaForFilters) {
                // Find Elements
                $productsQuery = Product::find()
                    ->select('id')
                    ->filterRestrictedAccess();

                if (!empty($params['q'])) {
                    // Fallback to Craft search if Algolia not used
                    $productsQuery->search($params['q']);
                }
                
                if ($category) {
                    // apply category filter
                    $productsQuery->productType($category);
                }

                // hide restricted products if necessary
                if (!empty($params['hideRestricted'])) {
                    $productsQuery->userPermissions();
                }

                //=== Apply filters to first two searches if possible ===//
                if ($partialQuery) {
                    $productsQuery->specificationsFromQuery(['or' => $partialQuery]);
                }

                // one last check - if the search param got stripped down to nothing, we still have no scores to manipulate
                if ($manipulateSearchScores && empty($productsQuery->search)) {
                    $manipulateSearchScores = false;
                    $fixedOrder = true;
                    $productsQuery->orderBy('score');
                }

                if ($manipulateSearchScores) {
                    // sort now, we'll reapply scores later on ID query
                    $productsQuery->orderBy('score');
                    $t0 = Carbon::now();
                    $productIds = $productsQuery->getSearchIds();
                    $searchScoreOrder = $productsQuery->getScoreOrder();
                    if (isset($params['debug']) && $params['debug'] === 'timing') {
                        $timing['craft_search'] = Carbon::now()->diffInMilliseconds($t0);
                    }
                } else {
                    $t0 = Carbon::now();
                    $productIds = $productsQuery
                        // ->cache()
                        ->asArray()
                        ->column();
                    if (isset($params['debug']) && $params['debug'] === 'timing') {
                        $timing['craft_search'] = Carbon::now()->diffInMilliseconds($t0);
                    }
                }
            }


            if (isset($params['removeQueryIfNoResults']) && !$productIds && $catId && $catId != 'all' && !empty($params['q'])) {
                // try search again with no query arg
                $params['q'] = null;
                return $this->getFilterOptionCounts($params, $filters);
            }


            if ($manipulateSearchScores && isset($productsQuery)) {
                // hold on to the orderBy property for later
                $searchScoreOrder = $productsQuery->getScoreOrder();
            }

            // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - got product ids");
        }

        /** @var ProductSpecificationIndexService $indexService */
        $indexService = CustomApiModule::getInstance()->prodSpecs;


        $productTypeCounts = [];
        if (in_array("_product_type", $filters)) {
            $t0 = Carbon::now();
            $productTypeCounts = $indexService->getProductTypeCounts($productIds, $searches);
            if (isset($params['debug']) && $params['debug'] === 'timing') {
                $timing['product_type_counts'] = Carbon::now()->diffInMilliseconds($t0);
            }
            if ($productTypeCounts) {
                $ids = [];
                $sortedCounts = [];
                foreach ($productTypeCounts as $count) {
                    $ids[] = $count['spec_value'];
                    $sortedCounts["_" . $count['spec_value']] = $count['productCount'];
                }

                $categories = Category::find()
                    ->group('productType')
                    ->id($ids)
                    ->select(['id', 'elements_sites.uri', 'groupId', 'slug', 'title'])
                    ->all();

                $productTypeCounts = array_map(function ($cat) use ($sortedCounts) {
                    return [
                        'id' => $cat->id,
                        'url' => $cat->getUrl(),
                        'slug' => $cat->slug,
                        'title' => $cat->title,
                        'count' => $sortedCounts["_$cat->id"] ?? 0
                    ];
                }, $categories);
            }
        }


        // send back filters for category if we only have one
        if (count($productTypeCounts) == 1) {
            // edit filters
            $cat = $productTypeCounts[0]['id'];
            $cat = Category::find()->id($cat)->group('productType')->one();


            // merge global filters and category filters
            $categoryFilters = $cat->productSearchFilters ?? [];

            $categoryFilterNames = array_map(fn ($cat) => $cat['name'], $categoryFilters);
            $productGlobals = Craft::$app->getGlobals()->getSetByHandle('productSettings');
            $globalFilters = array_filter($productGlobals->productSearchFilters ?? [], fn ($f) => !in_array($f['name'], $categoryFilterNames));

            $allFilters = array_merge($globalFilters, $categoryFilters);

            $filters = array_map(function ($filter) {
                return $filter['name'];
            }, $allFilters ?? []);

            $filterTypes = array_map(function ($filter) {
                return [
                    'label' => $filter['label'] ?: null,
                    'name' => $filter['name']
                ];
            }, $allFilters ?? []);

            foreach ($filters as $key) {
                if (!isset($filterData[$key])) $filterData[$key] = [];
            }
        }

        $t0 = Carbon::now();
        $filterCounts = $indexService->getFilterCounts($productIds, $filters, $searches);
        if (isset($params['debug']) && $params['debug'] === 'timing') {
            $timing['filter_counts'] = Carbon::now()->diffInMilliseconds($t0);
        }

        //------ restructure filter data ------ //
        // $filterData was set up with the initial filter keys at the beginning of this function
        // we need to copy every filterCount in the correct format under the correct filterData key
        // we also need to insert any empty search filters in order to show 0 quantity results (which the user may need to de-select)

        $originalSearches = $searches;
        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - start filtercounts loop");
        foreach ($filterCounts as $result) {
            $key = $result['spec_key'];
            if (!isset($filterData[$key])) continue;


            // loop through next searches until we do not need to insert any more
            $nextSearch = $searches[$key][0] ?? null;
            while ($nextSearch && strcasecmp($nextSearch, $result['spec_value']) < 1) {

                // will continue if the next search is less than or equal to the next returned filter

                if ($nextSearch != $result['spec_value']) {
                    // If the next search is euqal to the next filter result, skip it.
                    // It will still get removed from searches array, and the filter response will be recorded.
                    $filterData[$key][] = [
                        'name' => $nextSearch,
                        'qty' => 0
                    ];
                }

                // remove from searches, and set next search
                array_shift($searches[$key]);
                $nextSearch = $searches[$key][0] ?? null;
            }

            // set the returned filter data
            $filterData[$key][] = [
                'name' => $result['spec_value'],
                'qty' => $result['productCount']
            ];
        }

        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - remaining searches loop");

        // now if there are any remaining searches, set qty to 0
        foreach ($searches as $key => $values) {
            foreach ($values as $val) {
                $filterData[$key][] = [
                    'name' => $val,
                    'qty' => 0
                ];
            }
        }

        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - filterdata loop");

        // apply final sorting logic (specifically for numeric values)
        foreach ($filterData as $key => $values) {
            // sort alphanumerically
            // convert formatted numbers and measurements
            usort($filterData[$key], function ($a, $b) {
                $stringTestA = explode(" ", $a['name'])[0];
                $stringTestB = explode(" ", $b['name'])[0];

                if (is_numeric(str_ireplace(['"', '-', '/', 'inch', 'in'], "", $stringTestA)) and is_numeric(str_ireplace(['"', '-', '/', 'inch', 'in'], "", $stringTestB))) {
                    $numA = $this->convertFormattedNumber($stringTestA);
                    $numB = $this->convertFormattedNumber($stringTestB);

                    return $numA > $numB ? 1 : -1;
                } else {
                    return strcasecmp($a['name'], $b['name']);
                }
            });
        }

        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - before filter ids by specs");

        //-------------------------------------- //
        // apply ALL filters to productIds query, if we have filters
        if (count(array_values($originalSearches)) > 0) {
            $t0 = Carbon::now();
            $filteredIds = $indexService->filterProductIdsBySpecs($productIds, $originalSearches);
            $productIds = $fixedOrder ? array_values(array_intersect($productIds, $filteredIds)) : $filteredIds;
            if (isset($params['debug']) && $params['debug'] === 'timing') {
                $timing['filter_by_specs'] = Carbon::now()->diffInMilliseconds($t0);
            }
        }

        $t0 = Carbon::now();
        // error_log( Carbon::now()->diffInMilliseconds($startTime) . "ms - before paginate");

        // get matching product IDs
        $tPaginate = Carbon::now();
        $products = $this->paginateProductsByIds($productIds, $params, $searchScoreOrder, $fixedOrder);

        if (isset($params['debug']) && $params['debug'] === 'timing') {
            $timing['paginate'] = Carbon::now()->diffInMilliseconds($tPaginate);
            $timing['total_ms'] = Carbon::now()->diffInMilliseconds($startTotal);
        }

        $result = [
            'filter_counts' => $filterData,
            'products' => $products,
            'product_types' => $productTypeCounts,
            'filter_types' => isset($filterTypes) ? $filterTypes : null,
            'searchedTerm' => $params['q'] ?? null,
        ];
        if (!empty($timing)) {
            $result['_timing'] = $timing;
        }
        return $result;
    }

    /**
     * Standardize numbers pulled from search text and convert to float
     * @param   string  $str
     * @return  float
     */
    private function convertFormattedNumber(string $str): float
    {

        // remove inches identifier
        $newStr = str_replace('"', '', $str);

        // convert dash to decimal
        $newStr = str_replace('-', '.', $newStr);

        // find fractions
        preg_match('/\d+\/\d+/', $newStr, $fractions);

        // loop through fractions (should only be one, or none)
        foreach ($fractions as $match) {
            // evaluate fraction string
            $decimal = eval("return $match;");

            // replace match with evaluated decimal
            $newStr = str_replace($match, $decimal, $newStr);

            // replacement will cause .0. if decimal already exists. Fix with single decimal
            $newStr = str_replace(".0.", ".", (string)$newStr);
        }

        return (float)$newStr;
    }

    /**
     * Filter products from query, without updating spec filters
     * @param   array   $params
     * @param   bool    $paginate   default = true. Function returns object when true, array when false
     * @return  object|array
     */
    public function filterProducts(array $params, bool $paginate = true): object|array
    {

        if ($paginate) {
            return $this->paginateProducts($params);
        } else {

            $productType = $params['productType'];
            $sortBy = $params['sortBy'] ?? null;

            // this assumes the category is passed as an ID
            $category = Category::find()->id((int) $productType)->one();


            $query = $this->getSpecsQueryFromParams($params);
            $searchQuery = $params['q'] ?? null;

            // Try to use Algolia for search if we have a search query
            $algoliaService = Craft::$app->getModule('algolia-search')?->search;
            $algoliaProductIds = null;
            if (!empty($searchQuery) && $algoliaService && $algoliaService->isAvailable()) {
                $algoliaProductIds = $algoliaService->getProductIds($searchQuery);
            }

            // Find Elements
            $productQuery = Product::find()
                ->filterRestrictedAccess()
                ->productType($category);
            
            // If Algolia returned product IDs, use them; otherwise use Craft search
            if ($algoliaProductIds !== null) {
                if (empty($algoliaProductIds)) {
                    if ($algoliaService && $algoliaService->isFallbackEnabled()) {
                        $algoliaProductIds = null;
                    } else {
                        $productQuery->id(0); // Force no results
                    }
                } else {
                    // objectID can be productId (CSV) or element id (Craft) - try productId first
                    $productQuery->productId($algoliaProductIds);
                    if ($productQuery->count() === 0) {
                        $productQuery = Product::find()
                            ->filterRestrictedAccess()
                            ->productType($category)
                            ->id($algoliaProductIds);
                    }
                }
            } else {
                // Fallback to Craft search if Algolia not available
                $productQuery->search($searchQuery);
            }
            
            // Apply specification filters (these work on top of Algolia results)
            $productQuery->specificationsFromQuery($query);
            // ->orderBy()
            // ->cache();

            $this->applySelectForProductResource($productQuery);

            $products = $this->sortQuery($productQuery, $sortBy)->all();



            if (isset($params['removeQueryIfNoResults']) && !$products && !empty($params['productType']) && !empty($params['q'])) {
                // try search again with no query arg
                $params['q'] = null;
                return $this->filterProducts($params, $paginate);
            }

            return $this->productsResource(array_values($products));
        }
    }

    /**
     * Shape Product elements for search autocomplete API (full Craft path — includes category_id).
     *
     * @param list<Product> $products
     * @return list<array{title: string, id: mixed, item_id: int, url: string, category_id: mixed}>
     */
    private function mapSearchAutocompleteProducts(array $products): array
    {
        return array_map(function ($prod) {
            $cat = $prod->productType->all();
            if ($cat) {
                $cat = end($cat);
            }

            return [
                'title' => strip_tags($prod->displayTitle),
                'id' => $prod->productId,
                'item_id' => $prod->id,
                'url' => $prod->url,
                'category_id' => $cat['id'] ?? null,
            ];
        }, $products);
    }

    /**
     * Minimum query length for autocomplete (MC-94). Mirrors the header search bar so direct
     * calls to GET api/search can't trigger Algolia requests for 1-2 character queries.
     */
    private const SEARCH_MIN_QUERY_LENGTH = 3;

    public function searchProducts($q): array
    {
        $q = (string) ($q ?? '');
        $trimmedQuery = trim($q);
        if ($trimmedQuery !== '' && mb_strlen($trimmedQuery) < self::SEARCH_MIN_QUERY_LENGTH) {
            return [];
        }

        $algoliaModule = Craft::$app->getModule('algolia-search');
        $limit = $algoliaModule !== null
            ? $algoliaModule->settings->getSettings()->suggestedProductsLimit
            : 10;

        $algoliaService = $algoliaModule?->search;
        $useAlgolia = $algoliaService && $algoliaService->isAvailable();

        if (trim($q)) {
            $products = [];

            // When using Algolia, use same search as results page (plain query) so autocomplete matches results
            $useProductIdPath = !$useAlgolia && ($prodId = $this->parseProductIdSearch($q));

            if ($useProductIdPath) {
                // Craft fallback only: try exact product ID match first
                $product = Product::find()
                    ->filterRestrictedAccess()
                    ->with('productType')
                    ->productId($prodId)
                    ->one();

                if ($product) {
                    $products[] = $product;
                } elseif (is_numeric($q)) {
                    $products = array_values(
                        Product::find()
                            ->filterRestrictedAccess()
                            ->with('productType')
                            ->search("productId:$q* OR modelNumber:$q* OR upc:$q*", true)
                            ->orderBy('score')
                            ->limit($limit)
                            ->all()
                    );
                }
            } else {
                if (!$useAlgolia) {
                    $this->sanitizeQuery($q);
                }

                // Extract size attributes from query (for specification filtering)
                if ($useAlgolia) {
                    $sizeExtraction = $algoliaService->extractSizeAttributes($q);
                } else {
                    // Fallback: basic size extraction (if needed for Craft search)
                    $sizeExtraction = ['query' => $q, 'sizeValues' => []];
                }
                $searchQuery = $sizeExtraction['query'];
                $sizeValues = $sizeExtraction['sizeValues'];

                // Use Algolia if available (full Product elements + productType, same as legacy autocomplete)
                if ($useAlgolia) {
                    $fromAlgolia = $algoliaService->searchAutocompleteFromAlgolia($searchQuery, $limit, $sizeValues);
                    if ($fromAlgolia !== []) {
                        return $fromAlgolia;
                    }
                    $products = $algoliaService->searchWithFallback($searchQuery, $limit, [], $sizeValues);
                    if (empty($products) && $algoliaService->isFallbackEnabled()) {
                        $this->sanitizeQuery($q);
                        $products = array_values(
                            Product::find()
                                ->filterRestrictedAccess()
                                ->with('productType')
                                ->search($q)
                                ->orderBy('score')
                                ->limit($limit)
                                ->all()
                        );
                    }
                } else {
                    // Fallback to Craft search
                    $products = array_values(
                        Product::find()
                            ->filterRestrictedAccess()
                            ->with('productType')
                            ->search($q)
                            ->orderBy('score')
                            ->limit($limit)
                            ->all()
                    );
                }
            }
        } else {
            $products = array_values(
                Product::find()
                    ->filterRestrictedAccess()
                    ->with('productType')
                    ->sortByOrderFrequency()
                    ->limit($limit)
                    ->all()
            );
        }

        return $this->mapSearchAutocompleteProducts($products);
    }

    /**
     * @param   int     $mc     Elcipse Product ID
     * @param   bool    $filterRestricted   whether to filter restricted products (default false)
     * @return  ?array  products resource, or null if not found
     */
    public function getProductByMc(int $mc, bool $filterRestricted = false): ?array
    {
        $product = Product::find()
            ->productId($mc)
            ->filterRestrictedAccess($filterRestricted)
            ->one();

        if (!$product) return null;

        return $this->productsResource([$product])[0];
    }

    /**
     * @param int           $id Craft entry ID
     * @return ?Product     product element
     */
    public function getProductById(int $id): ?Product
    {
        return Product::find()->id($id)->one();
    }

    /**
     * Update a product entry's productType categories based on it's PDD keywords
     * @param   Entry   $product
     */
    public function updateProductType(Entry &$product)
    {
        if (!Product::isProduct($product)) return;
        if (!$product->keywords) return;

        // Pattern: (after space or beginning of line) (PDD) (number not 0) (continue until end of word)
        $pattern = "/(?<=\s|^)PDD[1-9][^\s]*/i";
        $keywords = $product->keywords;
        preg_match_all($pattern, $keywords, $matches, PREG_SET_ORDER);


        // track all matching categories
        $newProductTypes = [];
        foreach ($matches as $match) {
            // find matching category
            $categoryId = Category::find()
                ->categoryKeyword($match[0])
                ->ids()[0] ?? null;

            if ($categoryId) $newProductTypes[] = $categoryId;
        }

        // assign ALL new categories, if at least one
        if (count($newProductTypes) > 0) {
            $product->setFieldValue('productType', $newProductTypes);
        }
    }


    /**
     * Update searchable fields. Move search terms to productSearchableKeywords field. Will combine title with all provided fields
     * @param   Entry       $product
     * @param   string[]    $keywordFields  array of field handles to be combined
     */
    public function updateProductSearchFields(Entry &$product, array $keywordFields) {
        if (!Product::isProduct($product)) return;

        $terms = [$product->title];

        $customFields = $product->getFieldLayout()?->getCustomFields() ?? [];

        /** @var FieldInterface[] $updateFields */
        $updateFields = array_filter(
            $customFields,
            fn($field) => in_array($field->handle, $keywordFields)
        );
        
        foreach($updateFields as $field) {
            // error_log("$field->handle : " . $product->getFieldValue($field->handle));
            $value = $product->getFieldValue($field->handle);
            $terms[] = $field->getSearchKeywords($value, $product);
        }

        $product->productSearchableKeywords = join(" ", $terms);

    }

    /**
     * @param   Product[]   $products   an array of Products
     * @return  array
     * 
     * replicated in LineItem->_getProductResourceWithoutItem
     */
    public function productsResource(array $products, bool $withImage = true): array
    {
        $imgr = new ImagerService();

        return array_map(function ($entry) use ($imgr, $withImage) {
            if (!$entry) return null;

            $sizes = [];
            $srcset = null;
            if ($withImage) {
                $image = $entry->productFeaturedImage->one() ?? $this->defaultProductImage;

                if ($image) {

                    $sizes = [
                        '300' => $imgr->transformImage($image, ['width' => 300])->url,
                        // '900' => $imgr->transformImage($image, ['width' => 900])->url,
                    ];

                    $srcset = join(", ", array_map(
                        function ($key) use ($sizes) {
                            $url = $sizes[$key];
                            return "$url $key" . "w";
                        },
                        array_keys($sizes)
                    ));
                }
            }

            $productTitle = $entry->displayTitle ?? $entry->titleOverride ?? $entry->title;

            // sanitize for safe html
            // $productTitle = htmlspecialchars($productTitle, ENT_QUOTES | ENT_HTML5);

            return [
                'id' => $entry->id,
                'title' => strip_tags($productTitle),
                'url' => $entry->enabled ? $entry->url : null,
                'description' => $entry->productDescription,
                'notice' => $entry->notice,
                'product_id' => $entry->productId,
                'model_number' => $entry->modelNumber,
                'buy_line' => $entry->buyLineId,
                'permission_tags' => array_map(fn ($tag) => $tag->asResource, $entry->permissionTags->all()),
                'image' => ($withImage && $image) ? [
                    'src' => $sizes['300'] ?? '',
                    'srcset' => $srcset,
                    'alt' => strip_tags($image->alt ?? $productTitle),
                ] : null,
                'substitutes' => $entry->substitutes,
                'uoms' => array_map(fn ($unit) => [
                    'label' => $unit['unit'] . " (" . $unit['qty'] . ")",
                    'value' => [
                        'um' => $unit['unit'],
                        'qty' => $unit['qty'],
                        'increment' => $unit['increment'] ?? 1,
                        // todo add price multiplier?
                    ]
                ], Product::getAvailablePricingUnits($entry)),
                'nonstock' => $entry->isNonStock
            ];
        }, $products);
    }

    /**
     * Get substitute product entries for a product
     * 
     * @param   Entry   $product
     * @return  Product[]
     */
    public function getSubstitutes(Entry $product): array {
        if ( !Product::isProduct($product) ) throw new \Error("Invalid section - only callable for products");

        if (!$product->substitutes) return [];

        $productIds = explode(",", $product->substitutes);
        $productIds = array_map(fn($sub) => str_replace(" ", "", $sub), $productIds);

        $products = Product::find()
            ->productId($productIds)
            // ->select(['title', 'productId'])
            // ->asArray()
            ->cache()
            ->all();

        return $products;
    }

    /**
     * Apply select property on product query, to prepare for product resource
     */
    private function applySelectForProductResource(ProductQuery &$query): void
    {
        $query->with(['permissionTags', 'productFeaturedImage']);
        // Craft 5: keep default element columns ("**") — a bare field list drops elements_sites.content
        // and exposes JSON extract expressions as row keys, causing UnknownPropertyException on hydrate.
        $query->select(['**' => '**']);
    }


    /**
     * Paginate products, based on search params
     * @param   array   $params
     * @return  object
     */
    private function paginateProducts(array $params): object
    {

        $productType = $params['productType'];
        $page = $params['page'] ?? 1;
        $perPage = $params['perPage'] ?? $this::PAGE_SIZE_DEFAULT;
        $sortBy = $params['sortBy'] ?? null;
        $searchQuery = $params['q'] ?? '';

        // this assumes the category is passed as an ID
        // if not found, will pass "null" instead of the requested id
        $category = Category::find()->id((int)$productType)->one();

        $specQuery = $this->getSpecsQueryFromParams($params);

        // Try to use Algolia for search if we have a search query
        $algoliaService = Craft::$app->getModule('algolia-search')?->search;
        $algoliaResult = null;
        $sizeValues = [];
        if (!empty($searchQuery) && $algoliaService && $algoliaService->isAvailable()) {
            $algoliaResult = $algoliaService->getProductIdsAndFacets($searchQuery);
            if ($algoliaResult) {
                $algoliaProductIds = $algoliaResult['ids'];
                $sizeValues = $algoliaResult['sizeValues'] ?? [];
            } else {
                $algoliaProductIds = null;
            }
        } else {
            $algoliaProductIds = null;
        }

        // Find Elements
        $productQuery = Product::find()
            ->filterRestrictedAccess()
            ->productType($category);
        
        // If Algolia returned product IDs, use them; otherwise use Craft search
        if ($algoliaProductIds !== null) {
            if (empty($algoliaProductIds)) {
                if ($algoliaService && $algoliaService->isFallbackEnabled()) {
                    $algoliaProductIds = null;
                } else {
                    $productQuery->id(0); // Force no results
                }
            } else {
                // objectID can be productId (CSV) or element id (Craft) - try productId first
                $productQuery->productId($algoliaProductIds);
                if ($productQuery->count() === 0) {
                    $productQuery = Product::find()
                        ->filterRestrictedAccess()
                        ->productType($category)
                        ->id($algoliaProductIds);
                }
            }
        } else {
            // Fallback to Craft search if Algolia not available
            $productQuery->search($searchQuery);
        }
        
        // Apply size specification filter if sizes were extracted from Algolia query
        if (!empty($sizeValues)) {
            $productQuery->specification("_search_size", $sizeValues);
        }
        
        // Apply specification filters (these work on top of Algolia results)
        $productQuery->specificationsFromQuery($specQuery);

        if (!empty($params['hideRestricted'])) {
            $productQuery->userPermissions();
        }

        $total = $productQuery
            // ->cache()
            ->count();

        if (isset($params['removeQueryIfNoResults']) && !$total && !empty($params['productType']) && !empty($params['q'])) {
            // try search again with no query arg
            $params['q'] = null;
            return $this->paginateProducts($params);
        }

        $this->applySelectForProductResource($productQuery);

        $products = $this->sortQuery($productQuery, $sortBy)
            // ->with(['permissionTags', 'productFeaturedImage'])
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            // ->cache()
            ->all();

        $products = array_values($products);


        // // SORT BY PRICE
        // $es = new EclipseService();
        // $ids = array_map(function($product) {
        //     return $product->productId;
        // }, $products);
        // $prices = $es->getProductPrices($ids);

        // usort($products, function($a, $b) use ($prices) {
        //     return $prices->{$a->productId} > $prices->{$b->productId} ? 1 : -1;
        // });
        // // 


        return (object) [
            'currentPage' => $page,
            'perPage' => $perPage,
            'items' => $this->productsResource($products),
            'total' => $total,
            'totalPages' => ceil($total / $perPage)
        ];
    }

    /**
     * @param   int[]   $entryIds   product IDs by craft entry id
     * @param   array   $params
     * @param   array|null  $searchScoreOrder
     * @param   bool    $fixedOrder whether the entryIds are already in the correct order
     * @return  object
     */
    private function paginateProductsByIds(array $entryIds, array $params, ?array $searchScoreOrder = null, $fixedOrder = false): object
    {
        $page = $params['page'] ?? 1;
        $perPage = $params['perPage'] ?? $this::PAGE_SIZE_DEFAULT;
        $sortBy = $params['sortBy'] ?? null;

        if ($sortBy == 'price') {
        }

        $total = count($entryIds);

        // Find Elements
        $productQuery = Product::find()
            ->id($entryIds);

        $this->applySelectForProductResource($productQuery);

        if ($fixedOrder) {
            $productQuery->fixedOrder();
        } elseif ($searchScoreOrder) {
            $productQuery->applySearchScoreOrder($searchScoreOrder);
        } else {
            $productQuery = $this->sortQuery($productQuery, $sortBy);
        }

        // if (!empty($params['hideRestricted'])) {
        //     $productQuery->userPermissions();
        // }

        $products = $productQuery
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            // ->cache()
            ->all();

        $products = array_values($products);

        return (object) [
            'currentPage' => $page,
            'perPage' => $perPage,
            'items' => $this->productsResource($products),
            'total' => $total,
            'totalPages' => ceil($total / $perPage)
        ];
    }

    private function getSpecsQueryFromParams(array $params): array
    {
        // all specs queries will begin with an underscore;

        $spec_filters =  array_filter(
            $params,
            function ($key) {
                return str_starts_with($key, '_');
            },
            ARRAY_FILTER_USE_KEY
        );


        $query = [];
        // break out comma-separated list of options
        foreach ($spec_filters as $key => $val) {
            // first, encode escaped comma values
            $val = str_replace('\,', '%2C', $val);

            $newKey = preg_replace("/^_/", "", $key);
            $query[$newKey] = array_filter(
                // explode, and convert commas back
                array_map(fn ($x) => str_replace('%2C', ',', $x), explode(',', $val)),
                // only include values that have a length
                fn ($x) => strlen($x)
            );
        }

        return $query;
    }

    /**
     * This method takes the two searches in the params with the fewest acceptable results (more than 0),
     * and generate a specification query that will accept any product which matches at least one of these
     * queries. The purpose is to initially limit a potentially large query before counting filters. Any
     * result that counts towards a filter needs to match at least one of any two queries.
     * @param   array   $query  Include a specs query that has already been processed through "getSpecsQueryFromParams"
     * @return  ?array
     */
    private function getPartialQuery(array $query): ?array
    {
        // Initialize variables to keep track of the shortest queries
        $targetKeys = [];
        $smallestCounts = [];

        // Iterate over each key-value pair in the associative array
        foreach ($query as $key => $value) {
            // skip non-arrays and zero-length arrays
            if (!is_array($value) || count($value) < 1) continue;

            if (!isset($smallestCounts[0]) || count($value) <= $smallestCounts[0]) {
                // no queries have been set, or this value is the shortest. Add to beginning of array
                array_unshift($targetKeys, $key);
                array_unshift($smallestCounts, count($value));
            } elseif (!isset($smallestCounts[1]) || count($value) <= $smallestCounts[1]) {
                // value is not the shortest, but is at least as short as the second-shortest. Add to second spot of array
                array_splice($targetKeys, 1, 0, $key);
                array_splice($smallestCounts, 1, 0, count($value));
            }
        }

        $returnQueries = [];
        foreach (array_slice($targetKeys, 0, 2) as $key) {
            $returnQueries[$key] = $query[$key];
        }

        // we need at least two queries to be present. If not, we need to count the full product list to populate filter counts.
        if (count($returnQueries) < 2) return null;

        return $returnQueries;
    }

    /**
     * @param ProductQuery  $query
     * @param ?string       $sortBy optional - default is 'closestMatch'
     */
    private function sortQuery(ProductQuery $query, ?string $sortBy = 'closestMatch'): ProductQuery
    {
        if ($sortBy == 'title') {
            $query->sortByDisplayTitle();
        } elseif ($sortBy == 'productId') {
            $query->orderBy('productId');
        } elseif ($sortBy == 'mostPopular' || !$query->search) {
            $query->sortByOrderFrequency();
        } elseif (!$sortBy || $sortBy == 'closestMatch') {
            $query->orderBy('score');
        }
        // error_log(json_encode($query->orderBy));

        return $query;
    }

    /**
     * Convert a 2-col table field (rows with keys "col1", "col2") to an object of key-value pairs
     * @param   array   $table  should contain two columns (any more will be ignored), and col1 must be unique
     */
    private function convertTableToObject(array $table): object
    {
        $obj = (object)[];

        foreach ($table as $row) {
            $key = str_replace("_", " ", $row['col1']);
            $val = $row['col2'];

            if (isset($obj->{$key})) {
                error_log("ProductsService->convertTableToObject: table has duplicate row key: $key");
                // throw new \Exception("ProductsService->convertTableToObject: table has duplicate row key: $key");
            }
            $obj->{$key} = $val;
        }

        return $obj;
    }

    /**
     * Look for a number, with optional prefix of ".", "mc", or ".mc" - returns the matching number
     * @param   string          $query
     * @return  string|null
     */
    private function parseProductIdSearch(string $query): ?string
    {
        $trimmed = trim($query);

        // Canonical MC prefix (same as Algolia McQueryNormalizer)
        if (preg_match('/^m\s*c[\s#.:\-]*(?:no\.?\s*)?(\d+)(?:[a-z].*)?$/i', $trimmed, $matches)) {
            return $matches[1];
        }

        // Legacy Craft: optional leading "." and/or "mc", then digits
        $pattern = "/^\.?(?:mc)?\s*(\d+)$/i";
        preg_match($pattern, $trimmed, $matches);

        return $matches[1] ?? null;
    }

    private function sanitizeQuery(string &$query = "")
    {
        if (!$query) return;

        if ($productId = $this->parseProductIdSearch($query)) {
            $query = $productId;
            return;
        }

        // replace # by # with # x #
        $pattern = "/(\d+)\s*by\s*(\d+)/i";
        $query = preg_replace($pattern, "$1 x $2", $query);


        // find dimensions pattern ex: 2" x 4, force spaces and remove "
        // digits(") spaces x spaces digits("), optional additional x and digits(") group
        $pattern = "/(\d[\d\-\/]*)\"?\s*x\s*(\d[\d\-\/]*)\"?(?:\s*x\s*(\d[\d\-\/]*)\"?|x)?/i";
        preg_match_all($pattern, $query, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            // remove spaces and quotes
            $replacement = str_replace(['"', ' '], "", $match[0]);

            $query = str_replace($match[0], $replacement, $query);

            // search size spec not always working here. Need to know which dimension to filter by
            // $query .= ' ' . $match[1] . '"'; //this will trigger a search size spec filter
        }


        // replace spaces in joined numbers by a dash mark
        // after word boundary, NOT a dash, only 1 or 2 numbers before space
        $query = preg_replace("/\b(?<!\-)([\d]{1,2})\s(\d\/\d)/", "$1-$2", $query);
    }
}
