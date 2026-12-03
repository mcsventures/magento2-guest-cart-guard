<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model;

use Magento\Checkout\Helper\Data as CheckoutHelper;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Mconnect\GuestCartGuard\Model\Config\GuestCheckoutComment;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event as EventResource;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;
use Psr\Log\LoggerInterface;

/**
 * All checks used by the plugins. Database problems inside the guard are logged and
 * never stop an order (fail open). Only the refusals the admin switched on are thrown.
 */
class Guard
{
    /** @var Config */
    private $config;

    /** @var IpMatcher */
    private $ipMatcher;

    /** @var RemoteAddress */
    private $remoteAddress;

    /** @var EventResource */
    private $eventResource;

    /** @var LockResource */
    private $lockResource;

    /** @var MaskedQuoteIdToQuoteIdInterface */
    private $maskedQuoteIdToQuoteId;

    /** @var CartRepositoryInterface */
    private $cartRepository;

    /** @var CheckoutHelper */
    private $checkoutHelper;

    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var LoggerInterface */
    private $logger;

    /** @var string|null */
    private $clientIp;

    public function __construct(
        Config $config,
        IpMatcher $ipMatcher,
        RemoteAddress $remoteAddress,
        EventResource $eventResource,
        LockResource $lockResource,
        MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        CartRepositoryInterface $cartRepository,
        CheckoutHelper $checkoutHelper,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->ipMatcher = $ipMatcher;
        $this->remoteAddress = $remoteAddress;
        $this->eventResource = $eventResource;
        $this->lockResource = $lockResource;
        $this->maskedQuoteIdToQuoteId = $maskedQuoteIdToQuoteId;
        $this->cartRepository = $cartRepository;
        $this->checkoutHelper = $checkoutHelper;
        $this->storeManager = $storeManager;
        $this->logger = $logger;
    }

    public function getConfig(): Config
    {
        return $this->config;
    }

    public function getClientIp(): string
    {
        if ($this->clientIp === null) {
            $ip = $this->remoteAddress->getRemoteAddress();
            $this->clientIp = is_string($ip) ? substr(trim($ip), 0, 45) : '';
        }
        return $this->clientIp;
    }

    public function isTrustedIp(): bool
    {
        $ip = $this->getClientIp();
        if ($ip === '') {
            return false;
        }
        $trusted = $this->config->getTrustedIps();
        return $trusted && $this->ipMatcher->matches($ip, $trusted);
    }

    /**
     * Feature (a). Throws when the route is blocked and the client IP is not trusted.
     *
     * @throws WebapiException
     */
    public function assertRouteAllowed(bool $blocked, string $channel, string $cartKey, string $paymentMethod): void
    {
        if (!$blocked || $this->isTrustedIp()) {
            return;
        }
        $this->logRefusal(EventResource::TYPE_ROUTE_BLOCKED, $channel, $cartKey, $paymentMethod, 'Guest order route blocked');
        throw new WebapiException(
            __('Request does not match any route.'),
            0,
            $this->config->getRouteBlockHttpCode()
        );
    }

    /**
     * Feature (b). Only acts on Magento releases without the core check.
     *
     * @throws CouldNotSaveException
     */
    public function assertGuestCheckoutAllowed(string $channel, string $cartKey, string $paymentMethod): void
    {
        if (!$this->config->isGuestCheckoutEnforced() || class_exists(GuestCheckoutComment::CORE_PLUGIN)) {
            return;
        }
        try {
            $quoteId = $this->resolveQuoteId($cartKey);
            if ($quoteId === null) {
                return;
            }
            $quote = $this->cartRepository->get($quoteId);
            if (!$quote instanceof Quote || $this->checkoutHelper->isAllowedGuestCheckout($quote)) {
                return;
            }
        } catch (\Throwable $e) {
            $this->logger->error('Guest checkout check skipped: ' . $e->getMessage());
            return;
        }
        $this->logRefusal(EventResource::TYPE_GUEST_REFUSED, $channel, $cartKey, $paymentMethod, 'Guest checkout is off');
        throw new CouldNotSaveException(__('Sorry, guest checkout is not available.'));
    }

    /**
     * Feature (c). Returns the message to show when the cart or IP is locked, or null.
     */
    public function getLockRefusal(string $channel, string $cartKey, string $paymentMethod): ?string
    {
        if (!$this->config->isAttemptLimitEnabled()) {
            return null;
        }
        try {
            $keys = [LockResource::TYPE_CART => $cartKey];
            if (!$this->isTrustedIp()) {
                $keys[LockResource::TYPE_IP] = $this->getClientIp();
            }
            $lock = $this->lockResource->findActive($keys, $this->now());
        } catch (\Throwable $e) {
            $this->logger->error('Lock check skipped: ' . $e->getMessage());
            return null;
        }
        if ($lock === null) {
            return null;
        }
        $this->logRefusal(
            EventResource::TYPE_LOCKED,
            $channel,
            $cartKey,
            $paymentMethod,
            sprintf('Refused, %s locked until %s UTC', (string)$lock['lock_type'], (string)$lock['locked_until'])
        );
        return $this->config->getLockMessage();
    }

    /**
     * Feature (c). Store one failed attempt and lock the cart or IP when a limit is reached.
     */
    public function recordFailure(string $channel, string $cartKey, string $paymentMethod, string $reason): void
    {
        if (!$this->config->isAttemptLimitEnabled()) {
            return;
        }
        try {
            $now = $this->now();
            $ip = $this->getClientIp();
            $this->eventResource->addEvent($this->buildRow(
                EventResource::TYPE_FAILURE,
                $channel,
                $cartKey,
                $paymentMethod,
                $reason
            ));
            $windowStart = gmdate('Y-m-d H:i:s', time() - $this->config->getWindowMinutes() * 60);
            $until = gmdate('Y-m-d H:i:s', time() + $this->config->getLockoutMinutes() * 60);

            if ($cartKey !== '') {
                $count = $this->eventResource->countFailures(
                    'cart_key',
                    $cartKey,
                    $this->sinceFor(LockResource::TYPE_CART, $cartKey, $windowStart)
                );
                if ($count >= $this->config->getCartLimit()) {
                    $this->lockResource->lock(LockResource::TYPE_CART, $cartKey, $count, $until, $now);
                }
            }
            $ipLimit = $this->config->getIpLimit();
            if ($ipLimit > 0 && $ip !== '' && !$this->isTrustedIp()) {
                $count = $this->eventResource->countFailures(
                    'ip',
                    $ip,
                    $this->sinceFor(LockResource::TYPE_IP, $ip, $windowStart)
                );
                if ($count >= $ipLimit) {
                    $this->lockResource->lock(LockResource::TYPE_IP, $ip, $count, $until, $now);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Could not record failed attempt: ' . $e->getMessage());
        }
    }

    private function sinceFor(string $type, string $value, string $windowStart): string
    {
        $releasedAt = $this->lockResource->getReleasedAt($type, $value);
        return ($releasedAt !== null && $releasedAt > $windowStart) ? $releasedAt : $windowStart;
    }

    private function logRefusal(string $type, string $channel, string $cartKey, string $paymentMethod, string $message): void
    {
        if (!$this->config->isLogEnabled()) {
            return;
        }
        try {
            $this->eventResource->addEvent($this->buildRow($type, $channel, $cartKey, $paymentMethod, $message));
        } catch (\Throwable $e) {
            $this->logger->error('Could not write guard log: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRow(string $type, string $channel, string $cartKey, string $paymentMethod, string $message): array
    {
        return [
            'created_at' => $this->now(),
            'event_type' => $type,
            'channel' => substr($channel, 0, 16),
            'ip' => $this->getClientIp(),
            'cart_key' => substr($cartKey, 0, 64),
            'quote_id' => $this->resolveQuoteId($cartKey),
            'store_id' => $this->getStoreId(),
            'payment_method' => substr($paymentMethod, 0, 64),
            'message' => function_exists('mb_substr') ? mb_substr($message, 0, 255) : substr($message, 0, 255),
        ];
    }

    private function resolveQuoteId(string $cartKey): ?int
    {
        if ($cartKey === '') {
            return null;
        }
        try {
            $quoteId = (int)$this->maskedQuoteIdToQuoteId->execute($cartKey);
            return $quoteId > 0 ? $quoteId : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function getStoreId(): ?int
    {
        try {
            return (int)$this->storeManager->getStore()->getId();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
