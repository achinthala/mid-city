<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseEntryTypeMergeMigration;

/**
 * m260302_212340_merge_buttons2Block_into_buttonsBlock migration.
 */
class m260302_212340_merge_buttons2Block_into_buttonsBlock extends BaseEntryTypeMergeMigration
{
    public string $persistingEntryTypeUid = '860497d8-d560-4b7d-83c2-1e35127b7ca8';
    public string $outgoingEntryTypeUid = '7635ffae-d0c6-4276-8f64-1ac6d3778570';
    public array $layoutElementUidMap = [
        '755f5708-c578-4b53-96e9-a23d41dfce2f' => '31f7900a-f9d7-4e5f-a09a-258afe8f1ef7',
    ];
}
