<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model;

use Brideo\SmartCategories\Setup\Patch\Data\AddSmartCategoryAttributes;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;

/**
 * Supplies the set of categories that are flagged as smart (rule-driven).
 */
class SmartCategoryProvider
{
    /**
     * @param CollectionFactory $categoryCollectionFactory
     */
    public function __construct(
        private readonly CollectionFactory $categoryCollectionFactory
    ) {
    }

    /**
     * Collection of enabled smart categories, with their conditions loaded.
     *
     * @return Collection
     */
    public function getEnabledSmartCategories(): Collection
    {
        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToSelect(AddSmartCategoryAttributes::ATTR_CONDITIONS);
        $collection->addAttributeToFilter(AddSmartCategoryAttributes::ATTR_IS_ENABLED, 1);

        return $collection;
    }

    /**
     * Whether at least one enabled smart category exists (cheap existence check).
     *
     * @return bool
     */
    public function hasEnabledSmartCategories(): bool
    {
        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToFilter(AddSmartCategoryAttributes::ATTR_IS_ENABLED, 1);
        $collection->getSelect()->limit(1);

        return (bool) $collection->getSize();
    }
}
