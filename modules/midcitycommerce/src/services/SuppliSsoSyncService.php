<?php

namespace modules\midcitycommerce\services;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\db\Table;
use craft\elements\User;
use craft\models\UserGroup;
use modules\midcitycommerce\CommerceModule;

class SuppliSsoSyncService extends Component
{
    public const GROUP_HANDLE = 'suppliSso';
    public const PERMISSION = 'mcc:view-account-inquiry';

    private bool $syncing = false;

    /**
     * Skip add-back on permission save while a one-time unassign is running.
     */
    private bool $pausePermissionSync = false;

    /**
     * @return array{
     *     added: int,
     *     removed: int,
     *     unchanged: int,
     *     errors: string[],
     *     dryRun: bool,
     *     pending: int,
     *     extras: int
     * }
     */
    public function syncAll(bool $dryRun = false, bool $removeExtras = true): array
    {
        @set_time_limit(0);

        $result = [
            'added' => 0,
            'removed' => 0,
            'unchanged' => 0,
            'errors' => [],
            'dryRun' => $dryRun,
            'pending' => 0,
            'extras' => 0,
        ];

        $group = $this->getGroup();
        if (!$group) {
            $result['errors'][] = 'The Suppli SSO user group could not be found.';
            return $result;
        }

        $pendingIds = $this->getPendingUserIds();
        $extraIds = $this->getExtraUserIds();

        $result['pending'] = count($pendingIds);
        $result['extras'] = count($extraIds);

        foreach ($this->usersByIds($pendingIds) as $user) {
            if ($dryRun) {
                $result['added']++;
                continue;
            }

            try {
                if ($this->setGroupMembership($user, true)) {
                    $result['added']++;
                } else {
                    $result['unchanged']++;
                }
            } catch (\Throwable $e) {
                $result['errors'][] = "Failed to add {$user->username}: {$e->getMessage()}";
            }
        }

        if ($removeExtras) {
            foreach ($this->usersByIds($extraIds) as $user) {
                if ($dryRun) {
                    $result['removed']++;
                    continue;
                }

                try {
                    if ($this->setGroupMembership($user, false)) {
                        $result['removed']++;
                    } else {
                        $result['unchanged']++;
                    }
                } catch (\Throwable $e) {
                    $result['errors'][] = "Failed to remove {$user->username}: {$e->getMessage()}";
                }
            }
        }

        if (!$dryRun) {
            CommerceModule::log(
                sprintf(
                    'Suppli SSO sync complete: added=%d removed=%d unchanged=%d errors=%d',
                    $result['added'],
                    $result['removed'],
                    $result['unchanged'],
                    count($result['errors'])
                ),
                'suppli-sso'
            );
        }

        return $result;
    }

    /**
     * If the user should not have View Account Inquiry, drop the Suppli SSO
     * group first so Craft/Feed Me then save remaining permissions as direct
     * checkboxes instead of inheriting them only from the group.
     */
    public function prepareForPermissionSave(User $user, bool $shouldHaveAccountInquiry): void
    {
        if ($this->pausePermissionSync || $shouldHaveAccountInquiry || !$user->id || $user->admin) {
            return;
        }

        $group = $this->getGroup();
        if (!$group || !$user->isInGroup($group)) {
            return;
        }

        try {
            $this->setGroupMembership($user, false);
        } catch (\Throwable $e) {
            CommerceModule::log(
                "Suppli SSO group remove-before-save failed for user {$user->id}: {$e->getMessage()}",
                'suppli-sso'
            );
        }
    }

    /**
     * Sync a single user after a permission or profile change.
     */
    public function syncUser(User $user): void
    {
        if ($this->pausePermissionSync || $this->syncing || !$user->id || $user->admin) {
            return;
        }

        $group = $this->getGroup();
        if (!$group) {
            return;
        }

        $hasDirectPermission = $this->hasDirectAccountInquiryPermission($user->id);
        $hasCustomerAccount = (bool)$user->customerAccount->one();
        $inGroup = $user->isInGroup($group);

        try {
            if ($hasDirectPermission && $hasCustomerAccount && !$inGroup) {
                $this->setGroupMembership($user, true);
            } elseif (!$hasDirectPermission && $inGroup) {
                $this->setGroupMembership($user, false);
            }
        } catch (\Throwable $e) {
            CommerceModule::log(
                "Suppli SSO sync failed for user {$user->id}: {$e->getMessage()}",
                'suppli-sso'
            );
        }
    }

    /**
     * One-time: remove every user from the Suppli SSO group.
     * Copies any commerce permissions that currently come from that group
     * onto the user first, so checkboxes are unchanged.
     *
     * @return array{removed: int, preserved: int, errors: string[], dryRun: bool, total: int}
     */
    public function unassignAll(bool $dryRun = false): array
    {
        @set_time_limit(0);

        $result = [
            'removed' => 0,
            'preserved' => 0,
            'errors' => [],
            'dryRun' => $dryRun,
            'total' => 0,
        ];

        $group = $this->getGroup();
        if (!$group) {
            $result['errors'][] = 'The Suppli SSO user group could not be found.';
            return $result;
        }

        $userIds = $this->getGroupUserIds();
        $result['total'] = count($userIds);

        $this->pausePermissionSync = true;

        try {
            foreach ($this->usersByIds($userIds) as $user) {
                if ($dryRun) {
                    $result['removed']++;
                    continue;
                }

                try {
                    $this->copySuppliGroupPermissionsToUser($user, $group);
                    $result['preserved']++;

                    if ($this->setGroupMembership($user, false)) {
                        $result['removed']++;
                    }
                } catch (\Throwable $e) {
                    $result['errors'][] = "Failed to unassign {$user->username}: {$e->getMessage()}";
                }
            }
        } finally {
            $this->pausePermissionSync = false;
        }

        if (!$dryRun) {
            CommerceModule::log(
                sprintf(
                    'Suppli SSO unassign-all complete: removed=%d preserved=%d errors=%d',
                    $result['removed'],
                    $result['preserved'],
                    count($result['errors'])
                ),
                'suppli-sso'
            );
        }

        return $result;
    }

    public function getGroup(): ?UserGroup
    {
        return Craft::$app->getUserGroups()->getGroupByHandle(self::GROUP_HANDLE);
    }

    /**
     * Customers with View Account Inquiry who are not in the Suppli SSO group.
     */
    public function getPendingUsersQuery(): \craft\elements\db\UserQuery
    {
        $ids = $this->getPendingUserIds();

        return User::find()
            ->id($ids ?: [0])
            ->status(['active'])
            ->admin(false)
            ->with(['customerAccount'])
            ->orderBy(['username' => SORT_ASC]);
    }

    /**
     * Users in the Suppli SSO group who no longer have the direct permission.
     */
    public function getExtraUsersQuery(): \craft\elements\db\UserQuery
    {
        $ids = $this->getExtraUserIds();

        return User::find()
            ->id($ids ?: [0])
            ->status(null)
            ->with(['customerAccount'])
            ->orderBy(['username' => SORT_ASC]);
    }

    /**
     * @return int[]
     */
    public function getPendingUserIds(): array
    {
        $eligibleIds = $this->getEligibleCustomerUserIds();
        $groupUserIds = $this->getGroupUserIds();

        return array_values(array_diff($eligibleIds, $groupUserIds));
    }

    /**
     * @return int[]
     */
    public function getExtraUserIds(): array
    {
        $eligibleIds = $this->getEligibleCustomerUserIds();
        $groupUserIds = $this->getGroupUserIds();

        return array_values(array_diff($groupUserIds, $eligibleIds));
    }

    public function hasDirectAccountInquiryPermission(int $userId): bool
    {
        return (new Query())
            ->from(['p_u' => Table::USERPERMISSIONS_USERS])
            ->innerJoin(['p' => Table::USERPERMISSIONS], '[[p.id]] = [[p_u.permissionId]]')
            ->where([
                'p_u.userId' => $userId,
                'p.name' => strtolower(self::PERMISSION),
            ])
            ->exists();
    }

    /**
     * @return int[]
     */
    private function getEligibleCustomerUserIds(): array
    {
        $permissionUserIds = $this->getUserIdsWithDirectPermission();
        if (!$permissionUserIds) {
            return [];
        }

        $field = Craft::$app->fields->getFieldByHandle('customerAccount');
        if (!$field) {
            return [];
        }

        return User::find()
            ->id($permissionUserIds)
            ->status(['active'])
            ->admin(false)
            ->andWhere([
                'users.id' => (new Query())
                    ->select(['sourceId'])
                    ->from([Table::RELATIONS])
                    ->where(['fieldId' => $field->id]),
            ])
            ->ids();
    }

    /**
     * @return int[]
     */
    private function getUserIdsWithDirectPermission(): array
    {
        return array_map('intval', (new Query())
            ->select(['p_u.userId'])
            ->distinct()
            ->from(['p_u' => Table::USERPERMISSIONS_USERS])
            ->innerJoin(['p' => Table::USERPERMISSIONS], '[[p.id]] = [[p_u.permissionId]]')
            ->where(['p.name' => strtolower(self::PERMISSION)])
            ->column());
    }

    /**
     * @return int[]
     */
    private function getGroupUserIds(): array
    {
        $group = $this->getGroup();
        if (!$group) {
            return [];
        }

        // Use the element query so counts match users Craft can still load
        // (excludes soft-deleted / orphan usergroups_users rows).
        return array_map('intval', User::find()
            ->groupId([$group->id])
            ->status(null)
            ->ids());
    }

    /**
     * Users currently in the Suppli SSO group who are not eligible (for UI).
     *
     * @return User[]
     */
    public function getExtraUsers(): array
    {
        return $this->usersByIds($this->getExtraUserIds());
    }

    /**
     * @param int[] $ids
     * @return User[]
     */
    private function usersByIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $users = [];
        foreach (array_chunk($ids, 100) as $chunk) {
            foreach (User::find()->id($chunk)->status(null)->all() as $user) {
                $users[] = $user;
            }
        }

        // Stable username order for the Tools page.
        usort(
            $users,
            static fn(User $a, User $b) => strcasecmp((string)$a->username, (string)$b->username)
        );

        return $users;
    }

    /**
     * Keep the user's existing direct permissions, and copy any permissions
     * still attached to the Suppli SSO group so they are not lost on unassign.
     */
    private function copySuppliGroupPermissionsToUser(User $user, UserGroup $group): void
    {
        if (!$user->id) {
            return;
        }

        $direct = $this->getDirectPermissionNames($user->id);
        $fromGroup = array_map(
            'strtolower',
            Craft::$app->getUserPermissions()->getPermissionsByGroupId($group->id)
        );

        $merged = array_values(array_unique(array_merge($direct, $fromGroup)));
        sort($merged);

        $directSorted = $direct;
        sort($directSorted);

        if ($merged === $directSorted) {
            return;
        }

        Craft::$app->getUserPermissions()->saveUserPermissions($user->id, $merged);
    }

    /**
     * @return string[]
     */
    public function getDirectPermissionNames(int $userId): array
    {
        return array_map('strtolower', (new Query())
            ->select(['p.name'])
            ->from(['p' => Table::USERPERMISSIONS])
            ->innerJoin(['p_u' => Table::USERPERMISSIONS_USERS], '[[p_u.permissionId]] = [[p.id]]')
            ->where(['p_u.userId' => $userId])
            ->column());
    }

    /**
     * True when the CP save is taking this user out of the Suppli SSO group.
     */
    public function isLeavingSuppliGroup(User $user, array $postedGroupIds): bool
    {
        $group = $this->getGroup();
        if (!$group || !$user->id || $user->admin) {
            return false;
        }

        if (!$user->isInGroup($group)) {
            return false;
        }

        $postedGroupIds = array_map('intval', $postedGroupIds);

        return !in_array((int)$group->id, $postedGroupIds, true);
    }

    /**
     * Craft does not post greyed-out group permissions. If the only posted
     * value is empty, keep the user's existing direct checkboxes.
     */
    public function postedPermissionsOrDirect(User $user, mixed $posted): array
    {
        if (is_array($posted) && $posted !== []) {
            return array_values(array_unique(array_map('strtolower', $posted)));
        }

        return $this->getDirectPermissionNames((int)$user->id);
    }

    private function setGroupMembership(User $user, bool $shouldBeMember): bool
    {
        $group = $this->getGroup();
        if (!$group || !$user->id) {
            return false;
        }

        $currentIds = array_map(
            static fn(UserGroup $current) => (int)$current->id,
            $user->getGroups()
        );
        $isMember = in_array((int)$group->id, $currentIds, true);

        if ($shouldBeMember === $isMember) {
            return false;
        }

        if ($shouldBeMember) {
            $currentIds[] = (int)$group->id;
        } else {
            $currentIds = array_values(array_filter(
                $currentIds,
                static fn(int $id) => $id !== (int)$group->id
            ));
        }

        $this->syncing = true;
        try {
            $saved = Craft::$app->getUsers()->assignUserToGroups($user->id, $currentIds);
            if ($saved) {
                $user->setGroups(Craft::$app->getUserGroups()->getGroupsByUserId($user->id));
            }
            return $saved;
        } finally {
            $this->syncing = false;
        }
    }
}
