<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Plugin;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Mconnect\GuestCartGuard\Model\Guard;

/**
 * GraphQL placeOrder and setPaymentMethodAndPlaceOrder for guest carts.
 * 2.4.8 returns failures in result['errors']; 2.4.9 throws. Both count as a failure.
 * Parameters stay untyped so the plugin works with every resolver version.
 */
class GraphQlPlaceOrderPlugin
{
    private const CHANNEL = 'graphql';

    /** @var Guard */
    private $guard;

    public function __construct(Guard $guard)
    {
        $this->guard = $guard;
    }

    /**
     * @param mixed $subject
     * @param callable $proceed
     * @param mixed $field
     * @param mixed $context
     * @param mixed $info
     * @param array|null $value
     * @param array|null $args
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundResolve(
        $subject,
        callable $proceed,
        $field,
        $context,
        $info,
        ?array $value = null,
        ?array $args = null
    ) {
        if (!$this->guard->getConfig()->isAttemptLimitOnGraphQl() || !$this->isGuest($context)) {
            return $proceed($field, $context, $info, $value, $args);
        }

        $cartKey = isset($args['input']['cart_id']) && is_scalar($args['input']['cart_id'])
            ? (string)$args['input']['cart_id']
            : '';
        if ($cartKey === '') {
            return $proceed($field, $context, $info, $value, $args);
        }
        $method = isset($args['input']['payment_method']['code']) && is_scalar($args['input']['payment_method']['code'])
            ? (string)$args['input']['payment_method']['code']
            : '';

        $refusal = $this->guard->getLockRefusal(self::CHANNEL, $cartKey, $method);
        if ($refusal !== null) {
            throw new GraphQlInputException(__($refusal));
        }

        try {
            $result = $proceed($field, $context, $info, $value, $args);
        } catch (\Throwable $e) {
            $this->guard->recordFailure(self::CHANNEL, $cartKey, $method, $e->getMessage());
            throw $e;
        }

        if (is_array($result) && !empty($result['errors']) && is_array($result['errors'])) {
            $first = reset($result['errors']);
            $message = is_array($first) && isset($first['message']) ? (string)$first['message'] : 'placeOrder error';
            $this->guard->recordFailure(self::CHANNEL, $cartKey, $method, $message);
        }
        return $result;
    }

    /**
     * @param mixed $context
     */
    private function isGuest($context): bool
    {
        if (!is_object($context) || !method_exists($context, 'getUserId')) {
            return false;
        }
        return (int)$context->getUserId() === 0;
    }
}
