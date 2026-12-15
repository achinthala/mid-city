<?php

namespace modules\midcitycommerce\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Json;
use modules\midcitycommerce\elements\BuyLineGroup;
use modules\midcitycommerce\helpers\BuyLineHelper;

class BuyLineSelector extends Field
{
    protected string $settingsTemplate = 'commerce/_components/fieldtypes/buy-line-selector-settings.twig';

    protected string $inputTemplate = 'commerce/_components/fieldtypes/buy-line-selector-input.twig';


    /**
     * @var bool Whether to include the individual buy lines text field
     */
    public bool $includeIndividualBuyLines = false;

    /**
     * @var ?int Minimum required buy line groups
     */
    public ?int $minBuyLineGroups = null;

    /**
     * @var ?int Maximum allowed buy line groups
     */
    public ?int $maxBuyLineGroups = null;


    public static function displayName(): string
    {
        return 'Buy Line Access';
    }

    /**
     * @inheritdoc
     */
    public static function icon(): string
    {
        return 'dollar-sign';
    }

    /**
     * @inheritdoc
     */
    public static function isRequirable(): bool
    {
        return true;
    }


    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate($this->settingsTemplate, [
            'field' => $this,
        ]);
    }

    /**
     * @inheritdoc
     */
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {

        $templateValue = $this->_prepareValueForTemplate($value);

        // Craft::$app->getView()->registerAssetBundle(BuyLineAccessFieldAsset::class); // optional JS/CSS

        return Craft::$app->getView()->renderTemplate($this->inputTemplate, [
            'handle' => $this->handle,
            // 'required' => $this->required, // required moved to field layout now
            'elementType' => BuyLineGroup::class,
            'value' => $templateValue,
            'includeIndividualBuyLines' => $this->includeIndividualBuyLines,
            'groupFieldSettings' => [
                'min' => $this->minBuyLineGroups,
                'max' => $this->maxBuyLineGroups,
            ],
        ]);
    }


    /**
     * @inheritdoc
     */
    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        // Decode JSON when loading from DB
        if (is_string($value)) $value = Json::decodeIfJson($value);

        // When loading from post data
        // Also, standardize data loaded/decoded from db
        if (is_array($value)) {
            $value = [
                'listIsRestrictive' => boolval($value['listIsRestrictive'] ?? false),
                'groups' => ($value['groups'] ?? []) ?: [],
                'buyLines' => $this->includeIndividualBuyLines ? $value['buyLines'] : "",
            ];
        }

        return parent::normalizeValue($value, $element);
    }

    /**
     * @inheritdoc
     */
    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        return Json::encode($value);
    }


    public static function valueType(): string
    {
        return 'array';
    }


    /**
     * @inheritdoc
     */
    public function settingsAttributes(): array
    {
        $attributes = parent::settingsAttributes();
        $attributes[] = 'includeIndividualBuyLines';

        return $attributes;
    }


    private function _prepareValueForTemplate(mixed $value): array
    {

        $buyLineText = $value['buyLines'] ?? '';

        if (empty($value['groups'])) {
            $elements = [];
        } else {
            $elements = BuyLineGroup::find()
                ->id($value['groups'])
                ->all();
        }

        return [
            'groups' => $elements,
            'buyLines' => $buyLineText,
            'listIsRestrictive' => $value['listIsRestrictive'] ?? false,
            'all' => BuyLineHelper::getAllBuyLines($elements, $buyLineText)
        ];
    }
}
