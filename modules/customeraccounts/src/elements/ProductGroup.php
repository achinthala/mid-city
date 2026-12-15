<?php

namespace modules\customeraccounts\elements;

use Carbon\Carbon;
use Craft;
use craft\base\Element;
use craft\base\Event;
use craft\elements\conditions\ElementConditionInterface;
use craft\elements\User;
use craft\events\RegisterElementActionsEvent;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use DateTime;
use modules\customeraccounts\CustomerAccountsModule;
use modules\customeraccounts\elements\actions\DeleteProductGroups;
use modules\customeraccounts\elements\conditions\ProductGroupCondition;
use modules\customeraccounts\elements\db\ProductGroupQuery;
use modules\customeraccounts\models\ProductGroupLine;
use modules\customeraccounts\records\ProductGroupLine as ProductGroupLineRecord;
use modules\customeraccounts\services\ProductGroupLineService;
use yii\base\InvalidCallException;

/**
 * Product Group element
 *
 * @property CustomerAccount $customerAccount
 * @property User $owner
 * @property ProductGroupLine[] $lines
 */
class ProductGroup extends Element
{
    const TABLE = "mc_product_groups";

    /**
     * @var string name
     */
    public $name;

    /**
     * @var string category
     */
    public $category;

    /**
     * @var integer accountId
     */
    public $accountId;

    /**
     * @var integer ownerId
     */
    public $ownerId;

    /**
     * @var boolean private
     */
    public bool $private = false;

    /**
     * @var string description
     */
    public $description;


    /**
     * @var CustomerAccount customerAccount
     */
    private $_customerAccount;


    /**
     * @var User owner
     */
    private $_owner;


    /**
     * @var ProductGroupLine[]
     * @see ProductGroup::setLines() To set the product group lines
     * @see ProductGroup::getLines() To get the product group lines
     * ---
     * ```php
     * foreach ($productGroup->getLines() as $line) {
     * echo $line->qty';
     * }
     * ```
     * ```twig
     * {% for line in productGroup.lines %}
     * {{ line.qty }}
     * {% endfor %}
     * ```
     */
    private $_lines;


    /**
     * @inheritdoc
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->title = $this->name;
    }



    /**
     * @inheritdoc
     */
    public static function displayName(): string
    {
        return 'Product Group';
    }

    /**
     * @inheritdoc
     */
    public static function pluralDisplayName(): string
    {
        return 'Product Groups';
    }

    public static function hasTitles(): bool
    {
        return false;
    }

    /**
     * @inheritdoc
     */
    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        // Example: Make 'myField' required
        $rules[] = [['name', 'accountId'], 'required'];

        return $rules;
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['id', 'name', 'category', 'accountId', 'ownerId', 'private', 'description'];
    }


    /**
     * @inheritdoc
     */
    public function beforeSave(bool $isNew): bool
    {
        // TODO - sync product ID with item IDs?
        return parent::beforeSave($isNew);
    }

    // ...

    public function afterSave(bool $isNew): void
    {
        $groupFields = [
            'name' => $this->name,
            'category' => $this->category,
            'accountId' => $this->accountId,
            'ownerId' => $this->ownerId,
            'private' => $this->private,
            'description' => $this->description,
        ];

        if ($isNew) {

            $newGroup = array_merge([
                'id' => $this->id,
            ], $groupFields);

            Craft::$app->db->createCommand()
                ->insert("{{%" . self::TABLE . "}}", $newGroup)
                ->execute();
        } else {
            Craft::$app->db->createCommand()
                ->update("{{%" . self::TABLE . "}}", $groupFields, ['id' => $this->id])
                ->execute();
        }

        if ($this->_lines !== null) {
            $this->_saveLines($isNew);
        }

        parent::afterSave($isNew);
    }

    public static function find(): ProductGroupQuery
    {
        return new ProductGroupQuery(static::class);
    }


    /**
     * @inheritdoc
     */
    public static function createCondition(): ElementConditionInterface
    {
        return Craft::createObject(ProductGroupCondition::class, [static::class]);
    }


    protected static function defineTableAttributes(): array
    {
        return [
            'category' => 'Category',
            'customerAccount' => 'Customer Account',
            'owner' => 'Owner',
            'dateCreated' => 'Date Created',
            'dateUpdated' => 'Date Updated',
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['name', 'category', 'customerAccount', 'owner'];
    }

    protected function attributeHtml(string $attribute): string
    {
        switch ($attribute) {
            case 'owner':
                if ($this->owner) {
                    $ownerCpUrl = UrlHelper::cpUrl('users/' . $this->owner->id);
                    return "<a href=\"" . $ownerCpUrl . "\">" . Html::encode($this->owner?->username) . "</a>";
                } else {
                    return "";
                }
            case 'customerAccount':
                $customerAccountCpUrl = UrlHelper::cpUrl('customer-accounts/' . $this->customerAccount?->id);
                return "<a href=\"" . $customerAccountCpUrl . "\">" . Html::encode($this->customerAccount?->title) . "</a>";
            // case 'orderDate':
            //     $orderDate = new DateTime($this->orderDate);
            //     return Html::encode($orderDate->format("M d, Y"));
        }

        return parent::attributeHtml($attribute);
    }

    protected static function defineSortOptions(): array
    {
        return [
            [
                'label' => 'Name',
                'orderBy' => 'name',
                'attribute' => 'title',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Category',
                'orderBy' => 'category',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Owner',
                'orderBy' => 'ownerId',
                'attribute' => 'owner',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Customer Account',
                'orderBy' => 'accountId',
                'attribute' => 'customerAccount',
                'defaultDir' => 'asc',
            ],
            [
                'label' => 'Date Created',
                'orderBy' => 'dateCreated',
                'defaultDir' => 'desc',
            ],
            [
                'label' => 'Date Updated',
                'orderBy' => 'dateUpdated',
                'defaultDir' => 'desc',
            ],

        ];
    }

    protected static function defineSources(string $context = null): array
    {
        return [
            [
                'key' => '*',
                'label' => 'All Product Groups',
                'criteria' => [
                    'withLines' => false,
                ],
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
        return UrlHelper::cpUrl('customer-accounts/product-groups/'.$this->id);
    }


    /**
     * @inheritdoc
     */
    public static function actions(string $source): array
    {
        $actions = [];


        /** @var User $user */
        $user = Craft::$app->getUser()->getIdentity();


        // See if they have the required permission
        if ($user->can('delete-customer-accounts')) {
            // TODO Delete
            $actions[] = DeleteProductGroups::class;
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
     * @return User|null
     */
    public function getOwner()
    {
        if ($this->_owner !== null && $this->_owner->id == $this->ownerId) {
            return $this->_owner;
        }

        if ($this->ownerId) {
            $this->owner = User::find()
                ->id($this->ownerId)
                ->one();
        }

        return $this->_owner;
    }


    /**
     * @param User|null $owner
     */
    public function setOwner(?User $owner)
    {
        if ($owner !== null && $owner instanceof User) {
            if (!$owner->id) {
                throw new InvalidCallException('Onwer must have an ID');
            }

            $this->_owner = $owner;
            $this->ownerId = $owner->id;

        } else {
            $this->_owner = null;
            $this->ownerId = null;
        }
    }


    /**
     * @return CustomerAccount|null
     */
    public function getCustomerAccount()
    {
        if ($this->_customerAccount !== null && $this->_customerAccount->eclipse_id == $this->accountId) return $this->_customerAccount;
        
        if ($this->accountId) {
            $this->customerAccount = CustomerAccount::find()
                ->eclipseId($this->accountId)
                ->one();
        }

        return $this->_customerAccount;
    }


    /**
     * @param CustomerAccount|null $customerAccount
     */
    public function setCustomerAccount(?CustomerAccount $customerAccount)
    {
        if ($customerAccount !== null && $customerAccount instanceof CustomerAccount) {
            if (!$customerAccount->eclipse_id) {
                throw new InvalidCallException('Customer Account must have an eclipse ID');
            }

            $this->_customerAccount = $customerAccount;
            $this->accountId = $customerAccount->eclipse_id;
        } else {
            $this->_customerAccount = null;
            $this->accountId = null;
        }
    }


    /**
     * @return ProductGroupLine[]|null
     */
    public function getLines(): array
    {
        if (null === $this->_lines) {
            $pgls = new ProductGroupLineService();
            $lines = $this->id ? $pgls->getAllLineItemsByGroupId($this->id) : [];
            foreach ($lines as $line) {
                /** @var ProductGroupLine $line */
                $line->setProductGroup($this);
            }
            $this->_lines = $lines;
        }

        return $this->_lines;
    }

    /**
     * @param ProductGroupLine[] $lines
     */
    public function setLines(array $lines)
    {
        foreach ($lines as $line) {
            $line->setProductGroup($this);
        }

        $this->_lines = $lines;
    }

    public function clearLines() {
        $this->_lines = null;
    }


    public function validateQuantities() {
        $didChange = false;
        foreach ($this->lines as $line) {
            if (!$line->validateQty()) $didChange = true;
        }

        if ($didChange && !!$this->id) {
            $this->_saveLines(false);
        }
    }


    /**
     * Updates the line items, delete any that have zero qty
     */
    private function _saveLines(bool $isNew)
    {
        // Lines that are currently in the DB
        $previousLines = ProductGroupLineRecord::find()
            ->where(['groupId' => $this->id])
            ->all();

        $currentLines = (object)[];
        // Determine the existing lines that will be saved
        foreach ($this->lines as $line) {
            if (!$line->id) continue;
            $currentLines->{$line->id} = true;
        }

        // Delete any lines that no longer will be saved on this order.
        foreach ($previousLines as $previousLine) {
            if (isset($currentLines->{$previousLine->id})) {
                $currentLines->{$previousLine->id} = $previousLine;
            } else {
                $previousLine->delete();
            }
        }

        // Create or update lines
        $pgls = new ProductGroupLineService();

        // sort lines by order
        $sortedLines = $this->lines;
        usort($sortedLines, fn($a, $b) => $a->position > $b->position);

        foreach ($sortedLines as $i => $line) {
            $line->setProductGroup($this); // just in case.
            $line->position = $i+1;

            // Don't run validation as validation of the line should happen before saving the group
            $record = null;
            if ($line->id && isset($currentLines->{$line->id}) && $currentLines->{$line->id} !== true) {
                $record = $currentLines->{$line->id};
            }

            $pgls->saveLine($line, $record);
        }
    }

}
