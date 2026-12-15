<?php
    
    namespace modules\midcitycommerce\fields\feedme;
    
    use Cake\Utility\Hash;
    use Craft;
    use craft\base\Element as BaseElement;
    use craft\feedme\base\Field;
    use craft\feedme\base\FieldInterface;
    use craft\feedme\helpers\DataHelper;
    use craft\feedme\Plugin as FeedMe;
    use craft\helpers\Json;
    use modules\midcitycommerce\elements\ProductPermissionTag as ProductPermissionTagElement;
    use modules\midcitycommerce\fields\ProductPermissionTags as ProductPermissionTagsField;
    
    
    /**
     *
     * @property-read string $mappingTemplate
     */
    class ProductPermissionTags extends Field implements FieldInterface
    {
    
        // Properties
        // =========================================================================
    
        /**
         * @var string
         */
        public static string $name = 'Product Permission Tags';
    
        /**
         * @var string
         */
        public static string $class = ProductPermissionTagsField::class;
    
        /**
         * @var string
         */
        public static string $elementType = ProductPermissionTagElement::class;
    
    
    
        // Templates
        // =========================================================================
    
        /**
         * @inheritDoc
         */
        public function getMappingTemplate(): string
        {
            return 'commerce/_feedme/fields/productPermissionTags';
        }
    
    
        // Public Methods
        // =========================================================================
    
        /**
         * @inheritDoc
         */
        public function parseField(): mixed
        {
            $value = $this->fetchArrayValue();
            $default = $this->fetchDefaultArrayValue();
    
            // if the mapped value is not set in the feed
            if ($value === null) {
                return null;
            }
    
            // if value from the feed is empty and default is not set
            // return an empty array; no point bothering further
            if (empty($default) && DataHelper::isArrayValueEmpty($value)) {
                return [];
            }
    
            $limit = Hash::get($this->field, 'settings.limit');
            $match = Hash::get($this->fieldInfo, 'options.match', 'email');
            $create = Hash::get($this->fieldInfo, 'options.create');
            $fields = Hash::get($this->fieldInfo, 'fields');
            $node = Hash::get($this->fieldInfo, 'node');
            $nodeKey = null;
    
            $foundElements = [];
    
            foreach ($value as $dataValue) {

                // Prevent empty or blank values (string or array), which match all elements
                if (empty($dataValue) && empty($default)) {
                    continue;
                }
    
                // If we're using the default value - skip, we've already got an id array
                if ($node === 'usedefault') {
                    $foundElements = $value;
                    break;
                }
    
                // special provision for falling back on default BaseRelationField value
                // https://github.com/craftcms/feed-me/issues/1195
                if (trim($dataValue) === '') {
                    $foundElements = $default;
                    break;
                }
    
                // Because we can match on element attributes and custom fields, AND we're directly using SQL
                // queries in our `where` below, we need to check if we need a prefix for custom fields accessing
                // the content table.
                $columnName = $match;
    
                if (Craft::$app->getFields()->getFieldByHandle($match)) {
                    $columnName = Craft::$app->getFields()->oldFieldColumnPrefix . $match;
                }
    
                $query = ProductPermissionTagElement::find();
    
                $criteria['status'] = null;
                $criteria['limit'] = $limit;
                $criteria['where'] = ['=', $columnName, $dataValue];
    
                Craft::configure($query, $criteria);
    
                FeedMe::info('Search for existing permission tag with query `{i}`', ['i' => Json::encode($criteria)]);
    
                $ids = $query->ids();
    
                $foundElements = array_merge($foundElements, $ids);
    
                FeedMe::info('Found `{i}` existing permission tags: `{j}`', ['i' => count($foundElements), 'j' => Json::encode($foundElements)]);
    
                // Check if we should create the element. But only if title is provided (for the moment)
                if ((count($ids) == 0) && $create && $match === 'title') {
                    $foundElements[] = $this->_createElement($dataValue);
                }
    
                $nodeKey = $this->getArrayKeyFromNode($node);
            }
    
            // Check for field limit - only return the specified amount
            if ($foundElements && $limit) {
                $foundElements = array_chunk($foundElements, $limit)[0];
            }
    
            // Check for any sub-fields for the element
            if ($fields) {
                $this->populateElementFields($foundElements, $nodeKey);
            }
    
            $foundElements = array_unique($foundElements);
    
            // Protect against sending an empty array - removing any existing elements
            if (!$foundElements) {
                return null;
            }
    
            return $foundElements;
        }
    
        // Private Methods
        // =========================================================================
    
        /**
         * @param $dataValue
         * @return int|null
         * @throws Throwable
         * @throws ElementNotFoundException
         * @throws Exception
         */
        private function _createElement($dataValue): ?int
        {
            $element = new ProductPermissionTagElement();
            $element->title = $dataValue;
    
            $siteId = Hash::get($this->feed, 'siteId');
    
            if ($siteId) {
                $element->siteId = $siteId;
            }
    
            $element->setScenario(BaseElement::SCENARIO_ESSENTIALS);
    
            if (!Craft::$app->getElements()->saveElement($element, true, true, Hash::get($this->feed, 'updateSearchIndexes'))) {
                FeedMe::error('`{handle}` - Product Permission Tag error: Could not create - `{e}`.', ['e' => Json::encode($element->getErrors()), 'handle' => $this->field->handle]);
            } else {
                FeedMe::info('`{handle}` - Product Permission Tag `#{id}` added.', ['id' => $element->id, 'handle' => $this->field->handle]);
            }
    
            return $element->id;
        }
    }
    ?>