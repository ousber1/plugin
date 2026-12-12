# Smart imposition (feuilles)

Module de production qui **dispose automatiquement** des visuels sur des feuilles (A4, A3, SRA3, A5, A6, A2 ou
format libre), calcule le nombre exact de feuilles, la chute et le coût, et exporte des fichiers d'impression
et de découpe **à la taille physique exacte**. Il est intégré aux clients, ventes, ordres de production, au stock
et aux droits existants : aucune application séparée, aucune donnée en double.

Menu **Production** : *Smart imposition*, *Papiers & formats*. Boutons « Smart imposition » sur la fiche d'un
ordre de production et d'une vente.

Langues : **français et arabe** (interface droite → gauche), au choix de chaque utilisateur (bouton de langue
sur la page du module, enregistré sur son compte). Le reste de l'application reste en français.

---

## 1. Installation / mise à jour

1. **Sauvegarde d'abord** : *Administration › Sauvegardes › Créer une sauvegarde* (base + fichiers), puis
   téléchargez-la.
2. Envoyez les fichiers du ZIP sur l'hébergement (comme toute mise à jour) ; ne remplacez pas `config/`.
3. Ouvrez l'application : la migration `database/migrations/2026_12_15_011_smart_imposition.sql` s'applique
   **automatiquement** à la première page. Elle crée 6 tables, la colonne `users.locale`, 4 papiers par défaut
   (SRA3, A3, A4, A2 — prix à 0, à compléter), la séquence `IMP`, 5 permissions et 4 paramètres.
   Sur une nouvelle installation, l'assistant l'applique aussi.
4. *Production › Papiers & formats* : saisissez **vos prix réels** (prix par feuille, ou prix du paquet + nombre de
   feuilles ; coût d'impression et d'encre par face) et **liez chaque papier à une matière de stock** pour que le
   lancement en production déduise les feuilles. Le logiciel n'invente aucun prix : tant qu'ils sont à 0, un
   avertissement s'affiche dans l'éditeur. La gâche et la marge par défaut viennent de
   *Calculateurs › Paramètres* (presse numérique).
5. *Paramètres › Smart imposition* : résolution d'export par défaut (300 dpi), seuil d'alerte de résolution
   (250 dpi), taille maximale d'un fichier (60 Mo), durée du mode « utilisation maximale » (4 s).

### Prérequis

| Élément | Détail |
|---|---|
| PHP | 8.2 à 8.4 (testé en 8.4) — extensions déjà requises par l'application : `pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `json` |
| MySQL / MariaDB | 5.7+ / 10.3+ (InnoDB, utf8mb4) |
| Hébergement | cPanel mutualisé compatible : aucune dépendance Composer, aucun binaire (Ghostscript, ImageMagick…) |
| Navigateur | Chrome, Edge ou Firefox récents (Canvas, Web Worker, `CompressionStream`) |
| CDN | pdf.js 3.11.174 (lecture des PDF), UTIF 3.1.0 + pako 2.1.0 (lecture des TIFF), chargés à la demande depuis `cdn.jsdelivr.net`, déjà autorisé par la politique de sécurité |
| Taille des envois | la plus petite de `imposition_max_upload_mb`, `upload_max_filesize` et `post_max_size` (64 Mo dans le `.user.ini` fourni) |

### Permissions (attribuées automatiquement, modifiables dans *Rôles*)

| Permission | Accordée à | Rôle |
|---|---|---|
| `imposition.view` | rôles ayant `production.view` | Ouvrir les projets |
| `imposition.manage` | rôles ayant `production.view` | Créer, modifier, envoyer des fichiers, exporter, envoyer en validation |
| `imposition.approve` | Administrateur, Manager, Production | Valider (BAT) ou refuser |
| `imposition.produce` | rôles ayant `production.status` | Lancer en production (stock), terminer |
| `imposition.settings` | rôles ayant `stock.materials` | Papiers & formats |

---

## 2. Utilisation

### Créer un projet
- *Smart imposition* › choisissez un type : visuel unique, plusieurs visuels, cartes de visite, flyers &
  brochures, stickers & étiquettes, invitations, attestations, affiches, format personnalisé, recto / verso.
  Chaque type règle marges, gouttière, fond perdu, découpe et repères ; tout reste modifiable.
- Depuis une commande : ordre de production ou vente › **Smart imposition** › ligne (ou toutes les lignes ayant
  des dimensions) › type. Le format (converti en mm), la quantité, le client et la commande sont repris.

### Ajouter les visuels
- **PDF, PNG, JPG, TIFF, SVG** (bouton, glisser-déposer, ou *Fichiers de la commande*).
- PNG et JPG sont imprimés tels quels ; PDF, SVG et TIFF sont rendus en PNG par le navigateur à la résolution
  par défaut, l'original est conservé et téléchargeable.
- Taille physique : lue dans le fichier (pHYs, JFIF, résolution TIFF, page PDF, unités SVG) ; si le fichier
  mesure le format du type (ou de la ligne de commande) **plus** le fond perdu, il est reconnu comme « fond perdu
  inclus ».
- Par visuel : nom, largeur / hauteur (proportions verrouillables), quantité, fond perdu et sa source (inclus dans
  le fichier, bords étirés, aucun), rotation autorisée, poses max par feuille, espacement propre, forme de découpe,
  **verso** (fichier séparé ou page 2 d'un PDF). Miniature, pixels, dpi (alerte sous le seuil), format, poids.
- *Gabarit sans fichier* : pour chiffrer avant de recevoir les fichiers (validation impossible sans fichier).

### Imposer
- **Imposition auto** : *Rapide* (grilles), *Équilibrée* (grilles + MaxRects, 2 passes), *Utilisation maximale*
  (toutes les combinaisons pendant la durée réglée). Le calcul tourne dans un Web Worker.
- Quantités exactes (aucun surplus) ou montages répétés (surplus affiché).
- Les poses **verrouillées** restent en place ; *Recalculer* complète sans toucher aux montages ;
  *Tout réinitialiser* repart de zéro.
- Édition manuelle (touche **M**) : glisser (aimant 0,5 mm, Alt = 0,01 mm), flèches (0,5 / 5 mm), **R** pivoter
  (ramenée dans la zone imprimable), **L** verrouiller, **Ctrl+D** dupliquer, **Suppr** retirer, sélection au cadre,
  **Ctrl+Z / Ctrl+Y**. Un déplacement qui chevauche ou sort de la zone imprimable est refusé.
- Onglets de feuilles (tirages par montage modifiables, ajout / suppression), aperçu recto / verso, affichage des
  repères, fonds perdus, coupes, zones vides, images, guides R/V.
- Statistiques : feuilles (nettes + gâche), montages, poses par feuille, exemplaires placés / demandés,
  utilisation, chute, surfaces, coût, prix, bénéfice.

### Recto / verso
Retournement **bord long** (miroir gauche-droite), **bord court** (miroir haut-bas) ou sans retournement, calage
verso X / Y. L'éditeur affiche le verso tel qu'il sera imprimé avec le recto vu au travers, et l'écart
d'alignement mesuré.

### Repères (n'empiètent jamais sur un visuel)
Traits de coupe (décalage et longueur réglables), repères de fond perdu, cibles de repérage (milieu des côtés ou
coins pour plotter), gamme de contrôle couleur, identification (n° de projet, nom, feuille n/N, face, tirages,
format, date), guides de massicot dans les marges. Un repère qui n'a pas la place est omis avec un avertissement.

### Découpe
Mi-chair, pleine chair ou les deux ; décalage du tracé ; formes rectangle, coins arrondis, ellipse ou **contour
réel de la transparence** (PNG). Les tracés sont de vrais chemins vectoriels, dans un calque séparé, en tons
directs `CutContour` / `Thru-cut` (noms réglables dans *Paramètres › Auto nesting*).

### Exporter
| Format | Contenu |
|---|---|
| PDF impression | une page par feuille (et par face), MediaBox = taille exacte, calques « Impression » et « Decoupe », repères en couleur de repérage, JPEG intégré sans recompression, PNG en Flate + masque alpha |
| PNG / TIFF | une image par feuille et face au dpi choisi, densité inscrite, transparence conservée |
| SVG | en mm, calques Impression / Repères / découpe |
| PDF / SVG découpe | tracés seuls |

Feuille affichée ou toutes, recto / verso / les deux, avec ou sans repères, poses sélectionnées seulement.
Option **Joindre au dossier de production** : le fichier est enregistré dans les fichiers de l'ordre de production.

### Statuts
Brouillon → En cours → À valider → Validé (BAT) → Exporté → En production → Terminé ; Annulé (motif obligatoire).
- Validation : disposition valide, toutes les quantités placées, un fichier par visuel.
- Toute modification de la disposition après validation renvoie le projet « En cours ».
- **En production** : les feuilles (gâche comprise) sont déduites **une seule fois** du stock de la matière liée
  au papier (unités feuille / pièce, paquet, boîte, lot ou m²), le coût est reporté sur l'ordre de production,
  une ligne est ajoutée à son historique. Une même ligne de commande ne peut pas consommer le papier deux fois.
- Annulation : feuilles remises en stock, coût retiré de l'ordre. Un projet en production ne peut être ni
  modifié ni supprimé.
- Verrou de version : deux onglets ne peuvent pas s'écraser.

---

## 3. Moteur (`assets/js/imposition/impose.js`)

- Encombrement d'une pose = format fini + 2 × max(fond perdu, décalage de découpe) + dégagement propre ;
  la gouttière sépare deux encombrements, jamais contre la marge.
- Capacité d'une feuille : meilleure des grilles (portrait, paysage, colonnes / rangées mixtes) et du MaxRects
  (`assets/js/nesting/engine.js`, heuristiques et tris multiples). À égalité, la grille gagne (coupes alignées).
- Plusieurs visuels : montage proportionnel (« gang », répétitions minimales trouvées par dichotomie) comparé au
  remplissage séquentiel ; le moins de feuilles l'emporte, puis la meilleure utilisation. Aucun placement
  aléatoire n'est retenu sans contrôle.
- Le serveur recontrôle tout à l'enregistrement (`ImpositionService::validateLayout`) : chevauchement, zone
  imprimable, rotation, poses max ; les coûts sont recalculés côté serveur (il fait foi).
- Même fichier pour le navigateur, le Web Worker (`worker.js`) et Node (tests).

---

## 4. Dimensions physiques mesurées

| Contrôle | Attendu | Mesuré |
|---|---|---|
| PDF SRA3 | MediaBox 907,09 × 1 275,59 pt (320 × 450 mm) | identique (`pdfinfo`) |
| PDF 330 × 480 mm | 935,43 × 1 360,63 pt | identique |
| PNG / TIFF SRA3 à 150 dpi | 1 890 × 2 657 px | 1 890 × 2 657 px, 150 dpi → 320,04 × 449,92 mm |
| Recto / verso bord long | verso = miroir horizontal du recto | 99,88 % des pixels superposés (le reste : anticrénelage) |
| Stickers 50 mm, découpe contour | 40 tracés pour 40 poses | 40 / 40, calque `CutContour` |

Pour vérifier : Acrobat › *Propriétés du document › Taille de la page* ; Photoshop › *Taille de l'image* ;
ou imprimez à 100 % (« taille réelle ») et mesurez une carte à la règle.

---

## 5. Données

| Table | Contenu |
|---|---|
| `imposition_papers` | Papiers : format, grammage, prix / feuille ou paquet, impression et encre par face, matière de stock liée, défaut, actif |
| `imposition_projects` | Projet `IMP-AAAA-NNNN` : type, client, vente / ligne, ordre de production / ligne, papier, feuille, marges, gouttière, fond perdu, repères, recto / verso, découpe, coûts, statistiques, statut, validation, consommation, version, auteur |
| `imposition_items` | Visuels : fichiers recto / verso (chemins privés), pixels, transparence, format en mm, fond perdu, quantité, rotation, poses max, espacement, forme |
| `imposition_sheets` | Montages : ordre, tirages, poses, utilisation |
| `imposition_positions` | Poses : visuel, x / y (mm), rotation, verrou |
| `imposition_exports` | Journal des exports : format, face, feuille, dpi, taille, pages, fichier joint à la production |

Fichiers : `storage/uploads/imposition/{projet}/` (nom aléatoire, accès refusé par le serveur web, servis
uniquement après connexion avec `Content-Security-Policy: sandbox`). SVG contenant du script, des gestionnaires
d'événements, des entités XML ou des ressources externes : refusés.

« Remise à zéro › Production » vide aussi les projets d'imposition (les papiers sont conservés).

---

## 6. Retour arrière (rollback)

1. Restaurez la sauvegarde faite avant la mise à jour (*Administration › Sauvegardes › Restaurer*), ou
2. sans perdre les autres données : remettez les fichiers de la version précédente, puis exécutez en SQL
   (phpMyAdmin) :

```sql
DROP TABLE IF EXISTS imposition_exports, imposition_positions, imposition_sheets, imposition_items, imposition_projects, imposition_papers;
ALTER TABLE users DROP COLUMN locale;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code LIKE 'imposition.%');
DELETE FROM permissions WHERE code LIKE 'imposition.%';
DELETE FROM settings WHERE setting_key LIKE 'imposition\_%';
DELETE FROM document_sequences WHERE doc_type = 'imposition_project';
DELETE FROM schema_migrations WHERE version = '2026_12_15_011_smart_imposition';
```

Supprimez ensuite le dossier `storage/uploads/imposition/`.
