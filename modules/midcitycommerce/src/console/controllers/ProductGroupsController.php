<?php

namespace modules\midcitycommerce\console\controllers;

use craft\console\Controller;
use craft\elements\User;
use craft\helpers\Console;
use modules\customapi\elements\Product;
use modules\customapi\services\ProductGroupsService;
use modules\customeraccounts\elements\CustomerAccount;
use yii\console\ExitCode;
use yii\helpers\Json;

/**
 * 
 */
class ProductGroupsController extends Controller {

    public $defaultAction = 'help';


    public function options($actionID): array
    {
        $options = parent::options($actionID);

        return $options;
    }
    /**
     * Import product groups from a JSON file
     * Run with the following command: php craft commerce/product-groups/import
     * 
     */
    public function actionImport(string $file): int {

        $this->stdout("\nImport product groups...\n");

        $contents = file_get_contents($file);

        $data = Json::decode($contents, true);

        if (!$data) {
            $this->stdout("Could not read file", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $pgs = new ProductGroupsService();

        foreach ($data as $accountId => $groups) {

            // get customer account from account ID
            $acct = CustomerAccount::find()->eclipseId($accountId)->one();
            if (!$acct) {
                $this->stdout("could not find account: $accountId" . "\n", Console::FG_RED);
                continue;
            }

            // get super user or first user
            $user = $acct->superUser->one() ?? User::find()->customerAccount($acct)->one();
            if (!$user) {
                $this->stdout("could not find user for account: $accountId" . "\n", Console::FG_RED);
            }
            $this->stdout("account: $acct->title" . "\n", Console::FG_GREEN);
            $this->stdout("user: $user?->fullName" . "\n", Console::FG_GREEN);


            // loop through product groups and create
            foreach($groups as $key => $group) {

                $groupName = $group['name'];

                // if ($group['category']) {
                //     $groupName = $group['category'] . ' - ' . $group['name'];
                // }

                $groupParams = [
                    'groupName' => $groupName,
                    'category' => $group['category'],
                    'description' => "",
                    'private' => false,
                ];
                $results = $pgs->createGroup($groupParams, $user, $acct);
                $createdGroupId = $results['created_group']['id'] ?? null;

                $this->stdout("group: $key" . "\n", Console::FG_CYAN);

                foreach($group['products'] as $line) {
                    $this->stdout("prod id: " . $line['productId'] . "\n", Console::FG_YELLOW);

                    $item =  Product::find()->productId($line['productId'])->one();
                    if (!$item) continue;
                    $this->stdout("item id: " . $item->id . "\n", Console::FG_YELLOW);

                    $unit = Product::getUomByName($item)['um'];

                    $pgs->addToGroup($createdGroupId, $item->id, $line['qty'], $unit);
                }
            }

        }
            
        $this->stdout("Complete!\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * Output description to terminal
     * Run with the following command: php craft commerce/product-groups/help
     */
    public function actionHelp(): int
    {
        $this->stdout("****************************\n", Console::FG_GREEN);
        $this->stdout("Product Groups Command\n", Console::FG_GREEN);
        $this->stdout("****************************\n\n", Console::FG_GREEN);
        $this->stdout("Options:\n\n", Console::FG_GREEN);

        $this->stdout("uoms: php craft commerce/product-groups/import <\?file>", Console::FG_GREEN);
        $this->stdout("  -imports product groups from a json file\n\n", Console::FG_GREEN);

        return ExitCode::OK;
    }
}