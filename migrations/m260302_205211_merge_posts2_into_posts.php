<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseFieldMergeMigration;

/**
 * m260302_205211_merge_posts2_into_posts migration.
 */
class m260302_205211_merge_posts2_into_posts extends BaseFieldMergeMigration
{
    public string $persistingFieldUid = 'c7fec22f-8f82-4893-9e33-dde994146767';
    public string $outgoingFieldUid = '8716e19d-3729-4aa7-b247-d18ccd8ae37e';
}
