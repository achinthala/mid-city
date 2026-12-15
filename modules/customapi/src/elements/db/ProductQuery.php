<?php
    namespace modules\customapi\elements\db;

    use Craft;
    use craft\base\Field;
    use craft\db\Query;
    use craft\db\QueryAbortedException;
    use craft\elements\db\EntryQuery;
    use craft\helpers\Db;
    use modules\customapi\elements\Product;
    use modules\customapi\services\ProductSpecificationIndexService;
    use modules\customapi\services\SearchService;
    use modules\midcitycommerce\db\Table;
    use modules\midcitycommerce\elements\ProductPermissionTag;
    use modules\midcitycommerce\helpers\BuyLineHelper;
    use modules\midcitycommerce\helpers\UserHelper;
    use Wamania\Snowball\StemmerFactory;
    use yii\db\Expression;

    /**
     * @inheritdoc
     * @method Product|array|null one($db = null)
     */
    class ProductQuery extends EntryQuery {

        /**
         * @var array Specification table searches
         */
        public array $specificationQueries = [];


        /**
         * @var ?array Product permission tags provided by user
         */
        public $userPermissionTags;

        /**
         * @var bool
         */
        public $_filterRestrictedAccess = false;

        /**
         * @var bool Whether to add a subquery to sort by display title
         */
        private $_sortByDisplayTitle = false;


        /**
         * @var bool Whether to add a subquery to sort by order frequency
         */
        private $_sortByOrderFrequency = false;

        /**
         * @var array  store the score order as a way to pass between ID queries
         */
        private $_scoreOrder;


        /**
         * @var string store the original search and look for title matches
         */
        private $_originalSearch;

        /**
         * @var Field title override field
         */
        private $_titleOverrideField;

        /**
         * @var Field buy line ID field
         */
        private $_buyLineIdField;


        /**
         * @var SearchService
         */
        protected $searchService;


        // /**
        //  * @var array
        //  */
        // private $dimensionQuery = [];


        /**
         * @inheritdoc
         */
        public function __construct($elementType, array $config = [])
        {
            parent::__construct($elementType, $config);

            $this->section('products');

            $this->searchService = new SearchService();
        }



        /**
         * @inheritdoc
         * @throws QueryAbortedException if it can be determined that there won’t be any results
         */
        public function prepare($builder): Query
        {
            $titleOverrideField = $this->getTitleOverrideField();

            if ($this->_sortByOrderFrequency) {
                // move limit and offset to main query
                $limit = $this->limit;
                $offset = $this->offset;
                $this->limit = null;
                $this->offset = null;

            } elseif ($this->_sortByDisplayTitle) {

                // conditional query sorting - by title override then by title
                $titleOverrideSql = $titleOverrideField?->getValueSql();
                $this->orderBy(new Expression("CASE WHEN $titleOverrideSql IS NOT NULL THEN $titleOverrideSql ELSE [[elements_sites.title]] END ASC"));
                
            } elseif (isset($this->orderBy['score'])) {
                
            }

            // run parent function
            $query = parent::prepare($builder);

            if ($this->_scoreOrder && !empty($this->_scoreOrder['score'])) {
                $this->query->orderBy = $this->_scoreOrder;
                $this->subQuery->orderBy = $this->_scoreOrder;
            } else {
                // Capture the current order for potential reuse via applySearchScoreOrder
                $this->_scoreOrder = $this->query->orderBy;
            }


            if ($this->_sortByOrderFrequency) {
                $timestamp = date('Y-m-d H:i:s', strtotime("-3 months"));

                $this->subQuery
                    ->addSelect('COUNT(o.id) AS orderCount')
                    ->leftJoin(Table::LINEITEMS . " as li", "li.itemId = entries.id")
                    ->leftJoin(Table::ORDERS . " as o", "o.id = li.orderId AND o.orderDate >= '$timestamp'")
                    ->groupBy('entries.id');

                $query
                    ->orderBy('orderCount DESC')
                    // apply limit and offset to main query
                    ->limit($limit)
                    ->offset($offset);
            }

            // --- specifications table --- //
            if (count($this->specificationQueries)) {
                $this->applySpecificationsToQuery();
            }

            // --- buy line restriction -- //
            if ($this->_filterRestrictedAccess) {
                $this->applyBuyLineRestriction();
            }

            // --- product permissions --- //
            $this->applyUserPermissionTagFilter();

            // return query
            return $query;
        }


        /**
         * Search without changing the provided search params
         * @uses $search
         * @return static
         */
        public function explicitSearch($value): static {
            parent::search($value);
            $this->_originalSearch = null;
            return $this;
        }


        /**
         * @inheritdoc
         * Product Custom Search Filter - check for size attributes and search for those specific properties
         * @uses $search
         * @return static
         */
        public function search($value): static
        {
            if (!$value) {
                return $this->explicitSearch($value);
            }

            $original = $value;

            // parent method handles setting $this->search
            // $this->search = $value;
            parent::search($value);

            // $this->dimensionQuery = [];

            // ================================= //
            // ====== SEARCH SIZE PARSING ====== //
            // ================================= //

            // ** All of the following logic should mimic the search size parsing done here:
            //      ProductSpecificationIndexService::updateIndexForProduct()

            $value = preg_replace("/(?<=[\d+\s*])inch/", "\"", strtolower($value)); //standardize 'inch' vs '"'
            $value = preg_replace("/(?<=[\d+\s*])in\b/", "\"", strtolower($value)); //standardize 'in' with space following or at end of text
            $value = preg_replace("/(?<=[\d+\s*])(?:foot|ft|feet)/", "'", strtolower($value)); //standardize 'inch' vs '"'

            // preg_match("/\b[\d|\/|\-|\.|\s]*\d+\s*[\"\']/", $value, $matches); //find length measurements
            // 1) Word boundary (\b)
            // 2) Optional non-capturing group (for finding preceeding numbers with space, like 2 1/2", but not 100-404 1/2")
            //      a) lookbehind - cannot come right after a dash
            //      b) any number of digits, followed by a space
            // 3) Any combination of numbers, forward slash, dash, or dot: 0 or more
            // 4) One or more number
            // 5) Zero or more spaces
            // 6) end in a " or '
            preg_match("/\b(?:(?<!\-)[\d]{1,2}\s)?[\d|\/|\-|\.]*\d+\s*[\"\']/", $value, $matches); //find length measurements

            // Still a chance we could pull something like -2". Pull the dash out on each match.


            if (count($matches)) {
                foreach($matches as $str) {
                    
                    // remove match from search string
                    $value = str_replace($str, " ", $value);

                    // remove dash at beginning of search string, if present
                    if (str_starts_with( $str, "-" )) substr($str, 1, strlen($str) - 1);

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
                    $str = preg_replace("/\s*\'/", "'", $str);
                    $str = trim($str);

                    $sizeValues = [$str];

                    // support for ft/in conversion
                    if (str_contains($str, "'")) {
                        $sizeValues = [$str, ((float)$str * 12) . '"'];
                    } elseif (str_contains($str, '"') && (float)$str / 12 == 0 ) {
                        $sizeValues[] = ((float)$str / 12) . "'";
                    }

                    // set specification search
                    error_log('search size specs:');
                    error_log(json_encode($sizeValues));
                    $this->specification("_search_size", $sizeValues);
                    // $this->dimensionQuery[] = $str;
                }

                // remove lingering space at beginning of string
                $value = preg_replace("/^\s/", "", $value);

                // set updated search value
                $this->search = $value;
            } else {
                $value = $original;
            }

            $pattern = "/(?<=\s|^)#\d+\b/";
            preg_match_all($pattern, $value, $matches);
            foreach ($matches as $match) {
                if (empty($match[0])) continue;
                
                $value = str_replace($match[0], "", $value);
                $this->specification("_search_size", [$match[0]]);
            }

            $this->search = $value;

            // $finalSearch = $value;
            $finalSearch = $this->applyStemming($value);
            $finalSearch = $this->replaceTerms($finalSearch);

            // make sure OR is uppercase to be used correctly
            $finalSearch = str_replace(' or ', ' OR ', $finalSearch);

            error_log($finalSearch);
            
            parent::search($finalSearch);

            if ($finalSearch != $original) {
                $this->_originalSearch = $original;
            }

            return $this;
        }


        /**
         * @inheritdoc
         * @return Product|array|null
         */
        public function one($db = null): mixed
        {
            return parent::one($db);
        }

        public function getSearchIds($db = null) {

            try {
                if (!$this->search) return $this->ids($db);

                // Clone and force score ordering
                $clone = clone $this;
                $clone->orderBy('score');
                $ids = $clone->ids($db);

                // format for orderBy property
                $idList = implode(',', $ids);
                $expression = new Expression("FIELD([[elements.id]], $idList)");

                // Store the order as a fixed order to be reapplied later
                $this->_scoreOrder = ['score' => $expression];

                return $ids;

            } catch (\Exception $e) {
                error_log($e->getMessage());
                return [];
            }
        }

        /**
         * Get the private scoreOrder variable, containing an SQL query for the search result score sorting. Use this to pass between queries and apply without re-searching results
         */
        public function getScoreOrder(): ?array {
            return $this->_scoreOrder ?? null;
        }


        //======= Custom Methods =======//

        // REMOVED for Craft 5 - was no longer being used anyway
        // private function getSpecificationsHandle(): String {
        //     $specificationsField = Craft::$app->fields->getFieldByHandle('specifications');
        //     $fieldHandle = ElementHelper::fieldColumnFromField($specificationsField);

        //     return $fieldHandle;
        // }

        /**
         * Add a specification query. Empty arrays will look for a product that does not have the named attribute
         * @param   string  $name
         * @param   array   $values
         * @return  self
         */
        public function specification(string $name, array $values = []): self {
            // if (!count($values)) return $this;
            // empty array will translate to a NULL query

            if ($name == 'or') {
                // initiate recursive method
                $currentQueries = $this->specificationQueries;
                $this->specificationQueries = [];
                foreach($values as $name => $innerValues) {
                    $this->specification($name, $innerValues);
                }
                $this->specificationQueries = array_merge($currentQueries, [$this->specificationQueries]);

                return $this;
            }

            if ( !ProductSpecificationIndexService::keyIsPlural($name) ) {
                // query params will have had spaces replaced with underscores. Reverse this change for the db query
                $name = str_replace('_', ' ', $name);
            }

            $this->specificationQueries[] = [
                "key" => $name,
                "values" => $values
            ];

            return $this;
        }

        /**
         * Apply all specifications from a query array. Skips empty lists
         * @param   array   $query
         * @param   bool    $matchAny   Search for a product that matches ANY of these queries. Defaults to false.
         */
        public function specificationsFromQuery(array $query, bool $matchAny = false): self {
            
            foreach($query as $key => $values) {
                if ($values) {
                    $this->specification($key, $values);
                }
            }

            return $this;
        }

        /**
         * Whether to filter products by the current user's product access restrictions
         * @param   bool    $value
         */
        public function filterRestrictedAccess(bool $value = true): self {
            $this->_filterRestrictedAccess = $value;

            return $this;
        }

        /**
         * @param ?array $permissionTags provide an array of permission tag IDs, or null to use the current user's permission tags (if no current user, permission tags will not be used as a filter)
         */
        public function userPermissions(?array $permissionTags = null): self {

            if (!$permissionTags) {
                $userSession = Craft::$app->getUser();
                $authUser = $userSession->getIdentity();
                // $authUser = Craft::$app->user;
                if (!$authUser) return $this;

                $this->userPermissionTags = $authUser->customerAccount->one()?->permissionTags->ids();
                return $this;
            }

            if (!$this->userPermissionTags) $this->userPermissionTags = [];

            $this->userPermissionTags = array_merge($this->userPermissionTags, $permissionTags);

            return $this;
        }

        public function ignorePermissionTags(): self {
            $this->userPermissionTags = null;
            return $this;
        }

        public function sortByDisplayTitle(): self {
            $this->_sortByOrderFrequency = false;
            $this->_sortByDisplayTitle = true;
            return $this;
        }

        public function sortByOrderFrequency(): self {
            $this->_sortByDisplayTitle = false;
            $this->_sortByOrderFrequency = true;
            return $this;
        }

        /**
         * Reapply a processed sorting query. Use for hard-coding the search score sorting
         * @param   array|null  $customOrder
         */
        public function applySearchScoreOrder(?array $customOrder):self  {
            $this->_scoreOrder = $customOrder;
            return $this;
        }



        // ========= PRIVATE METHODS =========== //

        private function applySpecificationsToQuery() {

            $specSubQuery = ['and'];

            foreach ($this->specificationQueries as $index => $specQuery) {

                $queryKey = "psi_$index";

                if (array_is_list($specQuery)) {
                    // this is an OR condition with multiple specs

                    // Join the spec index table
                    $this->subQuery->leftJoin(Table::SPEC_SEARCH_INDEX . " as $queryKey", "$queryKey.elementId = entries.id");
                    
                    $params = ['or'];
                    foreach($specQuery as $orSpecQuery) {

                        if (ProductSpecificationIndexService::keyIsPlural($orSpecQuery['key'])) {
                            $keyCondition = ['like', "$queryKey.attribute", $orSpecQuery['key']];
                        } else {
                            $keyCondition = ["$queryKey.attribute" => $orSpecQuery['key']];
                        }

                        $params[] = [
                            'and',
                            $keyCondition,
                            ['in', "$queryKey.value", $orSpecQuery['values']]
                        ];
                    }

                    $specSubQuery[] = $params;

                } else {

                    // direct spec query
                    $key = $specQuery['key'];
                    $values = $specQuery['values'];
                    if (ProductSpecificationIndexService::keyIsPlural($key)) {
                        $keyCondition = ['like', "$queryKey.attribute", $key];
                    } else {
                        $keyCondition = ["$queryKey.attribute" => $key];
                    }

                    // Join the spec index table
                    $this->subQuery->leftJoin(Table::SPEC_SEARCH_INDEX . " as $queryKey", [
                        'and',
                        "$queryKey.elementId = entries.id",
                        $keyCondition
                    ]);
                    

                    if (count($values) && $values[0] == ":notempty:") {
                        // don't need to add anything - already matching by an existing attribute
                        $specSubQuery[] = Db::parseParam("$queryKey.value", '0', '>');

                    } elseif (count($values)) {
                        $specSubQuery[] = $keyCondition;
                        $specSubQuery[] = ['in', "$queryKey.value", $values];

                    } else {
                        $specSubQuery[] = ["$queryKey.elementId" => null];

                    }
                }
                
            }


            if ($this->_originalSearch && strlen($this->_originalSearch) > 8) {

                $caseSql = new Expression("
                    CASE 
                        WHEN elements_sites.title LIKE '%  %' THEN REPLACE(elements_sites.title, '  ', ' ')
                        ELSE elements_sites.title
                    END
                ");
                
                $searchQueryText = "%" . ($this->_originalSearch ?? $this->search) . "%";

                $titleOverrideField = $this->getTitleOverrideField();

                $specSubQuery = [
                    'or',
                    ['like', $caseSql, $searchQueryText, false],
                    ['like', new Expression($titleOverrideField->getValueSql()), $this->_originalSearch ?? $this->search],
                    $specSubQuery
                ];
            }

            $this->subQuery
                ->andWhere($specSubQuery)
                ->groupBy('entries.id');
        }


        // apply user permissions subquery
        private function applyUserPermissionTagFilter() {
            if (isset($this->userPermissionTags)) {
                $permissionTagsField = Craft::$app->fields->getFieldByHandle('permissionTags');

                $allTags = ProductPermissionTag::find()->ids();
                $restrictedTags = array_diff($allTags, $this->userPermissionTags);

                $tagArray = join(',', $restrictedTags);

                $this->subQuery
                    ->leftJoin('relations', "
                        relations.sourceId = elements.id
                        and relations.fieldId = $permissionTagsField->id
                        and relations.targetId IN ($tagArray)
                    ")
                    ->andWhere([
                        'relations.id' => null
                    ]);
            }
        }

        // apply buy line ID restriction
        private function applyBuyLineRestriction() {

            $currentAccount = UserHelper::currentAccount();
            if (!$currentAccount?->restrictProductAccess) return;

            $buyLineColumn = $this->getBuyLineIdColumn();

            $buyLineAccess = $currentAccount->buyLineAccess;
            $buyLines = BuyLineHelper::getAllBuyLines($buyLineAccess['groups'], $buyLineAccess['buyLines']);

            if ($buyLineAccess['listIsRestrictive']) {
                // Allow everything EXCEPT matching buy lines
                $this->subQuery
                    ->andWhere([
                        'OR',
                        $buyLineColumn->getValueSql() . " IS NULL",
                        ["NOT IN", $buyLineColumn->getValueSql(), $buyLines]
                    ]);

            } else {
                // ONLY allow matching buy lines
                $this->subQuery
                    ->andWhere(["IN", $buyLineColumn->getValueSql(), $buyLines]);

            }

        }


        /**
         * Apply stemming to search query words
         * @param   ?string  $search
         * @return  string
         */
        private function applyStemming(?string $search): ?string {
            if (!$search) return $search;

            $stemmer = StemmerFactory::create('en');
            $words = explode(" ", $search);
            $result = join(" ", array_map(function($word) use ($stemmer) {
                $word = strtolower($word);
                // if (str_ends_with( $word, 'y' )) return $word;
                if (str_ends_with( $word, 'y' )) return "$word OR " . $stemmer->stem($word);
                return $stemmer->stem($word);
            }, $words));

            return $result;
        }


        /**
         * Run search query through a dictionary of term replacements
         * @param   ?string  $search
         * @return  string
         */
        private function replaceTerms(?string $search): ?string {
            if (!$search) return $search;

            return $this->searchService->replaceTerms($search);
        }


        // alternative get method
        // public function getFilterCounts(): array {

        //     // strip out any properties not needed to get counts
        //     $this->_sortByDisplayTitle = false;
        //     $this->_sortByOrderFrequency = false;

        //     $builder = Craft::$app->getDb()->getQueryBuilder();
        //     $query = $this->prepare($builder);


        //     $this->subQuery
        //         ->addSelect(['COUNT(entries.id) AS productCount', 'psi.attribute AS spek_key', 'psi.value AS spec_value'])
        //         ->innerJoin("{{%mc_product_specification_index}}" . " as psi", "psi.elementId = entries.id")
        //         ->groupBy('psi.attribute, psi.value');

        //     $query
        //         ->orderBy('spec_key ASC, spec_value');

        //     $this->query = $query;


        //         error_log("command:");
        //         error_log($this->createCommand()->getSQL());
        //     // $rows = $this->createCommand()->queryAll();


        //     return [
        //         // 'query' => $rows
        //     ];
        // }

        private function getTitleOverrideField(): ?Field {
            if (!$this->_titleOverrideField) {
                // get field layout for products
                $productSection = Product::getProductSection();
                $fieldLayout = $productSection?->entryTypes[0]?->getFieldLayout();
                $this->_titleOverrideField = $fieldLayout->getFieldByHandle('titleOverride');
            }

            return $this->_titleOverrideField;
        }

        private function getBuyLineIdColumn(): Field {
            if (!$this->_buyLineIdField) {
                // get field layout for products
                $productSection = Product::getProductSection();
                $fieldLayout = $productSection?->entryTypes[0]?->getFieldLayout();
                // get database column name for buy line ID
                $this->_buyLineIdField = $fieldLayout->getFieldByHandle('buyLineId');
            }


            return $this->_buyLineIdField;
        }


        public static function getProductIdValueSql(): ?string
        {

            // get entry type by handle 'products'
            $productSection = Product::getProductSection();
            $productEntryType = $productSection->entryTypes[0] ?? null;

            // get 'productId' custom field for that type
            $productIdField = $productEntryType?->getFieldLayout()?->getFieldByHandle('productId');
            if (!$productIdField) return null;

            $uid = $productIdField->layoutElement?->uid;
            if (!$uid) return null;
            
            return $productIdField->getValueSql();
        }
    }
