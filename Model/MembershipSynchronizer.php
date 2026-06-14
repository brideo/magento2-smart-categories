<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model;

use Brideo\SmartCategories\Model\ResourceModel\CategoryProductLink;
use Brideo\SmartCategories\Setup\Patch\Data\AddSmartCategoryAttributes;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Indexer\Category\Product\Processor as CategoryProductIndexer;
use Magento\Catalog\Model\Indexer\Product\Category\Processor as ProductCategoryIndexer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Psr\Log\LoggerInterface;

/**
 * Materialises smart-category membership into catalog_category_product.
 *
 * Pure rule-managed (Shopify) semantics: a smart category's products are entirely
 * derived from its conditions. Recompute fully reconciles the pivot table — adding
 * newly-matching products and removing those that no longer match.
 */
class MembershipSynchronizer
{
    /**
     * @param CategoryRepositoryInterface $categoryRepository
     * @param ConditionsMatcher $matcher
     * @param CategoryProductLink $link
     * @param SmartCategoryProvider $smartCategoryProvider
     * @param IndexerRegistry $indexerRegistry
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly ConditionsMatcher $matcher,
        private readonly CategoryProductLink $link,
        private readonly SmartCategoryProvider $smartCategoryProvider,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Fully reconcile a single smart category's membership against its rules.
     *
     * @param int $categoryId
     * @return int Number of assignments changed (added + removed).
     */
    public function recomputeCategory(int $categoryId): int
    {
        try {
            $category = $this->categoryRepository->get($categoryId);
        } catch (NoSuchEntityException $e) {
            return 0;
        }

        if (!$category->getData(AddSmartCategoryAttributes::ATTR_IS_ENABLED)) {
            return 0;
        }

        $conditionsJson = (string) $category->getData(AddSmartCategoryAttributes::ATTR_CONDITIONS);
        $matched = $this->matcher->getMatchingProductIds($conditionsJson);
        $current = $this->link->getProductIds($categoryId);

        $toAdd = array_values(array_diff($matched, $current));
        $toRemove = array_values(array_diff($current, $matched));

        if (!$toAdd && !$toRemove) {
            return 0;
        }

        $this->link->assign($categoryId, $toAdd);
        $this->link->remove($categoryId, $toRemove);
        $this->reindexProducts(array_merge($toAdd, $toRemove));

        $this->logger->info(
            sprintf(
                'Brideo_SmartCategories: category %d recomputed (+%d / -%d).',
                $categoryId,
                count($toAdd),
                count($toRemove)
            )
        );

        return count($toAdd) + count($toRemove);
    }

    /**
     * Re-evaluate a single product against every enabled smart category.
     *
     * @param int $productId
     * @return int Number of category memberships changed for this product.
     */
    public function evaluateProduct(int $productId): int
    {
        $changed = 0;

        foreach ($this->smartCategoryProvider->getEnabledSmartCategories() as $category) {
            $categoryId = (int) $category->getId();
            $conditionsJson = (string) $category->getData(AddSmartCategoryAttributes::ATTR_CONDITIONS);

            $matches = $this->matcher->matchesProduct($conditionsJson, $productId);
            $isAssigned = $this->link->isAssigned($categoryId, $productId);

            if ($matches && !$isAssigned) {
                $this->link->assign($categoryId, [$productId]);
                $changed++;
            } elseif (!$matches && $isAssigned) {
                $this->link->remove($categoryId, [$productId]);
                $changed++;
            }
        }

        if ($changed > 0) {
            $this->reindexProducts([$productId]);
        }

        return $changed;
    }

    /**
     * Reindex the category/product relationship for the affected products.
     *
     * @param int[] $productIds
     * @return void
     */
    private function reindexProducts(array $productIds): void
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$productIds) {
            return;
        }

        foreach ([CategoryProductIndexer::INDEXER_ID, ProductCategoryIndexer::INDEXER_ID] as $indexerId) {
            try {
                $indexer = $this->indexerRegistry->get($indexerId);
                if (!$indexer->isScheduled()) {
                    $indexer->reindexList($productIds);
                }
            } catch (\Throwable $e) {
                $this->logger->error(
                    sprintf('Brideo_SmartCategories: reindex (%s) failed - %s', $indexerId, $e->getMessage())
                );
            }
        }
    }
}
