<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View as ViewFactory;
use Kintai\BundleManager\BundleInstaller;
use Kintai\BundleManager\InstallationRefusee;
use Kintai\BundleManager\Marche;
use Kintai\Contract\PluginHost;

/**
 * Écran « marché » : liste du registre, test à blanc et installation d'un bundle.
 *
 * Le slug de l'URL ne sert qu'à retrouver l'entrée du registre : seuls `archive` et `sha256` de cette entrée
 * sont utilisés pour télécharger. L'installation est du code exécuté : POST uniquement (jeton CSRF du groupe web).
 */
final class MarcheController extends Controller
{
    private const VUE = 'bundle-manager::marche';

    public function __construct(
        private readonly Marche $marche,
        private readonly BundleInstaller $installateur,
        private readonly PluginHost $hote,
    ) {}

    public function index(): View
    {
        Gate::authorize('admin.bundles');

        $bundles = [];
        $erreur = session('erreur');

        try {
            foreach ($this->marche->liste() as $entree) {
                $installee = $this->versionInstallee($entree['slug']);

                $bundles[] = $entree + [
                    'installe' => $installee !== null,
                    'version_installee' => $installee !== '' ? $installee : null,
                    'a_jour' => $installee === $entree['version'],
                ];
            }
        } catch (InstallationRefusee $e) {
            $erreur = $e->getMessage();
        }

        // `first` : la vue vit dans l'espace de noms du paquet, que l'analyse statique ne sait pas résoudre.
        return ViewFactory::first([self::VUE], [
            'bundles' => $bundles,
            'statut' => session('statut'),
            'erreur' => $erreur,
        ]);
    }

    public function tester(string $slug): RedirectResponse
    {
        Gate::authorize('admin.bundles');

        try {
            $entree = $this->entree($slug);
            $manifest = $this->installateur->tester($entree['archive'], $entree['sha256']);
        } catch (InstallationRefusee $e) {
            return $this->retour('erreur', $e->getMessage());
        }

        return $this->retour('statut', __('bundle-manager::marche.test_ok', [
            'slug' => $manifest->slug, 'version' => $manifest->version,
        ]));
    }

    public function installer(string $slug): RedirectResponse
    {
        Gate::authorize('admin.bundles');

        try {
            $entree = $this->entree($slug);
            $manifest = $this->installateur->installerDepuisUrl($entree['archive'], $entree['sha256']);
        } catch (InstallationRefusee $e) {
            return $this->retour('erreur', $e->getMessage());
        }

        return $this->retour('statut', __('bundle-manager::marche.installe_ok', [
            'slug' => $manifest->slug, 'version' => $manifest->version,
        ]));
    }

    /**
     * @return array{slug: string, nom: string, version: string, archive: string, sha256: string}
     *
     * @throws InstallationRefusee
     */
    private function entree(string $slug): array
    {
        return $this->marche->trouver($slug)
            ?? throw new InstallationRefusee(__('bundle-manager::marche.inconnu'));
    }

    private function retour(string $cle, string $message): RedirectResponse
    {
        return redirect()->route('bundle-manager.marche')->with($cle, $message);
    }

    /**
     * Version du bundle installé : null si absent, chaîne vide si installé mais version illisible.
     * Le slug vient du registre et a déjà été validé par `Marche::liste()` (jamais de chemin libre).
     */
    private function versionInstallee(string $slug): ?string
    {
        $dossier = rtrim($this->hote->dossierInstallation(), '/\\').DIRECTORY_SEPARATOR.$slug;

        if (! is_dir($dossier)) {
            return null;
        }

        $contenu = @file_get_contents($dossier.DIRECTORY_SEPARATOR.'bundle.json');
        $json = $contenu === false ? null : json_decode($contenu, true);

        return is_array($json) && is_string($json['version'] ?? null) ? $json['version'] : '';
    }
}
