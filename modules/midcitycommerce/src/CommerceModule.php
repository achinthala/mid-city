<?php

namespace modules\midcitycommerce;

use Craft;
use craft\elements\Entry;
use craft\elements\User;
use craft\events\DefineHtmlEvent;
use craft\events\ModelEvent;
use yii\base\Module;
use yii\base\Event;
use craft\web\View;
use craft\web\UrlManager;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\feedme\events\RegisterFeedMeElementsEvent;
use craft\feedme\services\Elements as FeedmeElements;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\twig\variables\Cp;
use craft\web\twig\variables\CraftVariable;


use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterElementActionsEvent;
use craft\events\SearchEvent;
use craft\events\TemplateEvent;
use craft\feedme\events\RegisterFeedMeFieldsEvent;
use craft\feedme\services\Fields as FeedMeFields;
use craft\controllers\UsersController;
use craft\events\RegisterElementExportersEvent;
use craft\events\UserEvent;
use craft\events\UserPermissionsEvent;
use craft\helpers\App;
use craft\log\MonologTarget;
use craft\services\Elements;
use craft\services\Search;
use craft\web\Application;
use DOMDocument;
use modules\midcitycommerce\elements\Order;
use modules\customapi\elements\Product;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\actions\AssignProductCategory;
use modules\midcitycommerce\elements\BuyLineGroup;
use modules\midcitycommerce\elements\FeedmeOrder;
use modules\midcitycommerce\elements\NewUser;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\elements\ShipVia;
use modules\midcitycommerce\exporters\ProductCustomExport;
use modules\midcitycommerce\fields\BuyLineSelector;
use modules\midcitycommerce\fields\feedme\ShipVias as ShipViasFeedmeField;
use modules\midcitycommerce\fields\feedme\OrderStatuses as OrderStatusesFeedmeField;
use modules\midcitycommerce\fields\feedme\ProductPermissionTags as ProductPermissionTagsFeedmeField;
use modules\midcitycommerce\fields\OrderStatuses;
use modules\midcitycommerce\fields\ProductPermissionTags;
use modules\midcitycommerce\fields\ShipVias;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\services\FeedmeService;
use modules\midcitycommerce\services\LineItemService;
use modules\midcitycommerce\services\OrderGenerationService;
use modules\midcitycommerce\services\OrderService;
use modules\midcitycommerce\services\OrderStatusConfigService;
use modules\midcitycommerce\services\ProductPermissionTagService;
use modules\midcitycommerce\services\ShipViaConfigService;
use modules\midcitycommerce\services\SuppliSsoSyncService;
use modules\midcitycommerce\services\TwigService;
use Monolog\Formatter\LineFormatter;
use Psr\Log\LogLevel;
use yii\log\Logger;
use yii\web\Response;


/**
 * Custom module class.
 *
 * This class will be available throughout the system via:
 * `Craft::$app->getModule('commerce')`.
 *
 * You can change its module ID ("commerce") to something else from
 * config/app.php.
 *
 * If you want the module to get loaded on every request, uncomment this line
 * in config/app.php:
 *
 *     'bootstrap' => ['commerce']
 */

class CommerceModule extends Module
{

    const LOGFILE = 'mid-city';
    const LOGFILE_EXTENSIONS = ['search', 'error', 'endpoints', 'cp-search', 'suppli-sso'];

    /**
     * Stack of in-flight CP search timers, keyed LIFO so nested/parallel
     * Search::searchElements() calls (e.g. relational field searches) don't clobber each other.
     * @var array<int, array>
     */
    private array $_searchTimers = [];

    // static methods

    /**
     * Log to custom log file
     * @param   string  $message
     * @param   ?string $extension  [optional] - logfile extension (options = "search");
     */
    public static function log(string $message, ?string $extension = null)
    {

        $filename = self::LOGFILE;
        if ($extension && in_array($extension, self::LOGFILE_EXTENSIONS)) {
            $filename .= "-$extension";
        }

        // adjustment to search logs - include customer information
        if ($extension == 'search') {
            $customer = UserHelper::authUser();
            $prefix = "@" . ($customer?->username ?? '_anonymous_') . "@";
            $message = $prefix . " " . $message;
        }

        Craft::info($message, $filename);
    }


    // Public Methods
    // =========================================================================

    public function init(): void
    {
        // Call the `Module::init()` method, which will do its own initializations
        parent::init();

        // Define a custom alias using the module ID
        Craft::setAlias('@commerce', __DIR__);


        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'modules\\midcitycommerce\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\midcitycommerce\\controllers';
        }


        // Your custom code will go here

        // Register commerce template root
        Event::on(
            View::class,
            View::EVENT_REGISTER_CP_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event) {
                $event->roots['commerce'] = __DIR__ . '/templates';
            }
        );
        Event::on(
            View::class,
            View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event) {
                $event->roots['commerce'] = __DIR__ . '/templates';
            }
        );

        $this->_loadServices();
        $this->_registerEndpoints();
        $this->_initControlPanel();
        $this->_registerElements();
        $this->_registerPermissions();
        $this->_registerExporters();

        $this->_extendFeedMe();
        $this->_registerSuppliSso();

        // We are sunsetting the AssignProductCategory feature to support multiple product types and auto-updating from keywords 
        // $this->_addProductActions();

        $this->_addCpResources();
        $this->_setCustomLogger();
        $this->_logSearchPerformance();

        $this->_setupProductSidebarFields();
        $this->_syncLineItemProductIds();
        // $this->_setProductRestrictionsFromBuyLine();


        // Don't check isSystemLive until craft has been initialized
        Event::on(
            Application::class,
            Application::EVENT_INIT,
            function () {
                Craft::$app->config->general->isSystemLive = $this->isSystemLive();
            }
        );


        // Redirect plugin tweak

        Event::on(
            Response::class,
            Response::EVENT_BEFORE_SEND,
            function () {
                $response = Craft::$app->getResponse();
                $headers = $response->getHeaders();
                $redirect = $headers->get('Location');
                if (!$redirect || !str_ends_with($redirect, '?')) return;

                // remove trailing '?' and set
                $sanitizedRedirect = substr($redirect, 0, -1);
                $headers->set('Location', $sanitizedRedirect);
            }
        );


        // Custom admin panel CSS
        if (Craft::$app->getRequest()->getIsCpRequest()) {
            Craft::$app->getView()->registerCssFile(
                '/assets/css/admin.css'
            );

            // Set the env as a class on the admin panel body
            Event::on(
                View::class,
                View::EVENT_BEFORE_RENDER_TEMPLATE,
                function (TemplateEvent $e) {
                    /** @var View $view */

                    $env = App::env('CRAFT_ENVIRONMENT');

                    $bodyClass = $e->variables['bodyClass'] ?? "";
                    if ($bodyClass) $bodyClass .= " ";
                    $bodyClass .= "env-$env";

                    $e->variables['bodyClass'] = $bodyClass;
                }
            );
        }
    }

    public function getName()
    {
        return 'Mid City Commerce';
    }
    public function getVersion()
    {
        return '1.0.0';
    }
    public function getDeveloper()
    {
        return 'Trevor - EdenCreative';
    }
    public function getDeveloperUrl()
    {
        return 'https://edencreative.co';
    }



    private function _initControlPanel()
    {

        Event::on(
            Cp::class,
            Cp::EVENT_REGISTER_CP_NAV_ITEMS,
            function (RegisterCpNavItemsEvent $event) {

                /** @var User $currentUser */
                $currentUser = Craft::$app->getUser()->getIdentity();

                $subNav = [];

                if ($currentUser->can('mcc:customer-orders')) {
                    $subNav['orders'] = [
                        'label' => 'Orders',
                        'url' => 'commerce/orders',
                    ];
                }

                if ($currentUser->can('mcc:view-order-statuses')) {
                    $subNav['order-statuses'] = [
                        'label' => 'Order Statuses',
                        'url' => 'commerce/order-statuses',
                    ];
                }

                if ($currentUser->can('mcc:view-product-permission-tags')) {
                    $subNav['product-certifications'] = [
                        'label' => 'Product Certifications',
                        'url' => 'commerce/product-certifications',
                    ];
                }

                if ($currentUser->can('mcc:view-buy-line-groups')) {
                    $subNav['buy-line-groups'] = [
                        'label' => 'Buy Line Groups',
                        'url' => 'commerce/buy-line-groups',
                    ];
                }

                if ($currentUser->can('mcc:view-ship-vias')) {
                    $subNav['ship-vias'] = [
                        'label' => 'Ship Vias',
                        'url' => 'commerce/ship-vias',
                    ];
                }

                if ($currentUser->can('mcc:tools')) {
                    $subNav['tools'] = [
                        'label' => 'Tools',
                        'url' => 'commerce/tools',
                    ];
                }

                // COMMERCE SETTINGS (dev only)
                if (Craft::$app->getConfig()->general->devMode && $currentUser->admin) {
                    $subNav['settings'] = [
                        'label' => 'System Settings',
                        'url' => 'commerce/settings',
                    ];
                }

                if (empty($subNav)) {
                    // nothing in the commerce nav is available - do not add to menu
                    return;
                }

                // NEW COMMERCE MENU
                $commerceMenu = [
                    'label' => 'Commerce',
                    'url' => 'commerce',
                    'icon' => '@commerce/assets/cart.svg',
                    'subnav' => $subNav,
                ];


                // find users or entries key
                $usersKey = null;
                $entriesKey = null;
                foreach ($event->navItems as $x => $navItem) {
                    // place after customer accounts if present, or after users
                    if (
                        $navItem['url'] == 'customer-accounts'
                        || (!$usersKey && $navItem['url'] == 'users')
                    ) {
                        $usersKey = $x;
                    } elseif ($navItem['url'] == 'entries') {
                        $entriesKey = $x;
                    }
                }

                $insertKey = $usersKey ?? $entriesKey ?? count($event->navItems) - 1;

                if ($insertKey) {
                    array_splice($event->navItems, ($insertKey + 1), 0, [$commerceMenu]);
                }
            }
        );


        // CONTROL PANEL: Redirect URL to local templates
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {

                $baseUrl = 'commerce';

                $event->rules = array_merge($event->rules, [
                    "$baseUrl" => ['template' => 'commerce/index'],

                    "$baseUrl/orders" => "commerce/admin/orders/index",
                    "$baseUrl/orders/<orderId:\d+>" => "commerce/admin/orders/single",

                    "$baseUrl/product-certifications" => "commerce/admin/product-certifications/index",
                    "$baseUrl/product-certifications/new" => "commerce/admin/product-certifications/edit",
                    "$baseUrl/product-certifications/<tagId:\d+>" => "commerce/admin/product-certifications/edit",

                    "$baseUrl/buy-line-groups" => "commerce/admin/buy-line-groups/index",
                    "$baseUrl/buy-line-groups/new" => "commerce/admin/buy-line-groups/edit",
                    "$baseUrl/buy-line-groups/<id:\d+>" => "commerce/admin/buy-line-groups/edit",

                    "$baseUrl/ship-vias" => "commerce/admin/ship-vias/index",
                    "$baseUrl/ship-vias/new" => "commerce/admin/ship-vias/edit",
                    "$baseUrl/ship-vias/<id:\d+>" => "commerce/admin/ship-vias/edit",

                    "$baseUrl/order-statuses" => "commerce/admin/order-statuses/index",
                    "$baseUrl/order-statuses/new" => "commerce/admin/order-statuses/edit",
                    "$baseUrl/order-statuses/<id:\d+>" => "commerce/admin/order-statuses/edit",

                    "$baseUrl/tools" => "commerce/admin/tools/index",
                    "$baseUrl/tools/suppli-sso-sync" => "commerce/admin/tools/suppli-sso-sync",
                    "$baseUrl/tools/product-bulk-edit" => "commerce/admin/tools/product-bulk-edit",
                    "$baseUrl/tools/product-bulk-edit/<id:\d+>" => "commerce/admin/tools/product-bulk-edit-details",
                    "$baseUrl/tools/product-bulk-edit-history" => "commerce/admin/tools/product-bulk-edit-history",
                    "$baseUrl/tools/product-group-replacement" => "commerce/admin/tools/product-group-replacement",
                    "$baseUrl/tools/product-group-replacement-history" => "commerce/admin/tools/product-group-replacement-history",
                    "$baseUrl/tools/product-group-replacement-history/<id:\d+>" => "commerce/admin/tools/product-group-replacement-details",



                    "$baseUrl/settings" => ['template' => 'commerce/settings-index'],

                    "$baseUrl/settings/general" => "commerce/admin/order-statuses-field-layout/edit",
                    "$baseUrl/settings/order-status-fields" => "commerce/admin/order-statuses-field-layout/edit",
                    "$baseUrl/settings/product-certification-fields" => "commerce/admin/product-certifications-field-layout/edit",
                    "$baseUrl/settings/ship-via-fields" => "commerce/admin/ship-vias-field-layout/edit",
                ]);
            }
        );
    }

    private function _registerEndpoints()
    {

        // Register new endpoints
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_SITE_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules = array_merge($event->rules, [
                    // cart
                    'GET api/commerce/cart' => 'commerce/cart/index',
                    'POST api/commerce/cart' => 'commerce/cart/update',
                    'POST api/commerce/cart/add' => 'commerce/cart/add',
                    'POST api/commerce/cart/add-multiple' => 'commerce/cart/add-multiple',
                    'POST api/commerce/cart/delete' => 'commerce/cart/destroy',
                    'POST api/commerce/cart/clear-price-change-notification' => 'commerce/cart/clear-price-change-notification',

                    // orders
                    'POST api/commerce/orders' => 'commerce/orders/create',

                    // generations
                    'GET api/commerce/order-generations' => 'commerce/order-generations/index',
                    'POST api/commerce/order-generations/export' => 'commerce/order-generations/export',
                    'GET api/commerce/order-generations/<generationId:\d+>' => 'commerce/order-generations/single',

                    // tax rates
                    'GET api/commerce/tax-rates/lookup' => 'commerce/tax-rates/lookup',

                    // account inquiry
                    'GET api/commerce/account-inquiry' => 'commerce/account-inquiry/details',
                    'my-account/inquiry-print-view' => 'commerce/account-inquiry/print-inquiry',
                ]);
            }
        );

        Event::on(
            Search::class,
            Search::EVENT_BEFORE_SCORE_RESULTS,
            function (SearchEvent $event) {
                $titleOverrideField = Craft::$app->fields->getFieldByHandle('titleOverride');

                // score the titleOverride field as if it was the title
                $event->results = array_map(function ($result) use ($titleOverrideField) {
                    if ($result['fieldId'] == $titleOverrideField['id']) {
                        $result['fieldId'] = 0;
                        $result['attribute'] = "title";
                    }
                    return $result;
                }, $event->results);
            }
        );
    }

    private function _registerElements()
    {

        // Register new elements (Order, ProductPermissionTag)
        Event::on(
            Elements::class,
            Elements::EVENT_REGISTER_ELEMENT_TYPES,
            function (RegisterComponentTypesEvent $event) {
                $event->types[] = Order::class;
                $event->types[] = ProductPermissionTag::class;
                $event->types[] = ShipVia::class;
                $event->types[] = BuyLineGroup::class;
            }
        );


        // Register relational fields for new elements
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            function (RegisterComponentTypesEvent $event) {
                $event->types[] = ProductPermissionTags::class;
                $event->types[] = ShipVias::class;
                $event->types[] = OrderStatuses::class;
                $event->types[] = BuyLineSelector::class;
            }
        );


        // Project config listeners
        $projectConfigService = Craft::$app->getProjectConfig();

        // PRODUCT PERMISSION TAGS
        $projectConfigService->onAdd(ProductPermissionTagService::CONFIG_FIELDLAYOUT_KEY, [$this->productPermissionTags, 'handleChangedFieldLayout'])
            ->onUpdate(ProductPermissionTagService::CONFIG_FIELDLAYOUT_KEY, [$this->productPermissionTags, 'handleChangedFieldLayout'])
            ->onRemove(ProductPermissionTagService::CONFIG_FIELDLAYOUT_KEY, [$this->productPermissionTags, 'handleDeletedFieldLayout']);
        Event::on(Fields::class, Fields::EVENT_AFTER_DELETE_FIELD, [$this->productPermissionTags, 'pruneDeletedField']);

        // SHIP VIAS
        $projectConfigService->onAdd(ShipViaConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->shipViaConfig, 'handleChangedFieldLayout'])
            ->onUpdate(ShipViaConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->shipViaConfig, 'handleChangedFieldLayout'])
            ->onRemove(ShipViaConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->shipViaConfig, 'handleDeletedFieldLayout']);
        Event::on(Fields::class, Fields::EVENT_AFTER_DELETE_FIELD, [$this->shipViaConfig, 'pruneDeletedField']);

        // SHIP VIAS
        $projectConfigService->onAdd(OrderStatusConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->orderStatusConfig, 'handleChangedFieldLayout'])
            ->onUpdate(OrderStatusConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->orderStatusConfig, 'handleChangedFieldLayout'])
            ->onRemove(OrderStatusConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->orderStatusConfig, 'handleDeletedFieldLayout']);
        Event::on(Fields::class, Fields::EVENT_AFTER_DELETE_FIELD, [$this->orderStatusConfig, 'pruneDeletedField']);
    }

    private function _registerPermissions()
    {

        // Register new user permissions
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            function (RegisterUserPermissionsEvent $event) {

                // Front-End Permissions (add this FIRST)
                $event->permissions = array_merge([[
                    'heading' => 'Commerce (Front-End)',
                    'permissions' => [
                        'mcc:view-account-inquiry' => [
                            'label' => 'View Account Inquiry'
                        ],
                        'mcc:view-order-history' => [
                            'label' => 'View Order History'
                        ],
                        'mcc:view-product-prices' => [
                            'label' => 'View Product Prices',
                            'nested' => [
                                'mcc:submit-orders' => [
                                    'label' => 'Submit Orders',
                                    'nested' => [
                                        'mcc:edit-shipping-info' => [
                                            'label' => 'Edit Shipping Information'
                                        ],
                                    ]
                                ],
                            ]
                        ],
                    ]
                ]], $event->permissions);

                // Orders Permissions
                $event->permissions[] = [
                    'heading' => 'Customer Orders',
                    'permissions' => [
                        'mcc:customer-orders' => [
                            'label' => 'View orders',
                            'nested' => [
                                'mcc:view-customer-orders' => [
                                    'label' => 'View orders for all customers',
                                ],
                                'mcc:create-customer-orders' => [
                                    'label' => 'Create orders for other users',
                                    'warning' => 'This permission is not yet active',
                                ],
                                // 'save-customer-orders' => [
                                //     'label' => 'Edit order records',
                                // ],
                                // 'mcc:delete-customer-orders' => [
                                //     'label' => 'Delete orders',
                                // ],
                            ]
                        ],
                    ],
                ];

                // Ship Vias Permissions
                $event->permissions[] = [
                    'heading' => 'Ship Vias',
                    'permissions' => [
                        'mcc:view-ship-vias' => [
                            'label' => 'View Ship Vias'
                        ],
                        'mcc:manage-ship-vias' => [
                            'label' => 'Manage Ship Vias',
                            'info' => 'Includes creating, editing, and deleting'
                        ],
                    ]
                ];

                // Order Statuses Permissions
                $event->permissions[] = [
                    'heading' => 'Order Statuses',
                    'permissions' => [
                        'mcc:view-order-statuses' => [
                            'label' => 'View Order Statuses'
                        ],
                        'mcc:manage-order-statuses' => [
                            'label' => 'Manage Order Statuses',
                            'info' => 'Includes creating, editing, and deleting'
                        ],
                    ]
                ];


                // Permission Tag Permissions
                $event->permissions[] = [
                    'heading' => 'Product Certifications',
                    'permissions' => [
                        'mcc:view-product-permission-tags' => [
                            'label' => 'View Product Certification Tags',
                            'nested' => [
                                'mcc:create-product-permission-tags' => [
                                    'label' => 'Create product certification tags',
                                ],
                                'mcc:save-product-permission-tags' => [
                                    'label' => 'Save product certification tags',
                                ],
                                'mcc:delete-product-permission-tags' => [
                                    'label' => 'Delete product certification tags',
                                ],
                            ]
                        ],
                    ],
                ];

                // Buy Line Group Permissions
                $event->permissions[] = [
                    'heading' => 'Buy Line Groups',
                    'permissions' => [
                        'mcc:view-buy-line-groups' => [
                            'label' => 'View buy line groups',
                            'nested' => [
                                'mcc:create-buy-line-groups' => [
                                    'label' => 'Create buy line groups',
                                ],
                                'mcc:save-buy-line-groups' => [
                                    'label' => 'Save buy line groups',
                                ],
                                'mcc:delete-buy-line-groups' => [
                                    'label' => 'Delete buy line groups',
                                ],
                            ]
                        ],
                    ],
                ];

                // Other Commerce Permissions
                $event->permissions[] = [
                    'heading' => 'Commerce - Other',
                    'permissions' => [
                        'mcc:tools' => [
                            'label' => 'Tools',
                            'nested' => [
                                'mcc:product-bulk-edit' => [
                                    'label' => 'Product Mass Assign (also requires Product Save permissions)'
                                ],
                                'mcc:product-group-replacement' => [
                                    'label' => 'Product Group Replacement Tool'
                                ],
                                'mcc:suppli-sso-sync' => [
                                    'label' => 'Suppli SSO Sync'
                                ]

                            ]
                        ]
                    ]
                ];
            }
        );


        // set default user permissions on load:

        Event::on(
            View::class,
            View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE,
            function (TemplateEvent $event) {

                if ($event->template != 'users/_edit.twig')  return;

                $oldUser = $event->variables['user'];
                if ($oldUser->id) return;

                $newUser = new NewUser();
                $newUser->addModelErrors($oldUser);
                $newUser->setAttributes($oldUser->getAttributes());
                $newUser->setFieldValues($oldUser->getFieldValues());


                $event->variables['user'] = $newUser;
            }
        );

        // check we have a cp request as we don't want to this js to run anywhere but the cp
        // and while we're at it check for a logged in user as well
        // if ( Craft::$app->request->isCpRequest() && Craft::   craft()->request->isCpRequest() && craft()->userSession->isLoggedIn() ) {
        //     Craft::req

        //     // the includeJs method lets us add js to the bottom of the page
        //     craft()->templates->includeJs('var Myjs = "foo";');

        //     // the includeCss method will add css in the head
        //     craft()->templates->includeCss('.myFunkyPluginSelector { color: red; }');

        //     // the includeJsResource method will add a js file to the bottom of the page
        //     craft()->templates->includeJsResource('myPlugin/js/app.js');

        //     // the includeCssResource method will add a link in the head
        //     craft()->templates->includeCssResource('myFunkyPlugin/css/style.css');

        // }

    }

    private function _registerExporters() {

        Event::on(
            Entry::class,
            Entry::EVENT_REGISTER_EXPORTERS,
            function(RegisterElementExportersEvent $event) {
                $productSection = Product::getProductSection();

                if ($event?->source != "section:$productSection->uid") return;

                $event->exporters[] = ProductCustomExport::class;
            }
        );

    }

    private function _loadServices()
    {

        // Load Services
        $this->setComponents([
            'orders' => OrderService::class,
            'lineItems' => LineItemService::class,
            'orderGenerations' => OrderGenerationService::class,
            'twigService' => TwigService::class,
            'productPermissionTags' => ProductPermissionTagService::class,
            'shipViaConfig' => ShipViaConfigService::class,
            'orderStatusConfig' => OrderStatusConfigService::class,
            'suppliSsoSync' => SuppliSsoSyncService::class,
        ]);

        // extend twig with cart service
        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            function (Event $e) {
                /** @var CraftVariable $variable */
                $variable = $e->sender;

                // Attach a service:
                $variable->set('mcCommerce', $this->twigService::class);
                $variable->set('orders', $this->orders::class);
                $variable->set('orderGenerations', $this->orderGenerations::class);
            }
        );
    }

    /**
     * Keep the Suppli SSO group in sync with View Account Inquiry.
     * SAML login allow/deny is owned by the SP Sync Groups / Access Control settings.
     */
    private function _registerSuppliSso(): void
    {
        Event::on(
            UsersController::class,
            UsersController::EVENT_BEFORE_ASSIGN_GROUPS_AND_PERMISSIONS,
            function (UserEvent $event) {
                $request = Craft::$app->request;
                $postedGroups = $request->getBodyParam('groups', []);
                if ($postedGroups === '' || $postedGroups === null) {
                    $postedGroups = [];
                }
                if (!is_array($postedGroups)) {
                    $postedGroups = [$postedGroups];
                }

                $postedPermissions = $request->getBodyParam('permissions', []);
                $leavingSuppliGroup = $this->suppliSsoSync->isLeavingSuppliGroup(
                    $event->user,
                    $postedGroups
                );

                // Group-only permissions are disabled in the CP and not posted.
                // Only drop the group when it is actually being removed.
                if ($leavingSuppliGroup) {
                    $this->suppliSsoSync->prepareForPermissionSave($event->user, false);

                    $keep = $this->suppliSsoSync->postedPermissionsOrDirect(
                        $event->user,
                        $postedPermissions
                    );
                    $params = $request->getBodyParams();
                    $params['permissions'] = $keep;
                    $request->setBodyParams($params);
                    return;
                }

                $postedList = is_array($postedPermissions) ? $postedPermissions : [];
                $hasInquiry = in_array(
                    strtolower(SuppliSsoSyncService::PERMISSION),
                    array_map('strtolower', $postedList),
                    true
                );
                $inGroup = ($group = $this->suppliSsoSync->getGroup())
                    && $event->user->isInGroup($group);

                // Inquiry on the group is not posted. Do not treat that as "unchecked".
                $this->suppliSsoSync->prepareForPermissionSave(
                    $event->user,
                    $hasInquiry || $inGroup
                );
            }
        );

        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_AFTER_SAVE_USER_PERMISSIONS,
            function (UserPermissionsEvent $event) {
                $user = User::find()
                    ->id($event->userId)
                    ->status(null)
                    ->one();

                if ($user) {
                    $this->suppliSsoSync->syncUser($user);
                }
            }
        );

    }

    private function _extendFeedMe()
    {

        // Register order element with feedme
        Event::on(FeedmeElements::class, FeedmeElements::EVENT_REGISTER_FEED_ME_ELEMENTS, function (RegisterFeedMeElementsEvent $e) {
            $e->elements[] = FeedmeOrder::class;
        });

        // Register new feedme field types
        Event::on(FeedMeFields::class, FeedMeFields::EVENT_REGISTER_FEED_ME_FIELDS, function (RegisterFeedMeFieldsEvent $e) {
            $e->fields[] = ShipViasFeedmeField::class;
            $e->fields[] = OrderStatusesFeedmeField::class;
            $e->fields[] = ProductPermissionTagsFeedmeField::class;
        });

        $fms = new FeedmeService();
        $fms->loadEventHandlers();
    }

    private function _addCpResources()
    {

        // Attach an event to register the CSS when the control panel page loads
        if (Craft::$app->request->getIsCpRequest()) {

            // Path to the cache-smash file
            $cacheSmashPath = Craft::getAlias('@templates/_partials/cache-smash.twig');

            // Default version number if the file doesn’t exist or can’t be read
            $version = '1.0.0';

            // Check if the cache-smash file exists and read the version number from it
            if (file_exists($cacheSmashPath)) {
                $version = trim(file_get_contents($cacheSmashPath));
            }


            Craft::$app->view->registerCssFile("/assets/css/admin.css?v=$version");
        }
    }

    private function _setupProductSidebarFields()
    {

        // Add Non-Stock 
        Event::on(
            Entry::class,
            Entry::EVENT_DEFINE_SIDEBAR_HTML,
            function (DefineHtmlEvent $event) {

                if (!Product::isProduct($event->sender)) return;

                $newFieldHtml = Product::productStatusFieldHtml($event->sender);


                // Main DOMDocument
                $dom = new DOMDocument();
                libxml_use_internal_errors(true); // Suppress warnings for malformed HTML
                $dom->loadHTML('<div>' . $event->html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                libxml_clear_errors();

                // Get the root element (in this case, <div>)
                $rootElement = $dom->documentElement;
                $lastChild = $rootElement->lastChild;

                // Create a temporary DOMDocument to load the new HTML fragment
                $tempDom = new DOMDocument();
                libxml_use_internal_errors(true);
                $tempDom->loadHTML('<div>' . $newFieldHtml . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                libxml_clear_errors();

                $fragment = $tempDom->documentElement->firstChild;

                // Insert the new element before the last child
                $importedNode = $dom->importNode($fragment, true);
                $rootElement->insertBefore($importedNode, $lastChild);

                // Extract the HTML from inside the <body> to get just your original structure
                $innerHTML = '';
                foreach ($rootElement->childNodes as $child) {
                    $innerHTML .= $dom->saveHTML($child);
                }

                // Output the modified HTML
                $event->html = $innerHTML;
            }
        );
    }


    // private function _addProductActions()
    // {
    //     Event::on(
    //         Entry::class,
    //         Entry::EVENT_REGISTER_ACTIONS,
    //         function(RegisterElementActionsEvent $event) {

    //             if (empty($matches[1])) return;


    //             // array_unshift($event->actions, AssignProductCategory::class);
    //         }
    //     );
    // }


    private function _setCustomLogger(): void
    {


        $names = [self::LOGFILE];
        foreach (self::LOGFILE_EXTENSIONS as $extension) {
            $names[] = self::LOGFILE . '-' . $extension;
        }

        // set up all custom log files
        foreach ($names as $filename) {
            // Register a custom log target, keeping the format as simple as possible.
            Craft::getLogger()->dispatcher->targets[] = new MonologTarget([
                'name' => $filename,
                'categories' => [$filename],
                'level' => LogLevel::INFO,
                'logContext' => false,
                'allowLineBreaks' => false,
                'formatter' => new LineFormatter(
                    format: "%datetime% %message%\n",
                    dateFormat: 'Y-m-d H:i:s',
                ),
            ]);
        }
    }

    /**
     * Logs timing + exact SQL for every CP element search (e.g. the products index search box),
     * to `storage/logs/mid-city-cp-search-*.log`.
     *
     * Craft's Search::searchElements() fires 3 events we can bracket:
     *   beforeSearch        -> before the searchindex query is built/run
     *   beforeScoreResults  -> right after the searchindex query has been fetched (`->all()`), before PHP scoring
     *   afterSearch         -> after PHP scoring of the fetched rows is complete
     *
     * That lets us split "DB query time" from "PHP scoring time", and by snapshotting
     * Yii's logger before/after we can dump the exact raw SQL (with its own duration) for
     * every query Yii/Craft profiled in between - including the real searchindex query.
     */
    private function _logSearchPerformance(): void
    {
        $extension = 'cp-search';

        // only bother for CP requests - this is for diagnosing slow admin element indexes
        if (!Craft::$app->getRequest()->getIsCpRequest()) {
            return;
        }

        // Yii only logs/profiles queries (which we need to read the exact SQL + timings) when
        // these are on; Craft normally ties them to devMode, so force them on for CP requests
        // regardless of environment.
        $db = Craft::$app->getDb();
        $db->enableLogging = true;
        $db->enableProfiling = true;

        Event::on(
            Search::class,
            Search::EVENT_BEFORE_SEARCH,
            function (SearchEvent $event) {
                // run the SHOW STATUS snapshot *then* capture start/logOffset, so its own
                // time and log entry aren't counted as part of the search we're timing
                $poolBefore = $this->_captureInnoDbBufferStats();
                $this->_searchTimers[] = [
                    'start' => microtime(true),
                    'logOffset' => count(Craft::getLogger()->messages),
                    'elementType' => $event->elementQuery->elementType ?? 'unknown',
                    'siteId' => is_array($event->siteId) ? implode(',', $event->siteId) : $event->siteId,
                    'query' => $event->query?->getQuery() ?? '',
                    'poolBefore' => $poolBefore,
                ];
            }
        );

        Event::on(
            Search::class,
            Search::EVENT_BEFORE_SCORE_RESULTS,
            function (SearchEvent $event) {
                $key = array_key_last($this->_searchTimers);
                if ($key === null) return;

                // capture timing/offset *before* running the SHOW STATUS snapshot, so its own
                // time and log entry aren't counted as part of the search we're timing
                $this->_searchTimers[$key]['queryElapsed'] = microtime(true) - $this->_searchTimers[$key]['start'];
                $this->_searchTimers[$key]['logEndOffset'] = count(Craft::getLogger()->messages);
                $this->_searchTimers[$key]['resultCount'] = count($event->results ?? []);
                $this->_searchTimers[$key]['poolAfter'] = $this->_captureInnoDbBufferStats();
            }
        );

        Event::on(
            Search::class,
            Search::EVENT_AFTER_SEARCH,
            function (SearchEvent $event) use ($extension) {
                $timer = array_pop($this->_searchTimers);
                if ($timer === null) return;

                $totalElapsed = microtime(true) - $timer['start'];
                $queryElapsed = $timer['queryElapsed'] ?? null;
                $scoreElapsed = $queryElapsed !== null ? $totalElapsed - $queryElapsed : null;

                CommerceModule::log(sprintf(
                    '[%s] query="%s" site=%s | total=%.1fms db=%s scoring=%s | rows=%d scores=%d%s',
                    $timer['elementType'],
                    $timer['query'],
                    $timer['siteId'],
                    $totalElapsed * 1000,
                    $queryElapsed !== null ? sprintf('%.1fms', $queryElapsed * 1000) : 'n/a',
                    $scoreElapsed !== null ? sprintf('%.1fms', $scoreElapsed * 1000) : 'n/a',
                    $timer['resultCount'] ?? 0,
                    count($event->scores ?? []),
                    $this->_formatInnoDbBufferStatsDiff($timer['poolBefore'] ?? null, $timer['poolAfter'] ?? null),
                ), $extension);

                $this->_logQueriesLoggedSince($timer['logOffset'], $timer['logEndOffset'] ?? null, $extension);
            }
        );
    }

    /**
     * Snapshots InnoDB's cumulative logical vs physical (disk) page read counters, so we can diff
     * before/after a search to see whether its time was spent waiting on disk I/O (buffer pool miss)
     * or served entirely from memory. Only applies to mysql; returns null for pgsql or on any failure.
     */
    private function _captureInnoDbBufferStats(): ?array
    {
        $db = Craft::$app->getDb();
        if ($db->getDriverName() !== 'mysql') {
            return null;
        }

        try {
            $rows = $db->createCommand(
                "SHOW GLOBAL STATUS WHERE Variable_name IN ('Innodb_buffer_pool_reads','Innodb_buffer_pool_read_requests')"
            )->queryAll();
        } catch (\Throwable) {
            return null;
        }

        $stats = [];
        foreach ($rows as $row) {
            $row = array_change_key_case($row, CASE_LOWER);
            if (isset($row['variable_name'])) {
                $stats[$row['variable_name']] = (int) ($row['value'] ?? 0);
            }
        }

        return [
            'diskReads' => $stats['Innodb_buffer_pool_reads'] ?? 0,
            'logicalReads' => $stats['Innodb_buffer_pool_read_requests'] ?? 0,
        ];
    }

    /**
     * Formats a " | diskReads=N/M (X% miss)" suffix from before/after buffer pool snapshots.
     */
    private function _formatInnoDbBufferStatsDiff(?array $before, ?array $after): string
    {
        if ($before === null || $after === null) return '';

        $diskReads = $after['diskReads'] - $before['diskReads'];
        $logicalReads = $after['logicalReads'] - $before['logicalReads'];
        $missPct = $logicalReads > 0 ? ($diskReads / $logicalReads) * 100 : 0.0;

        return sprintf(' | diskReads=%d/%d (%.1f%% miss)', $diskReads, $logicalReads, $missPct);
    }

    /**
     * Dumps the exact SQL (and per-query duration) for every DB query Yii profiled between $offset
     * and $endOffset (defaults to end of log), using Yii's own begin/end profile log entries
     * (see yii\db\Command::execute()/queryInternal()).
     */
    private function _logQueriesLoggedSince(int $offset, ?int $endOffset, string $extension): void
    {
        $length = $endOffset !== null ? $endOffset - $offset : null;
        $messages = array_slice(Craft::getLogger()->messages, $offset, $length);
        if (empty($messages)) return;

        foreach (Craft::getLogger()->calculateTimings($messages) as $timing) {
            // only interested in DB query/execute profiling, not general app profiling
            if (!str_starts_with($timing['category'], 'yii\db\Command::')) {
                continue;
            }

            $sql = trim(preg_replace('/\s+/', ' ', (string) $timing['info']));

            CommerceModule::log(sprintf(
                '  [sql] %.1fms | %s',
                $timing['duration'] * 1000,
                $sql
            ), $extension);
        }
    }

    private function _syncLineItemProductIds()
    {

        // update item IDs on line items when new products are added
        Event::on(
            Entry::class,
            Entry::EVENT_AFTER_SAVE,
            function (ModelEvent $event) {
                $entry = $event->sender;

                // --------------- GUARDS --------------- //
                if (
                    !Product::isProduct($entry) //only allow for products
                    || $entry->hasErrors()
                    || $entry->getIsRevision() // skip if entry is revision
                    || $entry->getIsDraft() // skip if entry is draft
                    || !$entry->productId //must have a product ID assigned
                    || !$event->isNew //only do this when a new element is created
                ) return;
                // -------------------------------------- //

                // Find all lineItems where the productId matches
                // include items with an itemId already set. It's probably incorrect and should be updated regardless.
                Craft::$app->db->createCommand()
                    ->update(
                        Table::LINEITEMS,
                        ['itemId' => $entry->canonicalId],
                        ['productId' => $entry->productId],
                    )
                    ->execute();
            }
        );


        // Cascading should take care of the following (after garbage collection). Leave this commented out.
        // --followup - this does NOT appear to be working consistently for Product types (auto imported). Keep this method uncommented for now
        // update product specification index on every save
        Event::on(
            Entry::class,
            Entry::EVENT_AFTER_DELETE,
            function (Event $event) {
                $entry = $event->sender;

                // --------------- GUARDS --------------- //
                //only allow for products
                if (!Product::isProduct($entry)) return;
                // -------------------------------------- //

                Craft::$app->db->createCommand()
                    ->update(
                        Table::LINEITEMS,
                        ['itemId' => null],
                        ['itemId' => $entry->id]
                    )
                    ->execute();
            }
        );
    }

    private function _setProductRestrictionsFromBuyLine()
    {

        // add product to restriction groups based on changes to buy line ID
        Event::on(
            Entry::class,
            Entry::EVENT_BEFORE_SAVE,
            function (ModelEvent $event) {
                $entry = $event->sender;

                // --------------- GUARDS --------------- //
                if (
                    !Product::isProduct($entry) //only allow for products
                    || $entry->hasErrors()
                    || $entry->getIsRevision() // skip if entry is revision
                    || $entry->getIsDraft() // skip if entry is draft
                    || !$entry->buyLineId   //skip if buy line id is empty
                ) return;

                // Get dirty fields
                $dirtyFields = $entry->getDirtyFields();
                if (!in_array("buyLineId", $dirtyFields)) return;
                // -------------------------------------- //

                $tagIds = $entry->permissionTags->ids();
                $omitTagsQuery = count($tagIds) ? 'and, not ' . join(', not ', $tagIds) : null;

                $tags = ProductPermissionTag::find()
                    ->buyLineId($entry->buyLineId)
                    ->id($omitTagsQuery)
                    ->cache(300) // five minutes
                    ->ids();

                $updatedTagIds = array_merge($tagIds, $tags);

                $entry->setFieldValue('permissionTags', $updatedTagIds);
            }
        );
    }


    /**
     * Check the 'Maintenance Mode' global field value.
     * 
     * @return bool
     */
    private function isSystemLive(): bool
    {
        // Fetch the 'Site Controls' global set
        $systemSettings = Craft::$app->globals->getSetByHandle('systemSettings');


        // Default to 'live' if the field isn't found or there's an issue
        if (!isset($systemSettings?->maintenanceMode)) return true;

        // Return the opposite value of 'Maintenance Mode' lightswitch
        return !$systemSettings->maintenanceMode;
    }
}
