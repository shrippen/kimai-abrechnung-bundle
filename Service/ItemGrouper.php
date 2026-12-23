<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Entity\Timesheet;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Groups entries by customer and project, with sums, the oldest open entry, entries that lack an
 * amount, and what the current user may do with each entry.
 */
final class ItemGrouper
{
    /** Sums and ids that a customer and a project both carry. */
    private const EMPTY_GROUP = [
        'duration' => 0,
        'amount' => 0.0,
        'rate_hidden' => false,
        'no_amount' => 0,
        'oldest' => null,
        'markable_ids' => [],
        'unmarkable_ids' => [],
        'selectable_ids' => [],
    ];

    public function __construct(
        private readonly AuthorizationCheckerInterface $security,
        private readonly BillingService $billingService,
    ) {
    }

    /**
     * @param Timesheet[] $items
     * @return array{groups: array<int, array<string, mixed>>, rows: array<int, array<string, bool>>, totals: array<string, mixed>, markable_ids: int[], unmarkable_ids: int[]}
     */
    public function group(array $items): array
    {
        $groups = [];
        $rows = [];
        $all = self::EMPTY_GROUP;
        $amounts = [];

        foreach ($items as $item) {
            $project = $item->getProject();
            $customer = $project->getCustomer();
            $row = $rows[$item->getId()] = $this->rights($item);

            $groups[$customer->getId()] ??= ['customer' => $customer, 'currency' => $customer->getCurrency(), 'projects' => []] + self::EMPTY_GROUP;
            $customerGroup = &$groups[$customer->getId()];
            $customerGroup['projects'][$project->getId()] ??= ['project' => $project, 'items' => []] + self::EMPTY_GROUP;
            $projectGroup = &$customerGroup['projects'][$project->getId()];

            $projectGroup['items'][] = $item;
            $this->add($projectGroup, $item, $row);
            $this->add($customerGroup, $item, $row);
            $this->add($all, $item, $row);
            unset($customerGroup, $projectGroup);

            // over all customers, amounts add up per currency only
            if ($row['rate_visible']) {
                $amounts[$customer->getCurrency()] = ($amounts[$customer->getCurrency()] ?? 0.0) + $item->getRate();
            }
        }

        return [
            'groups' => $this->sort($groups),
            'rows' => $rows,
            'totals' => [
                'duration' => $all['duration'],
                'count' => \count($items),
                'amounts' => $amounts,
                'rate_hidden' => $all['rate_hidden'],
                'no_amount' => $all['no_amount'],
                'customers' => \count($groups),
            ],
            'markable_ids' => $all['markable_ids'],
            'unmarkable_ids' => $all['unmarkable_ids'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function rights(Timesheet $item): array
    {
        $canExport = $this->security->isGranted('edit_export', $item);

        return [
            'rate_visible' => $this->security->isGranted('view_rate', $item),
            'no_amount' => !$item->isExported() && $this->billingService->lacksAmount($item),
            'can_edit' => $this->security->isGranted('edit', $item),
            'can_mark' => $canExport && !$item->isExported(),
            'can_unmark' => $canExport && $item->isExported() && $this->security->isGranted('edit_exported_timesheet'),
        ];
    }

    /**
     * @param array<string, mixed> $group
     * @param array<string, bool> $row
     */
    private function add(array &$group, Timesheet $item, array $row): void
    {
        $group['duration'] += $item->getDuration() ?? 0;

        if ($row['rate_visible']) {
            $group['amount'] += $item->getRate();
        } else {
            $group['rate_hidden'] = true;
        }

        $group['no_amount'] += (int) $row['no_amount'];

        // start of the oldest open entry
        if (!$item->isExported() && ($group['oldest'] === null || $item->getBegin() < $group['oldest'])) {
            $group['oldest'] = $item->getBegin();
        }

        if ($row['can_mark']) {
            $group['markable_ids'][] = $item->getId();
        }
        if ($row['can_unmark']) {
            $group['unmarkable_ids'][] = $item->getId();
        }
        if ($row['can_mark'] || $row['can_unmark']) {
            $group['selectable_ids'][] = $item->getId();
        }
    }

    /**
     * Customers by name, and the projects of each by name.
     *
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<string, mixed>>
     */
    private function sort(array $groups): array
    {
        $byName = fn (string $key) => fn (array $a, array $b) => strcasecmp((string) $a[$key]->getName(), (string) $b[$key]->getName());

        uasort($groups, $byName('customer'));
        foreach ($groups as &$group) {
            uasort($group['projects'], $byName('project'));
        }

        return $groups;
    }
}
