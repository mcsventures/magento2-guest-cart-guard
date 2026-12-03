<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Cron;

use Mconnect\GuestCartGuard\Model\Config;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event as EventResource;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;
use Psr\Log\LoggerInterface;

/**
 * Daily: delete log rows older than the retention period (at most 100,000 per run)
 * and lock rows that expired more than one day ago.
 */
class Cleanup
{
    /** @var Config */
    private $config;

    /** @var EventResource */
    private $eventResource;

    /** @var LockResource */
    private $lockResource;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        EventResource $eventResource,
        LockResource $lockResource,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->eventResource = $eventResource;
        $this->lockResource = $lockResource;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        try {
            $started = microtime(true);
            $beforeUtc = gmdate('Y-m-d H:i:s', time() - $this->config->getRetentionDays() * 86400);
            $deleted = $this->eventResource->deleteOlderThan($beforeUtc);
            $locks = $this->lockResource->deleteExpiredBefore(gmdate('Y-m-d H:i:s', time() - 86400));
            if ($deleted > 0 || $locks > 0) {
                $this->logger->info('Guest Cart Guard cleanup', [
                    'log_rows' => $deleted,
                    'lock_rows' => $locks,
                    'before_utc' => $beforeUtc,
                    'seconds' => round(microtime(true) - $started, 2),
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Guest Cart Guard cleanup failed: ' . $e->getMessage());
        }
    }
}
