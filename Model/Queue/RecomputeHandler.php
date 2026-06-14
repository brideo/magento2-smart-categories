<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model\Queue;

use Brideo\SmartCategories\Model\Config;
use Brideo\SmartCategories\Model\MembershipSynchronizer;
use Psr\Log\LoggerInterface;

/**
 * Consumer handler: processes queued recompute messages.
 *
 * Drained automatically by the core "consumers_runner" cron job, or on demand via
 * bin/magento queue:consumers:start.
 */
class RecomputeHandler
{
    /**
     * @param MembershipSynchronizer $synchronizer
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly MembershipSynchronizer $synchronizer,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Recompute a single smart category.
     *
     * @param string $categoryId
     * @return void
     */
    public function categoryRecompute(string $categoryId): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        try {
            $this->synchronizer->recomputeCategory((int) $categoryId);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Brideo_SmartCategories: category recompute failed - ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }

    /**
     * Re-evaluate a single product against all smart categories.
     *
     * @param string $productId
     * @return void
     */
    public function productEvaluate(string $productId): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }

        try {
            $this->synchronizer->evaluateProduct((int) $productId);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Brideo_SmartCategories: product evaluate failed - ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }
}
