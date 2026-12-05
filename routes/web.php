<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Kintai\BundleManager\Http\MarcheController;
use Kintai\Contract\Manifest;

// Même forme que le contrat du noyau, sans délimiteurs ni ancres (Laravel les ajoute).
$slug = substr(Manifest::SLUG, 2, -2);

// Rôle global `admin.bundles` exigé (Gate sans argument) ; le contrôleur le revérifie à chaque action.
Route::middleware(['web', 'auth', 'can:admin.bundles'])
    ->prefix('administration/marche')
    ->group(function () use ($slug): void {
        Route::get('/', [MarcheController::class, 'index'])->name('bundle-manager.marche');
        Route::post('/{slug}/tester', [MarcheController::class, 'tester'])
            ->where('slug', $slug)->name('bundle-manager.marche.tester');
        Route::post('/{slug}/installer', [MarcheController::class, 'installer'])
            ->where('slug', $slug)->name('bundle-manager.marche.installer');
    });
