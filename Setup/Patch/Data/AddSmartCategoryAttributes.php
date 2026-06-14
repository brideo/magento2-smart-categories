<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Setup\CategorySetupFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Adds the smart-collection attributes to catalog categories.
 *
 * A "smart" category derives its product membership from a serialized rule
 * condition tree (Shopify-style smart collections):
 *  - smart_is_enabled: toggle marking the category as rule-driven.
 *  - smart_conditions:  JSON of the flat posted condition tree, round-tripped
 *                       through the catalog-widget rule engine.
 *
 * Both attributes are hidden from the storefront; they are managed in admin via
 * the "Smart Rules" fieldset added to the category form.
 */
class AddSmartCategoryAttributes implements DataPatchInterface
{
    public const ATTR_IS_ENABLED = 'smart_is_enabled';
    public const ATTR_CONDITIONS = 'smart_conditions';

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param CategorySetupFactory $categorySetupFactory
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CategorySetupFactory $categorySetupFactory
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(): self
    {
        $categorySetup = $this->categorySetupFactory->create(['setup' => $this->moduleDataSetup]);

        $categorySetup->addAttribute(
            Category::ENTITY,
            self::ATTR_IS_ENABLED,
            [
                'type' => 'int',
                'label' => 'Enable Smart Rules',
                'input' => 'boolean',
                'source' => Boolean::class,
                'default' => '0',
                'required' => false,
                'sort_order' => 100,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'group' => 'General Information',
                'visible' => true,
                'user_defined' => true,
            ]
        );

        $categorySetup->addAttribute(
            Category::ENTITY,
            self::ATTR_CONDITIONS,
            [
                'type' => 'text',
                'label' => 'Smart Conditions',
                'input' => 'textarea',
                'required' => false,
                'sort_order' => 101,
                'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
                'group' => 'General Information',
                'visible' => false,
                'user_defined' => true,
                'is_used_in_grid' => false,
                'is_visible_in_grid' => false,
                'is_filterable_in_grid' => false,
            ]
        );

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
