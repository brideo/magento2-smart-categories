<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Test\Unit\Model;

use Brideo\SmartCategories\Model\ConditionsMatcher;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogWidget\Model\Rule;
use Magento\CatalogWidget\Model\RuleFactory;
use Magento\CatalogWidget\Model\Rule\Condition\Combine;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Rule\Model\Condition\Sql\Builder as SqlBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \Brideo\SmartCategories\Model\ConditionsMatcher
 */
class ConditionsMatcherTest extends TestCase
{
    /** @var ConditionsMatcher */
    private ConditionsMatcher $matcher;

    /** @var RuleFactory&MockObject */
    private RuleFactory $ruleFactory;

    /** @var CollectionFactory&MockObject */
    private CollectionFactory $collectionFactory;

    /** @var SqlBuilder&MockObject */
    private SqlBuilder $sqlBuilder;

    protected function setUp(): void
    {
        $this->ruleFactory = $this->createMock(RuleFactory::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->sqlBuilder = $this->createMock(SqlBuilder::class);

        $this->matcher = new ConditionsMatcher(
            $this->ruleFactory,
            $this->collectionFactory,
            $this->sqlBuilder,
            new Json(),
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * An empty string must short-circuit: the rule engine is never touched and no
     * products are returned (otherwise an empty tree would match the whole catalogue).
     */
    public function testEmptyConditionsReturnNoProductsAndSkipRuleEngine(): void
    {
        $this->ruleFactory->expects($this->never())->method('create');

        $this->assertSame([], $this->matcher->getMatchingProductIds(''));
        $this->assertSame([], $this->matcher->getMatchingProductIds(null));
    }

    /**
     * A tree that has only the root aggregator (no child carrying an attribute) is
     * effectively "no rule" and must not match every product.
     */
    public function testConditionsWithoutAttributeReturnNoProducts(): void
    {
        $this->ruleFactory->expects($this->never())->method('create');

        $rootOnly = json_encode([
            '1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'],
        ]);

        $this->assertSame([], $this->matcher->getMatchingProductIds($rootOnly));
    }

    /**
     * A real condition (a child with an attribute) is hydrated into the rule and
     * attached to the product collection as SQL filters; matched IDs are returned.
     */
    public function testRealConditionsAttachToCollectionAndReturnIds(): void
    {
        $conditions = json_encode([
            '1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'],
            '1--1' => [
                'type' => \Magento\CatalogWidget\Model\Rule\Condition\Product::class,
                'attribute' => 'price',
                'operator' => '>',
                'value' => '100',
            ],
        ]);

        $combine = $this->createMock(Combine::class);

        $rule = $this->createMock(Rule::class);
        $rule->expects($this->once())
            ->method('loadPost')
            ->willReturnSelf();
        $rule->expects($this->once())
            ->method('getConditions')
            ->willReturn($combine);

        $this->ruleFactory->expects($this->once())->method('create')->willReturn($rule);

        $collection = $this->createMock(Collection::class);
        $collection->expects($this->never())->method('addIdFilter');
        $collection->expects($this->once())->method('distinct')->with(true)->willReturnSelf();
        $collection->expects($this->once())->method('getAllIds')->willReturn(['5', '7']);

        $combine->expects($this->once())->method('collectValidatedAttributes')->with($collection);
        $this->sqlBuilder->expects($this->once())
            ->method('attachConditionToCollection')
            ->with($collection, $combine);

        $this->collectionFactory->expects($this->once())->method('create')->willReturn($collection);

        $this->assertSame([5, 7], $this->matcher->getMatchingProductIds($conditions));
    }

    /**
     * When scoped to a single product, the collection is filtered by that ID.
     */
    public function testSingleProductScopeFiltersCollectionById(): void
    {
        $conditions = json_encode([
            '1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'],
            '1--1' => [
                'type' => \Magento\CatalogWidget\Model\Rule\Condition\Product::class,
                'attribute' => 'color',
                'operator' => '==',
                'value' => '5',
            ],
        ]);

        $combine = $this->createMock(Combine::class);
        $rule = $this->createMock(Rule::class);
        $rule->method('loadPost')->willReturnSelf();
        $rule->method('getConditions')->willReturn($combine);
        $this->ruleFactory->method('create')->willReturn($rule);

        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addIdFilter')->with([42]);
        $collection->method('distinct')->willReturnSelf();
        $collection->method('getAllIds')->willReturn(['42']);
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->assertTrue($this->matcher->matchesProduct($conditions, 42));
    }
}
