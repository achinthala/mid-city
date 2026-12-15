<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseEntryTypeMergeMigration;

/**
 * m260302_211854_merge_buttons3Block_into_buttonsBlock migration.
 */
class m260302_211854_merge_buttons3Block_into_buttonsBlock extends BaseEntryTypeMergeMigration
{
    public string $persistingEntryTypeUid = '860497d8-d560-4b7d-83c2-1e35127b7ca8';
    public string $outgoingEntryTypeUid = 'f4967017-0245-40a6-a081-150ae12d3b1d';
    public array $layoutElementUidMap = [
        '909b3e3c-a705-428d-853b-97b9f7799511' => '31f7900a-f9d7-4e5f-a09a-258afe8f1ef7',
    ];
}
