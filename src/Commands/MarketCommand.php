<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Commands;

use Illuminate\Console\Command;
use Kintai\BundleManager\InstallationRefusee;
use Kintai\BundleManager\Marche;

/** Liste les bundles proposés par le registre. */
final class MarketCommand extends Command
{
    protected $signature = 'kintai:bundles:market';

    protected $description = 'Liste les bundles proposés par le registre';

    public function handle(Marche $marche): int
    {
        try {
            $entrees = $marche->liste();
        } catch (InstallationRefusee $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Slug', 'Nom', 'Version'], array_map(fn (array $e): array => [$e['slug'], $e['nom'], $e['version']], $entrees));

        return self::SUCCESS;
    }
}
