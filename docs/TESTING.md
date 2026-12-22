# Tests automatisés

HO CREATIVE embarque sa propre suite de tests, **sans dépendance** (pas de PHPUnit, pas de Composer) :
elle tourne partout où l'application tourne, y compris sur un hébergement mutualisé avec accès SSH.

```bash
php tests/run.php
```

Résultat attendu : `199 tests, ~5500 assertions — OK` en moins d'une minute. Le code de sortie vaut `1`
en cas d'échec (utilisable en intégration continue).

## ⚠️ Base de test

Les tests utilisent une **base séparée** dont le nom se termine obligatoirement par `_test`
(par défaut `<nom de votre base>_test`, par ex. `hoc_erp_test`). **Elle est entièrement vidée et
recréée à chaque exécution.** La base de production n'est jamais touchée : le mode test est refusé
si le nom ne finit pas par `_test` ou s'il est identique à la base configurée.

- **Serveur avec droits MySQL complets** : la base est créée automatiquement.
- **cPanel** : créez la base dans *Bases de données MySQL* (ex. `moncompte_erp_test`), ajoutez-y
  votre utilisateur MySQL avec **tous les privilèges**, puis :

```bash
php tests/run.php --db=moncompte_erp_test
```

Les journaux et sauvegardes produits pendant les tests vont dans `storage/logs/tests/` et
`storage/backups/tests/`, jamais avec ceux de production.

## Options

| Option | Effet |
|---|---|
| `--suite=unit,integration,http` | N'exécuter que certaines suites |
| `--filter=PosSale` | N'exécuter que les classes / méthodes dont le nom contient ce texte |
| `--db=nom_test` | Base de test à utiliser (doit finir par `_test`) |
| `--list` | Lister les tests sans les exécuter |
| `-v` | Afficher chaque test |

## Ce qui est testé

| Suite | Fichiers | Couverture |
|---|---|---|
| **Unit** | `tests/Unit` | Fonctions utilitaires (montants, montant en lettres), calcul des tickets (remises, TVA, arrondis), export CSV anti-injection, découpage SQL des sauvegardes (y compris gzip > 1 Mo), protections de déploiement (`.htaccess` de chaque dossier privé, `cron.php` refusé au web, syntaxe PHP de tous les fichiers, chaque route pointe vers une méthode existante) |
| **Integration** | `tests/Integration` | Authentification (mot de passe, blocage après échecs, permissions par rôle) ; stock (entrées / sorties, refus du stock négatif, valorisation) ; vente POS complète (paiements multiples, crédit, annulation, retour, caisse) ; devis → bon de commande → facture → avoir ; PDF (montants, montant en lettres) ; production (bons BP-, consommation matière une seule fois) ; achats (réception partielle, paiement, retour) ; finances (clôture de caisse, dépenses, récurrences, 16 rapports) ; sauvegarde / restauration aller-retour ; acompte 30 % puis solde, prix au m², packs, factures échues, remise à zéro ; tâches planifiées ; auto nesting (disposition refusée par le serveur, coûts calculés à la main, production → stock et coût de l'ordre, annulation, remise à zéro) et moteur d'imbrication JavaScript sous Node (ignoré sans Node) ; smart imposition (marges, gouttière, fond perdu, rotation et chevauchement refusés par le serveur, feuilles multiples et coûts calculés à la main, lien ordre de production, papier consommé une seule fois puis remis en stock, unités paquet / feuille, langues français / arabe) et essais d'acceptation du moteur d'imposition T1–T9 sous Node ; assistant design IA contre une doublure des API OpenAI, Anthropic, Replicate et remove.bg (`tests/lib/ai_stub.php`, démarrée automatiquement) : clés chiffrées, capacités, générations, retouches sans écrasement, textes FR / AR, refus du modèle, budgets et limites, DPI effectif, verrou de version, validation client, modèles, duplication, remise à zéro, dictionnaires ; messagerie WhatsApp contre une doublure de l'API Graph de Meta (`tests/lib/wa_stub.php`) : secrets chiffrés, modèles paginés, signature et idempotence du webhook, types de messages, médias, statuts dans le désordre, fenêtre de 24 h, nouveaux essais, consentement STOP / START, automatisations sans doublon, devis PDF et conversion, visibilité, assistant IA (brouillon au prix du POS), remise à zéro ; contrôle des fichiers (analyse PDF / raster / SVG, profils, tolérance et orientation, fichiers corrompus ou dangereux, corrections PDF et raster avec original intact, validation, dérogation, blocage de la production, fichier joint à l'ordre) ; Bon Designer (15 tests d'acceptation : modèle A5 en 2 pages, logo, champs, pages indépendantes et synchronisation, 100 bons = 200 pages dans l'ordre, dimensions A5 exactes et texte FR / AR vérifiés avec pdfinfo / pdftotext, rien de coupé, modes d'impression, continuité de la numérotation, réédition, bon rempli, import d'un devis) ; production numérotée (10 000 numéros sans doublon, import Excel de 1 000 lignes, QR uniques sans donnée client, codes-barres contrôlés, SRA3 5 000 billets vérifié avec pdfinfo, tracés de découpe, recto verso, pause / reprise / régénération, 6 validations simultanées d'un même billet → une seule acceptée, allocations simultanées sans chevauchement) ; BAT client (création depuis un ordre, client imposé par la commande, fichiers exécutables et SVG avec script refusés, version figée SHA-256, lien dont seule l'empreinte est stockée, annotations, demande de modifications et révision, version dépassée refusée, déclaration exigée, certificat PDF, fichier altéré sur disque détecté, registre et journal chaînés, production bloquée / débloquée, remplacement d'une version approuvée avec motif, dérogation réservée et journalisée, relances sans doublon, expiration, annulation) ; portail client (inscription, vérification obligatoire pour une fiche existante, verrouillage, réinitialisation, estimation avec les prix et remises du POS, configurateur, fichiers versionnés et analysés, devis POS, accord → un seul bon de commande, acompte déclaré puis vérifié en paiement POS, production bloquée sans acompte et sans BAT, statuts synchronisés depuis la production, le BAT et la livraison, documents limités à la demande, notifications sans doublon, relances, refus / question / annulation, invitation, compte désactivé) ; papeterie (65 modèles de base, profils de marque multiples, création → BAT → accord → commande unique → checklist → impression, carnet NCR 2 × 25 jeux × 3 exemplaires = 150 pages PDF, coûts aux tarifs POS, plages de numéros contiguës / chevauchement refusé / trou détecté / numéros annulés jamais réattribués, documents médicaux bloqués sans vérification puis à nouveau après modification, SVG échappé, contrôle, imposition SRA3, isolation du portail B2B et droits par client, conversion unique, rapports et CSV) ; QR codes (16 types encodés puis décodés, exports SVG / PNG / PDF relus par ZXing et `zbarimg` si présent, combinaisons illisibles refusées, capacité, QR dynamique : destination changée avec image identique, scans, mot de passe, expiration, robots ; 100 QR depuis un CSV avec doublon et ligne invalide, liens POS) ; cartes NFC (NDEF NTAG213/215/216 et capacité, chiffrage, stock consommé une seule fois, parcours A prêt et B sur mesure, programmation avec relecture serveur, échecs / reprises / puce défectueuse, carte DÉMO bloquée au contrôle qualité, profils et versions) |
| **HTTP** | `tests/Http` | Serveur PHP réel : redirection invité, en-têtes de sécurité, cookies, CSRF (formulaires et AJAX), 403 par rôle, échappement XSS, sondes d'injection SQL, jeton du cron, mode maintenance ; parcours caissier complet ; **12 ventes simultanées** sur un stock de 30 (aucune survente, numéros uniques) ; téléchargement PDF ; **toutes les pages GET** pour administrateur, caissier et production + rapports en impression / CSV / PDF ; mise en page mobile ; auto nesting (envoi réel PNG / SVG / PDF, faux fichiers refusés, enregistrement JSON, conflit de version, fichier servi en PNG sandboxé, calculateur, droits) ; smart imposition (envoi réel PNG / JPG / SVG / TIFF, faux fichiers et SVG avec script refusés, verso, enregistrement JSON, verrou de version, BAT par un autre rôle, export joint au dossier de production, création depuis un ordre de production, droits, interface arabe) ; assistant design IA (pages FR / AR, clés jamais renvoyées, tâche asynchrone, envois réels et faux fichiers refusés, version, WhatsApp, page publique de validation, verrou, production refusée sans accord puis jointe à l'ordre, droits, CSRF) ; messagerie WhatsApp (webhook : vérification Meta, signature HMAC obligatoire, sans CSRF, renvoi sans doublon ; API AJAX avec CSRF, droits par rôle, conversation d'un autre agent refusée, médias en bac à sable, secrets jamais affichés, interface arabe) ; contrôle des fichiers (envoi réel, CSRF, droits par rôle, fichier d'un autre dossier refusé, stockage non public, correction, rapport PDF, validation par la production) ; Bon Designer (droits par rôle, CSRF, enregistrement du concepteur avec conflit de version, aperçu PDF A5, export / import de modèle, lot, impression et historique, bon rempli, annulation, **4 lots simultanés** sans numéro en double) ; production numérotée (droits par rôle, CSRF, concepteur avec conflit de version, lot lancé par formulaire et traité par la page, fichiers bloqués avant validation, double utilisation refusée entre deux agents, page publique sans donnée client et limitée en débit, interface arabe) ; BAT client (création multipart depuis un ordre, CSRF, éditeur, publication et lien, portail sans compte, fichier en bac à sable, clé de fichier inconnue 404, annotation AJAX, approbation refusée sans confirmation finale puis acceptée, certificat, historique, interface arabe RTL, lien invalide 404 / expiré 410, droits par rôle et dérogation) ; portail client (inscription et connexion, estimation AJAX, panier et envoi multipart de 2 fichiers, logo 72 dpi signalé, téléchargement, message, demande d'un autre client 404, suivi public sans données personnelles, arabe RTL, devis créé et envoyé par l'équipe, accord sans case refusé, un seul bon de commande au double clic, document d'une autre demande 404, déclaration de paiement avec justificatif et CSRF, 9 pages d'administration, droits par rôle, verrouillage après 5 échecs, portail fermé 503) ; papeterie (15 pages de l'équipe sans clé non traduite, rapports CSV / PDF, 403 par rôle, CSRF, création depuis un modèle, studio AJAX avec conflit de version, SVG avec CSP et texte échappé, PDF d'impression refusé avant accord, calculateur réservé au chiffrage, portail B2B : aperçu aux coordonnées du client, demande, isolation entre deux comptes, modèle d'un autre client 404, conversion unique par l'équipe) ; QR codes (18 pages FR / AR sans clé non traduite, 403 par rôle, CSRF, aperçu AJAX, enregistrement avec test de lecture, exports décodés, redirection publique 302 / mot de passe 401 / désactivé 410 / limite 429, PDF hébergé et faux PDF refusé, lot → ZIP + rapport, planche PDF, isolation de l'espace client, envoi en production unique) ; cartes NFC (API du pont signée : fausse signature, horloge, rejeu, poste désactivé ; 14 pages et onglets FR / AR sans clé non traduite, commande par le formulaire, 403 par rôle, CSRF, domaine http refusé, profil public 404 / 200 / 410 avec noindex et CSP, vCard, boutons, QR PNG décodé, isolation entre deux clients) |

### Test mobile (optionnel)

Le contrôle d'affichage mobile (19 pages × iPhone 13 et iPad Mini : pas de défilement horizontal,
pas d'erreur JavaScript, menu mobile et barre POS fonctionnels) utilise Playwright. Sans Node.js /
Playwright, il est simplement ignoré (`S`). Pour l'activer :

```bash
npm i -D playwright
```

```bash
npx playwright install chromium
```

## Écrire un test

Créez `tests/<Suite>/<Nom>Test.php`, une classe qui étend `Tests\TestCase`, avec des méthodes
publiques `test…()`. Chaque test démarre connecté en administrateur (`Fixtures::actingAs('cashier')`
pour changer de rôle) ; les fabriques `Fixtures::product()`, `customer()`, `supplier()`,
`material()`, `openCash()` créent des données isolées. Les requêtes HTTP passent par
`Tests\Http` (cookies et jeton CSRF gérés automatiquement).

## Sécurité

Le dossier `tests/` est interdit au web (règle globale + `tests/.htaccess`). Le mode test ne
s'active qu'en ligne de commande (`php` CLI ou serveur intégré `php -S`), jamais sous Apache /
PHP-FPM. Vous pouvez aussi supprimer le dossier `tests/` en production.
