<?php

namespace modules\customeraccounts\controllers;

use Craft;
use craft\helpers\ArrayHelper;
use craft\helpers\StringHelper;
use craft\web\Response;
use craft\web\Controller;

use modules\customeraccounts\elements\CustomerAccount;
use modules\customeraccounts\services\ConfigService;
use yii\web\BadRequestHttpException;


class FieldLayoutController extends Controller
{
    // Properties
    // =========================================================================

    // protected array|bool|int $allowAnonymous = ['index'];


    // Public Methods
    // =========================================================================


    public function actionEdit(): Response
    {
        return $this->renderTemplate('customeraccounts/_edit-layouts', [
            'selectedSubnavItem' => 'fields'
        ]);
    }


    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('save-customer-accounts');

        // ADD check for allow admin
        

        $fieldLayout = Craft::$app->getFields()->assembleLayoutFromPost();
        // $fieldLayout->type = CustomerAccount::class;


        // check if field layout currently exists in project config
        if ($currentFieldLayout = Craft::$app->getProjectConfig()->get(ConfigService::CONFIG_FIELDLAYOUT_KEY)) {
            $uid = array_key_first($currentFieldLayout);
        } else {
            $uid = StringHelper::UUID();
        }

        $configData = [$uid => $fieldLayout->getConfig()];
        Craft::$app->getProjectConfig()->set(ConfigService::CONFIG_FIELDLAYOUT_KEY, $configData);


        // Craft::$app->fields->saveLayout($fieldLayout);


        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash('Field Layout Saved.');
        return $this->redirectToPostedUrl();
    }
}
