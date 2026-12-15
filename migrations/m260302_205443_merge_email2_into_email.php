<?php

namespace craft\contentmigrations;

use Craft;
use craft\migrations\BaseFieldMergeMigration;

/**
 * m260302_205443_merge_email2_into_email migration.
 */
class m260302_205443_merge_email2_into_email extends BaseFieldMergeMigration
{
    public string $persistingFieldUid = '0302e25d-b8ec-4188-8a74-5c293f6272e9';
    public string $outgoingFieldUid = '271df03e-2b4b-459f-a469-aba7441b8138';
}
