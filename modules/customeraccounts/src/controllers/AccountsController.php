<?php

namespace modules\customeraccounts\controllers;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\customeraccounts\CustomerAccountsModule;

use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\helpers\UserHelper;
use yii\web\BadRequestHttpException;


class AccountsController extends Controller
{
    // Properties
    // =========================================================================

    // protected array|bool|int $allowAnonymous = ['index'];


    // Public Methods
    // =========================================================================


    public function actionIndex(): Response
    {
        return $this->renderTemplate('customeraccounts/_index');
    }

    public function actionEdit(?int $accountId = null, ?CustomerAccount $account = null): Response
    {
        // Ensure the user has permission to save customer accounts
        $this->requirePermission('save-customer-accounts');

        if (!$account) {
            // Are we editing an existing account?
            if ($accountId) {
                $account = CustomerAccount::find()->id($accountId)->one();
                if (!$account) {
                    throw new BadRequestHttpException("Invalid customer account ID: $accountId");
                }
            } else {
                // We're creating a new event
                $account = new CustomerAccount();
            }
        }

        return $this->renderTemplate('customeraccounts/_edit', [
            'customerAccount' => $account,
        ]);
    }

    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('save-customer-accounts');

        $originalBillToId = null;

        $accountId = $this->request->getBodyParam('accountId');

        if ($accountId) {
            $account = CustomerAccount::find()->id($accountId)->one();
            if (!$account) {
                throw new BadRequestHttpException("Invalid customer account ID: $accountId");
            }
            $originalBillToId = $account->billToId;
        } else {
            $account = new CustomerAccount();
        }

        // Populate the event with the form data
        $account->title = $this->request->getBodyParam('title');
        $account->eclipse_id = $this->request->getBodyParam('eclipse_id');
        $account->setFieldValuesFromRequest('fields');


        // Try to save it
        if (!Craft::$app->elements->saveElement($account)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $account->getErrors()]);
            }

            $this->setFailFlash('Couldn’t save Customer Account.');

            // Send the Customer Account back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'account' => $account,
            ]);
            return null;
        }

        if ($account->billToId != $originalBillToId) {
            error_log("account #$account->id updated: billToId changed from $originalBillToId to $account->billToId");
            $currentUser = UserHelper::authUser();
            if ($currentUser) {
                error_log("change applied by user #$currentUser->id");
            }
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash('Customer Account saved.');
        return $this->redirectToPostedUrl($account);
    }

    public function actionDelete(?int $accountId = null, ?CustomerAccount $account = null): Response
    {
        // Ensure the user has permission to delete customer accounts
        $this->requirePermission('delete-customer-accounts');

        if (!$account && !$accountId) {
            // get account ID from body params if not passed directly
            $accountId = $this->request->getBodyParam('accountId');

            if (!$accountId) {
                throw new BadRequestHttpException("A user ID is required");
            }
        }

        $account = $account ?? CustomerAccount::find()->id($accountId)->one();
        if (!$account) {
            throw new BadRequestHttpException("Invalid customer account ID: $accountId");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($account) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $account->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete Customer Account.');

            // Send the Customer Account back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'accountId' => $account->id,
            ]);
            return null;
        }


        return $this->redirectToPostedUrl($account);
    }

}
