<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Controller\Adminhtml\Lock;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Mconnect\GuestCartGuard\Model\ResourceModel\Lock as LockResource;

class Release extends Action implements HttpPostActionInterface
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
        /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('mconnect_guestcartguard/log/index');

        if (!$this->_formKeyValidator->validate($this->getRequest())) {
            $this->messageManager->addErrorMessage(__('Invalid form key. Reload the page and try again.'));
            return $redirect;
        }
        $lockId = (int)$this->getRequest()->getParam('id');
        try {
            if ($lockId > 0 && $this->lockResource->release($lockId, gmdate('Y-m-d H:i:s'))) {
                $this->messageManager->addSuccessMessage(
                    __('The lock was released. Failed attempts before now no longer count.')
                );
            } else {
                $this->messageManager->addErrorMessage(__('This lock is no longer active.'));
            }
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The lock could not be released: %1', $e->getMessage()));
        }
        return $redirect;
    }
}
