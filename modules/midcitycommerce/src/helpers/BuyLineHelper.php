<?php
    
namespace modules\midcitycommerce\helpers;

use Craft;
use craft\elements\Entry;
use craft\elements\User;
use modules\customapi\elements\Product;
use modules\customeraccounts\elements\CustomerAccount;
use modules\midcitycommerce\elements\BuyLineGroup;
use modules\midcitycommerce\models\OrderGeneration;

class BuyLineHelper {


    /**
     * @param   BuyLineGroup[]|int[]    $groups
     * @param   mixed                   $buyLines
     * @return  array
     */
    public static function getAllBuyLines(array $groups, mixed $buyLines): array {

        $result = [];

        if (is_string($buyLines)) {
            $result = self::parseBuyLines($buyLines);
        } elseif (is_array($buyLines)) {
            $result = array_filter($buyLines);
        }

        $groups = self::normalizeGroupValues($groups);

        foreach($groups as $group) {
            $buyLines = $group->buyLineIdsArray;
            foreach($buyLines as $bl) {
                $result[] = $bl;
            }
        }


        return array_values(array_unique($result));

    }

    /**
     * Format a buy line selector field for use in an api response
     * @param   array|null  $data
     * @return  array|null
     */
    public static function formatBuyLineFieldForApi(?array $data): ?array {
        if (!$data) return null;

        $lines = self::getAllBuyLines($data['groups'], $data['buyLines']);
        
        return [
            'ids' => $lines,
            'restrictive' => $data['listIsRestrictive']
        ];
    }

    public static function accountCanAccess(?CustomerAccount $account, Entry $product): bool {
        if (!Product::isProduct($product)) return false;

        if (!$account) return true;

        if (!$account->restrictProductAccess) return true;

        $access = self::formatBuyLineFieldForApi($account->buyLineAccess);

        if ($access['restrictive']) {
            if (!$product->buyLineId) return true;
            return !in_array($product->buyLineId, $access['ids']);
        } else {
            if (!$product->buyLineId) return false;
            return in_array($product->buyLineId, $access['ids']);
        }
    }



    /**
     * @param   string
     * @return  array
     */
    private static function parseBuyLines(string $value): array {
        $values = explode(',', $value);
        $values = array_map('trim', $values);
        $values = array_filter($values);

        return $values;
    }

    /**
     * @param   int[]|BuyLineGroup[]    $groups
     * @return  array
     */
    private static function normalizeGroupValues(array $groups): array {

        if (!count($groups)) return $groups;

        if (is_numeric($groups[0])) {
            $groups = BuyLineGroup::find()
                ->id($groups)
                ->all();
        }

        if (!($groups[0] instanceof BuyLineGroup)) return [];

        return $groups;

    }

}