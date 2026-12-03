<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Settings are read for the store of the current API request.
 */
class Config
{
    private const PREFIX = 'mconnect_guest_cart_guard/';
    public const DEFAULT_LOCK_MESSAGE = 'We could not place your order. Please try again later or contact us.';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isRouteBlockEnabled(): bool
    {
        return $this->flag('route_block/enabled');
    }

    public function isPutOrderBlocked(): bool
    {
        return $this->isRouteBlockEnabled() && $this->flag('route_block/put_order');
    }

    public function isPaymentInformationBlocked(): bool
    {
        return $this->isRouteBlockEnabled() && $this->flag('route_block/payment_information');
    }

    public function getRouteBlockHttpCode(): int
    {
        return (int)$this->value('route_block/response_code') === 403 ? 403 : 404;
    }

    public function isGuestCheckoutEnforced(): bool
    {
        return $this->flag('guest_checkout/enabled');
    }

    public function isAttemptLimitEnabled(): bool
    {
        return $this->flag('attempt_limit/enabled');
    }

    public function isAttemptLimitOnGraphQl(): bool
    {
        return $this->isAttemptLimitEnabled() && $this->flag('attempt_limit/graphql');
    }

    public function getCartLimit(): int
    {
        return $this->positiveInt('attempt_limit/cart_limit', 5);
    }

    /** 0 means no per-IP limit. */
    public function getIpLimit(): int
    {
        $value = $this->value('attempt_limit/ip_limit');
        if ($value === null || trim((string)$value) === '') {
            return 10;
        }
        return max(0, (int)$value);
    }

    public function getWindowMinutes(): int
    {
        return $this->positiveInt('attempt_limit/window_minutes', 30);
    }

    public function getLockoutMinutes(): int
    {
        return $this->positiveInt('attempt_limit/lockout_minutes', 60);
    }

    public function getLockMessage(): string
    {
        $value = trim((string)$this->value('attempt_limit/message'));
        return $value !== '' ? $value : self::DEFAULT_LOCK_MESSAGE;
    }

    public function isLogEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'log/enabled');
    }

    public function getRetentionDays(): int
    {
        $value = (int)$this->scopeConfig->getValue(self::PREFIX . 'log/retention_days');
        return $value > 0 ? $value : 30;
    }

    public function isAnyFeatureEnabled(): bool
    {
        return $this->isRouteBlockEnabled() || $this->isGuestCheckoutEnforced() || $this->isAttemptLimitEnabled();
    }

    /**
     * @return string[]
     */
    public function getTrustedIps(): array
    {
        $raw = (string)$this->value('general/trusted_ips');
        $result = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $entry) {
            $entry = trim($entry);
            if ($entry !== '') {
                $result[] = $entry;
            }
        }
        return $result;
    }

    /**
     * @return mixed
     */
    private function value(string $path)
    {
        return $this->scopeConfig->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_STORE);
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . $path, ScopeInterface::SCOPE_STORE);
    }

    private function positiveInt(string $path, int $default): int
    {
        $value = (int)$this->value($path);
        return $value > 0 ? $value : $default;
    }
}
