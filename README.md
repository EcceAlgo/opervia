# Opervia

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

Une fois le tag publié, récupérez uniquement [`compose.prod.yaml`](compose.prod.yaml) et [`.env.prod.example`](.env.prod.example) dans le même dossier. Copiez le modèle vers `.env.prod` (`cp` ou `Copy-Item`) et renseignez les secrets. `OPERVIA_IMAGE` doit désigner un tag disponible de `ghcr.io/eccealgo/opervia`. Une image publique se télécharge directement. Pour une image privée, authentifiez Docker auprès de GHCR avec un accès en lecture. [Documentation GHCR](https://docs.github.com/en/packages/working-with-a-github-packages-registry/working-with-the-container-registry)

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

Pour préparer un tag GHCR, remplacez `-t opervia:local` par `-t ghcr.io/eccealgo/opervia:<version>`. La publication doit utiliser les plateformes Linux que vous souhaitez distribuer, notamment `linux/amd64` et `linux/arm64` pour couvrir les machines Intel/AMD et Apple Silicon.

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
