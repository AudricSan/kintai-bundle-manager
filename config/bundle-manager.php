<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Registre des bundles (marché)
    |--------------------------------------------------------------------------
    |
    | URL HTTPS d'un fichier JSON : {"bundles": [{"slug", "nom", "version", "archive", "sha256"}]}.
    | `archive` doit être une URL HTTPS vers un zip, `sha256` son empreinte (obligatoire).
    |
    */

    'registre' => env('KINTAI_BUNDLES_REGISTRE', ''),

    /*
    |--------------------------------------------------------------------------
    | Limites de sécurité à l'installation
    |--------------------------------------------------------------------------
    */

    'taille_max' => (int) env('KINTAI_BUNDLES_TAILLE_MAX', 50 * 1024 * 1024), // octets décompressés
    'fichiers_max' => (int) env('KINTAI_BUNDLES_FICHIERS_MAX', 2000),

];
