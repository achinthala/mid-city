<?php

namespace modules\midcitycommerce\elements;

use Craft;
use craft\base\Element;
use craft\helpers\UrlHelper;
use craft\elements\actions\Edit;
use craft\elements\db\ElementQueryInterface;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\models\FieldLayout;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\actions\DeleteOrderStatus;
use modules\midcitycommerce\elements\db\OrderStatusQuery;
use yii\base\Event;


/**
 * 
 */
 class OrderStatus extends Element {

    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Order Status';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Order Statuses';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    /**
     * @var string handle
     */
    public $handle;

    /**
     * @var string letter
     */
    public $letter;


    protected static function defineSearchableAttributes(): array
    {
        return ['handle', 'letter', 'title'];
    }


    // ...

    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool {

        if (!parent::beforeSave($isNew)) return false;

        // require unique handle
        if (!$this->handle) {
            $this->addError('handle', 'Handle cannot be blank');

            return false;
        }

        $status = self::find()
            ->handle($this->handle)
            ->id("not $this->id")
            ->one();
        
        if ($status) {
            $this->addError('handle', 'This handle is already assigned to ' . $status->title);

            return false;
        }



        // require unique letter
        if (!$this->letter) {
            $this->addError('letter', 'Letter cannot be blank');

            return false;
        }

        $status = self::find()
            ->letter($this->letter)
            ->id("not $this->id")
            ->one();
        
        if ($status) {
            $this->addError('letter', 'This letter is already assigned to ' . $status->title);

            return false;
        }

        return true;
    }

    public function afterSave(bool $isNew): void
    {
        $fields = [
            'handle' => $this->handle,
            'letter' => $this->letter,
        ];

        if ($isNew) {

            $newStatus = array_merge([
                'id' => $this->id,
            ], $fields);

            Craft::$app->db->createCommand()
                ->insert(Table::ORDER_STATUSES, $newStatus)
                ->execute();
        } else {
            Craft::$app->db->createCommand()
                ->update(Table::ORDER_STATUSES, $fields, ['id' => $this->id])
                ->execute();
        }

        parent::afterSave($isNew);
    }

    public static function find(): OrderStatusQuery
    {
        return new OrderStatusQuery(static::class);
    }

    public function getFieldLayout(): ?FieldLayout
    {
        return Craft::$app->fields->getLayoutByType(OrderStatus::class);
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'handle' => 'Handle',
            'letter' => 'Letter',
        ];
    }
    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'handle' => 'Handle',
            'letter' => 'Letter',
        ];
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Order Statuses',
                'criteria' => [],
            ],
        ];
    }


    /**
     * @inheritdoc
     */
    public function canView(User $user): bool {
        return $user->can('mcc:view-order-statuses');
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return $user->can('mcc:save-order-statuses');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('mcc:delete-order-statuses');
    }



    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('commerce/order-statuses/'.$this->id);
    }


    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];


        // See if they have the required permission
        if (Craft::$app->user->checkPermission('save-order-statuses')) {
            // Edit
            $actions[] = Craft::$app->getElements()->createAction(
                [
                    'type' => Edit::class,
                    'label' => "Edit Account",
                ]
            );
        }

        // See if they have the required permission
        if (Craft::$app->user->checkPermission('delete-order-statuses')) {
            // Delete
            $actions[] = DeleteOrderStatus::class;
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
            'Title' => $this->title,
        ];
    }

 }