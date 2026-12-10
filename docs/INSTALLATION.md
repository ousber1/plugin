# HO CREATIVE — Guide d'installation et de déploiement

Guide complet pour mettre HO CREATIVE POS & ERP en production, en priorité sur un **hébergement
mutualisé cPanel**. Il a été vérifié en réalisant une installation neuve, étape par étape, à partir
du ZIP de livraison sur un serveur Apache configuré comme un hébergement mutualisé.

**Sommaire**

1. [Prérequis](#1-prérequis)
2. [Préparer l'hébergement (cPanel)](#2-préparer-lhébergement-cpanel)
3. [Installer avec l'assistant](#3-installer-avec-lassistant)
4. [Après l'installation : sécurisation](#4-après-linstallation--sécurisation)
5. [Configuration (`config/config.php`)](#5-configuration-configconfigphp)
6. [Droits des fichiers et dossiers](#6-droits-des-fichiers-et-dossiers)
7. [Tâches planifiées (cron)](#7-tâches-planifiées-cron)
8. [Sauvegardes et restauration](#8-sauvegardes-et-restauration)
9. [Mettre à jour l'application](#9-mettre-à-jour-lapplication)
10. [Changer d'hébergement](#10-changer-dhébergement)
11. [Installation manuelle, VPS et Nginx](#11-installation-manuelle-vps-et-nginx)
12. [Dépannage](#12-dépannage)
13. [Liste de contrôle avant la mise en production](#13-liste-de-contrôle-avant-la-mise-en-production)

---

## 1. Prérequis

| Élément | Minimum | Recommandé |
|---|---|---|
| PHP | **8.2** | 8.3 |
| Base de données | MySQL **5.7** ou MariaDB **10.3** | MySQL 8 / MariaDB 10.6+ |
| Serveur web | Apache ou LiteSpeed avec `.htaccess` | + `mod_rewrite`, `mod_headers` |
| HTTPS | — | **Obligatoire en production** (AutoSSL gratuit sur cPanel) |
| Espace disque | 100 Mo + vos fichiers | 1 Go (sauvegardes, justificatifs, maquettes) |
| Navigateur | Chrome, Edge, Firefox, Safari récents | Chrome / Edge pour le tiroir-caisse USB |

**Extensions PHP obligatoires** : `pdo`, `pdo_mysql`, `mbstring`, `json`, `openssl`, `fileinfo`,
`session`, `dom`.
**Recommandées** : `gd` (images, logo, QR codes, PDF), `zip` (sauvegardes compressées), `intl`,
`curl` (e-mails, import d'images).

**Réglages PHP conseillés** (fournis par `.user.ini` et `.htaccess`, à ajuster dans cPanel ›
*Sélecteur de version PHP › Options* si l'hébergeur les ignore) :

| Réglage | Valeur |
|---|---|
| `upload_max_filesize` | 64M |
| `post_max_size` | 70M |
| `memory_limit` | 256M |
| `max_execution_time` | 120 |
| `display_errors` | Off |

Aucune installation Composer ou Node.js n'est nécessaire : tout est inclus dans le ZIP.

## 2. Préparer l'hébergement (cPanel)

1. **Version de PHP** — cPanel › *Sélecteur de version PHP* (ou *MultiPHP Manager*) :
   choisissez **8.2 ou plus** pour le domaine, puis cochez les extensions de la section 1.
2. **Base de données** — cPanel › *Bases de données MySQL* :
   1. Créez une base, par exemple `moncompte_erp`.
   2. Créez un utilisateur avec un **mot de passe fort** (générateur de cPanel).
   3. *Ajouter un utilisateur à une base de données* → cochez **TOUS LES PRIVILÈGES**.
   Notez le nom complet de la base et de l'utilisateur (cPanel ajoute le préfixe `moncompte_`).
3. **Fichiers** — cPanel › *Gestionnaire de fichiers* :
   1. Ouvrez `public_html/` (ou créez un sous-dossier, par exemple `public_html/erp/`).
   2. *Téléverser* le ZIP `ho-creative-phaseN.zip`, puis clic droit › **Extraire**.
   3. Le ZIP contient un dossier `ho-creative/` : déplacez son **contenu** à l'endroit voulu
      (ou renommez le dossier, par exemple en `erp`).
   4. *Paramètres* › cochez **Afficher les fichiers cachés** et vérifiez que `.htaccess` et
      `.user.ini` sont bien présents. Évitez l'envoi fichier par fichier par FTP : certains
      logiciels n'envoient pas les fichiers cachés.
4. **HTTPS** — cPanel › *SSL/TLS Status* › **Run AutoSSL** pour le domaine (gratuit). Attendez que
   le cadenas apparaisse avant d'installer, pour que l'adresse enregistrée soit en `https://`.

> **Sous-domaine** (`erp.mondomaine.ma`) : créez-le dans cPanel › *Domaines*, notez sa racine
> (par exemple `public_html/erp`) et extrayez les fichiers dedans. C'est la solution la plus propre.

## 3. Installer avec l'assistant

Ouvrez `https://votre-domaine.ma/erp/` : vous êtes redirigé vers `/install/`. Six étapes :

| Étape | Contenu | Points d'attention |
|---|---|---|
| 1. Bienvenue | Vérification des prérequis : version PHP, extensions, dossiers en écriture, HTTPS | Tout ce qui est obligatoire doit être vert. Une ligne orange (recommandée) n'empêche pas l'installation |
| 2. Base de données | Hôte (`localhost` sur cPanel), port 3306, nom, utilisateur, mot de passe ; test de la réécriture d'URL et de la protection de `storage/` | Si la base contient déjà des tables, l'assistant le signale |
| 3. Votre entreprise | Raison sociale, coordonnées, ICE, IF, RC, Patente, CNSS, RIB | Modifiable ensuite dans *Paramètres* |
| 4. Paramètres de gestion | Devise, TVA, prix TTC/HT, numérotation, échéances | Valeurs marocaines préremplies (MAD, TVA 20 %) |
| 5. Compte administrateur | Nom, identifiant, e-mail, mot de passe (8 caractères minimum) | Conservez ces identifiants en lieu sûr |
| 6. Récapitulatif | Création des tables, données de base, `config/config.php`, verrou | Quelques secondes |

L'assistant écrit `config/config.php` (avec une clé secrète aléatoire) et `storage/installed.lock`,
puis se verrouille.

## 4. Après l'installation : sécurisation

1. **Supprimez le dossier `install/`** (Gestionnaire de fichiers). Il est déjà verrouillé, mais il
   n'a plus d'utilité. Le dossier `tests/` peut aussi être supprimé.
2. **Vérifiez la protection** : ouvrez ces adresses, chacune doit afficher **403 Forbidden** :
   - `https://votre-domaine.ma/erp/config/config.php`
   - `https://votre-domaine.ma/erp/storage/installed.lock`
   - `https://votre-domaine.ma/erp/database/schema.sql`
   Un bandeau rouge s'affiche aussi pour les administrateurs si `storage/` est lisible depuis le web.
3. **Administration › État du système** : tout doit être vert (version des fichiers, mises à jour de
   la base, extensions, dossiers en écriture).
4. **Utilisateurs** : créez un compte par personne avec le rôle adapté (caissier, production,
   designer, magasinier, gérant). Ne partagez jamais le compte administrateur.
5. **Paramètres › E-mail** : renseignez le serveur SMTP (section 12) puis « Envoyer un e-mail de test ».
6. **Cron** et **sauvegarde automatique** : sections 7 et 8.

## 5. Configuration (`config/config.php`)

Généré par l'assistant. Modèle : `config/config.sample.php`.

| Clé | Rôle |
|---|---|
| `app.url` | Adresse publique **sans barre finale** (`https://www.mondomaine.ma/erp`). À modifier si vous changez de domaine ou passez en HTTPS |
| `app.pretty_urls` | `true` : adresses simplifiées (`/pos`). `false` : `index.php?route=pos` si `mod_rewrite` est indisponible. Détecté automatiquement |
| `app.timezone` | `Africa/Casablanca` |
| `app.debug` | **Toujours `false` en production** (sinon les erreurs techniques sont affichées à tous) |
| `app.key` | Clé secrète aléatoire (64 caractères hexadécimaux). Elle chiffre notamment le mot de passe SMTP : **ne la changez pas et conservez-la** lors d'un changement d'hébergement |
| `db.host`, `db.port`, `db.name`, `db.user`, `db.pass` | Connexion MySQL |
| `uploads.max_size_mb` | Taille maximale des fichiers envoyés (maquettes, justificatifs). Limitée aussi par PHP (`upload_max_filesize`) |

Tous les autres réglages (entreprise, TVA, numérotation, POS, tiroir-caisse, e-mail, notifications,
sauvegardes, maintenance) se font dans l'application, menu **Paramètres**.

## 6. Droits des fichiers et dossiers

| Élément | Droits | Remarque |
|---|---|---|
| Dossiers | **755** | 775 seulement si l'hébergeur l'exige |
| Fichiers | **644** | |
| `config/config.php` | **640** ou 600 après l'installation | Contient le mot de passe MySQL |
| `config/`, `storage/` et ses sous-dossiers (`logs`, `backups`, `uploads`, `cache`, `sessions`) | **Écriture** pour PHP | Vérifié par l'assistant et par le Diagnostic |
| `assets/uploads/` | **Écriture** | Logo et photos des produits (publics) |

Ne mettez **jamais** 777. Sur cPanel, PHP s'exécute sous votre compte : 755 / 644 suffisent.

Dossiers privés (interdits au web par le `.htaccess` racine **et** un `.htaccess` dans chacun) :
`app/ config/ database/ docs/ storage/ tests/ vendor/ install/views/`.

## 7. Tâches planifiées (cron)

Une seule tâche regroupe : factures échues, devis expirés, échéances de production, maintenance des
machines, dépenses récurrentes, factures fournisseurs dues, sauvegarde automatique, e-mails de
notification et purge des journaux.

cPanel › **Tâches Cron** › *Ajouter une nouvelle tâche* › réglage commun **Une fois par heure**
(`0 * * * *`) › commande :

```bash
/usr/local/bin/php /home/UTILISATEUR/public_html/erp/cron.php >/dev/null 2>&1
```

- La commande exacte (avec votre chemin réel) est affichée dans **Administration › Sauvegardes**.
- Si `/usr/local/bin/php` n'existe pas chez votre hébergeur, essayez `php` ou
  `/opt/cpanel/ea-php82/root/usr/bin/php`.
- **Sans accès à la ligne de commande** : utilisez l'**URL secrète** affichée sur la même page
  (`…/cron/<jeton>`) avec un service de cron en ligne, ou `wget -q -O /dev/null "URL"` dans cPanel.
  Le jeton peut être régénéré depuis cette page.
- `cron.php` est refusé depuis le web (403) : il ne s'exécute qu'en ligne de commande.
- Sans cron, les tâches s'exécutent quand même au plus une fois par heure, lorsqu'un utilisateur
  ouvre le tableau de bord. La sauvegarde automatique peut alors être en retard.

Test manuel via SSH (affiche le résultat de chaque tâche) :

```bash
php /home/UTILISATEUR/public_html/erp/cron.php
```

## 8. Sauvegardes et restauration

**Administration › Sauvegardes** (administrateur) :

- **Créer** : base de données complète (SQL compressé), avec en option les fichiers envoyés
  (`storage/uploads`, `assets/uploads`) dans une archive ZIP.
- **Automatique** : *Paramètres › Sauvegardes & tâches* → fréquence (quotidienne conseillée) et
  nombre de copies conservées. Nécessite le cron (section 7).
- **Télécharger** : gardez **toujours une copie hors du serveur** (ordinateur, disque externe,
  Google Drive). Une sauvegarde qui reste uniquement sur l'hébergement disparaît avec lui.
- **Restaurer** : depuis une sauvegarde de la liste ou un fichier importé. Le mot de passe
  administrateur est redemandé, et une copie de sécurité de l'état actuel est faite avant.
- Les sauvegardes sont stockées dans `storage/backups/`, interdit au web.

En complément, les sauvegardes de l'hébergeur (cPanel › *Sauvegarde* / *JetBackup*) protègent aussi
les fichiers de l'application.

**Règle conseillée** : sauvegarde automatique quotidienne conservée 14 jours, plus un
téléchargement hebdomadaire hors du serveur, et une sauvegarde manuelle avant chaque mise à jour.

## 9. Mettre à jour l'application

1. **Administration › Sauvegardes › Créer** (avec les fichiers), puis téléchargez-la.
2. Facultatif : *Paramètres › Avancé* › **mode maintenance** (seuls les administrateurs travaillent).
3. Téléversez le nouveau ZIP et **extrayez-le par-dessus** le dossier existant en écrasant les
   fichiers (s'il est extrait dans `ho-creative/`, copiez son contenu par-dessus).
4. Le ZIP ne contient ni `config/config.php`, ni `storage/installed.lock`, ni vos fichiers : votre
   configuration, votre base et vos documents sont conservés.
5. Ouvrez l'application : les mises à jour de la base sont appliquées **automatiquement** à la
   première page (historique dans la table `schema_migrations`).
6. Supprimez à nouveau `install/` (et `tests/`), vérifiez **Administration › État du système**, puis
   désactivez le mode maintenance.

Si une mise à jour de la base échoue, l'application l'indique aux administrateurs avec le message
exact. Corrigez la cause, puis rechargez la page pour relancer la mise à jour.

## 10. Changer d'hébergement

1. Ancien serveur : **Sauvegardes › Créer** avec les fichiers, puis téléchargez-la.
2. Copiez aussi `config/config.php` (il contient la clé `app.key`, indispensable pour relire le
   mot de passe SMTP enregistré).
3. Nouveau serveur : préparez l'hébergement (section 2), puis installez normalement (section 3).
4. Remplacez le `config/config.php` généré par l'ancien, en modifiant uniquement `db.*` (et
   `app.url` si le domaine change).
5. **Sauvegardes › Importer** le fichier téléchargé, puis **Restaurer**.
6. Supprimez `storage/cache/rewrite.ok` pour relancer la détection de la réécriture d'URL, puis
   reconfigurez le cron (le chemin change).

## 11. Installation manuelle, VPS et Nginx

### Sans assistant

```bash
mysql -u UTILISATEUR -p NOM_BASE < database/schema.sql
```

```bash
mysql -u UTILISATEUR -p NOM_BASE < database/seed.sql
```

Copiez ensuite `config/config.sample.php` en `config/config.php` et renseignez-le. Générez la clé :

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Créez le premier administrateur dans la table `users` (rôle 1, mot de passe généré avec
`password_hash()`), puis le fichier vide `storage/installed.lock`. Les mises à jour de la base
s'appliquent à la première page ouverte.

### VPS sous Apache

Le `VirtualHost` doit autoriser les `.htaccess` :

```apache
<Directory /var/www/erp>
    AllowOverride All
    Require all granted
</Directory>
```

Activez les modules puis redémarrez Apache :

```bash
a2enmod rewrite headers && systemctl restart apache2
```

Le propriétaire des fichiers doit être l'utilisateur d'Apache ou de PHP-FPM (par exemple `www-data`).
Le cron se configure avec `crontab -u www-data -e` :

```
0 * * * * php /var/www/erp/cron.php >/dev/null 2>&1
```

### Nginx

Les fichiers `.htaccess` ne s'appliquent pas. Configuration équivalente :

```nginx
server {
    listen 443 ssl http2;
    server_name erp.mondomaine.ma;
    root /var/www/erp;
    index index.php;
    client_max_body_size 70m;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Dossiers et fichiers privés
    location ~ ^/(app|config|database|docs|storage|tests|vendor|install/views)(/|$) { deny all; }
    location = /cron.php { deny all; }
    location ~ (^|/)\. { deny all; }
    location ~ \.(sql|lock|log|ini|env|bak|sh|md|json|dist|gz|zip)$ { deny all; }

    location / {
        try_files $uri $uri/ /index.php?route=$uri&$args;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```

## 12. Dépannage

### Erreur 500 / « Une erreur est survenue »

1. Connecté en administrateur, rouvrez la page : le **message technique exact** s'affiche, avec un
   bouton **Diagnostic**.
2. **Administration › État du système** liste les fichiers manquants ou anciens, les mises à jour de
   la base en attente ou en échec, les extensions manquantes, les dossiers non accessibles en écriture
   et les 15 dernières erreurs.
3. Causes fréquentes sur cPanel :
   - **Version de PHP inférieure à 8.2** pour ce domaine (*MultiPHP Manager*).
   - **Mise à jour partielle** : certains fichiers n'ont pas été envoyés. Renvoyez le ZIP complet
     et extrayez-le.
   - **Extension manquante** (`pdo_mysql`, `mbstring`, `dom`…).
   - **`php_value` interdit** dans `.htaccess` sur un serveur PHP-FPM : supprimez le bloc
     `<IfModule mod_php.c>` du `.htaccess` racine (les mêmes réglages sont dans `.user.ini`).
4. Journaux : `storage/logs/app-AAAA-MM.log` (Gestionnaire de fichiers) et cPanel › *Erreurs*.

### « 404 Not Found — The resource requested could not be found on this server! »

Ce message vient du **serveur web**, pas du logiciel : l'adresse simplifiée (par exemple `…/login`)
n'a pas été transmise à `index.php`, parce que le serveur n'applique pas le fichier `.htaccess`.

Le logiciel **détecte automatiquement** si la réécriture d'URL fonctionne et utilise sinon des
adresses `index.php?route=…`, valables partout. Ouvrez simplement :

```
https://votre-domaine.ma/erp/index.php?route=login
```

Corrigez ensuite la cause, car sans `.htaccess` **les dossiers privés ne sont plus protégés** (un
bandeau rouge l'indique aux administrateurs) :

1. **`.htaccess` absent** : c'est un fichier caché que beaucoup de logiciels FTP n'envoient pas.
   Affichez les fichiers cachés dans le Gestionnaire de fichiers et vérifiez sa présence à la racine
   et dans `app/ config/ database/ storage/ docs/ install/ assets/uploads/`.
2. **`.htaccess` ignoré par l'hébergeur** (`AllowOverride` désactivé) : demandez au support
   d'activer `.htaccess` et `mod_rewrite` pour votre compte.
3. **Serveur Nginx** : appliquez la configuration de la section 11.

Les adresses simplifiées se réactivent d'elles-mêmes à la visite suivante. Pour forcer les adresses
`index.php?route=…`, mettez `'pretty_urls' => false` dans `config/config.php`. Après un changement
d'hébergement, supprimez `storage/cache/rewrite.ok` pour relancer la détection.

### Connexion à la base impossible

- Sur cPanel, l'hôte est presque toujours `localhost`.
- Le nom de la base et celui de l'utilisateur incluent le préfixe du compte (`moncompte_erp`).
- L'utilisateur doit être **ajouté à la base** avec tous les privilèges.
- Mot de passe avec des caractères spéciaux : retapez-le dans l'assistant (ou dans
  `config/config.php`, entre apostrophes, en échappant `'` par `\'`).

### « Le formulaire a expiré, veuillez réessayer »

La session a expiré (inactivité) ou la page est restée ouverte trop longtemps. Rechargez la page. Si
le message revient à chaque fois : vérifiez que `storage/sessions` est accessible en écriture et que
`app.url` correspond exactement à l'adresse utilisée (même `https://`, même `www`).

### Pages sans style, ou liens qui pointent vers une mauvaise adresse

`app.url` ne correspond pas à l'adresse réelle (http/https, www, sous-dossier). Corrigez-la dans
`config/config.php`.

### Envoi des e-mails

Renseignez **Paramètres › E-mail** : adresse d'expédition (une adresse de votre domaine, créée dans
cPanel › *Comptes de messagerie*), serveur `mail.votre-domaine.ma`, port **465 (SSL)** ou
**587 (STARTTLS)**, identifiant = adresse complète. Utilisez « Envoyer un e-mail de test ». Sans
SMTP, l'application utilise la fonction `mail()` de l'hébergeur si elle est disponible. En cas
d'échec, le message d'erreur s'affiche et l'envoi est journalisé ; vous pouvez toujours télécharger le
PDF ou l'envoyer par WhatsApp. Pour éviter le dossier spam, activez **SPF et DKIM** dans cPanel ›
*Délivrabilité des e-mails*.

### PDF vides ou en erreur

Extensions `mbstring`, `gd` et `dom` requises. Le dossier `storage/cache/dompdf` doit être
accessible en écriture. Un logo très lourd ralentit la génération : préférez un PNG de moins de 300 Ko.

### Fichier trop volumineux (maquettes, justificatifs, import de sauvegarde)

Augmentez `upload_max_filesize` et `post_max_size` dans cPanel › *Sélecteur de version PHP ›
Options* ou *MultiPHP INI Editor*. La limite de l'application est `uploads.max_size_mb`.

### Sauvegarde ou restauration interrompue

Les hébergements mutualisés limitent la durée des scripts. Faites une sauvegarde sans les fichiers,
ou restaurez via phpMyAdmin (*Importer*) le fichier `.sql` décompressé. Pour les très grosses bases,
demandez l'import à l'hébergeur.

### Tiroir-caisse, ticket 80 mm, imprimante

Voir *Paramètres › Point de vente* : mode de connexion du tiroir (USB/série, USB directe, pilote
d'impression) et bouton « Tester l'ouverture ». Le mode USB nécessite **Chrome ou Edge** et une
adresse en **HTTPS**. Pour imprimer les tickets sans la fenêtre d'impression, lancez Chrome avec
`--kiosk-printing` et réglez l'imprimante ticket comme imprimante par défaut.

### Mot de passe administrateur perdu

Utilisez « Mot de passe oublié » (si l'e-mail fonctionne), ou demandez à un autre administrateur de
le réinitialiser dans *Utilisateurs*. En dernier recours, via phpMyAdmin, remplacez
`users.password_hash` de votre compte par le résultat de :

```bash
php -r 'echo password_hash("NouveauMotDePasse!", PASSWORD_DEFAULT), PHP_EOL;'
```

### Réinstaller complètement

Supprimez `storage/installed.lock` et `config/config.php`, videz la base, puis rouvrez `/install/`
(renvoyez le dossier `install/` s'il a été supprimé). **Toutes les données seront perdues** : faites
une sauvegarde avant. Pour vider seulement les données de test, utilisez plutôt
*Administration › Remise à zéro*.

## 13. Liste de contrôle avant la mise en production

**Serveur**
- [ ] PHP 8.2+ et toutes les extensions obligatoires actives
- [ ] HTTPS actif (cadenas) et `app.url` commence par `https://`
- [ ] `app.debug` à `false`
- [ ] `.htaccess` et `.user.ini` présents à la racine

**Sécurité**
- [ ] Dossier `install/` supprimé (et `tests/`)
- [ ] `config/config.php`, `storage/installed.lock` et `database/schema.sql` renvoient **403**
- [ ] Aucun bandeau rouge « dossier storage accessible » pour l'administrateur
- [ ] `config/config.php` en 640 ou 600, aucun dossier en 777
- [ ] Mot de passe administrateur fort, un compte nominatif par employé avec le bon rôle
- [ ] Permissions vérifiées dans *Rôles* (exports, remises, remise à zéro, tiroir-caisse)

**Fonctionnement**
- [ ] **Administration › État du système** entièrement vert
- [ ] Informations légales de l'entreprise complètes (ICE, IF, RC, Patente, RIB) et logo envoyé
- [ ] Taux de TVA, numérotation et pieds de page des documents vérifiés sur un devis et une facture PDF
- [ ] E-mail de test reçu (et pas dans les spams)
- [ ] Ticket imprimé sur l'imprimante 80 mm, ouverture du tiroir testée
- [ ] Une vente test réalisée, puis annulée ou effacée avec *Remise à zéro › ventes*

**Continuité**
- [ ] Tâche cron horaire ajoutée, et résultat visible dans *Administration › Sauvegardes*
- [ ] Sauvegarde automatique quotidienne activée
- [ ] Une sauvegarde créée, **téléchargée hors du serveur** et restaurée avec succès au moins une fois
  (sur une installation de test)
- [ ] Identifiants (cPanel, base, administrateur) et `config/config.php` conservés en lieu sûr
