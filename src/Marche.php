<?php

declare(strict_types=1);

namespace Kintai\BundleManager;

use Illuminate\Http\Client\Factory as HttpFactory;
use Kintai\Contract\Manifest;
use Throwable;

/** Registre des bundles installables (« marché ») : un JSON servi en HTTPS. */
final class Marche
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $url,
    ) {}

    /**
     * Entrées valides du registre ; une entrée mal formée est ignorée (jamais installable par erreur).
     *
     * @return list<array{slug: string, nom: string, version: string, archive: string, sha256: string}>
     *
     * @throws InstallationRefusee si le registre est absent ou illisible
     */
    public function liste(): array
    {
        if (! str_starts_with(strtolower($this->url), 'https://')) {
            throw new InstallationRefusee('Aucun registre HTTPS configuré (KINTAI_BUNDLES_REGISTRE).');
        }

        try {
            $reponse = $this->http->timeout(30)->get($this->url);
        } catch (Throwable $e) {
            throw new InstallationRefusee("Registre injoignable : {$e->getMessage()}", 0, $e);
        }

        $json = $reponse->successful() ? json_decode($reponse->body(), true) : null;

        if (! is_array($json) || ! is_array($json['bundles'] ?? null)) {
            throw new InstallationRefusee('Registre illisible.');
        }

        $entrees = [];

        foreach ($json['bundles'] as $entree) {
            if (! is_array($entree)) {
                continue;
            }

            $slug = $entree['slug'] ?? null;
            $archive = $entree['archive'] ?? null;
            $sha = $entree['sha256'] ?? null;

            if (! is_string($slug) || preg_match(Manifest::SLUG, $slug) !== 1
                || ! is_string($archive) || ! str_starts_with(strtolower($archive), 'https://')
                || ! is_string($sha) || preg_match('/^[a-f0-9]{64}$/i', $sha) !== 1) {
                continue;
            }

            $entrees[] = [
                'slug' => $slug,
                'nom' => match (true) {
                    is_string($entree['nom'] ?? null) => $entree['nom'],
                    is_string($entree['name'] ?? null) => $entree['name'],
                    default => $slug,
                },
                'version' => is_string($entree['version'] ?? null) ? $entree['version'] : '?',
                'archive' => $archive,
                'sha256' => strtolower($sha),
            ];
        }

        return $entrees;
    }

    /** @return array{slug: string, nom: string, version: string, archive: string, sha256: string}|null */
    public function trouver(string $slug): ?array
    {
        foreach ($this->liste() as $entree) {
            if ($entree['slug'] === $slug) {
                return $entree;
            }
        }

        return null;
    }
}
