# Opervia

[![CI/CD](https://github.com/EcceAlgo/opervia/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/EcceAlgo/opervia/actions/workflows/ci.yml)

Opervia gère les prestations de nettoyage, depuis la demande du client jusqu’à la planification, l’affectation des employés et la facturation de démonstration.

## Architecture

- PHP 8.4, Symfony 7.4 LTS et Apache pour l’application.
- Doctrine ORM, migrations Doctrine et PostgreSQL 16 pour les données.
- Twig, Stimulus, Tabler et Symfony AssetMapper pour l’interface.
- Docker Compose pour exécuter l’ensemble. En production, une tâche de migration prépare PostgreSQL avant le démarrage d’Apache.

## Prérequis

Docker avec les conteneurs Linux et le plugin Docker Compose v2. Docker Desktop fournit ces composants sur macOS et Windows. Le mode publié nécessite un accès au registre GHCR pour télécharger l’image. Les recherches et la validation des adresses françaises utilisent les services publics de géographie accessibles depuis le conteneur.

## Développement

Depuis le dépôt, copiez le fichier `.env.example` vers `.env` et renseignez les variables PostgreSQL locales. Sous PowerShell, utilisez `Copy-Item .env.example .env` pour la copie.

```sh
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Ouvrez `http://localhost:8080`. Le Compose de développement monte le répertoire `app/` pour permettre les modifications locales. `docker compose stop` arrête les conteneurs du projet de développement.

## Déploiement portable

### Depuis GHCR

Une fois le tag publié, récupérez [`compose.prod.yaml`](compose.prod.yaml) et [`.env.prod.example`](.env.prod.example) depuis le commit correspondant, puis placez-les dans le même dossier. Copiez le modèle vers `.env.prod` (`cp` ou `Copy-Item`) et renseignez les secrets. `OPERVIA_IMAGE` accepte `ghcr.io/eccealgo/opervia:latest` ou `ghcr.io/eccealgo/opervia:<SHA-du-commit>` pour redéployer une révision précise. Une image publique se télécharge directement. Pour une image privée, authentifiez Docker auprès de GHCR avec un accès en lecture. [Documentation GHCR](https://docs.github.com/en/packages/working-with-a-github-packages-registry/working-with-the-container-registry)

```sh
docker compose --env-file .env.prod -f compose.prod.yaml pull
docker compose --env-file .env.prod -f compose.prod.yaml up -d --wait
docker compose --env-file .env.prod -f compose.prod.yaml ps -a
```

L’application est disponible à `http://localhost:8081` avec les valeurs d’exemple. Le service `migrate` doit apparaître comme terminé avec le code `0`. PostgreSQL communique sur le réseau interne Compose et stocke ses données dans le volume `opervia-prod_database_data`. L’image contient le code, les dépendances de production et les assets compilés.

### Build local

Depuis le dépôt source complet, construisez la cible `production`. Définissez ensuite `OPERVIA_IMAGE=opervia:local` dans `.env.prod`.

```sh
docker build --target production -f docker/php/Dockerfile -t opervia:local .
docker compose --env-file .env.prod -f compose.prod.yaml up -d --wait
```

Le pipeline publie des images `linux/amd64`. Sur un hôte ARM64, utilisez le build local pour obtenir une image native.

L’image finale installe Apache et les bibliothèques requises par PHP sur `debian:trixie-slim`, depuis les dépôts Debian signés. Elle récupère PHP 8.4, le module Apache et les extensions depuis les étapes de build. Les mises à jour disponibles sont appliquées lors du build. Pour refaire l’audit localement, utilisez `docker build --pull --no-cache` et la commande Trivy du workflow.

### Variables d’environnement

| Variable | Rôle |
| --- | --- |
| `APP_SECRET` | Secret Symfony obligatoire. Gardez la même valeur aux redémarrages. |
| `POSTGRES_PASSWORD` | Mot de passe PostgreSQL obligatoire et distinct de `APP_SECRET`. |
| `POSTGRES_DB`, `POSTGRES_USER` | Nom de base et utilisateur. Valeur par défaut `opervia`. Gardez-les stables pour un volume existant. |
| `OPERVIA_IMAGE` | Tag de l’image. Valeur par défaut `ghcr.io/eccealgo/opervia:latest`. |
| `HTTP_BIND`, `HTTP_PORT` | Adresse et port HTTP sur la machine hôte. Valeurs par défaut `127.0.0.1` et `8081`. |
| `DEFAULT_URI` | URL de référence pour les commandes Symfony. Ajustez-la si vous changez l’adresse ou le port HTTP. |

Générez deux valeurs aléatoires distinctes pour les secrets. Cette commande fonctionne avec Docker et affiche une valeur aléatoire à saisir dans le fichier local.

```sh
docker run --rm php:8.4-cli php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Conservez `.env.prod` dans un emplacement à accès restreint. Avec un déploiement accessible sur un réseau, terminez HTTPS dans votre reverse proxy.

### Données de démonstration

Lancez cette commande après le démarrage. Elle propose une saisie masquée pour les nouveaux comptes de démonstration. En automatisation, fournissez `DEMO_USER_PASSWORD` à l’exécution de la commande. Le mot de passe doit comporter entre 12 et 72 octets.

```sh
docker compose --env-file .env.prod -f compose.prod.yaml exec --user www-data app php bin/console app:demo:init
```

Pour une exécution automatisée, exportez `DEMO_USER_PASSWORD` dans votre environnement de commande et transmettez-la à ce processus uniquement.

```sh
docker compose --env-file .env.prod -f compose.prod.yaml exec -T --user www-data -e DEMO_USER_PASSWORD app php bin/console app:demo:init --no-interaction
```

La commande peut être relancée. Elle préserve les enregistrements et les mots de passe existants, et initialise trois prestations, trois qualifications et une demande exemple. Les comptes nouvellement créés utilisent le mot de passe fourni à la commande.

| Espace | Comptes de démonstration |
| --- | --- |
| Administrateur | `demo-admin@opervia.test` |
| Manager | `demo-manager@opervia.test` |
| Employé | `demo-apprentice@opervia.test`, `demo-senior@opervia.test`, `demo-expert@opervia.test` |

### Arrêter et reprendre

```sh
docker compose --env-file .env.prod -f compose.prod.yaml stop
docker compose --env-file .env.prod -f compose.prod.yaml up -d --wait
```

La commande `down` sans option enlève les conteneurs et le réseau du projet tout en conservant le volume PostgreSQL. Le nom de projet peut être remplacé avec `-p` pour lancer une deuxième instance. Utilisez alors un port HTTP différent et le même nom de projet pour toutes les commandes destinées à cette instance.

## Intégration continue et publication

Le workflow vérifie les pull requests vers `develop` et `main` ainsi que les push sur ces deux branches. Les trois premiers jobs tournent en parallèle sur des runners Ubuntu 24.04. [Workflow CI/CD](.github/workflows/ci.yml)

| Job | Vérifications |
| --- | --- |
| Qualité, PHPUnit et Composer Audit | PHP 8.4 et PostgreSQL 16 dédié. Installation depuis `composer.lock`, cache des téléchargements Composer, installation AssetMapper, lints PHP, YAML, Twig et conteneur Symfony, migrations, validation du schéma et suite PHPUnit complète. Composer Audit vérifie toutes les dépendances verrouillées, y compris celles de développement. |
| Gitleaks et Semgrep CE | Gitleaks analyse les fichiers du checkout et l’historique Git complet avec masquage des valeurs. Semgrep analyse le code PHP avec les règles communautaires épinglées, dont les contrôles Symfony et Doctrine. |
| Image amd64, démarrage et Trivy | Construit la cible `production`, vérifie les fichiers et dépendances embarqués, puis démarre l’image via le Compose de production sur un nouveau volume PostgreSQL. Vérifie les migrations, les healthchecks, les pages HTTP et les assets compilés. Trivy recherche vulnérabilités et secrets dans l’archive de cette image. |
| Publication GHCR | Attend le succès des trois jobs. Sur un push de `main` dans le dépôt Opervia, vérifie le SHA-256 de l’archive, charge l’image analysée et publie le tag du commit. Met à jour `latest` si le commit est toujours en tête de `main`. |

Les alertes de Gitleaks, Semgrep et Composer Audit font échouer leur job. Trivy bloque la publication sur tout secret détecté, toute vulnérabilité HIGH ou CRITICAL avec correctif et toute erreur empêchant de produire ou de valider le rapport. La décision repose sur la sévérité calculée par Trivy et la disponibilité d’un correctif pour la distribution analysée. Une version corrigée déclarée par Trivy ou son statut `fixed` suffit à bloquer une alerte HIGH ou CRITICAL.

Le JSON est conservé 14 jours dans l’artefact `trivy-amd64-*` après chaque scan terminé, même lorsque le contrôle bloque. Il contient l’inventaire, les données des avis et tous les résultats. Les extraits qui pourraient contenir des secrets et la configuration brute de l’image sont retirés de l’artefact. Les alertes `affected`, `fix_deferred` et `will_not_fix` sans version corrigée restent visibles. Les versions disponibles sont revérifiées au build suivant. Les alertes corrigibles sous HIGH restent visibles et sont traitées par les mises à jour Debian et la revue du rapport. [Statuts Trivy](https://trivy.dev/docs/latest/configuration/filtering/)

Les actions sont épinglées par SHA et les conteneurs des scanners par digest. Les bases d’avis de Composer et de Trivy sont actualisées et peuvent produire de nouveaux résultats pour une révision déjà vérifiée. Le build télécharge les dépendances Composer et AssetMapper ainsi que les images et paquets système depuis leurs sources publiques.

### Comparaison des bases Debian

Les images `linux/amd64` ont été comparées avec PHP 8.4.28, Trivy 0.76.2 et la même base d’avis du 30 novembre 2026. Les nombres correspondent aux couples paquet et avis signalés. Les images initiales et allégées ont le même périmètre de scan.

| Image | Paquets Debian | Total | HIGH | CRITICAL | Avec correctif |
| --- | ---: | ---: | ---: | ---: | ---: |
| Trixie initiale | 189 | 1 479 | 91 | 1 | 3 |
| Trixie allégée | 131 | 380 | 68 | 1 | 0 |
| Bookworm initiale | 189 | 2 301 | 232 | 4 | 13 |
| Bookworm allégée | 135 | 497 | 113 | 3 | 0 |

Trixie reste la base de production. Les deux variantes allégées ont passé le démarrage sur PostgreSQL vierge et les 13 tests PHPUnit. Trixie conserve moins de vulnérabilités HIGH et CRITICAL et bénéficie encore du support de sécurité standard de Debian. [Cycle de support Debian](https://www.debian.org/releases/trixie/), [Passage de Bookworm au support LTS](https://www.debian.org/News/2026/20260712)

- **Mises à jour appliquées sur Trixie.** `libzstd1` passe de `1.5.7+dfsg-1` à `1.5.7+dfsg-1+deb13u1` (CVE-2026-124851, HIGH). `login.defs` et `passwd` passent de `1:4.17.4-2` à `1:4.17.4-2+deb13u1` (CVE-2026-135901, UNKNOWN). La deuxième CVE est remontée au niveau du paquet source `shadow`, alors que le binaire concerné `newgidmap`, fourni par `uidmap`, est absent de l’image. La mise à jour a été appliquée quand même. [Avis libzstd](https://security-tracker.debian.org/tracker/CVE-2026-124851), [Avis shadow](https://security-tracker.debian.org/tracker/CVE-2026-135901), [Contenu du paquet uidmap](https://packages.debian.org/trixie/amd64/uidmap/filelist)
- **Risque résiduel sur Trixie.** `libxml2` `2.12.7+dfsg+really2.9.14-2.1+deb13u3` reste touché par CVE-2026-6653. La sévérité CRITICAL affichée vient du NVD. Debian la classe `no-dsa` et ne fournit aucune version corrigée pour Trixie lors du scan. La bibliothèque reste utilisée par PHP pour DOM et XML. L’alerte reste dans le rapport et deviendra bloquante si Trivy détecte un correctif et maintient la sévérité CRITICAL ou HIGH. [Suivi Debian de CVE-2026-6653](https://security-tracker.debian.org/tracker/CVE-2026-6653)
- **Écart d’applicabilité sur Bookworm.** Trivy remonte CVE-2023-45853 sur `zlib1g` avec le statut `will_not_fix`. Debian indique que ce paquet n’embarque pas le code MiniZip concerné. L’alerte est conservée dans la comparaison brute. [Suivi Debian de CVE-2023-45853](https://security-tracker.debian.org/tracker/CVE-2023-45853)

### Activer la publication sur GitHub

1. Autorisez GitHub Actions dans `Settings → Actions → General`. Si une liste d’actions est imposée, autorisez les actions GitHub du workflow et `shivammathur/setup-php` aux SHA utilisés.
2. Après une première exécution, configurez les trois jobs de contrôle comme vérifications obligatoires des pull requests vers `develop` et `main`. Sur `main`, exigez une pull request relue avant fusion. [Protection des branches](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-protected-branches/about-protected-branches)
3. Si le paquet `ghcr.io/eccealgo/opervia` existe déjà, accordez au dépôt Opervia un accès en écriture dans `Package settings → Manage Actions access`. Le job `Publication GHCR` utilise le `GITHUB_TOKEN` fourni par GitHub avec `packages: write`.
4. Après fusion vers `main`, vérifiez le résultat du workflow et la présence du SHA du commit et de `latest` dans **Packages**. Rendez le paquet public si vous souhaitez autoriser le téléchargement anonyme. Suivez ensuite la procédure [Depuis GHCR](#depuis-ghcr). [Publication et permissions GHCR](https://docs.github.com/en/packages/working-with-a-github-packages-registry/working-with-the-container-registry)

Les outils de sécurité sont gratuits et ne nécessitent ni compte ni clé d’API. GitHub fournit gratuitement les runners standards pour les dépôts publics. Pour un dépôt privé, surveillez le quota inclus et bloquez les dépassements facturés dans les paramètres de facturation. L’archive de publication est conservée un jour. [Facturation GitHub Actions](https://docs.github.com/en/actions/concepts/billing-and-usage)
