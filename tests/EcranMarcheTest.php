<?php

declare(strict_types=1);

namespace Kintai\BundleManager\Tests;

use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Kintai\BundleManager\BundleManagerServiceProvider;
use Kintai\BundleManager\Http\MarcheController;
use Kintai\Contract\Administration\ActionAdmin;
use Kintai\Contract\Administration\ActionsAdminBundles;
use Kintai\Contract\PluginHost;
use PHPUnit\Framework\TestCase;

/** Enregistrement de l'action admin et des routes de l'écran marché (sans l'hôte complet). */
final class EcranMarcheTest extends TestCase
{
    private Application $app;

    protected function setUp(): void
    {
        $this->app = new Application(sys_get_temp_dir());
        Facade::setFacadeApplication($this->app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
    }

    private function enregistrer(): void
    {
        $this->app->instance('files', new Filesystem);
        $this->app->instance('translator', new Translator(new FileLoader(new Filesystem, sys_get_temp_dir()), 'fr'));
        $this->app->instance(PluginHost::class, new HoteFactice(sys_get_temp_dir()));
        $this->app->instance('config', new Repository(['bundle-manager' => []]));
        $fournisseur = new BundleManagerServiceProvider($this->app);
        $this->app->register($fournisseur);
        $this->app->boot();
    }

    public function test_l_action_admin_est_enregistree_avec_la_permission_globale(): void
    {
        $actions = new class implements ActionsAdminBundles
        {
            /** @var list<ActionAdmin> */
            public array $liste = [];

            public function ajouter(ActionAdmin $action): void
            {
                $this->liste[] = $action;
            }

            public function toutes(): array
            {
                return $this->liste;
            }
        };
        $this->app->instance(ActionsAdminBundles::class, $actions);

        $this->enregistrer();

        $this->assertCount(1, $actions->liste);
        $this->assertSame('Marché de bundles', $actions->liste[0]->libelle);
        $this->assertSame('/administration/marche', $actions->liste[0]->url);
        $this->assertSame('admin.bundles', $actions->liste[0]->permission);
    }

    public function test_sans_point_d_extension_rien_n_est_enregistre(): void
    {
        $this->enregistrer();

        $this->assertFalse($this->app->bound(ActionsAdminBundles::class));
    }

    public function test_les_routes_sont_protegees_et_en_post(): void
    {
        $this->enregistrer();
        $routes = $this->app['router']->getRoutes();
        $routes->refreshNameLookups();

        foreach (['bundle-manager.marche' => 'GET', 'bundle-manager.marche.tester' => 'POST', 'bundle-manager.marche.installer' => 'POST'] as $nom => $methode) {
            $route = $routes->getByName($nom);

            $this->assertNotNull($route, $nom);
            $this->assertSame([$methode, ...($methode === 'GET' ? ['HEAD'] : [])], $route->methods(), $nom);
            $this->assertContains('can:admin.bundles', $route->gatherMiddleware(), $nom);
            $this->assertContains('auth', $route->gatherMiddleware(), $nom);
            $this->assertContains('web', $route->gatherMiddleware(), $nom);
        }

        $this->assertSame('administration/marche/{slug}/installer', $routes->getByName('bundle-manager.marche.installer')->uri());
        $this->assertSame(MarcheController::class.'@installer', $routes->getByName('bundle-manager.marche.installer')->getActionName());
    }

    public function test_le_slug_de_la_route_est_contraint(): void
    {
        $this->enregistrer();
        $this->app['router']->getRoutes()->refreshNameLookups();
        $route = $this->app['router']->getRoutes()->getByName('bundle-manager.marche.installer');

        $this->assertNotNull($route);
        $motif = $route->wheres['slug'] ?? '';
        $this->assertSame(1, preg_match('#^'.$motif.'$#', 'timeoff'));
        $this->assertSame(0, preg_match('#^'.$motif.'$#', '../etc'));
        $this->assertSame(0, preg_match('#^'.$motif.'$#', 'A'));
    }
}
