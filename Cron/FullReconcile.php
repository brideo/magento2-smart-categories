<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Cron;

use Brideo\SmartCategories\Model\Config;
use Brideo\SmartCategories\Model\MembershipSynchronizer;
use Brideo\SmartCategories\Model\SmartCategoryProvider;
use Psr\Log\LoggerInterface;

/**
 * Nightly safety-net: fully reconcile every smart category.
 *
 * The queue keeps membership fresh on save; this cron catches changes that bypass
 * save events (bulk imports, mass actions, direct DB edits).
 */
class FullReconcile
{
    /**
     * @param Config $config
     * @param SmartCategoryProvider $smartCategoryProvider
     * @param MembershipSynchronizer $synchronizer
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly SmartCategoryProvider $smartCategoryProvider,
        private readonly MembershipSynchronizer $synchronizer,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Reconcile every enabled smart category.
     *
     * @return void
     */
    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        foreach ($this->smartCategoryProvider->getEnabledSmartCategories() as $category) {
            try {
                $this->synchronizer->recomputeCategory((int) $category->getId());
            } catch (\Throwable $e) {
                $this->logger->error(
                    sprintf(
                        'Brideo_SmartCategories: reconcile of category %s failed - %s',
                        (string) $category->getId(),
                        $e->getMessage()
                    ),
                    ['exception' => $e]
                );
            }
        }
    }
}
