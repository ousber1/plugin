# SMART NUMBERING & SERIAL DESIGNER PRO — production numérotée

Menu **Numérotation & séries**. Le module sert à concevoir, numéroter, personnaliser, imposer, vérifier et imprimer
des milliers de billets, cartes, coupons, bons cadeaux, étiquettes et documents **tous différents** (données
variables). Il réutilise les utilisateurs, rôles, clients, produits, papiers d'imposition et le profil société
existants, ainsi que le moteur PDF du Bon Designer.

> **Intégrité de la numérotation** : une plage de numéros est réservée **dans une transaction avec verrou de ligne**
> au lancement du lot. Deux utilisateurs ne peuvent pas obtenir le même numéro, et un numéro réservé n'est **jamais
> réattribué**, même après annulation (il est marqué « annulé »). Les numéros sont aussi protégés par des clés
> uniques en base (`series_id + serial`, `token`).

## 1. Navigation (12 pages)

| Page | Rôle |
|---|---|
| Tableau de bord | chiffres, flux de production, statut des numéros émis, derniers lots et scans |
| Types de produits | 13 catégories prêtes (tombola, événement, entrée, membre, fidélité, garantie, coupon, bon cadeau, parking, reçu, étiquette série, identification produit, document) + types personnalisés, avec format, série et modèle par défaut |
| Concepteur | éditeur visuel en mm, recto / verso |
| Numérotation | séries : préfixe, suffixe, séparateur, chiffres, zéros, pas, début / fin, motif, formats décimal / lettres / alphanumérique, **codes aléatoires uniques**, aperçu des 20 premiers numéros en direct, plages réservées |
| Données variables | import Excel (.xlsx) / CSV, clients du POS, produits du POS, saisie manuelle ; correspondance colonnes ↔ champs ; aperçu première / milieu / dernière ligne |
| QR & codes-barres | QR (L/M/Q/H) et Code 128, Code 39, EAN-13, EAN-8, UPC-A, ITF-14 avec contrôle (clé, longueur, taille du module) ; SVG / PDF vectoriel |
| Imposition | feuille (A4, A3, SRA3, papiers du module Imposition, format libre) ou rouleau ; marges, espaces, rotation, lignes / colonnes, ordre (lignes, colonnes, **pile de coupe**) ; copies déplaçables à la souris ; épreuve PDF |
| Générateur de lots | modèle → numéros → données → imposition → contrôle → lancement |
| Vérification | scan caméra (Chrome / Edge / Android), lecteur USB ou saisie ; verdict ; utiliser / encaisser / activer / expirer / annuler / réactiver ; journal |
| Modèles | 9 modèles de départ, mes modèles, duplication, défaut, archivage, export / import JSON |
| Historique de production | lots (filtres, recherche par numéro) et historique des téléchargements |
| Paramètres | adresse publique des QR, plafonds, papier et ECC par défaut, page publique, purge des PDF |

La langue (français / arabe, RTL) se change en haut de chaque page du module.

## 2. Concepteur

- **Gauche** : éléments (texte, image, logo, rectangle, ellipse, ligne, icône) et éléments dynamiques (numéro,
  champ, QR, code-barres, coordonnées société, numéro de souche) ; variables cliquables ; champs ; calques.
- **Centre** : carte à l'échelle avec fond perdu (hachuré), zone de sécurité, coins arrondis, souche et
  perforation, pli ; onglets **Recto / Verso** ; zoom ; valeurs d'exemple.
- **Droite** : position et taille en mm, alignement, ordre, typographie (Sans, Serif, Mono, arabe), rotation du
  texte, couleurs (dont couleurs de marque), cadre ; réglages du modèle quand rien n'est sélectionné (format,
  fond perdu, sécurité, coins, grille, recto verso, pli, souche, vérification, politique d'usage, champ
  d'expiration, fond de chaque face).
- Sélection multiple (Maj+clic, Ctrl+A), **groupes** (Ctrl+G / Ctrl+Maj+G), annuler / rétablir (Ctrl+Z / Y),
  dupliquer (Ctrl+D), flèches (0,1 mm ; Maj : 1 mm), Alt pour déplacer sans aimantation, Ctrl+S.
- Enregistrement avec **numéro de version** : si quelqu'un a enregistré entre-temps, la sauvegarde est refusée.
- **Contrôler** : éléments hors format ou hors zone de sécurité, champs inconnus, codes-barres impossibles ou trop
  petits, QR trop petits. **Aperçu** et **PDF** : rendu serveur réel (3 copies d'exemple).

Variables utilisables dans les textes, QR et codes-barres : `{serial}`, `{seq}`, `{number}`, `{token}`,
`{verify_url}`, `{date}`, `{batch}`, `{batch_name}`, `{total}`, `{product}`, `{company.name}`, `{company.phone}`…
et `{field.clé}` pour chaque champ.

## 3. Numérotation

Motif par défaut `{prefix}{n}{suffix}` ; jetons : `{prefix}`, `{n}`, `{suffix}`, `{sep}`, `{yyyy}`, `{yy}`, `{mm}`,
`{series}`, `{check}` (chiffre de contrôle). Exemples : `HC-000001`, `TKT-2026-000001`, `MEM-00001`.
Le mode **aléatoire** tire des codes (jeu « sans caractères ambigus » conseillé) et vérifie leur unicité à la
génération ; une série trop courte pour la quantité demandée est refusée. Une série déjà utilisée a son format
verrouillé. Annulation d'un lot : les numéros non produits passent en « annulé » et ne reviennent jamais ; le lot
suivant continue après eux.

## 4. Production d'un lot

1. Lancement : plage réservée, lot créé en file d'attente (n° `SER-AAAA-NNNN`).
2. Traitement par pas de quelques secondes : **création des numéros** (par blocs de 500, jetons et QR / codes-barres
   enregistrés), **rendu PDF** (fichiers de 50 feuilles, ou ZIP de PDF individuels), **contrôle final**.
   La page du lot fait avancer le traitement ; la tâche planifiée « Production numérotée » prend le relais si la
   page est fermée (hébergement mutualisé : pas de processus permanent).
3. **Suspendre / reprendre / annuler** à tout moment ; **régénérer** les fichiers avec les mêmes numéros et les mêmes
   codes de vérification (aucun nouveau numéro réservé), éventuellement avec une autre imposition.
4. **Contrôle final** : nombre de numéros, unicité des numéros et des jetons, suite continue, correspondance
   numéro ↔ données, nombre de pages des PDF, format physique (MediaBox). Tant qu'il n'est pas réussi, les
   fichiers ne sont pas téléchargeables (sauf diagnostic, journalisé).
5. **Approuver pour impression** : les numéros passent au statut « imprimé ».

Fichiers : `production-NNN.pdf` (feuilles imposées, recto puis verso retourné bord long / court, traits de coupe,
repères, bandeau d'infos, couleurs d'accompagnement `CutContour` / `Perforation` sur calques séparés),
`decoupe.pdf` et `decoupe.svg` (tracé seul pour la table de découpe), `individuels.zip`, liste CSV.
Ordre **pile de coupe** : après massicot, chaque pile est dans l'ordre des numéros.

## 5. Vérification

- QR imprimé : `https://votre-site/v/JETON` (24 caractères aléatoires, sensibles à la casse). La page publique
  affiche seulement le numéro, le produit et le statut — **aucune donnée client** ; 30 échecs par adresse IP en 10
  minutes déclenchent un refus temporaire (429). Pages non indexées (`noindex`).
- Contrôle (personnel) : recherche par jeton, URL du QR, numéro ou valeur de code-barres ; actions atomiques
  (une requête `UPDATE … WHERE statut = …`) : deux agents qui scannent le même billet au même instant → un seul
  passage accepté. Politiques : usage unique, encaissement unique, usage multiple (compteur). Annulation et
  réactivation exigent un motif ; la réactivation est réservée au droit `serial.settings`.
- Expiration automatique à la date du champ choisi dans le modèle.

## 6. Droits

| Droit | Accordé à |
|---|---|
| `serial.view` | administrateur, gérant, rôles ayant le point de vente, graphiste, production |
| `serial.design` | administrateur, gérant, graphiste |
| `serial.generate` | administrateur, gérant, production |
| `serial.verify` | administrateur, gérant, rôles ayant le point de vente |
| `serial.settings` | administrateur, gérant |

## 7. Tables (migration `2026_12_21_017_serial_designer`)

`serial_products`, `serial_templates` (format, réglages JSON, version), `serial_template_elements` (mise en page
JSON par face), `serial_dynamic_fields`, `serial_numbering_series` (compteur verrouillé), `serial_number_allocations`
(plages réservées, jamais supprimées), `serial_import_batches` / `serial_import_rows`, `serial_production_batches`
(options, phase, progression, fichiers, validation), `serial_generated_records` (numéro, jeton unique, données,
statut, feuille / emplacement), `serial_qr_codes`, `serial_barcode_records`, `serial_print_sheets`,
`serial_verification_logs`, `serial_print_history`. Séquence `serial_batch` (SER-), 5 droits, 8 paramètres.
Remise à zéro : groupe « Production numérotée » (lots et numéros vidés ; modèles, séries et plages conservés).

## 8. Installation

Envoyez le ZIP : la migration s'applique au premier chargement. Extensions PHP : `mbstring`, `zlib`, `gd`, `zip`
(lecture .xlsx et ZIP individuels), présentes sur cPanel. Bibliothèque QR : `chillerlan/php-qrcode` (déjà dans
`vendor/`). Le dossier `storage/serial/` (PDF des lots) est créé automatiquement et protégé (`.htaccess deny`).
Pour que les QR pointent vers le bon domaine, renseignez **Paramètres → Adresse de base des QR**.
La tâche planifiée du POS (cron) termine les lots lancés lorsque personne ne garde la page ouverte.

Modifications partagées : `PdfWriter` (couleurs d'accompagnement, calques, boîtes TrimBox / BleedBox) et
`BonRenderer` restent compatibles avec le Bon Designer (ses tests passent) ; `Request::route()` conserve la casse
de la seule route publique `v/{jeton}` (toutes les autres routes restent en minuscules).

## 9. Tests

`php tests/run.php --filter=Serial` — 14 tests (10 d'intégration, 4 HTTP) couvrant les 16 tests d'acceptation :
billet personnalisé et réédition, **10 000 numéros** séquentiels sans doublon, import Excel de 1 000 lignes,
QR uniques sans donnée client, codes-barres valides (clés de contrôle, valeurs refusées), aperçu d'un numéro,
imposition SRA3 de 5 000 billets (625 feuilles, pdfinfo 320 × 450 mm), correspondance numéro ↔ feuille ↔
emplacement, tracés de découpe PDF / SVG, PDF prêt à imprimer (polices incorporées, calques), recto verso
(pages = 2 × feuilles, verso miroir), pause / reprise d'un gros lot, vérification par QR, **6 processus qui
valident le même billet en même temps → un seul accepté**, 4 allocations simultanées sans chevauchement,
annulation et continuité ; par HTTP : droits par rôle, CSRF, concepteur (version, conflit, contrôle, aperçu),
lot lancé par le formulaire et traité par la page, fichiers bloqués avant validation, nom de fichier hors liste
refusé, double utilisation refusée entre deux agents, page publique sans donnée client, jeton sensible à la
casse, limite de débit 429, interface arabe.

## 10. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS serial_print_history, serial_verification_logs, serial_print_sheets, serial_barcode_records, serial_qr_codes,
  serial_generated_records, serial_number_allocations, serial_production_batches, serial_import_rows, serial_import_batches,
  serial_numbering_series, serial_dynamic_fields, serial_template_elements, serial_templates, serial_products;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'serial');
DELETE FROM permissions WHERE module = 'serial';
DELETE FROM settings WHERE setting_group = 'serial';
DELETE FROM document_sequences WHERE doc_type = 'serial_batch';
DELETE FROM schema_migrations WHERE version = '2026_12_21_017_serial_designer';
```

Supprimez ensuite le dossier `storage/serial/`. Ce script a été exécuté sur une copie de la base : les 15 tables,
les droits et les paramètres sont retirés (159 → 144 tables), le reste est intact, et la migration se réapplique
ensuite sans erreur.
