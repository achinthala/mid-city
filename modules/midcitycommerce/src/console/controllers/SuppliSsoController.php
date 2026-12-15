<?php

namespace modules\midcitycommerce\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use modules\midcitycommerce\services\SuppliSsoSyncService;
use yii\console\ExitCode;

/**
 * Sync customers with View Account Inquiry into the Suppli SSO group.
 */
class SuppliSsoController extends Controller
{
    public $defaultAction = 'sync';

    /**
     * Preview changes without assigning groups.
     */
    public bool $dryRun = false;

    /**
     * Also remove users who are in the Suppli SSO group but no longer have View Account Inquiry.
     */
    public bool $removeExtras = true;

    public function options($actionID): array
    {
        $options = parent::options($actionID);

        if ($actionID === 'sync') {
            $options[] = 'dryRun';
            $options[] = 'removeExtras';
        }

        if ($actionID === 'unassign-all') {
            $options[] = 'dryRun';
        }

        return $options;
    }

    /**
     * Assign customers with View Account Inquiry to the Suppli SSO group.
     *
     * php craft commerce/suppli-sso/sync
     * php craft commerce/suppli-sso/sync --dry-run
     * php craft commerce/suppli-sso/sync --removeExtras=0
     */
    public function actionSync(): int
    {
        $service = new SuppliSsoSyncService();

        if (!$service->getGroup()) {
            $this->stderr("Suppli SSO user group not found.\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout($this->dryRun ? "Dry run: no groups will be changed.\n" : "Syncing Suppli SSO group...\n", Console::FG_YELLOW);

        $result = $service->syncAll($this->dryRun, $this->removeExtras);

        $this->stdout("Pending (to add): {$result['pending']}\n");
        $this->stdout("Extras (to remove): {$result['extras']}\n");
        $this->stdout("Added: {$result['added']}\n", Console::FG_GREEN);
        $this->stdout("Removed: {$result['removed']}\n", Console::FG_GREEN);
        $this->stdout("Unchanged: {$result['unchanged']}\n");

        if ($result['errors']) {
            $this->stderr("Errors:\n", Console::FG_RED);
            foreach ($result['errors'] as $error) {
                $this->stderr("  - {$error}\n", Console::FG_RED);
            }
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("Done.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * One-time: take every user out of the Suppli SSO group.
     * Commerce permissions stay on the user.
     *
     * php craft commerce/suppli-sso/unassign-all --dry-run
     * php craft commerce/suppli-sso/unassign-all
     */
    public function actionUnassignAll(): int
    {
        $service = new SuppliSsoSyncService();

        if (!$service->getGroup()) {
            $this->stderr("Suppli SSO user group not found.\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(
            $this->dryRun
                ? "Dry run: users will not be removed from the group.\n"
                : "Unassigning all users from the Suppli SSO group (commerce permissions kept)...\n",
            Console::FG_YELLOW
        );

        $result = $service->unassignAll($this->dryRun);

        $this->stdout("Users currently in group: {$result['total']}\n");
        $this->stdout("Unassigned: {$result['removed']}\n", Console::FG_GREEN);
        $this->stdout("Permissions preserved: {$result['preserved']}\n");

        if ($result['errors']) {
            $this->stderr("Errors:\n", Console::FG_RED);
            foreach ($result['errors'] as $error) {
                $this->stderr("  - {$error}\n", Console::FG_RED);
            }
            return ExitCode::UNSPECIFIED_ERROR;
        }

        if (!$this->dryRun) {
            $this->stdout(
                "Done. Do not run commerce/suppli-sso/sync until you want eligible customers added back.\n",
                Console::FG_YELLOW
            );
        } else {
            $this->stdout("Done.\n", Console::FG_GREEN);
        }

        return ExitCode::OK;
    }
}
