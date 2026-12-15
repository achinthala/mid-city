<?php

namespace modules\midcitycommerce\elements;

use Craft;
use craft\base\Element;
use craft\helpers\UrlHelper;
use craft\elements\actions\Edit;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\models\FieldLayout;
use modules\midcitycommerce\elements\actions\DeleteShipVia;
use yii\base\Event;


/**
 * 
 */
 class ShipVia extends Element {

    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Ship Via';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Ship Vias';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['title'];
    }

    public function getFieldLayout(): ?FieldLayout
    {
        return Craft::$app->fields->getLayoutByType(ShipVia::class);
    }


    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool {

        if (!parent::beforeSave($isNew)) return false;

        // require unique title
        $existingShipVia = self::find()
            ->title($this->title)
            ->id("not $this->id")
            ->one();
        
        if ($existingShipVia) {
            $this->addError('title', 'This title is already taken');
            return false;
        }

        // require a store selector
        if (!$this->storeSelector->one()) {
            $this->addError('storeSelector', 'A valid store is required!');
            return false;
        }

        return true;
    }


    protected static function defineTableAttributes(): array
    {
        return [
            // 'title' => 'Title',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated'
        ];
    }
    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated'
        ];
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Ship Vias',
                'criteria' => [],
            ],
        ];
    }



    /**
     * @inheritdoc
     */
    public function canView(User $user): bool
    {
        return $user->can('mcc:view-ship-vias');
    }

    /**
     * @inheritdoc
     */
    public function canSave(User $user): bool
    {
        return $user->can('mcc:manage-ship-vias');
    }

    /**
     * @inheritdoc
     */
    public function canDuplicate(User $user): bool
    {
        return $user->can('mcc:manage-ship-vias');
    }

    /**
     * @inheritdoc
     */
    public function canDelete(User $user): bool
    {
        return $user->can('mcc:manage-ship-vias');
    }


    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('commerce/ship-vias/' . $this->id);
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

    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];

        $user = Craft::$app->getUser()->getIdentity();


        // See if they have the required permission
        if ($user->can('mcc:manage-ship-vias')) {
            // Edit
            $actions[] = Craft::$app->getElements()->createAction(
                [
                    'type' => Edit::class,
                    'label' => "Edit Ship Via",
                ],
            );
            $actions[] = DeleteShipVia::class;
        }



        // Give plugins a chance to modify them
        $event = new RegisterElementActionsEvent([
            'source' => $source,
            'actions' => $actions,
        ]);
        Event::trigger(static::class, self::EVENT_REGISTER_ACTIONS, $event);

        return $event->actions;
    }

 }