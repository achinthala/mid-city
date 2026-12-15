<?php

namespace modules\customeraccounts\elements;

use Craft;
use craft\base\Element;
use craft\models\FieldLayout;
use craft\elements\actions\Edit;
use craft\elements\db\ElementQueryInterface;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\helpers\UrlHelper;
use modules\customeraccounts\elements\actions\DeleteCustomerAccounts;
use modules\customeraccounts\elements\db\CustomerAccountQuery;
use yii\base\Event;


/**
 * @property-read   ?string     $defaultShipToId
 * @property-read   bool        $isWebShipTo
 * @property-read   int         $effectiveBillTo
 */
class CustomerAccount extends Element
{

    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Customer Account';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Customer Accounts';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    /**
     * @var string Eclipse ID
     */
    public $eclipse_id;

    protected static function defineSearchableAttributes(): array
    {
        return ['eclipse_id'];
    }


    // ...

    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool {

        if (!parent::beforeSave($isNew)) return false;

        // require unique eclipse id
        if (!$this->eclipse_id) {
            $this->addError('eclipse_id', 'Eclipse ID cannot be blank');

            return false;
        }
        $existingAcct = self::find()
            ->eclipseId($this->eclipse_id)
            ->id("not $this->id")
            ->one();
        
        if ($existingAcct) {
            $this->addError('eclipse_id', 'This eclipse id is already assigned to ' . $existingAcct->title);

            return false;
        }

        return true;
    }

    public function afterSave(bool $isNew): void
    {
        if ($isNew) {
            // Craft::$app->insert('{{%customer_accounts}}', [
            //     'id' => $this->id,
            //     'eclipse_id' => $this->eclipse_id,
            // ]);
            Craft::$app->db->createCommand()
                ->insert('{{%customer_accounts}}', [
                    'id' => $this->id,
                    'eclipse_id' => $this->eclipse_id,
                ])
                ->execute();
        } else {

            // Craft::$app->update('{{%customer_accounts}}', [
            //     'eclipse_id' => $this->eclipse_id,
            // ], [
            //     'id' => $this->id
            // ]);

            Craft::$app->db->createCommand()
                ->update('{{%customer_accounts}}', [
                    'eclipse_id' => $this->eclipse_id,
                ], ['id' => $this->id])
                ->execute();
        }

        parent::afterSave($isNew);
    }

    public static function find(): CustomerAccountQuery
    {
        return new CustomerAccountQuery(static::class);
    }

    public function getFieldLayout(): ?FieldLayout
    {
        return Craft::$app->fields->getLayoutByType(self::class);
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'eclipse_id' => 'Eclipse ID',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated',
        ];
    }
    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'eclipse_id' => 'Eclipse ID',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated',
        ];
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Accounts',
                'criteria' => [],
            ],
        ];
    }


    /**
     * @inheritdoc
     */
    public function canView(User $user): bool {
        return $user->can('view-customer-accounts');
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return $user->can('save-customer-accounts');
    }

    /**
     * @inheritdoc
     */
    public function canDuplicate(User $user): bool
    {
        return $user->can('create-customer-accounts');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('delete-customer-accounts');
    }




    protected function cpEditUrl(): ?string
    {
        // return 'customer-accounts/'.$this->id;
        return UrlHelper::cpUrl('customer-accounts/'.$this->id);
    }


    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];



        // // See if they have the required permission
        // if (Craft::$app->user->checkPermission('view-customer-accounts')) {
        //     // Edit
        //     $actions[] = Craft::$app->getElements()->createAction(
        //         [
        //             'type' => View::class,
        //             'label' => "View Account",
        //         ]
        //     );
        // }

        // See if they have the required permission
        if (Craft::$app->user->checkPermission('save-customer-accounts')) {
            // Edit
            $actions[] = Craft::$app->getElements()->createAction(
                [
                    'type' => Edit::class,
                    'label' => "Edit Account",
                ]
            );
        }

        // See if they have the required permission
        if (Craft::$app->user->checkPermission('delete-customer-accounts')) {
            // Delete
            $actions[] = DeleteCustomerAccounts::class;
        }


        // Give plugins a chance to modify them
        $event = new RegisterElementActionsEvent([
            'source' => $source,
            'actions' => $actions,
        ]);
        Event::trigger(static::class, self::EVENT_REGISTER_ACTIONS, $event);

        return $event->actions;
    }

    /**
     * Returns element metadata that should be shown within the editor sidebar.
     *
     * @return array The data, with keys representing the labels. The values can either be strings or callables.
     * If a value is `false`, it will be omitted.
     * @since 3.7.0
     */
    protected function metadata(): array
    {
        return [
            'Account Name' => $this->title,
            'Eclipse ID' => $this->eclipse_id
        ];
    }

    /**
     * @return null|string
     */
    public function getDefaultShipToId(): ?string {
        if ($this->isWebShipTo) return $this->eclipse_id;

        $relatedAccount = $this->relatedAccounts->isWebShipTo()->one();
        
        return $relatedAccount?->eclipse_id;
    }

    /**
     * @return bool
     */
    public function getIsWebShipTo(): bool {
        return ( $this->isShipTo && !$this->isConsignment );
    }

    /**
     * @return int
     */
    public function getEffectiveBillTo(): int {
        if (!empty($this->billToId)) return $this->billToId;
        return $this->eclipse_id;
    }

    // protected function metaFieldsHtml(bool $static): string
    // {
    //     return implode('', [
    //         $this->staticFieldsHtml(),
    //         parent::metaFieldsHtml($static),
    //     ]);
    // }

    // private function staticFieldsHtml() {
    //     // return "test";
    //     return "
    //         <div class=\"meta read-only\">
    //             <div class=\"data\">
    //                 <dt class=\"heading\">Title</dt>
    //                 <dd class=\"value\">$this->title</dd>
    //             </div>
    //             <div class=\"data\">
    //                 <dt class=\"heading\">Eclipse ID</dt>
    //                 <dd class=\"value\">$this->eclipse_id</dd>
    //             </div>
    //         </div>
    //     ";
    //     // return '
    //     //     <div id="eclipse_id_field" class="field first" data-attribute="eclipse_id">
    //     //         <div class="heading"
    //     //             <label id="eclipse_id-label" for="eclipse_id">Eclipse ID</label>
    //     //         </div>
    //     //         <div class="input ltr">
    //     //             <input type="text" id="eclipse_id" class="text fullwidth" name="ndirexnfnb[username]" value="Test" autofocus="" autocomplete="off" autocapitalize="none" dir="ltr" aria-labelledby="eclipse_id-label" data-lpignore="true">
    //     //         </div>
    //     //     </div>



    //     //     <div id="ndirexnfnb-fullName-field" class="field" data-attribute="fullName"><div class="heading"><label id="ndirexnfnb-fullName-label" for="ndirexnfnb-fullName">Full Name</label></div><div class="input ltr"><input type="text" id="ndirexnfnb-fullName" class="text fullwidth" name="ndirexnfnb[fullName]" value="Trevor C Personal" autocomplete="off" dir="ltr" aria-labelledby="ndirexnfnb-fullName-label" data-lpignore="true"></div></div>

    //     // ';
    // }

}
