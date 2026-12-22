<?php

namespace KimaiPlugin\AbrechnungBundle\Repository\Query;

use App\Entity\Customer;
use App\Entity\User;
use App\Repository\Query\BaseQuery;
use App\Repository\Query\TimesheetQuery;

/**
 * Filter of the billing page (toolbar search form).
 *
 * The period is stored as "YYYY-MM" (month) or "YYYY" (year); null means "all open entries".
 * Every field that is visible in the toolbar is registered as default, so Kimai counts
 * active filters (badge + reset link) exactly like on its own list pages.
 */
class AbrechnungQuery extends BaseQuery
{
    public const STATE_OPEN = 'open';
    public const STATE_BILLED = 'billed';
    public const STATE_ALL = 'all';

    public const DEFAULT_ORDER_BY = 'begin';
    public const ORDER_ALLOWED = ['begin', 'duration', 'rate', 'user', 'description'];

    private const FIRST_YEAR = 1970;
    private const LAST_YEAR = 2999;

    /** @var array<Customer> */
    private array $customers = [];
    /** @var array<int, User> */
    private array $users = [];
    private ?string $period = null;
    private string $state = self::STATE_OPEN;

    public function __construct()
    {
        $this->setDefaults([
            'orderBy' => self::DEFAULT_ORDER_BY,
            'order' => self::ORDER_ASC,
            'customers' => [],
            'users' => [],
            'period' => null,
            'state' => self::STATE_OPEN,
        ]);
        $this->setAllowedOrderColumns(self::ORDER_ALLOWED);
    }

    /**
     * @return array<Customer>
     */
    public function getCustomers(): array
    {
        return $this->customers;
    }

    /**
     * @param iterable<Customer>|null $customers
     */
    public function setCustomers(?iterable $customers): void
    {
        $this->customers = [];
        foreach ($customers ?? [] as $customer) {
            $this->addCustomer($customer);
        }
    }

    public function addCustomer(Customer $customer): void
    {
        $this->customers[] = $customer;
    }

    /**
     * @return array<User>
     */
    public function getUsers(): array
    {
        return array_values($this->users);
    }

    /**
     * @param iterable<User>|null $users
     */
    public function setUsers(?iterable $users): void
    {
        $this->users = [];
        foreach ($users ?? [] as $user) {
            $this->addUser($user);
        }
    }

    public function addUser(User $user): void
    {
        $this->users[$user->getId()] = $user;
    }

    public function getPeriod(): ?string
    {
        return $this->period;
    }

    /**
     * Accepts "YYYY-MM" or "YYYY", everything else resets to "all" (no error page for hand-written URLs).
     */
    public function setPeriod(?string $period): void
    {
        $this->period = self::normalizePeriod($period);
    }

    public static function normalizePeriod(?string $period): ?string
    {
        if ($period === null || $period === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            if (self::isYear($year) && $month >= 1 && $month <= 12) {
                return \sprintf('%04d-%02d', $year, $month);
            }

            return null;
        }

        if (preg_match('/^\d{4}$/', $period) === 1) {
            $year = (int) $period;

            return self::isYear($year) ? (string) $year : null;
        }

        return null;
    }

    private static function isYear(int $year): bool
    {
        return $year >= self::FIRST_YEAR && $year <= self::LAST_YEAR;
    }

    /**
     * @return 'month'|'year'|null
     */
    public function getPeriodUnit(): ?string
    {
        if ($this->period === null) {
            return null;
        }

        return \strlen($this->period) === 4 ? 'year' : 'month';
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function setState(?string $state): void
    {
        $this->state = \in_array($state, [self::STATE_OPEN, self::STATE_BILLED, self::STATE_ALL], true) ? $state : self::STATE_OPEN;
    }

    /**
     * The state as Kimai's export filter knows it, for the list and for the link to Kimai's export page.
     */
    public function getExportedFilter(): int
    {
        return match ($this->state) {
            self::STATE_BILLED => TimesheetQuery::STATE_EXPORTED,
            self::STATE_ALL => TimesheetQuery::STATE_ALL,
            default => TimesheetQuery::STATE_NOT_EXPORTED,
        };
    }

    /**
     * The filter as URL parameters, defaults left out (period navigation, export link, redirect).
     *
     * @return array<string, mixed>
     */
    public function toParams(): array
    {
        return self::cleanParams([
            'customers' => array_map(fn (Customer $customer) => $customer->getId(), $this->customers),
            'users' => array_map(fn (User $user) => $user->getId(), $this->users),
            'searchTerm' => $this->getSearchTerm()?->getOriginalSearch(),
            'state' => $this->state,
            'orderBy' => $this->getOrderBy(),
            'order' => $this->getOrder(),
            'period' => $this->period,
        ]);
    }

    /**
     * Reads the filter out of URL parameters: the one list of the fields an address carries.
     * Unknown, invalid and default values are dropped, e.g. {state: open, order: DESC, x: 1} -> {order: DESC}.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function cleanParams(array $raw): array
    {
        $params = [];
        foreach (['customers', 'users'] as $name) {
            $ids = array_map('intval', array_filter((array) ($raw[$name] ?? []), 'is_scalar'));
            $params[$name] = array_values(array_filter($ids, fn (int $id) => $id > 0));
        }

        $text = array_map('strval', array_filter($raw, 'is_scalar'));
        $params['searchTerm'] = $text['searchTerm'] ?? '';

        // null for an unknown value and for the default
        $pick = fn (string $name, array $allowed) => \in_array($text[$name] ?? null, $allowed, true) ? $text[$name] : null;
        $params['state'] = $pick('state', [self::STATE_BILLED, self::STATE_ALL]);
        $params['orderBy'] = $pick('orderBy', array_diff(self::ORDER_ALLOWED, [self::DEFAULT_ORDER_BY]));
        $params['order'] = $pick('order', [self::ORDER_DESC]);
        $params['period'] = self::normalizePeriod($text['period'] ?? null);

        return array_filter($params, fn (mixed $value) => $value !== null && $value !== '' && $value !== []);
    }
}
