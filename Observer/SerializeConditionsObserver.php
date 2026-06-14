<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Observer;

use Brideo\SmartCategories\Setup\Patch\Data\AddSmartCategoryAttributes;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Persists the posted rule condition tree onto the category as serialized JSON.
 *
 * The condition widget (reused from PageBuilder) renders its inputs with the name
 * prefix rule[smart_conditions][...] and attaches them to the category form via
 * data-form-part. They therefore arrive as a sibling POST param rather than inside
 * the category "data" payload, so we copy them onto the category model here, on the
 * catalog_category_prepare_save event, just before validation/save.
 */
class SerializeConditionsObserver implements ObserverInterface
{
    /**
     * @param Json $json
     */
    public function __construct(
        private readonly Json $json
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $request = $observer->getEvent()->getData('request');
        $category = $observer->getEvent()->getData('category');

        if ($request === null || $category === null) {
            return;
        }

        $rule = $request->getParam('rule');
        if (!is_array($rule) || !array_key_exists(AddSmartCategoryAttributes::ATTR_CONDITIONS, $rule)) {
            return;
        }

        $conditions = $rule[AddSmartCategoryAttributes::ATTR_CONDITIONS];
        $category->setData(
            AddSmartCategoryAttributes::ATTR_CONDITIONS,
            is_array($conditions) ? $this->json->serialize($conditions) : null
        );
    }
}
