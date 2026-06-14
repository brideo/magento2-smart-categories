<?php
/**
 * Brideo_SmartCategories
 */
declare(strict_types=1);

namespace Brideo\SmartCategories\Console\Command;

use Brideo\SmartCategories\Model\MembershipSynchronizer;
use Brideo\SmartCategories\Model\SmartCategoryProvider;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Manually recompute smart-category membership.
 *
 *   bin/magento brideo:smart-categories:recompute            # all enabled smart categories
 *   bin/magento brideo:smart-categories:recompute --category-id=42
 */
class RecomputeCommand extends Command
{
    private const OPTION_CATEGORY_ID = 'category-id';

    /**
     * @param State $state
     * @param SmartCategoryProvider $smartCategoryProvider
     * @param MembershipSynchronizer $synchronizer
     * @param string|null $name
     */
    public function __construct(
        private readonly State $state,
        private readonly SmartCategoryProvider $smartCategoryProvider,
        private readonly MembershipSynchronizer $synchronizer,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('brideo:smart-categories:recompute');
        $this->setDescription('Recompute Shopify-style smart-category product membership.');
        $this->addOption(
            self::OPTION_CATEGORY_ID,
            null,
            InputOption::VALUE_REQUIRED,
            'Recompute only this category ID (defaults to all enabled smart categories).'
        );

        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            $output->writeln('<comment>Area code already set; continuing.</comment>', OutputInterface::VERBOSITY_DEBUG);
        }

        $categoryId = $input->getOption(self::OPTION_CATEGORY_ID);

        if ($categoryId !== null) {
            $changed = $this->synchronizer->recomputeCategory((int) $categoryId);
            $output->writeln(
                sprintf('<info>Category %d: %d assignment(s) changed.</info>', (int) $categoryId, $changed)
            );

            return Command::SUCCESS;
        }

        $total = 0;
        $count = 0;
        foreach ($this->smartCategoryProvider->getEnabledSmartCategories() as $category) {
            $changed = $this->synchronizer->recomputeCategory((int) $category->getId());
            $total += $changed;
            $count++;
            $output->writeln(
                sprintf('  - Category %d: %d assignment(s) changed.', (int) $category->getId(), $changed)
            );
        }

        $output->writeln(
            sprintf(
                '<info>Recomputed %d smart categor%s, %d assignment(s) changed.</info>',
                $count,
                $count === 1 ? 'y' : 'ies',
                $total
            )
        );

        return Command::SUCCESS;
    }
}
