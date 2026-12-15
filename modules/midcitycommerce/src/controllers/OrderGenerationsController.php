<?php

namespace modules\midcitycommerce\controllers;

use Carbon\Carbon;
use Craft;
use craft\elements\User;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\resources\OrdersExport;
use modules\midcitycommerce\helpers\UserHelper;
use modules\midcitycommerce\resources\excel\ExcelExport;
use modules\midcitycommerce\services\OrderGenerationService;

class OrderGenerationsController extends Controller
{
    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];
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

    public function actionIndex() {

        try {
            //check user permission
            $this->_requirePermission('mcc:view-order-history', "You do not have permission to view order history", 403);

            $ogs = new OrderGenerationService();
            $request = Craft::$app->request;

            $query = $ogs->filterResults($request);
            $res = $query->paginate($request->getQueryParam('page'));
            $res->items = $ogs->orderGenerationResource($res->items);

            return $this->asJson($res);

        } catch(\Exception $e) {
            $errorCode = $e->getCode() ?? 400;
            if (!in_array($errorCode, [400, 401, 403, 404, 300, 301, 500])) $errorCode = 500;
            Craft::$app->getResponse()->setStatusCode($errorCode);
            return $this->asJson([
                'errorCode' => $errorCode,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function actionSingle($generationId) {

        try {
            //check user permission
            $this->_requirePermission('mcc:view-order-history', "You do not have permission to view order history", 403);
    
            $ogs = new OrderGenerationService();
            $generation = $ogs->getOrderGenerationById($generationId);
    
    
            if (!$generation) throw new \Exception("Order not found");
    
            if ($generation?->billToId && $generation?->billToId != UserHelper::currentAccount()?->effectiveBillTo) throw new \Exception("You do not have access to this order", 404);
    
            return $this->asJson($ogs->orderGenerationDetailsResource($generation));

        } catch(\Exception $e) {
            $errorCode = $e->getCode() ?? 400;
            if (!in_array($errorCode, [400, 401, 403, 404, 300, 301, 500])) $errorCode = 500;
            Craft::$app->getResponse()->setStatusCode($errorCode);
            return $this->asJson([
                'errorCode' => $errorCode,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function actionExport() {

        try {

            //check user permission
            $this->_requirePermission('mcc:view-order-history', "You do not have permission to view order history", 403);
    
            $ogs = new OrderGenerationService();
    
            // Set php ini configs.
            set_time_limit(0);
            ini_set('memory_limit', '5G');
    
            
            $request = Craft::$app->request;
            $query = $ogs->filterResults($request);
            $orders = $query->all();
    
            // // Basic excel export
            $currentDate = Carbon::now()->toDateString();
            $exportName = 'Orders_Export_' . $currentDate;
    
            $ordersSheet = new OrdersExport($orders, $request);
            $export = new ExcelExport($ordersSheet);
    
            $filepath = $export->prepareResponse();
            $return = $this->response->sendFile($filepath, "$exportName.xlsx");
            
            // remove file after returning
            unlink($filepath);
            
            return $return;
            
        } catch(\Exception $e) {
            $errorCode = $e->getCode() ?? 400;
            if (!in_array($errorCode, [400, 401, 403, 404, 300, 301, 500])) $errorCode = 500;
            Craft::$app->getResponse()->setStatusCode($errorCode);
            return $this->asJson([
                'errorCode' => $errorCode,
                'error' => $e->getMessage(),
            ]);
        }
    }


    /**
     * Check user permission
     * @param   string  $permission
     * @param   string  $errorMessage   optional - defaults to "Forbidden"
     * @param   int     $errorCode      optional - defaults to 403
     * @throws  \Exception
     */
    private function _requirePermission(string $permission, string $errorMessage = "Forbidden", int $errorCode = 403):void {
        $userSession = Craft::$app->getUser();

        /** @var ?User $user */
        $user = $userSession->getIdentity();

        if (!$user || !$user->can($permission)) throw new \Exception($errorMessage, $errorCode);
    }
}
