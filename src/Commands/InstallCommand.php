<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Commands;

use Illuminate\Console\Command;
use Kintai\BundleManager\BundleInstaller;
use Kintai\BundleManager\InstallationRefusee;
use Kintai\BundleManager\Marche;

/** Installe un bundle du registre, ou depuis une archive locale (--fichier) ou HTTPS (--url avec --sha256). */
final class InstallCommand extends Command
{
    protected $signature = 'kintai:bundles:install
        {bundle? : slug du bundle dans le registre}
        {--fichier= : archive zip locale}
        {--url= : archive zip HTTPS}
        {--sha256= : empreinte SHA-256 (obligatoire avec --url, conseillée avec --fichier)}';

    protected $description = 'Installe un bundle (il reste à l\'activer par organisation : kintai:bundles:activate)';

    public function handle(BundleInstaller $installateur, Marche $marche): int
    {
        try {
            if (is_string($fichier = $this->option('fichier')) && $fichier !== '') {
                $sha = $this->option('sha256');
                $manifest = $installateur->installerDepuisArchive($fichier, is_string($sha) && $sha !== '' ? $sha : null);
            } elseif (is_string($url = $this->option('url')) && $url !== '') {
                $manifest = $installateur->installerDepuisUrl($url, (string) $this->option('sha256'));
            } else {
                $slug = (string) $this->argument('bundle');
                $entree = $slug === '' ? null : $marche->trouver($slug);

                if ($entree === null) {
                    $this->error('Bundle introuvable dans le registre (ou aucun argument donné).');

                    return self::FAILURE;
                }

                $manifest = $installateur->installerDepuisUrl($entree['archive'], $entree['sha256']);
            }
        } catch (InstallationRefusee $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Bundle {$manifest->slug} {$manifest->version} installé. Activation : php artisan kintai:bundles:activate {$manifest->slug} <organisation>");

        return self::SUCCESS;
    }
}
