<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\GuestCartGuard\Model\Config;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event as EventResource;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event\Collection;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event\CollectionFactory;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;

class Log implements ArgumentInterface
{
    public const PAGE_SIZE = 50;

    /** @var CollectionFactory */
    private $collectionFactory;

    /** @var EventResource */
    private $eventResource;

    /** @var LockResource */
    private $lockResource;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var Config */
    private $config;

    /** @var Collection|null */
    private $collection;

    public function __construct(
        CollectionFactory $collectionFactory,
        EventResource $eventResource,
        LockResource $lockResource,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        Config $config
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->eventResource = $eventResource;
        $this->lockResource = $lockResource;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->config = $config;
    }

    public function isAnyFeatureEnabled(): bool
    {
        return $this->config->isAnyFeatureEnabled();
    }

    /**
     * @return array<string, string>
     */
    public function getEventTypes(): array
    {
        return [
            EventResource::TYPE_FAILURE => (string)__('Failed attempt'),
            EventResource::TYPE_LOCKED => (string)__('Locked out'),
            EventResource::TYPE_ROUTE_BLOCKED => (string)__('Route blocked'),
            EventResource::TYPE_GUEST_REFUSED => (string)__('Guest checkout refused'),
        ];
    }

    public function getEventLabel(string $type): string
    {
        $types = $this->getEventTypes();
        return $types[$type] ?? $type;
    }

    public function getChannelLabel(string $channel): string
    {
        $labels = ['rest' => 'REST', 'rest_async' => 'REST (async)', 'soap' => 'SOAP', 'graphql' => 'GraphQL'];
        return $labels[$channel] ?? $channel;
    }

    /**
     * @return array<string, int>
     */
    public function getLast24hCounts(): array
    {
        try {
            return $this->eventResource->countByTypeSince(gmdate('Y-m-d H:i:s', time() - 86400));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getActiveLocks(): array
    {
        try {
            return $this->lockResource->getActive(gmdate('Y-m-d H:i:s'));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    public function getFilters(): array
    {
        $type = (string)$this->request->getParam('type', '');
        if (!isset($this->getEventTypes()[$type])) {
            $type = '';
        }
        $ip = trim((string)$this->request->getParam('ip', ''));
        $cart = trim((string)$this->request->getParam('cart', ''));
        return [
            'type' => $type,
            'ip' => substr($ip, 0, 45),
            'cart' => substr($cart, 0, 64),
        ];
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        $last = $this->getLastPage();
        if ($page < 1) {
            return 1;
        }
        return $page > $last ? $last : $page;
    }

    public function getTotal(): int
    {
        return (int)$this->getBaseCollection()->getSize();
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getRows(): Collection
    {
        $collection = $this->getBaseCollection();
        $collection->setPageSize(self::PAGE_SIZE);
        $collection->setCurPage($this->getCurrentPage());
        return $collection;
    }

    /**
     * @param array<string, string>|null $filters
     */
    public function getPageUrl(int $page, ?array $filters = null): string
    {
        $filters = $filters === null ? $this->getFilters() : $filters;
        $params = ['p' => $page];
        foreach ($filters as $key => $value) {
            if ($value !== '') {
                $params[$key] = $value;
            }
        }
        return $this->urlBuilder->getUrl('mconnect_guestcartguard/log/index', ['_query' => $params]);
    }

    public function getFilterActionUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_guestcartguard/log/index');
    }

    public function getConfirmUrl(int $lockId): string
    {
        return $this->urlBuilder->getUrl('mconnect_guestcartguard/lock/confirm', ['id' => $lockId]);
    }

    public function getReleaseUrl(int $lockId): string
    {
        return $this->urlBuilder->getUrl('mconnect_guestcartguard/lock/release', ['id' => $lockId]);
    }

    public function getBackUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_guestcartguard/log/index');
    }

    public function getConfigUrl(): string
    {
        return $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_guest_cart_guard']);
    }

    public function shortKey(string $cartKey): string
    {
        return strlen($cartKey) > 12 ? substr($cartKey, 0, 12) . '...' : $cartKey;
    }

    public function formatDate(?string $utc): string
    {
        if (!$utc) {
            return '';
        }
        try {
            return (string)$this->timezone->formatDateTime(
                new \DateTime($utc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            );
        } catch (\Throwable $e) {
            return $utc . ' UTC';
        }
    }

    private function getBaseCollection(): Collection
    {
        if ($this->collection === null) {
            $collection = $this->collectionFactory->create();
            $filters = $this->getFilters();
            if ($filters['type'] !== '') {
                $collection->addFieldToFilter('event_type', $filters['type']);
            }
            if ($filters['ip'] !== '') {
                $collection->addFieldToFilter('ip', $filters['ip']);
            }
            if ($filters['cart'] !== '') {
                $collection->addFieldToFilter('cart_key', $filters['cart']);
            }
            $collection->setOrder('entity_id', Collection::SORT_ORDER_DESC);
            $this->collection = $collection;
        }
        return $this->collection;
    }
}
