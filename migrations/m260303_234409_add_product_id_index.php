<?php

namespace craft\contentmigrations;

use Craft;
use craft\base\FieldInterface;
use craft\db\Migration;
use craft\db\Table;


/**
 * m260303_234409_add_product_id_index migration.
 */
class m260303_234409_add_product_id_index extends Migration
{
    // The field handles we want to add database indexes for
    public const FIELD_HANDLES = [
        'productId',
    ];

    /**
     * @inheritdoc
     */
    public function safeUp(): bool
    {
        $fields = $this->targetFieldInstances();

        if (!$fields) {
            echo "No matching field instances found for handles: " . implode(', ', self::FIELD_HANDLES) . ".\n";
            return true;
        }

        foreach ($fields as $field) {
            $this->addIndexForField($field);
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown(): bool
    {
        foreach ($this->targetFieldInstances() as $field) {
            $this->dropIndexForField($field);
        }

        return true;
    }

    /**
     * @param FieldInterface $field
     */
    protected function addIndexForField(FieldInterface $field): void
    {
        $db = $this->getDb();
        $tableName = Table::ELEMENTS_SITES;
        $sql = $field->getValueSql();

        if (!$sql) {
            throw new \RuntimeException("Could not resolve value SQL for field `{$field->handle}`.");
        }

        $indexName = $this->getIndexNameForField($field);

        if ($db->getIsMysql() && $db->getIsMaria()) {
            $generatedColumn = $this->getGeneratedColumnNameForField($field);
            $rawTable = $db->getSchema()->getRawTableName($tableName);
            $quotedTable = $db->quoteTableName($rawTable);
            $columnType = $this->getMariaGeneratedColumnType($sql);

            $this->dropIndexIfExists($tableName, $indexName);
            if ($this->db->columnExists($tableName, $generatedColumn, true)) {
                $this->dropColumn($tableName, $generatedColumn);
            }

            $this->execute(sprintf(
                'ALTER TABLE %s ADD COLUMN `%s` %s AS (%s) STORED',
                $quotedTable,
                $generatedColumn,
                $columnType,
                $sql
            ));

            $this->createIndex($indexName, $tableName, ['siteId', $generatedColumn], false);

            return;
        }

        if ($db->getIsMysql()) {
            if (!preg_match('/^\s*CAST\(/i', $sql)) {
                $sql = "CAST($sql AS CHAR(255))";
            }

            $this->createIndex($indexName, $tableName, "( $sql )", false);

            return;
        }

        if ($db->getIsPgsql()) {
            $this->createIndex($indexName, $tableName, "( $sql )", false);

            return;
        }

        throw new \RuntimeException('Database type not supported for this migration.');
    }

    /**
     * @param FieldInterface $field
     * @return void
     */
    protected function dropIndexForField(FieldInterface $field): void
    {
        $indexName = $this->getIndexNameForField($field);

        $this->dropIndexIfExists(Table::ELEMENTS_SITES, $indexName);

        if ($this->db->getIsMysql() && $this->db->getIsMaria()) {
            $generatedColumn = $this->getGeneratedColumnNameForField($field);
            if ($this->db->columnExists(Table::ELEMENTS_SITES, $generatedColumn, true)) {
                $this->dropColumn(Table::ELEMENTS_SITES, $generatedColumn);
            }
        }
    }

    /**
     * @param FieldInterface $field
     * @return string
     */
    protected function getIndexNameForField(FieldInterface $field): string
    {
        $uid = $field->layoutElement?->uid;
        if (!$uid) {
            throw new \RuntimeException("Field `{$field->handle}` is missing a layout element UID.");
        }

        return 'idx_es_' . $field->handle . '_' . substr(md5($uid), 0, 10);
    }

    protected function getGeneratedColumnNameForField(FieldInterface $field): string
    {
        $uid = $field->layoutElement?->uid;
        if (!$uid) {
            throw new \RuntimeException("Field `{$field->handle}` is missing a layout element UID.");
        }

        return 'idx_' . $field->handle . '_' . substr(str_replace('-', '', $uid), 0, 12);
    }

    /**
     * @return FieldInterface[]
     */
    private function targetFieldInstances(): array
    {
        $instances = [];
        $seen = [];

        foreach (Craft::$app->getEntries()->getAllEntryTypes() as $entryType) {
            foreach ($entryType->getCustomFields() as $customField) {
                if (!in_array($customField->handle, self::FIELD_HANDLES, true)) {
                    continue;
                }

                $uid = $customField->layoutElement?->uid;
                if (!$uid || isset($seen[$uid])) {
                    continue;
                }

                $seen[$uid] = true;
                $instances[] = $customField;
            }
        }

        return $instances;
    }

    private function getMariaGeneratedColumnType(string $sql): string
    {
        if (preg_match('/CAST\s*\(.*\s+AS\s+([A-Z]+(?:\(\d+(?:\s*,\s*\d+)?\))?)\s*\)/i', $sql, $matches)) {
            return strtoupper($matches[1]);
        }

        return 'VARCHAR(255)';
    }
}
