<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ResponseCode implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '404', 'label' => __('404 Not Found (the route looks like it does not exist)')],
            ['value' => '403', 'label' => __('403 Forbidden')],
        ];
    }
}
