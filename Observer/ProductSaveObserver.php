<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Observer;

use Brideo\SmartCategories\Model\Config;
use Brideo\SmartCategories\Model\Queue\Publisher;
use Brideo\SmartCategories\Model\SmartCategoryProvider;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * On save of a product, enqueue a re-evaluation against all smart categories.
 *
 * Skips entirely when no smart categories exist, so non-smart stores pay nothing.
 */
class ProductSaveObserver implements ObserverInterface
{
    /**
     * @param Config $config
     * @param Publisher $publisher
     * @param SmartCategoryProvider $smartCategoryProvider
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly Publisher $publisher,
        private readonly SmartCategoryProvider $smartCategoryProvider,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        $product = $observer->getEvent()->getData('product');
        if ($product === null || !$product->getId()) {
            return;
        }

        if (!$this->smartCategoryProvider->hasEnabledSmartCategories()) {
            return;
        }

        try {
            $this->publisher->publishProductEvaluate((int) $product->getId());
        } catch (\Throwable $e) {
            $this->logger->error(
                'Brideo_SmartCategories: failed to enqueue product evaluate - ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
