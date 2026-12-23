<?php

namespace App\Controller;

use App\Repository\UserRepository;
use App\Service\MetricsService;
use App\Service\UserService;
use Composer\InstalledVersions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PrometheusController extends AbstractController
{
    public function __construct(
        private readonly MetricsService $metrics,
        private readonly UserRepository $users,
        private readonly UserService $userService,
        #[Autowire(env: 'bool:STRICHLISTE_METRICS_PROMETHEUS')] private readonly bool $enabled,
    ) {
    }

    // no user names in here: Prometheus would keep everybody's habits for a long time
    #[Route('/metrics', name: 'metrics_prometheus', methods: ['GET'])]
    public function __invoke(): Response
    {
        if (!$this->enabled) {
            // the statistics page used to live here
            return $this->redirectToRoute('statistics_global');
        }

        $since = $this->userService->getStaleDateTime();
        $totals = $this->metrics->transactionTotals();

        $body = $this->metric('strichliste_info', 'gauge', 'Installed version.', 'version', [
            InstalledVersions::getRootPackage()['pretty_version'] => 1,
        ])
            .$this->metric('strichliste_users', 'gauge', 'Number of users.', 'state', [
                'active' => $this->users->findAllActivePaginated($since, 1, 0)['total'],
                'inactive' => $this->users->findAllInactivePaginated($since, 1, 0)['total'],
                'disabled' => $this->users->count(['disabled' => true]),
            ])
            .$this->metric('strichliste_balance_cents', 'gauge', 'Sum of all positive and all negative balances, without disabled users.', 'sign', $this->metrics->balanceBySign())
            .$this->metric('strichliste_transactions_total', 'counter', 'Bookings, including reverted ones.', 'type', array_map(static fn ($t) => $t['cnt'], $totals))
            .$this->metric('strichliste_transaction_amount_cents_total', 'counter', 'Money moved, including reverted bookings.', 'type', array_map(static fn ($t) => $t['amount'], $totals))
            .$this->metric('strichliste_article_purchases_total', 'counter', 'Purchases per article name, including reverted ones.', 'article', array_column($this->metrics->purchasesByArticleName(), 'cnt', 'name'));

        return new Response($body, headers: ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8']);
    }

    /**
     * @param array<int|string, int|string> $values label value => number
     */
    private function metric(string $name, string $type, string $help, string $label, array $values): string
    {
        $lines = "# HELP $name $help\n# TYPE $name $type\n";
        foreach ($values as $labelValue => $value) {
            $lines .= sprintf("%s{%s=\"%s\"} %d\n", $name, $label, addcslashes((string) $labelValue, "\\\"\n"), $value);
        }

        return $lines;
    }
}
