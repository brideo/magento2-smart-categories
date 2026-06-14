<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Observer;

use Brideo\SmartCategories\Model\Config;
use Brideo\SmartCategories\Model\Queue\Publisher;
use Brideo\SmartCategories\Setup\Patch\Data\AddSmartCategoryAttributes;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * On save of a smart category, enqueue a full membership recompute.
 *
 * Recompute is never done inline — the save event only publishes a queue message,
 * which the consumer (run by cron) processes asynchronously.
 */
class CategorySaveObserver implements ObserverInterface
{
    /**
     * @param Config $config
     * @param Publisher $publisher
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly Publisher $publisher,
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

        $category = $observer->getEvent()->getData('category');
        if ($category === null
            || !$category->getId()
            || !$category->getData(AddSmartCategoryAttributes::ATTR_IS_ENABLED)
        ) {
            return;
        }

        try {
            $this->publisher->publishCategoryRecompute((int) $category->getId());
        } catch (\Throwable $e) {
            $this->logger->error(
                'Brideo_SmartCategories: failed to enqueue category recompute - ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
