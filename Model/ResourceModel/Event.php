<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model\ResourceModel;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Event log. All dates are UTC "Y-m-d H:i:s" written explicitly by PHP.
 */
class Event extends AbstractDb
{
    public const TABLE = 'mconnect_guest_cart_guard_log';

    public const TYPE_FAILURE = 'failure';
    public const TYPE_ROUTE_BLOCKED = 'route_blocked';
    public const TYPE_GUEST_REFUSED = 'guest_refused';
    public const TYPE_LOCKED = 'locked';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'entity_id');
    }

    /**
     * @param array<string, mixed> $row
     */
    public function addEvent(array $row): void
    {
        $this->getConnection()->insert($this->getMainTable(), $row);
    }

    public function countFailures(string $column, string $value, string $sinceUtc): int
    {
        if (!in_array($column, ['cart_key', 'ip'], true) || $value === '') {
            return 0;
        }
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['cnt' => new Expression('COUNT(*)')])
            ->where($column . ' = ?', $value)
            ->where('event_type = ?', self::TYPE_FAILURE)
            ->where('created_at >= ?', $sinceUtc);
        return (int)$connection->fetchOne($select);
    }

    /**
     * @return array<string, int> event_type => count
     */
    public function countByTypeSince(string $sinceUtc): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['event_type', 'cnt' => new Expression('COUNT(*)')])
            ->where('created_at >= ?', $sinceUtc)
            ->group('event_type');
        $result = [];
        foreach ($connection->fetchPairs($select) as $type => $count) {
            $result[(string)$type] = (int)$count;
        }
        return $result;
    }

    /**
     * Delete rows older than the cutoff in batches. Returns the number of deleted rows.
     */
    public function deleteOlderThan(string $beforeUtc, int $batchSize = 1000, int $maxBatches = 100): int
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();
        $deleted = 0;
        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($table, ['entity_id'])
                    ->where('created_at < ?', $beforeUtc)
                    ->order('entity_id ASC')
                    ->limit($batchSize)
            );
            if (!$ids) {
                break;
            }
            $deleted += (int)$connection->delete($table, ['entity_id IN (?)' => $ids]);
            if (count($ids) < $batchSize) {
                break;
            }
        }
        return $deleted;
    }
}
