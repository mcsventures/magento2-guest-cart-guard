<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model\ResourceModel\Event;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Mconnect\GuestCartGuard\Model\Event;
use Mconnect\GuestCartGuard\Model\ResourceModel\Event as EventResource;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    protected function _construct()
    {
        $this->_init(Event::class, EventResource::class);
    }
}
