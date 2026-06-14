<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed accessors for the module's store configuration.
 */
class Config
{
    private const XML_PATH_ENABLED = 'brideo_smartcategories/general/enabled';
    private const XML_PATH_BATCH_SIZE = 'brideo_smartcategories/general/batch_size';

    private const DEFAULT_BATCH_SIZE = 500;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether smart-category recompute is enabled globally.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED);
    }

    /**
     * Chunk size for full reconciliation.
     *
     * @return int
     */
    public function getBatchSize(): int
    {
        $value = (int) $this->scopeConfig->getValue(self::XML_PATH_BATCH_SIZE);

        return $value > 0 ? $value : self::DEFAULT_BATCH_SIZE;
    }
}
