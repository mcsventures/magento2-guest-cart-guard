<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * One row per locked cart or IP. All dates are UTC.
 */
class Lock extends AbstractDb
{
    public const TABLE = 'mconnect_guest_cart_guard_lock';
    public const TYPE_CART = 'cart';
    public const TYPE_IP = 'ip';

    protected function _construct()
    {
        $this->_init(self::TABLE, 'lock_id');
    }

    /**
     * Returns the first active lock among the given keys, or null.
     *
     * @param array<string, string> $keys lock_type => lock_value
     * @return array<string, mixed>|null
     */
    public function findActive(array $keys, string $nowUtc): ?array
    {
        $connection = $this->getConnection();
        $conditions = [];
        foreach ($keys as $type => $value) {
            if ($value === '') {
                continue;
            }
            $conditions[] = '(' . $connection->quoteInto('lock_type = ?', $type)
                . ' AND ' . $connection->quoteInto('lock_value = ?', $value) . ')';
        }
        if (!$conditions) {
            return null;
        }
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where(implode(' OR ', $conditions))
            ->where('locked_until > ?', $nowUtc)
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row ?: null;
    }

    public function getReleasedAt(string $type, string $value): ?string
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['released_at'])
            ->where('lock_type = ?', $type)
            ->where('lock_value = ?', $value)
            ->limit(1);
        $result = $connection->fetchOne($select);
        return $result ? (string)$result : null;
    }

    public function lock(string $type, string $value, int $failures, string $untilUtc, string $nowUtc): void
    {
        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            [
                'lock_type' => $type,
                'lock_value' => $value,
                'failures' => $failures,
                'locked_until' => $untilUtc,
                'updated_at' => $nowUtc,
            ],
            ['failures', 'locked_until', 'updated_at']
        );
    }

    public function release(int $lockId, string $nowUtc): bool
    {
        return (bool)$this->getConnection()->update(
            $this->getMainTable(),
            ['locked_until' => $nowUtc, 'released_at' => $nowUtc, 'updated_at' => $nowUtc],
            ['lock_id = ?' => $lockId, 'locked_until > ?' => $nowUtc]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(int $lockId): ?array
    {
        $connection = $this->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($this->getMainTable())->where('lock_id = ?', $lockId)
        );
        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getActive(string $nowUtc, int $limit = 200): array
    {
        $connection = $this->getConnection();
        return $connection->fetchAll(
            $connection->select()
                ->from($this->getMainTable())
                ->where('locked_until > ?', $nowUtc)
                ->order('locked_until DESC')
                ->limit($limit)
        );
    }

    public function deleteExpiredBefore(string $beforeUtc): int
    {
        return (int)$this->getConnection()->delete(
            $this->getMainTable(),
            ['locked_until < ?' => $beforeUtc]
        );
    }
}
