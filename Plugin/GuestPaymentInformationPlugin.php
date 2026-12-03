<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Plugin;

use Magento\Checkout\Api\GuestPaymentInformationManagementInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Quote\Api\Data\AddressInterface;
use Magento\Quote\Api\Data\PaymentInterface;
use Mconnect\GuestCartGuard\Model\CallDepth;
use Mconnect\GuestCartGuard\Model\Guard;

/**
 * REST POST /V1/guest-carts/:cartId/payment-information (used by the Luma checkout) and its SOAP twin.
 * Registered in the webapi_rest and webapi_soap areas only.
 */
class GuestPaymentInformationPlugin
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
     * @param GuestPaymentInformationManagementInterface $subject
     * @param callable $proceed
     * @param string $cartId
     * @param string $email
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return int
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundSavePaymentInformationAndPlaceOrder(
        GuestPaymentInformationManagementInterface $subject,
        callable $proceed,
        $cartId,
        $email,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress = null
    ) {
        $config = $this->guard->getConfig();
        if (!$config->isAnyFeatureEnabled()) {
            return $this->proceedNested($proceed, $cartId, $email, $paymentMethod, $billingAddress);
        }

        $cartKey = is_scalar($cartId) ? (string)$cartId : '';
        $method = (string)$paymentMethod->getMethod();

        $this->guard->assertRouteAllowed($config->isPaymentInformationBlocked(), $this->channel, $cartKey, $method);
        $this->guard->assertGuestCheckoutAllowed($this->channel, $cartKey, $method);
        $refusal = $this->guard->getLockRefusal($this->channel, $cartKey, $method);
        if ($refusal !== null) {
            throw new CouldNotSaveException(__($refusal));
        }

        try {
            return $this->proceedNested($proceed, $cartId, $email, $paymentMethod, $billingAddress);
        } catch (\Throwable $e) {
            $this->guard->recordFailure($this->channel, $cartKey, $method, $e->getMessage());
            throw $e;
        }
    }

    /**
     * @param callable $proceed
     * @param mixed $cartId
     * @param mixed $email
     * @param PaymentInterface $paymentMethod
     * @param AddressInterface|null $billingAddress
     * @return mixed
     */
    private function proceedNested(
        callable $proceed,
        $cartId,
        $email,
        PaymentInterface $paymentMethod,
        ?AddressInterface $billingAddress
    ) {
        $this->callDepth->enter();
        try {
            return $proceed($cartId, $email, $paymentMethod, $billingAddress);
        } finally {
            $this->callDepth->leave();
        }
    }
}
