<?php

namespace modules\midcitycommerce\elements\actions;

use Carbon\Carbon;
use Craft;
use craft\base\ElementAction;
use craft\base\ElementInterface;
use craft\elements\Category;
use craft\elements\db\ElementQueryInterface;
use Throwable;

/**
 * Copy To Draft action for Notifications
 *
 * @author Eden Creative
 * @since 2.0.0
 */
class AssignProductCategory extends ElementAction
{
    /**
     * @var bool Whether to also duplicate the selected elements’ descendants
     */
    public bool $deep = false;

    /**
     * @var string|null The message that should be shown after the elements get saved
     */
    public ?string $successMessage = "The products have successfully been reassigned to the selected category";


    /**
     * @var int|null  The category the products should be assigned to
     */
    public $categoryId;


    /**
     * @inheritdoc
     */
    public function getTriggerLabel(): string
    {
        return "Assign Product Category";
    }

    /**
     * @inheritdoc
     */
    public function getTriggerHtml(): ?string
    {
        // Display input fields in the element index page
        return Craft::$app->getView()->renderTemplate(
            'commerce/_components/elementactions/AssignProductCategory/trigger'
        );
    }

    /**
     * @inheritdoc
     */
    public function getConfirmationMessage(): ?string
    {
        $catName = $this->categoryId;
        return "Are you sure you want to reassign the product category?";
    }

    /**
     * @inheritdoc
     */
    public function performAction(ElementQueryInterface $query): bool
    {
        if (!$this->categoryId) {
            $this->setMessage(Craft::t('app', 'A category ID is required to reassign.'));
            return false;
        }

        /** @var Entry[] $products */
        $products = $query->all();
        $successCount = 0;
        $failCount = 0;

        $category = Category::find()
            ->id($this->categoryId)
            ->one();
        
        if (!$category) {
            $this->setMessage(Craft::t('app', "Could not find the category with ID $this->categoryId."));
            return false;
        }

        foreach($products as $product) {
            
            $product->setFieldValue('productType', [$category->id]);

            if (Craft::$app->elements->saveElement($product)) {
                $successCount++;
            } else {
                $failCount++;
            }
        }

        // Did all of them fail?
        if ($successCount === 0) {
            $this->setMessage(Craft::t('app', 'Could not reassign product categories due to validation errors.'));
            return false;
        }

        if ($failCount === 0) {
            $this->setMessage(Craft::t('app', $this->successMessage));
        } else {
            $this->setMessage(Craft::t('app', 'Could not reassign all products due to validation errors.'));
        }

        return true;
    }

}
