# Note de déploiement — Expat Inclusion V1

Résumé opérationnel pour mettre le site en ligne, le mettre à jour et le
sauvegarder. Le détail (choix d'hébergement, limites de débit, supervision,
checklist d'ouverture) est dans le [runbook](runbook.md). Le guide destiné à
la cliente est [docs/guide-cliente.md](../guide-cliente.md).

## 1. Ce qui tourne en production

| Composant | Rôle | Source |
|-----------|------|--------|
| API Laravel | API REST, migrations au démarrage | `backend/Dockerfile`, `ROLE=api` |
| Worker | file d'attente (emails transactionnels) | même image, `ROLE=worker` |
| Scheduler | tâches planifiées (`schedule:work`) | même image, `ROLE=scheduler` |
| Frontend Next.js | site public et espaces | `frontend/Dockerfile` (standalone) ou Vercel |
| MySQL 8.4 | base de données | service `mysql` ou base managée Railway |
| Firebase | messagerie temps réel (Firestore + Auth) | projet Firebase de l'équipe |
| Caddy | HTTPS Let's Encrypt (VPS uniquement) | `deploy/Caddyfile` |
| Sauvegarde | archive quotidienne base + fichiers (VPS) | service `backup`, `deploy/backup.sh` |

Deux domaines sur la **même racine** sont obligatoires (cookie Sanctum) :
`app.<domaine>` pour le site, `api.<domaine>` pour l'API.

## 2. Choisir l'hébergement

**Option A — un serveur (VPS) avec Docker Compose** (recommandée pour une
livraison rapide, un seul fournisseur, coût fixe) :

```bash
git clone <repo> && cd <repo>/deploy
cp .env.production.example .env.production     # remplir (section 3)
cp /chemin/firebase-service-account.json .     # compte de service Firebase
docker compose --env-file .env.production -f docker-compose.prod.yml run --rm api php artisan key:generate --show
# coller la clé dans APP_KEY de .env.production, puis :
docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build
```

Prérequis : Docker et le plugin compose installés, enregistrements DNS A de
`APP_DOMAIN` et `API_DOMAIN` vers l'IP du serveur, ports 80 et 443 ouverts.
Caddy obtient et renouvelle seul les certificats HTTPS.

**Option B — Railway (API, worker, MySQL) + Vercel (frontend)** :

- Railway, service web : *Root Directory* `backend`, commande de démarrage
  vide (l'image lance `docker/start.sh`), variables de la section 3 +
  `TRUSTED_PROXIES=*`.
- Railway, service worker : même repo et dossier, variable `ROLE=worker`.
- Railway, base MySQL managée : reporter ses identifiants dans `DB_*`.
- Vercel : *Root Directory* `frontend`, variables `NEXT_PUBLIC_*`.
- HTTPS fourni par Railway et Vercel ; brancher `api.` sur Railway et `app.`
  sur Vercel.

## 3. Variables d'environnement

VPS : toutes dans `deploy/.env.production` (modèle
`deploy/.env.production.example`). Railway/Vercel : dans leurs tableaux de
bord. Ne jamais commiter de fichier contenant ces valeurs.

### Fixées par l'image ou le compose (ne pas renseigner sur VPS)

| Variable | Valeur |
|----------|--------|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` (le debug est forcé à `false` en production) |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `mysql`, `mysql`, `3306` |
| `FIREBASE_CREDENTIALS` | `/run/secrets/firebase.json` (le fichier `deploy/firebase-service-account.json`) |
| `TRUSTED_PROXIES` | `*` (IP réelle derrière Caddy) |
| `ROLE` | `api`, `worker` ou `scheduler` selon le service |
| `NEXT_PUBLIC_APP_URL` / `NEXT_PUBLIC_API_URL` | `https://${APP_DOMAIN}` / `https://${API_DOMAIN}` |

Sur Railway, renseigner vous-même `APP_ENV=production`, `DB_*` (base
managée), `FIREBASE_CREDENTIALS` (chemin du fichier monté) et
`TRUSTED_PROXIES=*` ; sur Vercel, `NEXT_PUBLIC_APP_URL` et
`NEXT_PUBLIC_API_URL`.

### À renseigner

| Variable | Rôle / valeur |
|----------|---------------|
| `APP_DOMAIN`, `API_DOMAIN` | domaines du site et de l'API (VPS, Caddy) |
| `ACME_EMAIL` | email des avis d'expiration Let's Encrypt (VPS) |
| `APP_NAME` | `"Expat Inclusion"` |
| `APP_KEY` | clé générée par `php artisan key:generate --show` |
| `APP_URL` | `https://api.<domaine>` |
| `FRONTEND_URL` | `https://app.<domaine>` (liens des emails) |
| `SANCTUM_STATEFUL_DOMAINS` | `app.<domaine>` |
| `SESSION_DOMAIN` | `.<domaine>` |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `fr`, `fr`, `fr_FR` |
| `LOG_LEVEL` | `warning` |
| `SESSION_DRIVER`, `SESSION_LIFETIME` | `database`, `120` |
| `QUEUE_CONNECTION`, `CACHE_STORE` | `database`, `database` |
| `FILESYSTEM_DISK` | `local` (fichiers dans le volume `storage`) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | base et utilisateur MySQL (créés au premier démarrage sur VPS) |
| `DB_ROOT_PASSWORD` | mot de passe root MySQL (VPS) |
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP du fournisseur d'emails (obligatoire : mot de passe initial, demandes) |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | expéditeur, par exemple `noreply@<domaine>`, `"Expat Inclusion"` |
| `CONTACT_RECIPIENT` | boîte mail **réelle** de la cliente qui reçoit les messages du formulaire de contact (sinon ils partent vers `MAIL_FROM_ADDRESS`, souvent une adresse `noreply` que personne ne lit) |
| `NEXT_PUBLIC_LEGAL_HOST` | hébergeur affiché dans les mentions légales (obligatoire, LCEN) : nom, adresse, téléphone, par exemple `Hébergeur : Société X, 1 rue Y, 75000 Paris, 01 23 45 67 89` (intégré au build du frontend) |
| `STRIPE_PLATFORM_FEE_ENABLED` | **`false` en V1** (aucun paiement) |
| `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `NEXT_PUBLIC_STRIPE_PUBLISHABLE_KEY` | vides en V1 |
| `STRIPE_PLATFORM_FEE_AMOUNT`, `STRIPE_CURRENCY` | `2000`, `eur` (inutilisés en V1) |
| `NEXT_PUBLIC_FIREBASE_API_KEY`, `NEXT_PUBLIC_FIREBASE_AUTH_DOMAIN`, `NEXT_PUBLIC_FIREBASE_PROJECT_ID`, `NEXT_PUBLIC_FIREBASE_STORAGE_BUCKET`, `NEXT_PUBLIC_FIREBASE_MESSAGING_SENDER_ID`, `NEXT_PUBLIC_FIREBASE_APP_ID` | configuration web du projet Firebase (valeurs publiques, intégrées au build du frontend) |

### Optionnelles (valeurs par défaut correctes)

`BCRYPT_ROUNDS` (12), `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`,
`SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_SECURE_COOKIE` (vrai par défaut en
production), `BROADCAST_CONNECTION`, `PORT` (fourni par Railway),
`KEEP_DAYS` (14, rétention des sauvegardes). `ADMIN_SEED_PASSWORD` reste
**vide** : aucun compte de test n'est créé hors `APP_ENV=local`.

## 4. Créer le compte administrateur de la cliente

Au démarrage, le service `api` applique les migrations puis `db:seed` : les
listes (pays, spécialités, langues, niveaux, modalités) sont remplies **seulement
si elles sont vides**, donc les modifications de la cliente ne sont jamais
écrasées. Aucun compte n'est créé en production.

Aucun compte ni mot de passe n'est livré. Après le premier démarrage :

```bash
# VPS
docker compose --env-file .env.production -f docker-compose.prod.yml exec api php artisan admin:create cliente@example.com "Prénom Nom"
# Railway (shell du service web)
php artisan admin:create cliente@example.com "Prénom Nom"
```

La commande crée le compte (ou promeut un utilisateur existant) avec un mot
de passe aléatoire que personne ne connaît, puis envoie l'email de
réinitialisation : la cliente choisit son mot de passe (lien valable 60 min,
voir le guide §2). Relancer la commande renvoie un lien (au plus un par
minute). Le worker doit tourner pour que l'email parte.

Enfin, déployer les règles Firestore : secret `FIREBASE_SERVICE_ACCOUNT` dans
GitHub Actions (job `deploy-firestore-rules` sur push `main`), ou à la main
`firebase deploy --only firestore:rules` depuis `firebase/`.

## 5. Mettre à jour

- **VPS** : `git pull`, puis
  `docker compose --env-file .env.production -f docker-compose.prod.yml up -d --build`.
  Les migrations passent au redémarrage du service `api`. Faire une
  sauvegarde immédiate juste avant (section 6).
- **Railway / Vercel** : un push sur la branche suivie redéploie ; les
  migrations passent au démarrage du service web.
- Après la mise à jour : ouvrir le site, se connecter en admin, vérifier
  `https://api.<domaine>/up` (réponse 200).

## 6. Sauvegarder et restaurer

Sur VPS, le service `backup` archive la base et les fichiers déposés au
démarrage puis toutes les 24 h dans `deploy/backups/`
(`expat-AAAAMMJJ-HHMMSS.tar.gz`, 14 jours conservés). Copier ce dossier hors
du serveur régulièrement.

```bash
cd deploy
# sauvegarde immédiate
docker compose -f docker-compose.prod.yml exec backup backup.sh
# restauration (sauvegarde l'état courant d'abord, puis remplace base et fichiers)
docker compose -f docker-compose.prod.yml exec backup restore.sh /backups/expat-AAAAMMJJ-HHMMSS.tar.gz
docker compose -f docker-compose.prod.yml restart api worker
```

Sur Railway : activer les backups de la base managée ; `deploy/backup.sh`
peut aussi tourner depuis un poste ayant `mysqldump`.

## 7. Vérifications après la mise en ligne

1. `https://app.<domaine>` s'ouvre en HTTPS (cadenas), `http://` redirige.
2. `https://api.<domaine>/up` répond 200 ; une URL inexistante de l'API
   renvoie une erreur sans trace technique.
3. La cliente reçoit l'email d'`admin:create`, choisit son mot de passe et se
   connecte ; `/dashboard/admin` sans connexion renvoie vers `/connexion`.
4. Les emails partent (étape 3 reçue : SMTP correct et worker actif ;
   sinon voir `docker compose … logs worker`).
5. Une sauvegarde apparaît dans `deploy/backups/` (VPS).
