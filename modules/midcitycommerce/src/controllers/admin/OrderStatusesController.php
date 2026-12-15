<?php

namespace modules\midcitycommerce\controllers\admin;

use Craft;
use craft\web\Response;
use craft\web\Controller;
use modules\midcitycommerce\elements\OrderStatus;
use yii\web\BadRequestHttpException;

class OrderStatusesController extends Controller
{
    const SUB_NAV = 'order-statuses';

    // Properties
    // =========================================================================
    // protected array|bool|int $allowAnonymous = ['create'];


    // Public Methods
    // =========================================================================

    public function actionIndex()
    {
        return $this->renderTemplate('commerce/order-statuses/_index', [
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }

    /**
     * @param ?int              $id             id of the orderStatus element
     * @param ?OrderStatus   $orderStatus    OrderStatus Element
     */
    public function actionEdit(?int $id = null, ?OrderStatus $orderStatus = null)
    {

        // Ensure the user has permission to save customer accounts
        $this->requirePermission('manage-order-statuses');

        if (!$orderStatus) {
            // Are we editing an existing Order Status?
            if ($id) {
                $orderStatus = OrderStatus::find()->id($id)->one();
                if (!$orderStatus) {
                    throw new BadRequestHttpException("Invalid order status ID: $id");
                }
            } else {
                // We're creating a new order status
                $orderStatus = new OrderStatus();
            }
        }

        return $this->renderTemplate('commerce/order-statuses/_edit', [
            'orderStatus' => $orderStatus,
            'isNew' => !$orderStatus->id,
            'selectedSubnavItem' => self::SUB_NAV,
        ]);
    }


    public function actionSave(): ?Response
    {
        // Ensure the user has permission to save events
        $this->requirePermission('manage-order-statuses');

        $id = $this->request->getBodyParam('id');

        if ($id) {
            $orderStatus = OrderStatus::find()->id($id)->one();
            if (!$orderStatus) {
                throw new BadRequestHttpException("Invalid order status ID: $id");
            }
        } else {
            $orderStatus = new OrderStatus();
        }

        // Populate the event with the form data
        $orderStatus->title = $this->request->getBodyParam('title');
        $orderStatus->handle = $this->request->getBodyParam('handle');
        $orderStatus->letter = $this->request->getBodyParam('letter');

        $orderStatus->setFieldValuesFromRequest('fields');


        // Try to save it
        if (!Craft::$app->elements->saveElement($orderStatus)) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $orderStatus->getErrors()]);
            }

            $this->setFailFlash("Couldn't save order status.");

            // Send the Customer Account back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'orderStatus' => $orderStatus,
            ]);
            return null;
        }

        if ($this->request->acceptsJson) {
            return $this->asJson(['success' => true]);
        }

        $this->setSuccessFlash("Order Status \"$orderStatus->title\" saved.");
        return $this->redirectToPostedUrl($orderStatus);
    }

    public function actionDelete(?int $id = null, ?OrderStatus $orderStatus = null): Response
    {
        // Ensure the user has permission to delete Order Status
        $this->requirePermission('manage-order-statuses');

        if (!$orderStatus && !$id) {
            // get orderStatus ID from body params if not passed directly
            $id = $this->request->getBodyParam('id');

            if (!$id) {
                throw new BadRequestHttpException("A Order Status ID is required");
            }
        }

        $orderStatus = $orderStatus ?? OrderStatus::find()->id($id)->one();
        if (!$orderStatus) {
            throw new BadRequestHttpException("Invalid Order Status ID: $id");
        }


        // Try to delete it
        if (!Craft::$app->elements->deleteElement($orderStatus) ) {
            if ($this->request->acceptsJson) {
                return $this->asJson(['errors' => $orderStatus->getErrors()]);
            }

            $this->setFailFlash('Couldn’t delete Order Status.');

            // Send the Order Status back to the edit action
            Craft::$app->urlManager->setRouteParams([
                'orderStatus' => $orderStatus,
            ]);
            return null;
        }


        return $this->redirectToPostedUrl($orderStatus);
    }
}
