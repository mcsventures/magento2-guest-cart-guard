<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model\Config;

use Magento\Config\Model\Config\CommentInterface;

/**
 * Tells the admin whether this Magento release already refuses guest REST/SOAP orders
 * when Allow Guest Checkout is No (core plugin added in 2.4.6-p11 and 2.4.7).
 */
class GuestCheckoutComment implements CommentInterface
{
    public const CORE_PLUGIN = 'Magento\Checkout\Plugin\Api\VerifyIsGuestCheckoutEnabledBeforePlaceOrder';

    /**
     * @param string $elementValue
     * @return string
     */
    public function getCommentText($elementValue)
    {
        $text = (string)__(
            'Refuse guest orders through REST and SOAP when Stores > Configuration > Sales > Checkout > '
            . 'Checkout Options > Allow Guest Checkout is No.'
        );
        if (class_exists(self::CORE_PLUGIN)) {
            return $text . ' ' . (string)__(
                'Core already checks this on this install, so this switch does nothing here.'
            );
        }
        return $text . ' ' . (string)__(
            'This Magento release does not check it in core. Switch this on if guest checkout is off.'
        );
    }
}
