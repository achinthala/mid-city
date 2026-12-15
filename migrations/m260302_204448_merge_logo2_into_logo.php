<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseFieldMergeMigration;

/**
 * m260302_204448_merge_logo2_into_logo migration.
 */
class m260302_204448_merge_logo2_into_logo extends BaseFieldMergeMigration
{
    public string $persistingFieldUid = 'db0a302a-9e28-45fc-8f52-cb1a8e79d235';
    public string $outgoingFieldUid = '12948922-98a7-409a-ad79-16a400abcb3b';
}
