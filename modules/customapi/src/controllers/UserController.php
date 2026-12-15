<?php

namespace modules\customapi\controllers;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customapi\CustomApiModule;
use modules\customapi\services\UserService;

class UserController extends Controller
{
    // Properties
    // =========================================================================



    // Public Methods
    // =========================================================================

    public function actionUpdate(): Response
    {
        $this->requireLogin();

        try {

            $usrv = new UserService();
            $res = $usrv->updateUser(Craft::$app->request);

            if (!$res->success) {
                Craft::$app->getResponse()->setStatusCode(400);
                return $this->asJson([
                    'errorCode' => 400,
                    'message' => 'Could not save user',
                    'errors' => $res->errors,
                ]);
            }

            return $this->asJson($res);

        } catch (\Exception $e) {
            Craft::$app->getResponse()->setStatusCode(400);
            return $this->asJson([
                'errorCode' => 400,
                'error' => $e->getMessage()
            ]);
        }
    }
}
