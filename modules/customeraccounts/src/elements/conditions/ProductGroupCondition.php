<?php

namespace modules\customeraccounts\elements\conditions;

use craft\elements\conditions\ElementCondition;
use craft\elements\conditions\ElementConditionInterface;

/**
 * ElementCondition provides an element condition.
 *
 * @author Pixel & Tonic, Inc. <support@pixelandtonic.com>
 * @since 4.0.0
 */
class ProductGroupCondition extends ElementCondition implements ElementConditionInterface
{
    /**
     * Constructor.
     *
     * @param string|null $elementType
     * @phpstan-param class-string<ElementInterface>|null $elementType
     * @param array $config
     */
    public function __construct(?string $elementType = null, array $config = [])
    {
        parent::__construct($elementType, $config);
    }

    // /**
    //  * @inheritdoc
    //  */
    // protected function isConditionRuleSelectable(ConditionRuleInterface $rule): bool
    // {
    //     if (!$rule instanceof ElementConditionRuleInterface) {
    //         return false;
    //     }

    //     if (!parent::isConditionRuleSelectable($rule)) {
    //         return false;
    //     }

    //     // Make sure the rule doesn't conflict with the existing params
    //     $queryParams = array_merge($this->queryParams);
    //     foreach ($this->getConditionRules() as $existingRule) {
    //         /** @var ElementConditionRuleInterface $existingRule */
    //         array_push($queryParams, ...$existingRule->getExclusiveQueryParams());
    //     }

    //     $queryParams = array_flip($queryParams);

    //     foreach ($rule->getExclusiveQueryParams() as $param) {
    //         if (isset($queryParams[$param])) {
    //             return false;
    //         }
    //     }

    //     return true;
    // }

    /**
     * @inheritdoc
     */
    protected function selectableConditionRules(): array
    {
        $types = parent::selectableConditionRules();

        return array_merge($types, [
            CustomerAccountConditionRule::class,
        ]);
    }

    // /**
    //  * @inheritdoc
    //  */
    // protected function defineRules(): array
    // {
    //     $rules = parent::defineRules();
    //     $rules[] = [['elementType', 'fieldContext'], 'safe'];
    //     return $rules;
    // }

    // /**
    //  * @inheritdoc
    //  */
    // protected function config(): array
    // {
    //     return $this->toArray(['elementType', 'fieldContext']);
    // }

    // /**
    //  * @inheritdoc
    //  */
    // public function modifyQuery(ElementQueryInterface $query): void
    // {
    //     foreach ($this->getConditionRules() as $rule) {
    //         /** @var ElementConditionRuleInterface $rule */
    //         $rule->modifyQuery($query);
    //     }
    // }

    // /**
    //  * @inheritdoc
    //  */
    // public function matchElement(ElementInterface $element): bool
    // {
    //     foreach ($this->getConditionRules() as $rule) {
    //         /** @var ElementConditionRuleInterface $rule */
    //         if (!$rule->matchElement($element)) {
    //             return false;
    //         }
    //     }

    //     return true;
    // }
}
