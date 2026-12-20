# Runbook production (US-21)

Ce document couvre ce qui est nécessaire pour ouvrir Expat Inclusion en
production : variables d'environnement, étapes de déploiement, limites de
débit en place, sauvegardes et supervision. Il ne remplace pas les parcours
QA par feature (`docs/qa/*.md`), à rejouer sur l'environnement cible avant
ouverture.

Documents liés : [note de déploiement](deploiement.md) (mise en ligne, toutes
les variables, mise à jour, sauvegarde/restauration, `admin:create`),
[guide de la cliente](../guide-cliente.md) (administration, non technique) et
[rapport de vérification V1](../qa/rapport-verification-v1.md).

## Hébergement retenu

Aucun serveur de production ou de préproduction n'est provisionné à ce jour.
Seul l'environnement local (`docker-compose.yml`) existe.

**Décision (26/08/2026) : Vercel pour le frontend, Railway pour le backend
(API + MySQL + worker de queue).** C'est la combinaison la plus rapide à
mettre en place pour un MVP :

- **Vercel** détecte Next.js nativement — importer le repo, définir `frontend`
  comme *Root Directory*, aucune config supplémentaire.
- **Railway** héberge dans un seul projet les trois services nécessaires : le
  service web Laravel, une base **MySQL managée**, et un service worker
  (`php artisan queue:work`) — chacun avec *Root Directory* = `backend`.
  Render a été écarté pour cette raison précise : Render ne propose de base
  managée qu'en Postgres, pas en MySQL — il aurait fallu un troisième
  fournisseur juste pour la BDD, ce qui va à l'encontre de la simplicité
  recherchée.

**Migration vers un VPS + Forge plus tard : oui, sans souci, ce n'est pas un
aller sans retour.** Le code n'utilise aucun service propriétaire de
Railway/Vercel (pas de SDK Railway, pas de KV/Blob Vercel) — juste du Laravel,
du MySQL et du Next.js standards. Le jour où le coût ou le besoin de contrôle
le justifie : dump MySQL → import sur le VPS, redéploiement du même code sur
Forge. Pas de réécriture. Inutile de anticiper cette bascule maintenant ; à
reconsidérer seulement si le trafic ou un besoin spécifique (VPC, tuning fin)
l'exige.

Étapes restantes avant ouverture :

1. Créer les comptes Vercel et Railway (nécessite les moyens de paiement —
   à faire par vous, pas depuis cette session).
2. Importer le repo sur chaque plateforme avec le *Root Directory* indiqué
   ci-dessus.
3. Configurer les variables d'environnement (tableau ci-dessous) dans les
   dashboards respectifs.
4. Le nom de domaine réel, avec `app.` et `api.` sur le même domaine racine
   (requis pour le cookie SPA Sanctum — voir CLAUDE.md) — à pointer vers
   Vercel et Railway respectivement une fois les comptes créés.
5. ~~Compte Stripe réel~~ — **non requis pour la V1** : le tarif se fixe hors
   plateforme entre famille et AESH, la mise en relation est gratuite
   (`STRIPE_PLATFORM_FEE_ENABLED=false`, voir plus bas).
6. Le secret `FIREBASE_SERVICE_ACCOUNT` ajouté aux secrets GitHub Actions du
   repo, pour que le job `deploy-firestore-rules` de la CI puisse déployer les
   Security Rules automatiquement sur push `main` (sinon, déploiement manuel
   via `firebase deploy --only firestore:rules` depuis `firebase/`).

## Variables d'environnement requises

Voir `backend/.env.example` pour la liste complète et les commentaires
associés. Points d'attention spécifiques à la production :

| Variable | Valeur attendue en production |
|----------|-------------------------------|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` — forcé à `false` par `config/app.php` dès que `APP_ENV=production` : une erreur renvoie `{"message":"Server Error"}`, sans trace |
| `SESSION_SECURE_COOKIE` | vide (vaut `true` par défaut en production : cookie envoyé uniquement en HTTPS) |
| `APP_URL` / `FRONTEND_URL` | domaines réels (`api.expat-inclusion.com` / `app.expat-inclusion.com`) |
| `SANCTUM_STATEFUL_DOMAINS` | domaine frontend réel |
| `STRIPE_PLATFORM_FEE_ENABLED` | **`false` pour la V1** : aucune session Stripe, la demande acceptée passe à `confirmed` en un clic |
| `STRIPE_SECRET` / `STRIPE_WEBHOOK_SECRET` | laisser vides en V1 ; à renseigner (clés `sk_live_...` + secret du webhook) uniquement à l'activation du paiement |
| `FIREBASE_CREDENTIALS` | chemin vers le service account réel, jamais commité |
| `ADMIN_SEED_PASSWORD` | laisser vide : `AdminUserSeeder` ne crée aucun compte hors `APP_ENV=local` |
| `QUEUE_CONNECTION` | `database` (déjà en place) — nécessite un worker actif (`php artisan queue:work`) pour les emails transactionnels (US-16) |

## Durcissement HTTPS (automatique en production)

- Laravel force le schéma `https` pour toutes les URL générées (liens signés, emails de réinitialisation) quand `APP_ENV=production`.
- L'API et le frontend Next envoient `Strict-Transport-Security` (API : en production seulement), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin` ; Next n'envoie plus `X-Powered-By`.
- Le TLS lui-même est assuré par l'hébergeur ou le proxy (Railway/Vercel, ou Caddy sur VPS).

## Étapes de déploiement (Railway + Vercel)

**Service web Railway** (*Root Directory* = `backend`) : Railway détecte
`backend/Dockerfile` et construit l'image (PHP 8.4, FrankenPHP, dépendances
sans dev). Laisser la commande de démarrage **vide** : l'image lance
`backend/docker/start.sh`, qui exécute `php artisan migrate --force`,
`storage:link`, les caches `config`/`route`/`event`, puis sert l'API sur
`$PORT`. Ajouter `TRUSTED_PROXIES=*` (IP réelle des visiteurs derrière le
proxy Railway, pour la limite de débit).

**Service worker Railway** (même repo, *Root Directory* = `backend`, service
séparé) : même image, variable `ROLE=worker` (ou commande de démarrage
`php artisan queue:work --tries=3`, toujours valable).

Railway relance automatiquement un service qui crash — pas de Supervisor à
configurer manuellement. Sans ce service worker actif, les emails
transactionnels (US-16) ne partent jamais.

**Frontend Vercel** (*Root Directory* = `frontend`) : build (`pnpm build`) et
démarrage gérés automatiquement par Vercel, aucune commande à fournir
(`output: "standalone"` de `next.config.ts` ne sert qu'à l'image Docker,
Vercel l'ignore).

## Déploiement sur un serveur unique (VPS, Docker Compose)

Alternative à Railway + Vercel : tout tourne sur un seul serveur avec
Docker. Fichiers dans `deploy/` :

- `docker-compose.prod.yml` : `api` (migrations au démarrage), `worker`
  (file d'attente), `scheduler` (`schedule:work`), `frontend` (Next.js
  standalone), `mysql` (8.4, volume `mysql`) et `caddy` (seul service exposé,
  ports 80/443, certificats Let's Encrypt automatiques pour `APP_DOMAIN` et
  `API_DOMAIN`, conservés dans le volume `caddy_data`). Les fichiers envoyés
  (photos, documents) sont dans le volume `storage`.
- `Caddyfile` : proxy HTTPS `APP_DOMAIN` → frontend, `API_DOMAIN` → api
  (corps de requête limité à 20 Mo).
- `.env.production.example` : toutes les variables, à copier en
  `.env.production` (jamais commité).

Mise en route :

```bash
cd deploy
cp .env.production.example .env.production   # remplir chaque valeur
cp /chemin/firebase-service-account.json .   # compte de service Firebase
docker compose --env-file .env.production -f docker-compose.prod.yml run --rm api php artisan key:generate --show
# copier la clé affichée dans APP_KEY de .env.production, puis :
docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
docker compose --env-file .env.production -f docker-compose.prod.yml exec api php artisan admin:create email@cliente.fr "Nom"
```

Prérequis : les enregistrements DNS A de `APP_DOMAIN` et `API_DOMAIN`
pointent vers le serveur, ports 80 et 443 ouverts. Mise à jour :
`git pull` puis la même commande `up -d --build` (les migrations passent au
redémarrage de `api`).

## Activer le paiement plus tard (post-V1)

Aucun changement de code : créer le compte Stripe réel, renseigner
`STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` et `STRIPE_PLATFORM_FEE_AMOUNT`,
configurer le webhook (`POST /api/stripe/webhook`) depuis le dashboard Stripe,
puis passer `STRIPE_PLATFORM_FEE_ENABLED=true`. Rejouer
`docs/qa/US-14-US-15-parcours-manuel.md` avant ouverture. Les textes de la
landing, de la FAQ et du dashboard parent (« mise en relation gratuite »)
sont à ajuster en même temps.

## Limites de débit (rate limiting)

Une limite globale de **60 requêtes/minute** (par utilisateur authentifié, ou
par IP pour les visiteurs) s'applique à toute l'API depuis
`AppServiceProvider::boot()` (`RateLimiter::for('api', ...)`) et
`bootstrap/app.php` (`$middleware->throttleApi()`).

Des limites plus strictes existent en plus sur les routes sensibles :

| Route | Limite |
|-------|--------|
| `POST /api/contact` | 5/min |
| Connexion / inscription | 6/min |
| `POST /api/bookings` | 10/min |
| `POST /api/bookings/{id}/pay` | 10/min |
| `POST /api/admin/aesh-import` | 10/min |
| Recherche AESH | 30/min |

## Sauvegardes

`deploy/backup.sh` écrit une archive datée `expat-AAAAMMJJ-HHMMSS.tar.gz` contenant
la base (`db.sql` via `mysqldump`, ou `db.sqlite` quand `DB_CONNECTION=sqlite`) et
les fichiers déposés (`storage/app` : photos, documents). Les archives de plus de
14 jours (`KEEP_DAYS`) sont supprimées à chaque passage. Variables : celles de
Laravel (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`,
`DB_PASSWORD`) plus `STORAGE_DIR` et `BACKUP_DIR`.

- **VPS (docker compose)** : le service `backup` de `deploy/docker-compose.prod.yml`
  fait une sauvegarde au démarrage puis toutes les 24 h dans `deploy/backups/`
  (hors git). Copier ce dossier hors du serveur régulièrement (rsync, stockage
  objet) : une sauvegarde restée sur le même disque ne protège pas d'une panne.
  - Sauvegarde immédiate : `docker compose -f docker-compose.prod.yml exec backup backup.sh`
  - Restauration : `docker compose -f docker-compose.prod.yml exec backup restore.sh /backups/expat-AAAAMMJJ-HHMMSS.tar.gz`
    puis `docker compose -f docker-compose.prod.yml restart api worker`.
- **Railway** : activer les backups de la base managée dans ses paramètres ;
  `backup.sh` peut aussi tourner depuis un poste ayant `mysqldump`, avec les
  variables de connexion publiques de la base.

`restore.sh ARCHIVE` remplace la base et les fichiers par ceux de l'archive ; il
sauvegarde d'abord l'état courant (une restauration erronée peut donc être
annulée avec l'archive qu'il vient d'écrire).

Firestore (conversations) : pas de donnée réglementaire ; un export géré
Firestore reste recommandé si besoin, sans script custom.

## Supervision

Aucun outil de suivi d'erreurs (type Sentry) n'est installé à ce jour. Recommandé
avant ouverture publique, a minima côté backend (exceptions non catchées) —
le endpoint `/up` (Laravel health check) existe déjà et peut être branché à un
monitoring externe simple (UptimeRobot ou équivalent).

## Checklist avant ouverture publique

```
[ ] Hébergement backend + frontend choisi et provisionné
[ ] Domaine réel configuré (api./app. même domaine racine)
[ ] APP_ENV=production, APP_DEBUG=false vérifiés
[ ] STRIPE_PLATFORM_FEE_ENABLED=false (V1 sans paiement, aucun compte Stripe requis)
[ ] FIREBASE_SERVICE_ACCOUNT ajouté aux secrets CI (ou déploiement manuel des Security Rules confirmé)
[ ] Worker de queue actif et supervisé
[ ] Sauvegarde planifiée (service `backup` ou backups Railway) et copie hors serveur
[ ] Parcours QA de chaque US (docs/qa/*.md) rejoué sur l'environnement cible
[ ] Seuils minimaux du CLAUDE.md atteints (15 profils AESH publiés, 5 pays, 30 leads parents)
```
