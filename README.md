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

## Écran web « marché »

Page `/administration/marche` (routes `bundle-manager.marche`, `bundle-manager.marche.tester`,
`bundle-manager.marche.installer`) : liste des bundles du registre (nom, identifiant, version, installé ou non, version
installée) avec les boutons **Tester** (vérification à blanc : téléchargement, empreinte, archive, manifeste et avis du
noyau, sans rien installer) et **Installer** / **Mettre à jour**. Après l'installation, l'activation par organisation se
fait sur `/administration/bundles`.

- Permission : `admin.bundles` en **rôle global** (middleware `can:admin.bundles`, revérifié par `Gate::authorize` dans chaque
  action). Le middleware `permission:` de l'hôte n'est volontairement pas utilisé (trop large : n'importe quel périmètre).
- Tester et Installer sont en **POST** uniquement (jeton CSRF) ; le slug de l'URL ne sert qu'à retrouver l'entrée du registre,
  seuls son `archive` et son `sha256` sont utilisés.
- Un bouton « Marché de bundles » est ajouté à `/administration/bundles` si l'hôte lie
  `Kintai\Contract\Administration\ActionsAdminBundles`.
- Dépendance à l'hôte : la vue utilise le layout `layouts.app` (`@component('layouts.app', ['titre' => ...])`) et la Gate
  `admin.bundles`. Textes traduits en fr, en et ja (`resources/lang`).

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
