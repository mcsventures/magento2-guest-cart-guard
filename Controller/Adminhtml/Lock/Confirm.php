<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Controller\Adminhtml\Lock;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;

/**
 * Confirm step before releasing a lock. The release itself is a POST with form key.
 */
class Confirm extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_GuestCartGuard::log';

    /** @var LockResource */
    private $lockResource;

    public function __construct(Context $context, LockResource $lockResource)
    {
        parent::__construct($context);
        $this->lockResource = $lockResource;
    }

    public function execute(): ResultInterface
    {
        $lockId = (int)$this->getRequest()->getParam('id');
        $lock = $lockId > 0 ? $this->lockResource->getById($lockId) : null;
        if ($lock === null || (string)$lock['locked_until'] <= gmdate('Y-m-d H:i:s')) {
            $this->messageManager->addErrorMessage(
                $lock === null ? __('This lock no longer exists.') : __('This lock is no longer active.')
            );
            /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
            $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
            return $redirect->setPath('mconnect_guestcartguard/log/index');
        }
        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu('Mconnect_GuestCartGuard::log');
        $resultPage->getConfig()->getTitle()->prepend(__('Release Lock'));
        $block = $resultPage->getLayout()->getBlock('mconnect.guestcartguard.lock.confirm');
        if ($block) {
            $block->setData('lock', $lock);
        }
        return $resultPage;
    }
}
