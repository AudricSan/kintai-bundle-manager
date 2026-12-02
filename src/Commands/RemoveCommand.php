<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Commands;

use Illuminate\Console\Command;
use Kintai\BundleManager\BundleInstaller;
use Kintai\BundleManager\InstallationRefusee;

/** Supprime le dossier d'un bundle du serveur. Les données des organisations restent en base. */
final class RemoveCommand extends Command
{
    protected $signature = 'kintai:bundles:remove {bundle : slug du bundle}';

    protected $description = 'Supprime un bundle du serveur (désactivez-le d\'abord dans les organisations)';

    public function handle(BundleInstaller $installateur): int
    {
        try {
            $supprime = $installateur->desinstaller((string) $this->argument('bundle'));
        } catch (InstallationRefusee $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $supprime) {
            $this->warn('Ce bundle n\'est pas installé.');

            return self::FAILURE;
        }

        $this->info('Bundle supprimé du serveur. Ses données restent dans les bases des organisations.');

        return self::SUCCESS;
    }
}
