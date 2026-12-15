<?php

namespace modules\customeraccounts\services;

use Craft;
use craft\db\Query;
use yii\base\Component;
use craft\helpers\ArrayHelper;
use craft\helpers\Db;
use Exception;
use InvalidArgumentException;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\ProductGroup;
use modules\customeraccounts\models\ProductGroupLine;
use modules\customeraccounts\records\ProductGroupLine as ProductGroupLineRecord;
use Throwable;

/**
 */
class ProductGroupLineService extends Component
{

    /**
     * @var array
     */
    private $_linesByGroupId = [];


    /**
     * @var array
     */
    private $_maxPositionByGroup = [];


    // Public Methods
    // =========================================================================
    

    /**
     * @param   int $groupId
     * @return  array
     */
    public function getAllLineItemsByGroupId(int $groupId, $ids = false): array
    {

        if ($ids) {
            $results = $this->linesQuery()
                ->select('itemId')
                ->where(['groupId' => $groupId])
                ->column();
            
            return(array_values(array_unique($results)));
        }


        if (!isset($this->_linesByGroupId[$groupId])) {
            $results = $this->linesQuery()
                ->where(['groupId' => $groupId])
                ->all();

            $this->_linesByGroupId[$groupId] = [];

            foreach ($results as $result) {
                $line = new ProductGroupLine($result);
                $this->_linesByGroupId[$groupId][] = $line;
            }
        }

        return $this->_linesByGroupId[$groupId];

    }

    /**
     * Save a product group line.
     *
     * @param ProductGroupLine $line The product group line to save.
     * @param ProductGroupLineRecord $previousRecord The previous line item record to save over (optional)
     * @param bool $runValidation Whether the Line Item should be validated.
     * @return bool
     * @throws Throwable
     */
    public function saveLine(ProductGroupLine $line,  ?ProductGroupLineRecord $previousRecord = null, bool $runValidation = true): bool
    {
        $isNew = !$previousRecord && !$line->id;

        if ($isNew) {
            $lineRecord = new ProductGroupLineRecord();
        } else if ($previousRecord) {
            $lineRecord = $previousRecord;
        } else {
            $lineRecord = ProductGroupLineRecord::findOne($line->id);

            if (!$lineRecord) {
                throw new Exception(Craft::t('commerce', 'No line item exists with the ID “{id}”',
                    ['id' => $line->id]));
            }
        }


        // if ($runValidation && !$lineItem->validate()) {
        //     Craft::info('Line item not saved due to validation error.', __METHOD__);
        //     return false;
        // }

        if (!$line->position) {
            //default to next position increment if null
            $line->position = $this->getMaxPositionForGroup($line->groupId, $line->id) + 1;
            $this->_maxPositionByGroup[$line->groupId] = $line->position;
        }


        // Set Line Item Fields
        $lineRecord->groupId = $line->groupId;
        $lineRecord->itemId = $line->itemId;
        $lineRecord->productId = $line->productId;
        $lineRecord->qty = $line->qty;
        $lineRecord->unit = $line->unit;
        $lineRecord->position = $line->position;

        if (!$line->hasErrors()) {
            $db = Craft::$app->getDb();
            $transaction = $db->beginTransaction();

            try {
                $success = $lineRecord->save();

                if ($success) {

                    if ($isNew) {
                        $line->id = $lineRecord->id;
                    }

                    $transaction->commit();
                }
            } catch (Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            // Clear cache on save
            if (isset($this->_linesByGroupId[$line->groupId])) {
                unset($this->_linesByGroupId[$line->groupId]);
            }

            return $success;
        }

        return false;
    }

    /**
     * Get a line by its ID.
     *
     * @param int $id the line ID
     * @return ProductGroupLine|null Line item or null, if not found.
     */
    public function getLineById(int $id): ?ProductGroupLine
    {
        $result = $this->linesQuery()
            ->where(['id' => $id])
            ->one();

        if ($result) {
            $line = new ProductGroupLine($result);
            // $line->typecastAttributes();
            return $line;
        }

        return null;
    }

    /**
     * Create a new product group line
     *
     * @param int|null $groupId The Product Group ID the line is associated with
     * @param int $itemId The Element ID of the product in this line
     * @param int $qty The quantity to set on the line
     * @param string $unit The unit on the line
     * @param ProductGroup|null $group Optional, lets the line created have the right product group assigned to it in memory. You will still need to supply the $groupId param.
     * @return ProductGroupLine
     * @throws \Exception
     */
    public function createLineByItemId(
        ?int $groupId,
        int $itemId,
        int $qty = 1,
        string $unit = null,
        ProductGroup $group = null
    ): ProductGroupLine
    {
        // Find Elements
        /** @var Product|null $item */
        $item = Product::find()
            ->id($itemId)
            ->status(null)
            ->cache()
            ->one();

        if (!$item) {
            throw new InvalidArgumentException('Invalid purchasable ID');
        }

        return $this->createLineByProduct($groupId, $item, $qty, $unit, $group);
    }

    /**
     * Create a new product group line
     *
     * @param int|null $groupId The Product Group ID the line is associated with
     * @param int $productId The Eclipse Product ID of the product in this line
     * @param int $qty The quantity to set on the line
     * @param string|null $unit The unit on the line
     * @param ProductGroup|null $group Optional, lets the line created have the right product group assigned to it in memory. You will still need to supply the $groupId param.
     * @return ProductGroupLine
     * @throws \Exception
     */
    public function createLineByProductId(
        ?int $groupId,
        int $productId,
        int $qty = 1,
        ?string $unit = null,
        ?ProductGroup $group = null
    ): ProductGroupLine
    {
        // Find Elements
        /** @var Product|null $item */
        $item = Product::find()
            ->productId($productId)
            ->status(null)
            ->cache()
            ->one();

        return $this->createLineByProduct($groupId, $item, $qty, $unit, $group);
    }


    /**
     * Create a new product group line
     *
     * @param int|null $groupId The Product Group ID the line is associated with
     * @param Product $product The Product model of the purchasable item in this line
     * @param int $qty The quantity to set on the line
     * @param string $unit The unit on the line
     * @param ProductGroup|null $group Optional, lets the line created have the right product group assigned to it in memory. You will still need to supply the $groupId param.
     * @return ProductGroupLine
     * @throws \Exception
     */
    public function createLineByProduct(
        ?int $groupId,
        Product $product,
        int $qty = 1,
        string $unit = null,
        ProductGroup $group = null
    ): ProductGroupLine
    {
        if (!$unit) {
            $pricing_uom = Product::getFirstAvailablePricingUnit($product);
            $unit = $pricing_uom->uom ?? 'ea';
        }

        // TODO - enforce increment?

        $line = new ProductGroupLine([
            'qty' => $qty,
            'unit' => $unit
        ]);

        if ($group == null) {
            $group = ProductGroup::find()
            ->id($groupId)
            ->one();
        }
        $line->setProductGroup($group);

        $line->setItem($product);
        // $line->populateFromItem($product);

        return $line;
    }


    /**
     * Run a db query for productGroupLines in a particular group
     * @param   int   $groupId
     * @param   int   $itemId
     * @param   string|null $unit
     * @return  ?ProductGroupLine
     */
    public function findProductInGroup(int $groupId, int $itemId, ?string $unit = null): ?ProductGroupLine {
        
        $params = [
            'groupId' => $groupId,
            'itemId' => $itemId,
        ];

        if ($unit) {
            $params['unit'] = $unit;
        }

        $line = $this->linesQuery()
            ->andWhere($params)
            ->one();

        if (!$line) return null;

        return new ProductGroupLine($line);
    }


    /**
     * Deletes all lines associated with a product group, per the group's ID.
     *
     * @param int $groupId the product group's ID
     * @return bool whether any lines were deleted
     */
    public function deleteAllLinesByGroupId(int $groupId): bool
    {
        return (bool)ProductGroupLineRecord::deleteAll(['groupId' => $groupId]);
    }

    /**
     * Deletes lines by ID, constrained to a product group ID
     *
     * @param ProductGroup|int $group the product group or its ID
     * @return bool whether any lines were deleted
     */
    public function deleteLinesFromGroup(ProductGroup|int $group, array $lineIds): bool
    {
        $groupId = $group;
        if ($group instanceof ProductGroup) {
            $groupId = $group->id;
            $group->clearLines();
        }

        return (bool)ProductGroupLineRecord::deleteAll([
            'groupId' => $groupId,
            'id' => $lineIds
        ]);
    }

    /**
     * @param array|ProductGroup[] $groups
     * @return ProductGroup[]
     */
    public function eagerLoadLinesForProductGroups(array &$groups, bool $withProductResource = false)
    {
        $groupIds = ArrayHelper::getColumn($groups, 'id');
        $lineResults = $this->linesQuery()
            ->andWhere(['groupId' => $groupIds])
            ->orderBy('groupId, id')
            ->all();

        $linesByGroup = [];

        foreach ($lineResults as $result) {
            $line = new ProductGroupLine($result);
            if ($withProductResource) $line->loadProductResource();

            // $lineItem->typecastAttributes();
            if (!isset($linesByGroup[$line->groupId])) $linesByGroup[$line->groupId] = [];
            $linesByGroup[$line->groupId][] = $line;
        }

        foreach ($groups as $key => $group) {
            $group->setLines($linesByGroup[$group->id] ?? []);
            $groups[$key] = $group;
        }

        return $groups;
    }


    /**
     * Returns a Query object prepped for retrieving line items.
     *
     * @return Query The query object.
     */

     private function linesQuery(): Query
     {
        return (new Query())->from("{{%mc_product_group_lines}}");
     }


     /**
      * @param  int     $groupId
      * @param  ?int    $excludeLineId
      * @return int
      */
     private function getMaxPositionForGroup(int $groupId, ?int $excludeLineId = null): int {

        if (!$excludeLineId && !empty($this->_maxPositionByGroup[$groupId])) {
            return $this->_maxPositionByGroup[$groupId];
        }

        // verify max position
        $query = $this->linesQuery()->where(['groupId' => $groupId]);

        if ($excludeLineId) $query->andWhere(Db::parseParam('id', $excludeLineId, '!='));

        $maxPosition = $query->max('position') ?? 0;

        // if this includes all lines, save it to our internal storage on the service
        if (!$excludeLineId) $this->_maxPositionByGroup[$groupId] = $maxPosition;


        return $maxPosition;

     }

}
