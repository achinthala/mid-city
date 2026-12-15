<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseEntryTypeMergeMigration;

/**
 * m260302_211924_merge_buttons4Block_into_buttons2Block migration.
 */
class m260302_211924_merge_buttons4Block_into_buttons2Block extends BaseEntryTypeMergeMigration
{
    public string $persistingEntryTypeUid = '7635ffae-d0c6-4276-8f64-1ac6d3778570';
    public string $outgoingEntryTypeUid = 'aa66024c-dc40-4a5b-b7e0-d3ba639243be';
    public array $layoutElementUidMap = [
        '242a171b-46b5-4ee4-826c-a5843a26d35f' => '755f5708-c578-4b53-96e9-a23d41dfce2f',
    ];
}
