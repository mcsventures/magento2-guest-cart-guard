<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Plugin;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Api\GuestCartManagementInterface;
use Mconnect\GuestCartGuard\Model\CallDepth;
use Mconnect\GuestCartGuard\Model\Guard;

/**
 * Direct guest place-order call: REST PUT /V1/guest-carts/:cartId/order and its SOAP twin.
 * Registered in the webapi_rest and webapi_soap areas only.
 */
class GuestCartManagementPlugin
{
    /** @var Guard */
    private $guard;

    /** @var CallDepth */
    private $callDepth;

    /** @var string */
    private $channel;

    public function __construct(Guard $guard, CallDepth $callDepth, string $channel = 'rest')
    {
        $this->guard = $guard;
        $this->callDepth = $callDepth;
        $this->channel = $channel;
    }

    /**
     * @param GuestCartManagementInterface $subject
     * @param callable $proceed
     * @param string $cartId
     * @param PaymentInterface|null $paymentMethod
     * @return int
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundPlaceOrder(
        GuestCartManagementInterface $subject,
        callable $proceed,
        $cartId,
        ?PaymentInterface $paymentMethod = null
    ) {
        if ($this->callDepth->isNested()) {
            // Called from inside savePaymentInformationAndPlaceOrder(); that plugin guards it.
            return $proceed($cartId, $paymentMethod);
        }
        $config = $this->guard->getConfig();
        if (!$config->isAnyFeatureEnabled()) {
            return $proceed($cartId, $paymentMethod);
        }

        $cartKey = is_scalar($cartId) ? (string)$cartId : '';
        $method = $paymentMethod !== null ? (string)$paymentMethod->getMethod() : '';

        $this->guard->assertRouteAllowed($config->isPutOrderBlocked(), $this->channel, $cartKey, $method);
        $this->guard->assertGuestCheckoutAllowed($this->channel, $cartKey, $method);
        $refusal = $this->guard->getLockRefusal($this->channel, $cartKey, $method);
        if ($refusal !== null) {
            throw new CouldNotSaveException(__($refusal));
        }

        try {
            return $proceed($cartId, $paymentMethod);
        } catch (\Throwable $e) {
            $this->guard->recordFailure($this->channel, $cartKey, $method, $e->getMessage());
            throw $e;
        }
    }
}
