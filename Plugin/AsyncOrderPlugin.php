<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Plugin;

use Magento\Quote\Api\Data\PaymentInterface;
use Mconnect\GuestCartGuard\Model\Guard;

/**
 * Guest orders sent to /rest/async/V1/... and /rest/async/bulk/V1/... A queue consumer places them
 * later, outside the REST area and without the client IP, so they are checked here, before they are queued.
 * Registered in the webapi_rest area for Magento\AsynchronousOperations\Model\MassSchedule.
 */
class AsyncOrderPlugin
{
    private const CHANNEL = 'rest_async';
    private const TOPIC_PUT_ORDER = 'async.magento.quote.api.guestcartmanagementinterface.placeorder.';
    private const TOPIC_PAYMENT_INFORMATION =
        'async.magento.checkout.api.guestpaymentinformationmanagementinterface.savepaymentinformationandplaceorder.';

    /** @var Guard */
    private $guard;

    public function __construct(Guard $guard)
    {
        $this->guard = $guard;
    }

    /**
     * @param mixed $subject
     * @param mixed $topicName
     * @param array $entitiesArray one list of service parameters per order
     * @return null
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforePublishMass($subject, $topicName, array $entitiesArray)
    {
        $config = $this->guard->getConfig();
        $topicName = strtolower((string)$topicName);
        if (strpos($topicName, self::TOPIC_PUT_ORDER) === 0) {
            $blocked = $config->isPutOrderBlocked();
        } elseif (strpos($topicName, self::TOPIC_PAYMENT_INFORMATION) === 0) {
            $blocked = $config->isPaymentInformationBlocked();
        } else {
            return null;
        }
        // A failure in the queue has no client IP and no caller to refuse, so it cannot be counted.
        $blocked = $blocked || $config->isAttemptLimitEnabled();

        foreach ($entitiesArray as $params) {
            $params = is_array($params) ? array_values($params) : [];
            $cartKey = isset($params[0]) && is_scalar($params[0]) ? (string)$params[0] : '';
            $method = '';
            foreach ($params as $param) {
                if ($param instanceof PaymentInterface) {
                    $method = (string)$param->getMethod();
                }
            }
            $this->guard->assertRouteAllowed($blocked, self::CHANNEL, $cartKey, $method);
            $this->guard->assertGuestCheckoutAllowed(self::CHANNEL, $cartKey, $method);
        }
        return null;
    }
}
