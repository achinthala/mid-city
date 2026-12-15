<?php
    
namespace modules\midcitycommerce\services;

use Craft;
use craft\base\Component;
use craft\helpers\DateTimeHelper;
use Exception;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\db\ProductGroupLineQuery;
use modules\customeraccounts\services\ProductGroupLineService;
use modules\midcitycommerce\elements\db\ProductGroupReplacementQuery;
use modules\midcitycommerce\models\ProductGroupReplacement;
use modules\midcitycommerce\records\ProductGroupReplacement as ProductGroupReplacementRecord;
use modules\midcitycommerce\records\ProductGroupReplacementItem;
use Throwable;

use function Symfony\Component\Clock\now;

class ProductGroupReplacementService extends Component {

    /**
     * @return ?ProductGroupReplacement
     */
    public function getProductGroupReplacementById(int $id): ?ProductGroupReplacement {
        $record = (new ProductGroupReplacementQuery())
            ->where(['id' => $id])
            ->one();

        return $record;
    }

    /**
     * @return ?ProductGroupReplacement
     */
    public function getProductGroupReplacementByUid(string $uid): ?ProductGroupReplacement {
        $record = (new ProductGroupReplacementQuery())
            ->where(['uid' => $uid])
            ->one();

        return $record;
    }

    public function getReplacementQuery() {
        return (new ProductGroupReplacementQuery())->orderBy('dateCreated DESC');
    }


    /**
     * Save a product group replacement model
     *
     * @param ProductGroupReplacement $pgr The product group replacement model to save
     * @return bool
     * @throws Throwable
     */
    public function saveProductGroupReplacement(ProductGroupReplacement $pgr): bool
    {
        if ($pgr->id) {
            // find existing record
            $record = ProductGroupReplacementRecord::findOne($pgr->id);

            if (!$record) {
                throw new Exception(Craft::t('No product group replacement record exists with the ID “{id}”',
                    ['id' => $pgr->id]));
            }
        } else {
            // create new record
            $record = new ProductGroupReplacementRecord();
        }

        // Set product group replacement record fields

        // product group replacement properties
        $record->originalItemId = $pgr->originalItemId;
        $record->newItemId = $pgr->newItemId;
        $record->itemsUpdated = $pgr->itemsUpdated;
        $record->reverted = $pgr->reverted;
        $record->emailSent = $pgr->emailSent;
        $record->emailBody = $pgr->emailBody;

        // $lineItemRecord->dateCreated = $lineItem->dateCreated;
        $record->dateUpdated = now();

        if (!$pgr->hasErrors()) {
            $db = Craft::$app->getDb();
            $transaction = $db->beginTransaction();

            try {
                $success = $record->save(false);

                if ($success) {
                    $dateCreated = DateTimeHelper::toDateTime($record->dateCreated);
                    $dateUpdated = DateTimeHelper::toDateTime($record->dateUpdated);
                    $pgr->dateCreated = $dateCreated;
                    $pgr->dateUpdated = $dateUpdated;

                    if (!$pgr->id) $pgr->id = $record->id;

                    $transaction->commit();
                }
            } catch (Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            return $success;
        }

        return false;
    }

    /**
     * Replace a product with another product across all product groups
     * @param int $originalItemId the product entry ID to be replaced
     * @param int $replacementItemId the product entry ID to replace with
     * @param bool $sendEmail whether to send an email notification about this replacement
     * @param string $emailBody the body of the email to send if $sendEmail
     * @return array contains 'message' property to confirm replacement, and a 'count' property with the number of groups that were updated.
     */
    public function replaceProductInGroups(int $originalItemId, int $replacementItemId, bool $sendEmail = false, string $emailBody = ''): array
    {
        
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();

        try {

            // Verify we have a valid item id
            $newItem = Product::find()
                ->id($replacementItemId)
                ->status(null)
                ->cache()
                ->one();

            // Find all product group lines with the original product
            $lines = (new ProductGroupLineQuery())
                ->itemId($originalItemId)
                // ->with(['productGroup', 'productGroup.owner'])
                ->all();

            // create history placeholder - we'll need this to properly set individual line item history records when we update the lines below
            $pgr = new ProductGroupReplacement([
                'originalItemId' => $originalItemId,
                'newItemId' => $replacementItemId,
                'itemsUpdated' => count($lines),
                'emailSent' => $sendEmail,
                'emailBody' => $emailBody,
            ]);
            $this->saveProductGroupReplacement($pgr);

            $pgls = new ProductGroupLineService();

            foreach($lines as $line) {
                // store original for tracking
                $originalUom = $line->unit;

                $line->itemId = $replacementItemId;
                $line->productId = $newItem->productId;
                
                // make sure unit is valid unit on new item, otherwise default to first available unit on the new item
                $unit = Product::getFirstAvailablePricingUnit($newItem, $line->unit);
                $line->unit = $unit->uom ?? 'ea';

                $pgls->saveLine($line);

                // Clear cache on save
                if (isset($this->_linesByGroupId[$line->groupId])) {
                    unset($this->_linesByGroupId[$line->groupId]);
                }

                // save record of this line item change in the replacement items table, so we have a history of what was updated for each line item in the groups
                $pgrItemRecord = new ProductGroupReplacementItem([
                    'replacementId' => $pgr->id,
                    'productGroupLineId' => $line->id,
                    'originalUom' => $originalUom,
                    'newUom' => $line->unit,
                ]);
                $pgrItemRecord->save();            
            }

            $transaction->commit();

            return [
                'success' => true,
                'message' => "Replaced product in " . count($lines) . " group(s).",
                'count' => count($lines),
            ];

        } catch (Throwable $e) {
            $transaction->rollBack();
            return [
                'success' => false,
                'message' => "Error replacing product: " . $e->getMessage(),
                'count' => 0,
            ];
        }

    }


    /**
     * Revert a product group replacement
     *
     * @param ProductGroupReplacement $replacement The product group replacement model to revert
     * @return bool
     */
    public function revertReplacement(ProductGroupReplacement $replacement): bool
    {
        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();
        try {
            error_log("attempting to revert replacement with ID {$replacement->id} and original item ID {$replacement->originalItemId} and new item ID {$replacement->newItemId}");

            $originalProduct = $replacement->originalProduct;
            $newProduct = $replacement->newProduct;

            error_log('got products');

            // loop through replacement items and revert each one
            foreach ($replacement->replacementItems as $item) {
                error_log('item');
                $line = $item->productGroupLine;
                if (!$line) continue;

                error_log('has line');
                error_log($line->id);
                error_log($line->group?->name);

                // make sure we still match the new product before reverting, in case something has changed since the replacement was made
                if ($line->itemId != $newProduct->id) continue;

                error_log('matches new product, reverting');

                // restore original uom, and product
                $line->unit = $item->originalUom;
                $line->itemId = $originalProduct->id;
                $line->productId = $originalProduct->productId;

                error_log('saving line');
                if (!$line->save()) {
                    throw new Exception('Failed to save product group line with ID ' . $line->id);
                }
            }

            // mark replacement as reverted
            $replacement->reverted = true;
            if (!$this->saveProductGroupReplacement($replacement)) {
                throw new Exception('Failed to save product group replacement with ID ' . $replacement->id);
            }
            error_log("would have succeeded!!");

            $transaction->commit();
            // $transaction->rollBack();
        } catch (Exception $e) {
            $transaction->rollBack();
            Craft::error('Error reverting product group replacement: ' . $e->getMessage(), __METHOD__);
            return false;
        }

        return true;
    }


}