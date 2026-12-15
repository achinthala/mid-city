<?php

namespace modules\customeraccounts;

use Craft;
use craft\feedme\events\RegisterFeedMeElementsEvent;
use craft\feedme\services\Elements as FeedmeElements;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterCpNavItemsEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\feedme\events\RegisterFeedMeFieldsEvent;
use craft\feedme\services\Fields as FeedMeFields;
use craft\services\Elements;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\twig\variables\Cp;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;

use modules\customeraccounts\elements\CustomerAccount;
use modules\customeraccounts\elements\FeedmeCustomerAccount;
use modules\customeraccounts\fields\CustomerAccounts;
use modules\customeraccounts\fields\feedme\CustomerAccounts as CustomerAccountsFeedmeField;
use modules\customeraccounts\services\AccountImportService;
use modules\customeraccounts\services\AccountsService;
use modules\customeraccounts\services\ConfigService;
use modules\customeraccounts\services\ProductGroupLineService;
use yii\base\Module;
use yii\base\Event;

/**
 * Custom module class.
 *
 * This class will be available throughout the system via:
 * `Craft::$app->getModule('customer-accounts')`.
 *
 * You can change its module ID ("customer-accounts") to something else from
 * config/app.php.
 *
 * If you want the module to get loaded on every request, uncomment this line
 * in config/app.php:
 *
 *     'bootstrap' => ['customer-accounts']
 */

class CustomerAccountsModule extends Module
{

    // Public Methods
    // =========================================================================

    public function init(): void
    {
        // Call the `Module::init()` method, which will do its own initializations
        parent::init();

        // Define a custom alias using the module ID
        Craft::setAlias('@customer-accounts', __DIR__);


        // Your custom code will go here

        // Register new Control Panel subnav under Users
        Event::on(
            Cp::class,
            Cp::EVENT_REGISTER_CP_NAV_ITEMS,
            function (RegisterCpNavItemsEvent $event) {
                $usersKey = null;

                foreach ($event->navItems as $x => $navItem) {
                    if ($navItem['url'] == 'users') {
                        $usersKey = $x;
                    }
                }

                $customerAccountsSection = [
                    'label' => 'Customer Accounts',
                    'url' => 'customer-accounts',
                    'icon' => '@app/icons/users.svg',
                ];

                $subnav = [
                    'accounts' => [
                        'label' => 'Accounts',
                        'url' => 'customer-accounts'
                    ],
                    'product-groups' => [
                        'label' => 'Product Groups',
                        'url' => 'customer-accounts/product-groups'
                    ],
                ];

                if (
                    Craft::$app->getConfig()->general->devMode
                ) {
                    // only add fields subnav if in devmode
                    $subnav['fields'] = [
                        'label' => 'Field Layout',
                        'url' => 'customer-accounts/fields'
                    ];
                }

                $customerAccountsSection['subnav'] = $subnav;

                if ($usersKey) {
                    $event->navItems[$usersKey]['icon'] = "@app/icons/user.svg";
                    $usersKey++;
                    $event->navItems = array_merge(
                        array_slice($event->navItems, 0, $usersKey),
                        [$customerAccountsSection],
                        array_slice($event->navItems, $usersKey)
                    );
                }
            }
        );


        // Register template root for customeraccounts
        Event::on(
            View::class,
            View::EVENT_REGISTER_CP_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event) {
                $event->roots['customeraccounts'] = __DIR__ . '/templates';
            }
        );


        // Redirect URL to local templates
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {

                $event->rules = array_merge($event->rules, [
                    'customer-accounts/product-groups' => 'customer-accounts/product-groups/index',
                    'customer-accounts/product-groups/new' => 'customer-accounts/product-groups/edit',
                    'customer-accounts/product-groups/<groupId:\d+>' => 'customer-accounts/product-groups/edit',

                    'customer-accounts/fields' => 'customer-accounts/field-layout/edit',
                    'customer-accounts' => 'customer-accounts/accounts/index',
                    'customer-accounts/new' => 'customer-accounts/accounts/edit',
                    'customer-accounts/<accountId:\d+>' => 'customer-accounts/accounts/edit',
                ]);
            }
        );

        // Register new Customer Account element
        Event::on(
            Elements::class,
            Elements::EVENT_REGISTER_ELEMENT_TYPES,
            function (RegisterComponentTypesEvent $event) {
                $event->types[] = CustomerAccount::class;
            }
        );

        // Register new user permissions

        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            function (RegisterUserPermissionsEvent $event) {
                $event->permissions[] = [
                    'heading' => 'Customer Accounts',
                    'permissions' => [
                        'view-customer-accounts' => [
                            'label' => 'View customer accounts',
                        ],
                        'create-customer-accounts' => [
                            'label' => 'Create customer accounts',
                        ],
                        'save-customer-accounts' => [
                            'label' => 'Save customer accounts',
                        ],
                        'delete-customer-accounts' => [
                            'label' => 'Delete customer accounts',
                        ],
                    ],
                ];
            }
        );


        // Load Services
        $this->setComponents([
            'twigService' => AccountsService::class,
            'config' => ConfigService::class,
            'productGroupLines' => ProductGroupLineService::class,
        ]);


        // extend twig access
        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            function (Event $e) {
                /** @var CraftVariable $variable */
                $variable = $e->sender;

                // Attach a service:
                $variable->set('customerAccounts', $this->twigService::class);
            }
        );


        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            function(RegisterComponentTypesEvent $event) {
                $event->types[] = CustomerAccounts::class;
            }
        );

        // Register customer accounts element with feedme

        Event::on(FeedmeElements::class, FeedmeElements::EVENT_REGISTER_FEED_ME_ELEMENTS, function(RegisterFeedMeElementsEvent $e) {
            $e->elements[] = FeedmeCustomerAccount::class;
        });

        // Feedme Customer Account FIELD

        // Register new feedme field types
        Event::on( FeedMeFields::class, FeedMeFields::EVENT_REGISTER_FEED_ME_FIELDS, function(RegisterFeedMeFieldsEvent $e) {
            $e->fields[] = CustomerAccountsFeedmeField ::class;
        });


        // Set up customer account sync adjustments
        $ais = new AccountImportService();
        $ais->loadEventHandlers();


        // Project config listeners

        $projectConfigService = Craft::$app->getProjectConfig();

        // $ordersService = $this->getOrders();
        $projectConfigService->onAdd(ConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->config, 'handleChangedFieldLayout'])
            ->onUpdate(ConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->config, 'handleChangedFieldLayout'])
            ->onRemove(ConfigService::CONFIG_FIELDLAYOUT_KEY, [$this->config, 'handleDeletedFieldLayout']);
        Event::on(Fields::class, Fields::EVENT_AFTER_DELETE_FIELD, [$this->config, 'pruneDeletedField']);


    }

    public function getName()
    {
        return 'Customer Accounts';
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
}
