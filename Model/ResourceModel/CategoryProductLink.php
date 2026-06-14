<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Direct reader/writer for the catalog_category_product pivot table.
 *
 * Membership is materialised by writing here directly (rather than saving the
 * Category model) for two reasons: it avoids re-firing catalog_category_save_*
 * events (which would re-enqueue the very recompute we are running), and it lets
 * us diff and touch only the rows that actually change.
 */
class CategoryProductLink
{
    private const TABLE = 'catalog_category_product';

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * All product IDs currently assigned to the category.
     *
     * @param int $categoryId
     * @return int[]
     */
    public function getProductIds(int $categoryId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName(self::TABLE), ['product_id'])
            ->where('category_id = ?', $categoryId);

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Whether a single product is assigned to the category.
     *
     * @param int $categoryId
     * @param int $productId
     * @return bool
     */
    public function isAssigned(int $categoryId, int $productId): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName(self::TABLE), ['product_id'])
            ->where('category_id = ?', $categoryId)
            ->where('product_id = ?', $productId)
            ->limit(1);

        return (bool) $connection->fetchOne($select);
    }

    /**
     * Assign products to a category, appending after the current max position.
     *
     * @param int $categoryId
     * @param int[] $productIds
     * @return void
     */
    public function assign(int $categoryId, array $productIds): void
    {
        if (!$productIds) {
            return;
        }

        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName(self::TABLE);
        $position = (int) $connection->fetchOne(
            $connection->select()
                ->from($table, ['MAX(position)'])
                ->where('category_id = ?', $categoryId)
        );

        $rows = [];
        foreach (array_unique($productIds) as $productId) {
            $rows[] = [
                'category_id' => $categoryId,
                'product_id' => (int) $productId,
                'position' => ++$position,
            ];
        }

        // INSERT IGNORE: silently skip products already linked to the category.
        $connection->insertOnDuplicate($table, $rows, ['position']);
    }

    /**
     * Remove products from a category.
     *
     * @param int $categoryId
     * @param int[] $productIds
     * @return void
     */
    public function remove(int $categoryId, array $productIds): void
    {
        if (!$productIds) {
            return;
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->delete(
            $this->resourceConnection->getTableName(self::TABLE),
            [
                'category_id = ?' => $categoryId,
                'product_id IN (?)' => array_map('intval', $productIds),
            ]
        );
    }
}
