<?php

namespace modules\midcitycommerce\controllers;

use Carbon\Carbon;
use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\CommerceModule;
use modules\midcitycommerce\services\AccountInquiryService;

class AccountInquiryController extends Controller
{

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


    public function actionDetails() {

        //===== check user permission =====//
        $userSession = Craft::$app->getUser();
        /** @var User $user */
        $user = $userSession->getIdentity();

        if (!$user->can('mcc:view-account-inquiry')) throw new \Exception("You do not have permission to access this page", 403);
        //=================================//



        $ais = new AccountInquiryService();

        $query = (object)Craft::$app->request->getQueryParams();

        $results = $ais->eclipseAccountInquiry($query);

        return $this->asJson($results);
    }


    public function actionPrintInquiry() {
        return $this->renderTemplate('commerce/account-inquiry/_print', [
        ]);
    }
}