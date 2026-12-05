<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Tests;

use Illuminate\Http\Client\Factory as HttpFactory;
use Kintai\BundleManager\InstallationRefusee;
use Kintai\BundleManager\Marche;
use PHPUnit\Framework\TestCase;

final class MarcheTest extends TestCase
{
    public function test_seules_les_entrees_completes_en_https_sont_listees(): void
    {
        $sha = str_repeat('a', 64);
        $http = new HttpFactory;
        $http->fake(['https://registre.test/index.json' => $http::response(['bundles' => [
            ['slug' => 'timeoff', 'nom' => 'Congés', 'version' => '1.0.0', 'archive' => 'https://x.test/t.zip', 'sha256' => $sha],
            ['slug' => 'http-clair', 'archive' => 'http://x.test/t.zip', 'sha256' => $sha],
            ['slug' => 'sans-empreinte', 'archive' => 'https://x.test/t.zip'],
            ['slug' => 'Mauvais Slug', 'archive' => 'https://x.test/t.zip', 'sha256' => $sha],
            'pas un tableau',
        ]], 200)]);

        $entrees = (new Marche($http, 'https://registre.test/index.json'))->liste();

        $this->assertCount(1, $entrees);
        $this->assertSame('timeoff', $entrees[0]['slug']);
        $this->assertSame('Congés', $entrees[0]['nom']);
        $this->assertNull((new Marche($http, 'https://registre.test/index.json'))->trouver('http-clair'));
    }

    public function test_le_nom_est_lu_depuis_name_ou_nom_avec_repli_sur_le_slug(): void
    {
        $sha = str_repeat('b', 64);
        $http = new HttpFactory;
        $http->fake(['https://registre.test/index.json' => $http::response(['bundles' => [
            ['slug' => 'a-name', 'name' => 'Depuis name', 'archive' => 'https://x.test/a.zip', 'sha256' => $sha],
            ['slug' => 'b-nom', 'nom' => 'Depuis nom', 'name' => 'Ignoré', 'archive' => 'https://x.test/b.zip', 'sha256' => $sha],
            ['slug' => 'c-rien', 'archive' => 'https://x.test/c.zip', 'sha256' => $sha],
        ]], 200)]);

        $noms = array_column((new Marche($http, 'https://registre.test/index.json'))->liste(), 'nom', 'slug');

        $this->assertSame(['a-name' => 'Depuis name', 'b-nom' => 'Depuis nom', 'c-rien' => 'c-rien'], $noms);
    }

    public function test_un_registre_non_https_ou_illisible_est_refuse(): void
    {
        $http = new HttpFactory;
        $http->fake(['*' => $http::response('pas du json', 200)]);

        try {
            (new Marche($http, 'http://registre.test/index.json'))->liste();
            $this->fail('Registre en HTTP clair accepté.');
        } catch (InstallationRefusee) {
            // attendu
        }

        $this->expectException(InstallationRefusee::class);
        (new Marche($http, 'https://registre.test/index.json'))->liste();
    }
}
