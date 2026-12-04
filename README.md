# kintai/bundle-manager

Gestionnaire **optionnel** de bundles pour Kintai : registre (marché), téléchargement et installation.
Le noyau de Kintai ne dépend pas de ce paquet ; il ne lui offre que son contrat (`Kintai\Contract`, notamment
`PluginHost`). Sans ce paquet, un bundle se pose à la main dans le dossier des bundles.

## Installation (une application Kintai)

```bash
composer require kintai/bundle-manager
```

Le service provider est découvert automatiquement. Variables : `KINTAI_BUNDLES_REGISTRE` (URL HTTPS du registre),
`KINTAI_BUNDLES_TAILLE_MAX`, `KINTAI_BUNDLES_FICHIERS_MAX`.

## Commandes

- `php artisan kintai:bundles:market` : bundles proposés par le registre.
- `php artisan kintai:bundles:install {bundle}` : installe depuis le registre ; ou `--fichier=archive.zip [--sha256=...]`,
  ou `--url=https://... --sha256=...`.
- `php artisan kintai:bundles:remove {bundle}` : supprime le dossier du bundle (les données des organisations restent).

L'activation par organisation est celle du noyau : `php artisan kintai:bundles:activate {bundle} {organisation}`.

## Registre

```json
{ "bundles": [ { "slug": "timeoff", "nom": "Congés", "version": "1.0.0",
                 "archive": "https://exemple.test/timeoff-1.0.0.zip", "sha256": "<64 hex>" } ] }
```

Une entrée sans archive HTTPS ou sans empreinte SHA-256 est ignorée.

## Sécurité à l'installation

Empreinte SHA-256, entrées de l'archive (`..`, chemins absolus, lecteur, antislash, liens symboliques), plafonds de taille
et de nombre de fichiers, manifeste `bundle.json` valide, puis l'avis du noyau (`PluginHost::refus` : compatibilité et
confiance, donc la liste blanche en mode SaaS). Rien n'est installé tant que tout n'est pas validé ; le remplacement
d'une version existante est annulé si l'échange échoue. Pas de signature des archives pour l'instant (prévue avec la mise à jour).

## Tests

Les tests s'appuient sur le contrat du noyau, qui vit dans l'application hôte :

```bash
KINTAI_APP_PATH=../Kintai-app ../Kintai-app/vendor/bin/phpunit
```

(`KINTAI_APP_PATH` vaut par défaut `../Kintai-app`.)

## Analyse statique

PHPStan niveau 6, sans baseline (`phpstan.neon`), avec le binaire et larastan de l'application hôte. Depuis la racine du bundle :

```
KINTAI_APP_PATH=D:/audri/Xamp/htdocs/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```

Toute erreur doit être corrigée : ni baseline ni `@phpstan-ignore`.
