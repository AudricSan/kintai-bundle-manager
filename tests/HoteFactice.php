<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Tests;

use Kintai\Contract\Manifest;
use Kintai\Contract\PluginHost;

/** Hôte de test : un dossier d'installation et, au choix, un refus (confiance SaaS simulée). */
final class HoteFactice implements PluginHost
{
    public function __construct(
        private readonly string $dossier,
        public ?string $refus = null,
    ) {}

    public function versionNoyau(): string
    {
        return '0.3.0';
    }

    public function dossierInstallation(): string
    {
        return $this->dossier;
    }

    public function refus(Manifest $manifest): ?string
    {
        return $this->refus ?? $manifest->compatibleAvec($this->versionNoyau());
    }
}
