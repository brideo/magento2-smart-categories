<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model\Queue;

use Magento\Framework\MessageQueue\PublisherInterface;

/**
 * Enqueues recompute work onto the MySQL-backed message queue.
 */
class Publisher
{
    public const TOPIC_CATEGORY_RECOMPUTE = 'brideo_smartcategories.category_recompute';
    public const TOPIC_PRODUCT_EVALUATE = 'brideo_smartcategories.product_evaluate';

    /**
     * @param PublisherInterface $publisher
     */
    public function __construct(
        private readonly PublisherInterface $publisher
    ) {
    }

    /**
     * Queue a full recompute of a single smart category.
     *
     * @param int $categoryId
     * @return void
     */
    public function publishCategoryRecompute(int $categoryId): void
    {
        $this->publisher->publish(self::TOPIC_CATEGORY_RECOMPUTE, (string) $categoryId);
    }

    /**
     * Queue a re-evaluation of a single product against all smart categories.
     *
     * @param int $productId
     * @return void
     */
    public function publishProductEvaluate(int $productId): void
    {
        $this->publisher->publish(self::TOPIC_PRODUCT_EVALUATE, (string) $productId);
    }
}
