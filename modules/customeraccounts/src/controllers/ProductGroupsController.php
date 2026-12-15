<?php

namespace modules\customeraccounts\controllers;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customeraccounts\elements\CustomerAccount;
use modules\customeraccounts\elements\ProductGroup;
use yii\web\BadRequestHttpException;


class ProductGroupsController extends Controller
{
    // Properties
    // =========================================================================

    // protected array|bool|int $allowAnonymous = ['index'];


    // Public Methods
    // =========================================================================


    public function actionIndex(): Response
    {
        return $this->renderTemplate('customeraccounts/product-groups/_index');
    }

    public function actionEdit(?int $groupId = null, ?ProductGroup $group = null): Response
    {
        // Ensure the user has permission to edit product-groups
        // $this->requirePermission('edit-product-groups');

        if (!$group) {
            // Are we editing an existing group?
            if ($groupId) {
                $group = ProductGroup::find()->id($groupId)->withLines()->withProductResource()->one();
                if (!$group) {
                    throw new BadRequestHttpException("Invalid product group ID: $groupId");
                }
            } else {
                // We're creating a new event
                $group = new ProductGroup();
            }
        }

        return $this->renderTemplate('customeraccounts/product-groups/_edit', [
            'productGroup' => $group,
        ]);
    }

    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        // $this->requirePermission('edit-product-groups');

        $groupId = $this->request->getBodyParam('groupId');

        if ($groupId) {
            $group = ProductGroup::find()->id($groupId)->one();
            if (!$group) {
                throw new BadRequestHttpException("Invalid product group ID: $groupId");
            }
        } else {
            $group = new ProductGroup();
        }

        // Populate the event with the form data
        $group->name = $this->request->getBodyParam('name');
        $group->category = $this->request->getBodyParam('category');
        $group->private = $this->request->getBodyParam('private', false);
        $group->description = $this->request->getBodyParam('description');


        // account ID is based on ECLIPSE ID, not on the element ID from the selector
        $accountSelector = $this->request->getBodyParam('accountId');
        $newAccountId = $accountSelector ? $accountSelector[0] : null;
        if ($newAccountId) {
            $newAccount = CustomerAccount::find()
                ->select('eclipse_id')
                ->id($newAccountId)
                ->asArray()
                ->column();
            
            $group->accountId = $newAccount[0] ?? null;

        } else {
            $group->accountId = null;
        }

        $ownerSelector = $this->request->getBodyParam('ownerId');
        $group->ownerId = $ownerSelector ? $ownerSelector[0] : null;


        // Try to save it
        if (!Craft::$app->elements->saveElement($group)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $group->getErrors()]);
            }

            $this->setFailFlash('Couldn’t save Product Group.');

            // Send the Product Group back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'group' => $group,
            ]);
            return null;
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        // $this->setSuccessFlash('Customer Account saved.');
        return $this->redirectToPostedUrl($group);
    }

    public function actionDelete(?int $groupId = null, ?ProductGroup $group = null): Response
    {
        // Ensure the user has permission to delete product groups
        // $this->requirePermission('delete-product-groups');

        if (!$group && !$groupId) {
            // get group ID from body params if not passed directly
            $groupId = $this->request->getBodyParam('groupId');

            if (!$groupId) {
                throw new BadRequestHttpException("A group ID is required");
            }
        }

        $group = $group ?? ProductGroup::find()->id($groupId)->one();
        if (!$group) {
            throw new BadRequestHttpException("Invalid product group ID: $groupId");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($group) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $group->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete Product Group.');

            // Send the Product Group back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'group' => $group,
            ]);
            return null;
        }


        return $this->redirectToPostedUrl($group);
    }

}
