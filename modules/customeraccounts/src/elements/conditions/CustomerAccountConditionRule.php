<?php

namespace modules\customeraccounts\elements\conditions;

use Craft;
use craft\base\conditions\BaseElementSelectConditionRule;
use craft\base\ElementInterface;
use craft\elements\conditions\ElementConditionInterface;
use craft\elements\conditions\ElementConditionRuleInterface;
use craft\elements\db\ElementQueryInterface;
use craft\fields\BaseRelationField;
use craft\fields\conditions\FieldConditionRuleTrait;
use Illuminate\Support\Collection;
use modules\customeraccounts\elements\CustomerAccount;
use yii\base\InvalidConfigException;

/**
 * Relational field condition rule.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 4.0.0
 */
class CustomerAccountConditionRule extends BaseElementSelectConditionRule implements ElementConditionRuleInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return Craft::t('app', 'Customer Account');
    }

    /**
     * @inheritdoc
     */
    protected function elementType(): string
    {
        return CustomerAccount::class;
    }

    /**
     * @inheritdoc
     */
    public function getExclusiveQueryParams(): array
    {
        return ['accountId'];
    }

    /**
     * @inheritdoc
     */
    public function modifyQuery(ElementQueryInterface $query): void
    {
        $id = $this->getElementId();
        if (!$id) return;


        $acct = CustomerAccount::find()
            ->id($this->getElementId())
            ->select('eclipse_id')
            ->column();
        
        $acctId = $acct[0] ?? null;

        // error_log(json_encode($query));
        /** @var ElementQuery $query */
        $query->accountId($acctId);
    }

    /**
     * @inheritdoc
     */
    public function matchElement(ElementInterface $element): bool
    {
        /** @var Element $element */
        return $this->matchValue($element->eclipse_id);
    }
}
