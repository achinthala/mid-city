<?php

namespace modules\midcitycommerce\controllers;

use Carbon\Carbon;
use Craft;
use craft\elements\User;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\services\OrderService;

class OrdersController extends Controller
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

    public function actionCreate(): ?Response {
        Craft::$app->getResponse()->getHeaders()->set('Access-Control-Allow-Origin', '*');

        try {
            //check user permission
            $this->_requirePermission('mcc:submit-orders', "You do not have permission to submit orders", 403);
    
            $os = new OrderService();
    
            $query = (object)Craft::$app->request->getBodyParams();
            $order = $os->createNewOrder($query);

            //Google Analytics 4 Purchase Event Data
            $ga4Module = Craft::$app->getModule('ga4-purchase');
            $ga4PurchaseData = $ga4Module?->purchase->getPurchaseData($order);
    
            return $this->asJson([
                'success' => true,
                'data' => [
                    'order' => $order,
                    'invoiceURL' => $order->generations[0]?->invoiceURL ?? null,
                    'lineItems' => $order->getLineItems(),
                    'ga4Purchase' => $ga4PurchaseData,
                ]
            ]);
            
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
