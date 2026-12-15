<?php
namespace modules\customapi;

use Craft;
use craft\db\Query;
use craft\elements\Category;
use craft\elements\db\EntryQuery;
use craft\elements\Entry;
use craft\elements\User;
use craft\events\CancelableEvent;
use craft\events\IndexKeywordsEvent;
use craft\events\ModelEvent;
use craft\events\MoveElementEvent;
use craft\events\RegisterElementTableAttributesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\DefineAttributeHtmlEvent;
use craft\services\Search;
use craft\services\Structures;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use modules\customapi\elements\db\ProductQuery;
use modules\customapi\elements\Product;
use modules\customapi\services\CategoryService;
use modules\customapi\services\ProductsService;
use modules\customapi\services\LocationsService;
use modules\customapi\services\ProductCategoryService;
use modules\customapi\services\ProductGroupsService;
use modules\customapi\services\ProductSpecificationIndexService;
use modules\customeraccounts\elements\ProductGroup;
use yii\base\Event;
use yii\base\Module;

/**
 * Custom module class.
 *
 * This class will be available throughout the system via:
 * `Craft::$app->getModule('custom-api')`.
 *
 * You can change its module ID ("custom-api") to something else from
 * config/app.php.
 *
 * If you want the module to get loaded on every request, uncomment this line
 * in config/app.php:
 *
 *     'bootstrap' => ['custom-api']
 * 
 * @property    ProductsService                     $products
 * @property    ProductSpecificationIndexService    $prodSpecs
 */
class CustomApiModule extends Module
{

    // Public Methods
    // =========================================================================

    public function init(): void
    {
        // Call the `Module::init()` method, which will do its own initializations
        parent::init();
        
        // Define a custom alias using the module ID
        Craft::setAlias('@custom-api', __DIR__);

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'modules\\customapi\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\customapi\\controllers';
        }


        // Your custom code will go here

        $this->_updateCategoryIndexTable();
        $this->_watchCategoryMovement();
        $this->_updateProductSearchableKeywords();


        // Register new endpoints
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES,
            function(RegisterUrlRulesEvent $event) {
                $event->rules = array_merge($event->rules, [
                    'GET api/products' => 'custom-api/products/index',
                    'GET api/product/mc/<productId:\d+>' => 'custom-api/products/product-by-mc',
                    'GET api/product-details/<itemId:\d+>' => 'custom-api/products/user-product-details',
                    'GET api/product-groups' => 'custom-api/product-groups/index',
                    'POST api/product-groups/new' => 'custom-api/product-groups/create',
                    'GET api/product-groups/<groupId:\d+>' => 'custom-api/product-groups/show',
                    'POST api/product-groups/<groupId:\d+>/add' => 'custom-api/product-groups/add',
                    'POST api/product-groups/<groupId:\d+>/add-multiple' => 'custom-api/product-groups/add-multiple',
                    'POST api/product-groups/<groupId:\d+>/remove' => 'custom-api/product-groups/remove',
                    'PUT api/product-groups/<groupId:\d+>/update' => 'custom-api/product-groups/update',
                    'POST api/product-groups/<groupId:\d+>/export' => 'custom-api/product-groups/export',
                    'DELETE api/product-groups/<groupId:\d+>' => 'custom-api/product-groups/destroy',
                    'GET api/filters' => 'custom-api/products/filter-options',
                    'GET api/search' => 'custom-api/products/search',
                    'POST api/search-log' => 'custom-api/products/search-log',
                    'GET api/recommendations' => 'custom-api/products/recommendations',
                    'GET api/locations' => 'custom-api/locations/index',
                    'POST api/auth/login' => 'custom-api/auth/login',
                    'POST api/auth/logout' => 'custom-api/auth/logout',
                    'PUT api/user-account' => 'custom-api/user/update',
               ]);
            }
        );
        
        // Load Services
        $this->setComponents([
            'products' => ProductsService::class,
            'productGroups' => ProductGroupsService::class,
            'prodSpecs' => ProductSpecificationIndexService::class,
            'locations' => LocationsService::class,
        ]);

        // extend twig with products service
        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            function(Event $e) {
                /** @var CraftVariable $variable */
                $variable = $e->sender;

                // Attach a service:
                $variable->set('products', ProductsService::class);
                $variable->set('productCategories', ProductCategoryService::class);
                $variable->set('productGroups', ProductGroupsService::class);
                $variable->set('storeLocations', LocationsService::class);
            }
        );


        // Event - User Deleted (transfer product group ownership)
        Event::on(User::class, User::EVENT_BEFORE_DELETE, function(ModelEvent $event) {

            $user = $event->sender;
            $acct = $user->customerAccount->one();

            if (!$acct) return;

            $superUser = $acct->superUser->one();

            $groups = ProductGroup::find()
                ->ownerId($user->id)
                ->accountId($acct->eclipse_id)
                ->all();

            foreach($groups as $group) {
                if ($group->private) {
                    Craft::$app->elements->deleteElement($group);
                } elseif ($superUser) {
                    $group->ownerId = $superUser->id;
                    Craft::$app->elements->saveElement($group);
                }

                // any untouched group should automatically cascade and set the user ID to null once deleted
            }
                
        });


        // update product specification index on every save
        Event::on(
            Entry::class,
            Entry::EVENT_AFTER_SAVE,
            function(ModelEvent $event) {
                $entry = $event->sender;

                // --------------- GUARDS --------------- //
                if (
                    !Product::isProduct($entry) //only allow for products
                    || $entry->getIsRevision() // skip if entry is revision
                    || $entry->getIsDraft() // skip if entry is draft
                    || $entry->hasErrors()
                ) return;
                // -------------------------------------- //

                // update product specs index
                CustomApiModule::getInstance()->prodSpecs->updateIndexForProduct($entry);

            }
        );


        // Product query hook for indexed searching of productId field
        Event::on(
            EntryQuery::class,
            EntryQuery::EVENT_BEFORE_PREPARE,
            function(CancelableEvent $event) {
                $query = $event->sender;
                // if ($query->productId === null) return;

                // check whether we're querying the products 
                if ($query->sectionId && !is_array($query->sectionId) && $query->sectionId != Product::getProductSection()?->id) {
                    return;
                }

                /** @var \craft\behaviors\CustomFieldBehavior $fieldBehavior */
                $fieldBehavior = $query->getBehavior('customFields');
                $productIdParam = $fieldBehavior->productId ?? null;


                $productIds = $this->normalizeProductIdParam($productIdParam);
                if (empty($productIds)) {
                    return;
                }

                $valueSql = ProductQuery::getProductIdValueSql();
                if (!$valueSql) return;

                // Direct index seek: CAST(...) = :val against idx_es_productId_*
                // Returns a handful of elementIds in ~1ms instead of the joined subquery's 7–10s.

                $whereClause = count($productIds) === 1
                    ? "$valueSql = {$productIds[0]}"
                    : "$valueSql IN (" . implode(', ', $productIds) . ")";

                $ids = (new Query())
                    ->select('elementId')
                    ->from('{{%elements_sites}}')
                    ->where($whereClause)
                    ->column();

                $existingId = $query->id;
                if (!empty($existingId)) {
                    $ids = array_values(
                        array_intersect($ids, (array) $existingId)
                    );
                }
                if (empty($ids)) $ids = -1;

                $event->sender->id( $ids );

                // Prevent _applyCustomFieldParams() from adding the CAST WHERE clause
                $event->sender->productId(null);
            }
        );

    }

    public function getName() { return 'Custom API'; }
    public function getVersion() { return '1.0.0'; }
    public function getDeveloper() { return 'Trevor - EdenCreative'; }
    public function getDeveloperUrl() { return 'https://edencreative.co'; }

    /**
     * @return int[]
     */
    private function normalizeProductIdParam(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_array($value)) {
            $parts = $value;
        } elseif (is_scalar($value)) {
            $parts = preg_split('/\s*,\s*/', (string)$value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } else {
            return [];
        }

        $ids = [];
        foreach ($parts as $part) {
            if (is_int($part) || (is_string($part) && preg_match('/^\d+$/', $part))) {
                $ids[] = (int)$part;
            }
        }

        return array_values(array_unique($ids));
    }


    private function _updateCategoryIndexTable() {

        // Show number of included products in category index view
        Event::on(
            Category::class,
            Category::EVENT_REGISTER_TABLE_ATTRIBUTES,
            function(RegisterElementTableAttributesEvent $event) {
                $event->tableAttributes['productCount'] = [
                    'label' => 'Product Count'
                ];
            }
        );

        Event::on(
            Category::class,
            Category::EVENT_DEFINE_ATTRIBUTE_HTML,
            function(DefineAttributeHtmlEvent $event) {
                if ($event->attribute !== 'productCount') return;

                // $productTypeField = Craft::$app->fields->getFieldByHandle('productType');
                // if (!$productTypeField?->id) return;

                $category = $event->sender;

                $productCount = Product::find()
                    ->productType($category)
                    ->count();

                // // Subquery to select the maximum sortOrder for each productType fieldId
                // $subquery = (new Query())
                //     ->select('sourceId, MAX(sortOrder)')
                //     ->from('{{%relations}}')
                //     ->where(['targetId' => $category->id])
                //     ->andWhere(['fieldId' => $productTypeField->id])
                //     ->groupBy('sourceId');


                // $productCount = Product::find()
                //     ->innerJoin('{{%relations}} relations', [
                //         'and',
                //         '[[entries.id]] = [[relations.targetId]]',
                //         // ['relations.fieldId' => $productTypeField->id],
                //         ['relations.targetId' => $category->id],
                //         ['relations.sortOrder' => $subquery],
                //     ])
                //     ->count();
                $event->html = "<span>$productCount</span>";
            }
        );


    }

    private function _watchCategoryMovement() {
        

        function afterMoveCategory(MoveElementEvent $event) {
            if (!$event->element) {
                error_log("moved element not found");
                return;
            }

            // only process categories in "productType" group
            if ( !($event->element instanceof Category) ) return;
            if ( 'productType' != $event->element->group?->handle ) return;

            $cs = new CategoryService();
            $cs->updateRelatedProducts($event->element, true);
        }

        // Fix related products when moving categories
        Event::on(
            Structures::class,
            Structures::EVENT_AFTER_UPDATE_ELEMENT,
            function (MoveElementEvent $event) {
                afterMoveCategory($event);
                error_log("Was Move");

            }
        );
        Event::on(
            Structures::class,
            Structures::EVENT_AFTER_INSERT_ELEMENT,
            function (MoveElementEvent $event) {
                afterMoveCategory($event);
                error_log("Was Insert");
            }
        );
    }


    private function _updateProductSearchableKeywords() {

        $keywordHandles = ['titleOverride', 'keywords', 'productType'];
        
        // update searchable fields for keywords
        Event::on(
            Entry::class,
            Entry::EVENT_BEFORE_SAVE,
            function(ModelEvent $event) use ($keywordHandles) {
                $entry = $event->sender;

                // --------------- GUARDS --------------- //
                if (
                    !Product::isProduct($entry) //only allow for products
                    || $entry->getIsRevision() // skip if entry is revision
                    || $entry->getIsDraft() // skip if entry is draft
                    || $entry->hasErrors()
                ) return;
                // -------------------------------------- //


                // update searchable fields
                CustomApiModule::getInstance()->products->updateProductSearchFields($entry, $keywordHandles);
            }
        );

        Event::on(
            Search::class,
            Search::EVENT_BEFORE_INDEX_KEYWORDS,
            function(IndexKeywordsEvent $event) use ($keywordHandles) {

                
                // --------------- GUARDS --------------- //
                if ( !Product::isProduct($event->element) ) return; //only products
                if ( !$event->fieldId ) return; //only custom fields

                $keywordFieldIds = array_map(
                    fn($handle) => Craft::$app->fields->getFieldByHandle($handle)?->id,
                    $keywordHandles
                );
                if ( !in_array( $event->fieldId, $keywordFieldIds ) ) return; //only custom fields in defined list of handles

                // -------------------------------------- //

                // invalidate fields we have already combined
                $event->isValid = false;

            }

        );

        // EVENT_BEFORE_INDEX_KEYWORDS
    }
}