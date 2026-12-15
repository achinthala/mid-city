<?php

namespace modules\midcitycommerce\db;

/**
 * This class provides constants for defining mid-city commerce table names. Do not use these in migrations.
 */
abstract class Table
{
    const LINEITEMS = '{{%commerce_lineitems}}';
    const ORDERS = '{{%commerce_orders}}';
    const ORDER_STATUSES = '{{%commerce_order_statuses}}';
    const ORDER_GENERATIONS = '{{%commerce_order_generations}}';
    const SPEC_SEARCH_INDEX =  '{{%mc_product_specification_index}}';
    const BULK_EDITS =  '{{%mc_bulk_edits}}';
    const PRODUCT_GROUP_REPLACEMENT =  '{{%mc_product_group_replacement}}';
    const PRODUCT_GROUP_REPLACEMENT_ITEMS =  '{{%mc_product_group_replacement_items}}';
    const BUY_LINE_GROUPS = '{{%mc_buy_line_groups}}';

    public static function rawTableName($tableName) {
        return str_replace(['{{%', '}}'], '', $tableName);
    }
}
