<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogWidget\Model\RuleFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Rule\Model\Condition\Sql\Builder as SqlBuilder;
use Psr\Log\LoggerInterface;

/**
 * Resolves the products that match a serialized smart-category condition tree.
 *
 * Mirrors the matching done by Magento\CatalogWidget\Block\Product\ProductsList:
 * hydrate a CatalogWidget rule from the stored conditions, then attach them to a
 * product collection as SQL filters via the generic rule SQL builder. This is the
 * type-safe, performant path (no per-row PHP validation) and reuses the exact
 * engine the "Products List" widget relies on.
 */
class ConditionsMatcher
{
    /**
     * @param RuleFactory $ruleFactory
     * @param CollectionFactory $productCollectionFactory
     * @param SqlBuilder $sqlBuilder
     * @param Json $json
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RuleFactory $ruleFactory,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly SqlBuilder $sqlBuilder,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Return the IDs of all products matching the given serialized conditions.
     *
     * @param string|null $conditionsJson Serialized flat condition tree (rule[conditions] payload).
     * @param int|null $onlyProductId When set, the search is restricted to this single product.
     * @return int[]
     */
    public function getMatchingProductIds(?string $conditionsJson, ?int $onlyProductId = null): array
    {
        $conditions = $this->decode($conditionsJson);
        if (!$this->hasRealConditions($conditions)) {
            // No actual attribute conditions: an empty tree would otherwise match
            // every product. Treat as "no rule" so we never bulk-assign the catalogue.
            return [];
        }

        try {
            $rule = $this->ruleFactory->create();
            $rule->loadPost(['conditions' => $conditions]);
            $combine = $rule->getConditions();

            /** @var Collection $collection */
            $collection = $this->productCollectionFactory->create();
            if ($onlyProductId !== null) {
                $collection->addIdFilter([$onlyProductId]);
            }

            $combine->collectValidatedAttributes($collection);
            $this->sqlBuilder->attachConditionToCollection($collection, $combine);
            $collection->distinct(true);

            return array_map('intval', $collection->getAllIds());
        } catch (\Throwable $e) {
            $this->logger->error(
                'Brideo_SmartCategories: failed to evaluate conditions - ' . $e->getMessage(),
                ['exception' => $e]
            );

            return [];
        }
    }

    /**
     * Whether a single product matches the given serialized conditions.
     *
     * @param string|null $conditionsJson
     * @param int $productId
     * @return bool
     */
    public function matchesProduct(?string $conditionsJson, int $productId): bool
    {
        return in_array($productId, $this->getMatchingProductIds($conditionsJson, $productId), true);
    }

    /**
     * Decode the stored conditions into the flat post array the rule engine expects.
     *
     * @param string|null $conditionsJson
     * @return array
     */
    private function decode(?string $conditionsJson): array
    {
        if ($conditionsJson === null || trim($conditionsJson) === '') {
            return [];
        }

        try {
            $decoded = $this->json->unserialize($conditionsJson);
        } catch (\InvalidArgumentException $e) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * A tree has real conditions only if at least one entry carries an attribute.
     *
     * The root node (key "1") is the aggregating Combine and has no attribute; child
     * nodes (keys like "1--1") do. Without any child, the rule is effectively empty.
     *
     * @param array $conditions
     * @return bool
     */
    private function hasRealConditions(array $conditions): bool
    {
        foreach ($conditions as $node) {
            if (is_array($node) && !empty($node['attribute'])) {
                return true;
            }
        }

        return false;
    }
}
