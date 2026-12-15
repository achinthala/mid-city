<?php

namespace modules\customapi\controllers;

use Carbon\Carbon;
use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customapi\CustomApiModule;
use modules\customapi\resources\ProductGroupExport;
use modules\customapi\services\ProductGroupsService;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\elements\Order;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\resources\excel\ExcelExport;
use modules\midcitycommerce\services\OrderGenerationService;

class ProductGroupsController extends Controller
{
    // Properties
    // =========================================================================

    private $_startTime;


    // Hooks
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function beforeAction($action): bool
    {
        $this->_startTime = Carbon::now();
        return parent::beforeAction($action);
    }

    /**
     * @inheritdoc
     */
    public function afterAction($action, $result)
    {
        if ($this->_startTime) {
            $totalTime = Carbon::now()->diffInMilliseconds($this->_startTime);
            CommerceModule::log($action->uniqueId . ": $totalTime ms", "endpoints");
        }
        return $result;
    }



    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        $pgs = new ProductGroupsService();

        $res = $pgs->getGroups();

        return $this->asJson($res);
    }

    /**
     * Can pass the following parameters through the request object:
     * - **`groupName`** – The title of the group (stored as groupName)
     * - **`description`** – The description of the group
     */
    public function actionCreate()
    {
        $pgs = new ProductGroupsService();
        $params = $this->request->getBodyParams();
        $res = $pgs->createGroup($params);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionShow(int $groupId)
    {
        $pgs = new ProductGroupsService();

        $res = $pgs->getGroupDetails($groupId);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionAdd(int $groupId)
    {
        $pgs = new ProductGroupsService();

        $productId = Craft::$app->request->getBodyParam('productId');
        $qty = Craft::$app->request->getBodyParam('quantity');
        $unit = Craft::$app->request->getBodyParam('unit');
        $detailedResponse = Craft::$app->request->getBodyParam('return_details', false);

        if (!$productId) throw new \Exception("A Product ID is required", 400);

        $res = $pgs->addToGroup($groupId, $productId, $qty, $unit, $detailedResponse);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionAddMultiple(int $groupId)
    {
        $pgs = new ProductGroupsService();

        $detailedResponse = Craft::$app->request->getBodyParam('return_details', false);
        $products = Craft::$app->request->getBodyParam('products', null);

        if (!$products) throw new \Exception("missing property 'products' is required", 400);
        if (!is_array($products)) throw new \Exception("property 'products' must be of type 'array'. Type '" . gettype($products) . "' found.", 400);

        $res = $pgs->addMultipleToGroup($groupId, $products, $detailedResponse);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionUpdate(int $groupId)
    {
        $pgs = new ProductGroupsService();

        $params = Craft::$app->request->getBodyParams();

        $res = $pgs->updateGroupDetails($groupId, $params);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionExport(int $groupId)
    {
        $pgs = new ProductGroupsService();
        // $params = Craft::$app->request->getBodyParams();

        // Set php ini configs.
        set_time_limit(0);
        ini_set('memory_limit', '5G');

        $productGroup = $pgs->getGroupById($groupId);

        // // Basic excel export
        $currentDate = Carbon::now()->toDateString();
        $exportName = 'Product_Group_' . $currentDate;

        $productGroupSheet = new ProductGroupExport($productGroup);
        $export = new ExcelExport($productGroupSheet);

        $filepath = $export->prepareResponse();
        $return = $this->response->sendFile($filepath, "$exportName.xlsx");

        // remove file after returning
        unlink($filepath);

        return $return;
    }

    /**
     * @param int $groupId
     */
    public function actionRemove(int $groupId)
    {
        $pgs = new ProductGroupsService();

        $products = Craft::$app->request->getBodyParam('products') ?? [];

        $res = $pgs->deleteLinesFromGroup($groupId, $products);

        return $this->asJson($res);
    }

    /**
     * @param int $groupId
     */
    public function actionDestroy(int $groupId)
    {

        $pgs = new ProductGroupsService();

        $res = $pgs->deleteGroup($groupId);

        return $this->asJson($res);
    }
}
