# Rapport de vérification avant sortie — V1

Date : 20/12/2026. Périmètre : vérification complète du projet avant la
livraison à la cliente (installation, pages publiques, administration,
sécurité, production, déploiement, sauvegardes).

Toutes les vérifications ci-dessous sont automatisées et rejouées à chaque
contrôle complet du projet : 243 tests backend (PHPUnit), lint et typage du
frontend, build de production, tests de bout en bout Playwright (ordinateur
1440 px et mobile 375 px), plus des contrôles dédiés (textes, secrets,
fichiers de déploiement, sauvegardes).

## 1. Ce qui a été testé

| Domaine | Vérification | Résultat |
|---------|--------------|----------|
| Installation | Clone neuf : `composer install`, `pnpm install --frozen-lockfile`, `migrate:fresh --seed` | OK |
| Compilation | Lint, typage TypeScript, build Next.js de production | OK |
| Console | Chaque page visiteur, parent, AESH et admin ouverte : aucune erreur JavaScript, aucune erreur console, aucune réponse 5xx | OK après correction |
| Pages publiques | Tous les liens internes des 8 pages publiques répondent, toutes les images se chargent, en 1440 et 375 px | OK |
| Formulaires publics | Inscription, connexion, mot de passe oublié, contact : données invalides puis valides | OK après correction |
| Accessibilité | Audit axe des 26 pages principales à 375 px, cibles tactiles de 44 px, pas de défilement horizontal | OK |
| Textes provisoires | Aucun lorem ipsum, TODO visible, adresse d'exemple ni nom fictif dans les pages ; aucune promesse de paiement en ligne | OK après correction |
| Admin — profils AESH | Approuver, rejeter avec motif, publier, retirer un profil publié ; effet immédiat sur la recherche publique | OK après ajout |
| Admin — taxonomies | Créer, renommer, supprimer ; effet sur les filtres publics ; suppression refusée si la valeur est utilisée | OK après correction |
| Admin — utilisateurs | Suspendre (connexion refusée, AESH retiré de la recherche), réactiver | OK |
| Admin — demandes | Liste filtrée, détail, historique, note interne | OK |
| Admin — import CSV | Import avec rapport ligne par ligne, lignes en erreur, doublons | OK |
| Admin — documents | Envoi par l'AESH ; `.exe` et fichier > 5 Mo refusés avec message lisible ; l'admin ouvre le fichier reçu (octets identiques) | OK |
| Accès admin | Chaque route `api/admin` lue depuis le routeur : 401 sans connexion, 403 pour parent et AESH ; chaque page admin renvoie un visiteur vers `/connexion` | OK |
| Mots de passe | Hachés (bcrypt/argon), 10 échecs de connexion puis blocage temporaire (429) | OK |
| Secrets | Aucun mot de passe, clé ou jeton dans les fichiers suivis ; chaque variable lue par le code est documentée dans les `.env.example` | OK |
| Comptes de test | Aucun compte créé hors `APP_ENV=local` (test « production seeding creates no user ») | OK |
| Mode production | Debug forcé à `false`, erreur sans trace, cookies sécurisés, URL en HTTPS, en-têtes de sécurité (HSTS, nosniff, X-Frame-Options, Referrer-Policy) | OK |
| Compte de la cliente | `php artisan admin:create` : création, promotion, relance sans doublon, email invalide refusé, email de choix du mot de passe envoyé | OK |
| Déploiement | `docker-compose.prod.yml` et `Caddyfile` valides (YAML, services, rôles, ports, chaque variable couverte, `caddy adapt`), build standalone présent | OK (vérification statique) |
| Sauvegardes | Aller-retour sauvegarde puis restauration (ligne et fichier retrouvés), rotation 14 jours, sauvegarde de sécurité avant restauration, archive absente refusée | OK |
| CI GitHub | Le workflow était invalide depuis octobre (0 job) ; corrigé | OK |

## 2. Ce qui a été corrigé pendant la vérification

- La liste des conversations répondait en erreur 503 quand Firebase était
  indisponible et remplissait la console des tableaux de bord ; elle est
  désormais lue depuis la base.
- Noms et adresses d'exemple dans les champs de formulaire retirés ; les
  erreurs de connexion, d'inscription, de mot de passe oublié et d'envoi de
  documents sont annoncées aux lecteurs d'écran (`role="alert"`) ; mot de passe
  oublié affiche le vrai message du serveur.
- Suppression d'une valeur de taxonomie utilisée par un profil AESH : elle
  était possible, elle est maintenant refusée.
- Un profil AESH déjà publié ne pouvait pas être retiré : l'admin peut
  désormais le rejeter, il disparaît aussitôt de la recherche.
- Le compte admin de démonstration pouvait être créé partout : le seeder ne
  tourne plus qu'en local, avec un mot de passe venant de l'environnement.
- Production durcie (debug, cookies, HTTPS, en-têtes), commande
  `admin:create`, images Docker, compose de production avec HTTPS automatique,
  scripts et service de sauvegarde.
- Workflow CI réparé.

## 3. Ce qui reste

### À faire par l'équipe (hors de cet environnement)

- **Héberger** : choisir VPS ou Railway + Vercel, créer les comptes, pointer
  le domaine de la cliente (`app.` et `api.`), remplir les variables
  ([note de déploiement](../ops/deploiement.md)).
- **Construire les images** : aucun démon Docker n'était disponible ici ; les
  images et `docker-compose.prod.yml` sont vérifiés statiquement mais n'ont
  pas été lancés. Premier `up -d --build` à surveiller.
- **Créer le compte de la cliente** avec `admin:create` une fois le SMTP
  configuré.
- **Firebase** : déployer les règles Firestore et tester la messagerie en
  ligne (l'émulateur ne pouvait pas tourner ici ; règles relues à la main).
- **Rejouer les parcours manuels** `docs/qa/US-*.md` sur le site en ligne.
- **Supervision** : brancher `/up` à un service de surveillance ; outil de
  suivi d'erreurs recommandé.

### Limites connues, non bloquantes

- Paiement : désactivé en V1 ; si on l'active un jour, une session Stripe
  reste payable après annulation de la demande (à corriger avant activation).
- Un AESH peut modifier sa présentation ou son téléphone après publication
  sans nouvelle vérification.
- Pas d'obligation de vérifier son email avant d'agir ; la réinitialisation du
  mot de passe ne ferme pas les autres sessions.
- Documents : les fichiers `.doc` sont acceptés, sans plafond de nombre de
  fichiers par profil.
- Les boutons de choix de fichier gardent le texte du navigateur (« Choose
  File » sur un navigateur anglais).
- Pas de photo de profil en V1 (initiales affichées) ; les textes des pages
  publiques ne sont pas modifiables depuis l'administration.
- Après suspension d'un compte, un jeton de messagerie déjà émis reste valable
  au plus une heure.

Une dernière passe de test et de revue critique (points de vue cliente
administratrice et visiteur) est prévue avant la livraison ; ses résultats
compléteront ce rapport.
