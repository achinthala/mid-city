<?php

namespace modules\midcitycommerce\controllers\admin;

use \Craft;
use craft\helpers\ArrayHelper;
use craft\helpers\StringHelper;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\elements\ProductPermissionTag;
use modules\midcitycommerce\services\ProductPermissionTagService;

class ProductCertificationsFieldLayoutController extends Controller
{
    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    public function actionEdit(): Response
    {
        return $this->renderTemplate('commerce/product-certifications/_edit-layouts', [
            'selectedSubnavItem' => 'settings',
            'selectedItem' => 'product-certification-fields',
        ]);
    }



    public function actionSave(): ?Response
    {



        // // Ensure the user has permission to save events
        $this->requirePermission('save-product-permission-tags');


        $fieldLayout = Craft::$app->getFields()->assembleLayoutFromPost();


        // check if field layout currently exists in project config
        if ($currentFieldLayout = Craft::$app->getProjectConfig()->get(ProductPermissionTagService::CONFIG_FIELDLAYOUT_KEY)) {
            $uid = array_key_first($currentFieldLayout);
        } else {
            $uid = StringHelper::UUID();
        }

        $configData = [$uid => $fieldLayout->getConfig()];
        Craft::$app->getProjectConfig()->set(ProductPermissionTagService::CONFIG_FIELDLAYOUT_KEY, $configData);



        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash('Field Layout Saved.');
        return $this->redirectToPostedUrl();
        
    }
}
