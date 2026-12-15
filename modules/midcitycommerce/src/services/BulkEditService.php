<?php
    
namespace modules\midcitycommerce\services;

use Craft;
use craft\db\Query;
use craft\helpers\DateTimeHelper;
use craft\helpers\Queue;
use Exception;
use modules\customapi\elements\Product;
use modules\midcitycommerce\db\Table;
use modules\midcitycommerce\elements\db\BulkEditHistoryQuery;
use modules\midcitycommerce\models\ProductBulkEdit;
use modules\midcitycommerce\queue\jobs\BulkUpdateProducts;
use modules\midcitycommerce\records\ProductBulkEdit as ProductBulkEditRecord;
use Throwable;
use yii\base\Component;

class BulkEditService extends Component {

    const BULK_EDIT_FIELDS = ['notice', 'permissionTags'];


    /**
     * @return  string
     */
    public static function getProductEditPermission() {
        $section = Craft::$app->entries->getSectionByHandle('products');

        return "saveEntries:$section->uid";
    }


    /**
     * @param   string|int[]   $productIds a list of eclipse product ids/MC numbers
     * @param   array   $data
     * @return  array
     */
    public function bulkUpdate(string|array $productIds, array $data): array {

        /**
         * NOTE TO DEVELOPERS: Any updates here should be replicated in the BulkUpdateProducts queue job
         */

        // force $productIds to be array
        if (is_string($productIds)) {
            $productIds = explode(",", str_replace(" ", "", $productIds));
            $productIds = array_map(fn($id) => intval($id), $productIds);
            $productIds = array_values(array_filter($productIds, fn($id) => !!$id));
        }

        $job = new BulkUpdateProducts([
            'productIds' => $productIds,
            'data' => $data
        ]);

        if (count($productIds) > 30) {
            Queue::push($job);
            return [
                'success' => true,
                'message' => 'Update added to queue for processing'
            ];
        } else {
            $queue = Craft::$app->getQueue();
            $job->execute($queue);

            return [
                'success' => true,
                'message' => 'Products updated!'
            ];
        }

    }

    /**
     * @return ?ProductBulkEdit
     */
    public function getBulkEditHistoryById(int $id): ?ProductBulkEdit {
        $record = (new BulkEditHistoryQuery())
            ->where(['id' => $id])
            ->one();

        return $record;
    }

    /**
     * @return ?ProductBulkEdit
     */
    public function getBulkEditHistoryByUid(string $uid): ?ProductBulkEdit {
        $record = (new BulkEditHistoryQuery())
            ->where(['uid' => $uid])
            ->one();

        return $record;
    }

    public function getHistoryQuery() {
        return (new BulkEditHistoryQuery())->orderBy('dateCreated DESC');
    }

    // /**
    //  * @param   array   $params options: perpage, page, paginate
    //  * @return  ProductBulkEdit[]
    //  */
    // public function getBulkEditHistory(array $params = []): array {
    //     $paginate = $params['paginate'] ?? false;
    //     $perpage = $params['perpage'] ?? 0;
    //     $page = $params['page'] ?? 1;


    //     $query = (new BulkEditHistoryQuery())
    //         ->orderBy('dateCreated DESC');

    //     if ($paginate && !$perpage) $perpage = 20; //default per page

    //     if ($perpage) $query->limit($perpage)->offset($perpage * ($page - 1));

    //     $history = $query->all();

    //     if (!$paginate) return $history;

    //     $total = (new BulkEditHistoryQuery())->count();
    //     $offset = $perpage * ($page - 1);
    //     return [
    //         'history' => $history,
    //         'pagination' => [
    //             'first' => $offset + 1,
    //             'last' => $offset + count($history),
    //             'total' => $total,
    //             'currentPage' => $page,
    //             'totalPages' => ceil($total / $perpage),
    //             'perpage' => $perpage,
    //         ]
    //     ];
    // }

    /**
     * Save a bulk edit model
     *
     * @param ProductBulkEdit   $productBulkEdit    The bulk edit model to save
     * @return bool
     * @throws Throwable
     */
    public function saveBulkEdit(ProductBulkEdit $bulkEdit): bool
    {
        if ($bulkEdit->id) {
            // find existing record
            $record = ProductBulkEditRecord::findOne($bulkEdit->id);

            if (!$record) {
                throw new Exception(Craft::t('No bulk edit record exists with the ID “{id}”',
                    ['id' => $bulkEdit->id]));
            }
        } else {
            // create new record
            $record = new ProductBulkEditRecord();
        }

        // Set bulk edit record fields

        // bulk edit properties
        $record->mcInput = $bulkEdit->mcInputRaw;
        $record->mcSkipped = join(', ', $bulkEdit->mcSkipped);
        $record->itemsUpdated = $bulkEdit->itemsUpdatedIds;

        // update fields
        $record->notice = $bulkEdit->notice;
        $record->permissionTags = $bulkEdit->permissionTagIds;
        $record->permissionTagsMethod = $bulkEdit->permissionTagsMethod;

        // $lineItemRecord->dateCreated = $lineItem->dateCreated;
        // $lineItemRecord->dateUpdated = $lineItem->dateUpdated;

        if (!$bulkEdit->hasErrors()) {
            $db = Craft::$app->getDb();
            $transaction = $db->beginTransaction();

            try {
                $success = $record->save(false);

                if ($success) {
                    $dateCreated = DateTimeHelper::toDateTime($record->dateCreated);
                    $dateUpdated = DateTimeHelper::toDateTime($record->dateUpdated);
                    $bulkEdit->dateCreated = $dateCreated;
                    $bulkEdit->dateUpdated = $dateUpdated;

                    if (!$bulkEdit->id) $bulkEdit->id = $record->id;

                    $transaction->commit();
                }
            } catch (Throwable $e) {
                $transaction->rollBack();
                throw $e;
            }

            // // Clear cache on save
            // if (isset($this->_lineItemsByOrderId[$lineItem->orderId])) {
            //     unset($this->_lineItemsByOrderId[$lineItem->orderId]);
            // }
            // if (isset($this->_lineItemsByGeneration[$lineItem->generation?->id])) {
            //     unset($this->_lineItemsByGeneration[$lineItem->generation?->id]);
            // }

            return $success;
        }

        return false;
    }


    /**
     * @param   Product $product
     * @param   array   $data
     */
    public function updateProduct(Product $product, array $data):bool {

        if (isset($data['notice'])) $product->setFieldValue('notice', $data['notice']);
        if (isset($data['permissionTags'])) {
            $value = $data['permissionTags'];
            $method = $data['permissionTagsMethod'] ?? null;

            if ($method == 'add') {
                $current = $product->permissionTags
                    ->select('id')
                    ->asArray()
                    ->column();
                $value = array_unique(array_merge($current, $value));
            }

            $product->setFieldValue('permissionTags', $value);
        };

        // make sure element saves!
        if (!Craft::$app->elements->saveElement($product)) return false;

        return true;
    } 

}