<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Tests;

use Illuminate\Http\Client\Factory as HttpFactory;
use Kintai\BundleManager\BundleInstaller;
use Kintai\BundleManager\InstallationRefusee;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class BundleInstallerTest extends TestCase
{
    private string $travail;

    private string $installation;

    private HoteFactice $hote;

    protected function setUp(): void
    {
        $this->travail = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kintai-mgr-'.bin2hex(random_bytes(6));
        $this->installation = $this->travail.DIRECTORY_SEPARATOR.'bundles';
        mkdir($this->installation, 0775, true);
        $this->hote = new HoteFactice($this->installation);
    }

    protected function tearDown(): void
    {
        self::supprimer($this->travail);
    }

    private static function supprimer(string $chemin): void
    {
        if (is_file($chemin) || is_link($chemin)) {
            unlink($chemin);

            return;
        }

        foreach (is_dir($chemin) ? (scandir($chemin) ?: []) : [] as $element) {
            if ($element !== '.' && $element !== '..') {
                self::supprimer($chemin.DIRECTORY_SEPARATOR.$element);
            }
        }

        if (is_dir($chemin)) {
            rmdir($chemin);
        }
    }

    /** @return array<string, mixed> */
    private function manifeste(string $slug = 'exemple', string $version = '1.0.0'): array
    {
        return [
            'slug' => $slug, 'nom' => ucfirst($slug), 'version' => $version, 'noyau_min' => '0.3.0', 'auteur' => 'T',
            'confiance' => 'tiers', 'classe' => 'A\\B', 'autoload' => ['A\\' => 'src/'], 'contrat' => 1,
        ];
    }

    /**
     * @param  array<string, string>  $entrees  nom => contenu
     */
    private function zip(array $entrees, string $nom = 'archive.zip'): string
    {
        $chemin = $this->travail.DIRECTORY_SEPARATOR.$nom;
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entrees as $entree => $contenu) {
            $zip->addFromString($entree, $contenu);
        }

        $zip->close();

        return $chemin;
    }

    private function installateur(?HttpFactory $http = null, int $tailleMax = 1_000_000): BundleInstaller
    {
        return new BundleInstaller($this->hote, $http ?? new HttpFactory, $tailleMax, 50);
    }

    public function test_une_archive_valide_est_installee(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste()), 'src/A.php' => '<?php']);

        $manifest = $this->installateur()->installerDepuisArchive($zip, hash_file('sha256', $zip));

        $this->assertSame('exemple', $manifest->slug);
        $this->assertFileExists($this->installation.'/exemple/bundle.json');
        $this->assertFileExists($this->installation.'/exemple/src/A.php');
        $this->assertSame(['.', '..', 'exemple'], scandir($this->installation), 'Aucun reste de dossier de travail.');
    }

    public function test_un_dossier_racine_unique_est_accepte(): void
    {
        $zip = $this->zip(['kintai-bundle-exemple-1.0.0/bundle.json' => (string) json_encode($this->manifeste())]);

        $this->installateur()->installerDepuisArchive($zip);

        $this->assertFileExists($this->installation.'/exemple/bundle.json');
    }

    /** @return array<string, array{string}> */
    public static function nomsDangereux(): array
    {
        return [
            'remontée' => ['../evil.php'],
            'remontée profonde' => ['src/../../evil.php'],
            'absolu' => ['/etc/evil.php'],
            'lecteur' => ['C:/evil.php'],
            'antislash' => ['src\\..\\evil.php'],
        ];
    }

    #[DataProvider('nomsDangereux')]
    public function test_les_entrees_dangereuses_sont_refusees_sans_rien_ecrire(string $nom): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste()), $nom => 'x']);

        try {
            $this->installateur()->installerDepuisArchive($zip);
            $this->fail('Entrée dangereuse acceptée.');
        } catch (InstallationRefusee) {
            // attendu
        }

        $this->assertFileDoesNotExist($this->travail.'/evil.php');
        $this->assertFileDoesNotExist($this->installation.'/evil.php');
        $this->assertSame(['.', '..'], scandir($this->installation));
    }

    public function test_une_empreinte_fausse_est_refusee(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->installerDepuisArchive($zip, str_repeat('0', 64));
    }

    public function test_un_manifeste_invalide_est_refuse(): void
    {
        $zip = $this->zip(['bundle.json' => '{"slug": "X"}']);

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->installerDepuisArchive($zip);
    }

    public function test_un_bundle_refuse_par_le_noyau_n_est_pas_installe(): void
    {
        $this->hote->refus = 'Bundle non autorisé en mode SaaS (ni officiel, ni validé).';
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);

        try {
            $this->installateur()->installerDepuisArchive($zip);
            $this->fail('Le refus du noyau doit empêcher l\'installation.');
        } catch (InstallationRefusee $e) {
            $this->assertStringContainsString('SaaS', $e->getMessage());
        }

        $this->assertSame(['.', '..'], scandir($this->installation));
    }

    public function test_un_noyau_trop_ancien_est_refuse(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode(['noyau_min' => '9.0.0'] + $this->manifeste())]);

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->installerDepuisArchive($zip);
    }

    public function test_une_mise_a_jour_remplace_la_version_installee(): void
    {
        $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste()), 'vieux.txt' => 'v1'], 'v1.zip'));
        $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste('exemple', '1.1.0')), 'neuf.txt' => 'v2'], 'v2.zip'));

        $this->assertFileExists($this->installation.'/exemple/neuf.txt');
        $this->assertFileDoesNotExist($this->installation.'/exemple/vieux.txt');
        $this->assertSame(['.', '..', 'exemple'], scandir($this->installation));
    }

    public function test_une_mise_a_jour_refusee_conserve_la_version_installee(): void
    {
        $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste()), 'vieux.txt' => 'v1'], 'v1.zip'));
        $this->hote->refus = 'non';

        try {
            $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste('exemple', '2.0.0'))], 'v2.zip'));
        } catch (InstallationRefusee) {
            // attendu
        }

        $this->assertFileExists($this->installation.'/exemple/vieux.txt');
    }

    public function test_une_archive_trop_volumineuse_ou_trop_fournie_est_refusee(): void
    {
        $gros = $this->zip(['bundle.json' => (string) json_encode($this->manifeste()), 'gros.bin' => str_repeat('a', 2000)]);

        try {
            $this->installateur(tailleMax: 1000)->installerDepuisArchive($gros);
            $this->fail('Archive trop volumineuse acceptée.');
        } catch (InstallationRefusee) {
            // attendu
        }

        $nombreux = ['bundle.json' => (string) json_encode($this->manifeste())];

        for ($i = 0; $i < 60; $i++) {
            $nombreux["f{$i}.txt"] = 'x';
        }

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->installerDepuisArchive($this->zip($nombreux, 'nombreux.zip'));
    }

    public function test_installation_par_url_exige_https_et_empreinte(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);
        $contenu = (string) file_get_contents($zip);
        $http = new HttpFactory;
        $http->fake(['https://exemple.test/b.zip' => $http::response($contenu, 200)]);
        $installateur = $this->installateur($http);

        try {
            $installateur->installerDepuisUrl('http://exemple.test/b.zip', hash('sha256', $contenu));
            $this->fail('HTTP clair accepté.');
        } catch (InstallationRefusee) {
            // attendu
        }

        try {
            $installateur->installerDepuisUrl('https://exemple.test/b.zip', str_repeat('1', 64));
            $this->fail('Empreinte fausse acceptée.');
        } catch (InstallationRefusee) {
            // attendu
        }

        $manifest = $installateur->installerDepuisUrl('https://exemple.test/b.zip', hash('sha256', $contenu));
        $this->assertSame('exemple', $manifest->slug);
    }

    public function test_desinstaller_ne_touche_que_le_dossier_du_slug(): void
    {
        $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste())]));
        mkdir($this->installation.'/autre');

        $this->assertTrue($this->installateur()->desinstaller('exemple'));
        $this->assertFalse($this->installateur()->desinstaller('exemple'));
        $this->assertDirectoryExists($this->installation.'/autre');

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->desinstaller('../bundles');
    }

    public function test_tester_renvoie_le_manifeste_sans_rien_toucher(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste()), 'src/A.php' => '<?php']);
        $contenu = (string) file_get_contents($zip);

        $http = new HttpFactory;
        $http->fake(['https://exemple.test/*' => $http::response($contenu, 200)]);

        $manifest = $this->installateur($http)->tester('https://exemple.test/a.zip', (string) hash('sha256', $contenu));

        $this->assertSame('exemple', $manifest->slug);
        $this->assertSame(['.', '..'], scandir($this->installation), 'Rien créé, pas de .staging-* restant.');
    }

    public function test_tester_ne_modifie_pas_une_version_installee(): void
    {
        $this->installateur()->installerDepuisArchive($this->zip(['bundle.json' => (string) json_encode($this->manifeste())]));
        $avant = (string) file_get_contents($this->installation.'/exemple/bundle.json');

        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste('exemple', '2.0.0'))], 'v2.zip');
        $manifest = $this->installateur()->testerArchive($zip);

        $this->assertSame('2.0.0', $manifest->version);
        $this->assertSame($avant, file_get_contents($this->installation.'/exemple/bundle.json'));
        $this->assertSame(['.', '..', 'exemple'], scandir($this->installation));
    }

    public function test_tester_ne_cree_pas_le_dossier_d_installation(): void
    {
        $this->hote = new HoteFactice($this->travail.DIRECTORY_SEPARATOR.'absent');
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);

        $this->installateur()->testerArchive($zip);

        $this->assertDirectoryDoesNotExist($this->travail.'/absent');
    }

    public function test_tester_refuse_une_mauvaise_empreinte(): void
    {
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);
        $contenu = (string) file_get_contents($zip);
        $http = new HttpFactory;
        $http->fake(['https://exemple.test/*' => $http::response($contenu, 200)]);

        $this->expectException(InstallationRefusee::class);

        try {
            $this->installateur($http)->tester('https://exemple.test/a.zip', str_repeat('0', 64));
        } finally {
            $this->assertSame(['.', '..'], scandir($this->installation));
        }
    }

    public function test_tester_applique_l_avis_du_noyau(): void
    {
        $this->hote->refus = 'liste blanche';
        $zip = $this->zip(['bundle.json' => (string) json_encode($this->manifeste())]);

        $this->expectException(InstallationRefusee::class);
        $this->installateur()->testerArchive($zip);
    }
}
