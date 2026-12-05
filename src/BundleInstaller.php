<?php

declare(strict_types=1);

namespace Kintai\BundleManager;

use Illuminate\Http\Client\Factory as HttpFactory;
use Kintai\Contract\Manifest;
use Kintai\Contract\ManifestInvalide;
use Kintai\Contract\PluginHost;
use Throwable;
use ZipArchive;

/**
 * Installe un bundle depuis une archive zip dans le dossier d'installation du noyau.
 *
 * Ne dépend que du contrat du noyau (`Kintai\Contract`). Contrôles, dans l'ordre : empreinte SHA-256,
 * chemins des entrées (zip-slip, chemins absolus, liens symboliques), taille et nombre de fichiers,
 * manifeste valide, puis l'avis du noyau (`PluginHost::refus` : compatibilité et confiance, donc la
 * liste blanche en mode SaaS). Rien n'est installé tant que tout n'est pas validé ; le remplacement
 * d'une version existante est annulé si l'échange échoue.
 */
final class BundleInstaller
{
    public function __construct(
        private readonly PluginHost $hote,
        private readonly HttpFactory $http,
        private readonly int $tailleMax = 50 * 1024 * 1024,
        private readonly int $fichiersMax = 2000,
    ) {}

    /** @throws InstallationRefusee */
    public function installerDepuisUrl(string $url, string $sha256): Manifest
    {
        return $this->traiterUrl($url, $sha256, true);
    }

    /**
     * Vérification à blanc : mêmes contrôles que l'installation, mais rien n'est installé ni modifié.
     *
     * @throws InstallationRefusee
     */
    public function tester(string $url, string $sha256): Manifest
    {
        return $this->traiterUrl($url, $sha256, false);
    }

    /** @throws InstallationRefusee */
    public function installerDepuisArchive(string $zip, ?string $sha256 = null): Manifest
    {
        return $this->traiterArchive($zip, $sha256, true);
    }

    /**
     * Vérification à blanc d'une archive locale (voir `tester`).
     *
     * @throws InstallationRefusee
     */
    public function testerArchive(string $zip, ?string $sha256 = null): Manifest
    {
        return $this->traiterArchive($zip, $sha256, false);
    }

    /** @throws InstallationRefusee */
    private function traiterUrl(string $url, string $sha256, bool $installer): Manifest
    {
        if (! str_starts_with(strtolower($url), 'https://')) {
            throw new InstallationRefusee('Seules les URL HTTPS sont acceptées.');
        }

        try {
            $reponse = $this->http->timeout(60)->get($url);
        } catch (Throwable $e) {
            throw new InstallationRefusee("Téléchargement impossible : {$e->getMessage()}", 0, $e);
        }

        if (! $reponse->successful()) {
            throw new InstallationRefusee("Téléchargement impossible : HTTP {$reponse->status()}.");
        }

        $contenu = $reponse->body();

        if (strlen($contenu) > $this->tailleMax) {
            throw new InstallationRefusee('Archive trop volumineuse.');
        }

        $zip = tempnam(sys_get_temp_dir(), 'kintai-bundle-');

        if ($zip === false || file_put_contents($zip, $contenu) === false) {
            throw new InstallationRefusee("Impossible d'écrire l'archive téléchargée.");
        }

        try {
            return $this->traiterArchive($zip, $sha256, $installer);
        } finally {
            @unlink($zip);
        }
    }

    /** @throws InstallationRefusee */
    private function traiterArchive(string $zip, ?string $sha256, bool $installer): Manifest
    {
        if (! is_file($zip)) {
            throw new InstallationRefusee("Archive introuvable : {$zip}");
        }

        if ($sha256 !== null && ! hash_equals(strtolower($sha256), (string) hash_file('sha256', $zip))) {
            throw new InstallationRefusee("L'empreinte SHA-256 de l'archive ne correspond pas.");
        }

        $installation = rtrim($this->hote->dossierInstallation(), '/\\');

        if ($installer && ! is_dir($installation) && ! mkdir($installation, 0775, true) && ! is_dir($installation)) {
            throw new InstallationRefusee("Dossier d'installation inaccessible : {$installation}");
        }

        // Installation : sur le même volume que la cible (l'échange final est un simple renommage), dans un dossier
        // caché ignoré par le noyau. Test à blanc : dossier temporaire du système, le dossier d'installation reste intact.
        $base = $installer ? $installation : rtrim(sys_get_temp_dir(), '/\\');
        $staging = $base.DIRECTORY_SEPARATOR.'.staging-'.bin2hex(random_bytes(6));

        try {
            $this->extraire($zip, $staging);
            $racine = $this->trouverRacine($staging);

            try {
                $manifest = Manifest::fromFile($racine.DIRECTORY_SEPARATOR.'bundle.json');
            } catch (ManifestInvalide $e) {
                throw new InstallationRefusee("Manifeste invalide : {$e->getMessage()}", 0, $e);
            }

            if (($raison = $this->hote->refus($manifest)) !== null) {
                throw new InstallationRefusee("Bundle refusé par le noyau : {$raison}");
            }

            if ($installer) {
                $this->echanger($racine, $installation.DIRECTORY_SEPARATOR.$manifest->slug);
            }

            return $manifest;
        } finally {
            self::supprimer($staging);
        }
    }

    /** Supprime le dossier d'un bundle installé (les données des organisations ne sont pas touchées). */
    public function desinstaller(string $slug): bool
    {
        if (preg_match(Manifest::SLUG, $slug) !== 1) {
            throw new InstallationRefusee("Slug invalide : {$slug}");
        }

        $dossier = rtrim($this->hote->dossierInstallation(), '/\\').DIRECTORY_SEPARATOR.$slug;

        if (! is_dir($dossier)) {
            return false;
        }

        self::supprimer($dossier);

        return true;
    }

    private function extraire(string $chemin, string $cible): void
    {
        $zip = new ZipArchive;

        if ($zip->open($chemin) !== true) {
            throw new InstallationRefusee('Archive illisible (zip attendu).');
        }

        try {
            if ($zip->numFiles > $this->fichiersMax) {
                throw new InstallationRefusee('Archive : trop de fichiers.');
            }

            // Première passe : tout contrôler avant d'écrire quoi que ce soit.
            $total = 0;
            $entrees = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $nom = $stat === false ? '' : (string) $stat['name'];

                if ($nom === '' || ! self::nomSur($nom)) {
                    throw new InstallationRefusee("Entrée d'archive refusée : {$nom}");
                }

                $zip->getExternalAttributesIndex($i, $systeme, $attributs);

                if ($systeme === ZipArchive::OPSYS_UNIX && ((($attributs >> 16) & 0170000) === 0120000)) {
                    throw new InstallationRefusee("Lien symbolique refusé : {$nom}");
                }

                $total += (int) $stat['size'];

                if ($total > $this->tailleMax) {
                    throw new InstallationRefusee('Archive : contenu décompressé trop volumineux.');
                }

                $entrees[$i] = $nom;
            }

            if (! mkdir($cible, 0775, true) && ! is_dir($cible)) {
                throw new InstallationRefusee('Impossible de créer le dossier de travail.');
            }

            foreach ($entrees as $i => $nom) {
                $destination = $cible.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, rtrim($nom, '/'));

                if (str_ends_with($nom, '/')) {
                    if (! is_dir($destination) && ! mkdir($destination, 0775, true) && ! is_dir($destination)) {
                        throw new InstallationRefusee("Impossible de créer {$nom}");
                    }

                    continue;
                }

                $dossier = dirname($destination);

                if (! is_dir($dossier) && ! mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
                    throw new InstallationRefusee("Impossible de créer le dossier de {$nom}");
                }

                $flux = $zip->getStream($zip->getNameIndex($i));
                $sortie = fopen($destination, 'wb');

                if ($flux === false || $sortie === false) {
                    throw new InstallationRefusee("Impossible d'extraire {$nom}");
                }

                stream_copy_to_stream($flux, $sortie);
                fclose($flux);
                fclose($sortie);
            }
        } finally {
            $zip->close();
        }
    }

    /** Nom d'entrée sûr : relatif, avec des « / », sans « .. », sans lecteur ni octet nul. */
    private static function nomSur(string $nom): bool
    {
        if (str_contains($nom, "\0") || str_contains($nom, '\\') || str_starts_with($nom, '/') || preg_match('/^[A-Za-z]:/', $nom) === 1) {
            return false;
        }

        foreach (explode('/', $nom) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }

    /** `bundle.json` à la racine, ou dans l'unique dossier de premier niveau (archives de GitHub). */
    private function trouverRacine(string $staging): string
    {
        if (is_file($staging.DIRECTORY_SEPARATOR.'bundle.json')) {
            return $staging;
        }

        $dossiers = glob($staging.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [];

        if (count($dossiers) === 1 && is_file($dossiers[0].DIRECTORY_SEPARATOR.'bundle.json')) {
            return $dossiers[0];
        }

        throw new InstallationRefusee('bundle.json introuvable à la racine de l\'archive.');
    }

    /** Remplace la version installée ; si l'échange échoue, l'ancienne version est remise en place. */
    private function echanger(string $nouveau, string $cible): void
    {
        $ancien = null;

        if (file_exists($cible)) {
            $ancien = $cible.'.ancien-'.bin2hex(random_bytes(4));

            if (! rename($cible, $ancien)) {
                throw new InstallationRefusee("Impossible de mettre de côté la version installée de {$cible}.");
            }
        }

        if (! rename($nouveau, $cible)) {
            if ($ancien !== null) {
                rename($ancien, $cible);
            }

            throw new InstallationRefusee('Installation impossible : échange du dossier refusé.');
        }

        if ($ancien !== null) {
            self::supprimer($ancien);
        }
    }

    private static function supprimer(string $chemin): void
    {
        if (is_link($chemin) || is_file($chemin)) {
            @unlink($chemin);

            return;
        }

        if (! is_dir($chemin)) {
            return;
        }

        foreach (scandir($chemin) ?: [] as $element) {
            if ($element !== '.' && $element !== '..') {
                self::supprimer($chemin.DIRECTORY_SEPARATOR.$element);
            }
        }

        @rmdir($chemin);
    }
}
