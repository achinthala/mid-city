<?php

namespace modules\eclipse\controllers;

use Carbon\Carbon;
use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customapi\elements\Product;
use modules\eclipse\services\EclipseService;
use modules\eclipse\services\ProductsService;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\helpers\BuyLineHelper;
use modules\midcitycommerce\helpers\UserHelper;

class ProductsController extends Controller
{
    // protected array|bool|int $allowAnonymous = ['index', 'filter-options', 'search'];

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

    /**
     * DEPRECATED
     */
    public function actionInventory(): Response {
        $es = new EclipseService();
        
        $productId = Craft::$app->request->getQueryParam('productId');

        $result = $es->getProductInventory($productId);

        $return = [
            'total' => $result->totalWarehouseQty,
            'branches' => $es->formatBranchQtyResult($result->branchAvailableQuantity)
        ];

        return $this->asJson($return);
    }

    public function actionPriceInventory(): Response
    {
        $ps = new ProductsService();
        
        $productId = Craft::$app->request->getQueryParam('productId');

        if (!$productId) throw new \Exception("SERVER ERROR - product ID is required");

        // check that we have access to that product
        $currentAccount = UserHelper::currentAccount();
        $product = Product::find()->productId($productId)->one();
        if (!$product || !BuyLineHelper::accountCanAccess($currentAccount, $product)) {
            throw new \Error("Error - You do not have access to view pricing for this product.", 403);
        }

        $return = $ps->loadProducts([$productId]);

        return $this->asJson($return[0]);
    }

    public function actionPriceInventories(): Response
    {
        // $es = new EclipseService();
        $ps = new ProductsService();
        
        $productIds = Craft::$app->request->getQueryParam('productIds');
        $productIds = explode(',', $productIds);

        if (!count($productIds)) throw new \Exception("SERVER ERROR - please provide at least one product ID for this request");

        $return = $ps->loadProducts($productIds);


        return $this->asJson($return);
    }

}
