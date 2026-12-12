# Auto nesting DTF & sticker

Module de production qui **imbrique automatiquement** des visuels sur un rouleau (film DTF 30 cm, vinyle 100 cm
ou toute autre largeur), calcule la matière, le coût et le prix, et exporte des fichiers d'impression et de découpe
**à la taille réelle**. Il s'intègre aux clients, ordres de production, ventes et au stock existants : aucune
donnée en double.

Menu **Production** : *DTF Auto Nesting*, *Sticker Auto Nesting*, *Projets d'imbrication*, *Calculateur matière*,
*Historique de production*.

---

## 1. Installation / mise à jour

1. Envoyez les fichiers de la version (ZIP) sur l'hébergement, comme pour toute mise à jour.
2. Ouvrez l'application : la migration `database/migrations/2026_12_14_010_auto_nesting.sql` s'applique
   **automatiquement** à la première page (création des 5 tables, supports par défaut, permissions, paramètres).
   Sur une nouvelle installation, l'assistant l'applique aussi.
3. *Paramètres › Auto nesting* : résolution d'export par défaut, seuil d'alerte de résolution, taille maximale
   d'un fichier, durée de l'optimisation maximale, noms des tons directs de découpe (`CutContour`, `Thru-cut`).
4. *Production › Calculateur matière › Supports & tarifs* : vérifiez les prix au mètre (film, encre, impression,
   prix de vente) et **liez chaque support à une matière de stock** pour que la production déduise le stock.
   Unités acceptées pour la matière : `m`, `ml` (mètres consommés), `m2` (largeur × longueur) ou `rouleau`
   (longueur consommée ÷ longueur d'un rouleau, renseignée sur la fiche matière).
5. Taille des fichiers : la limite réelle est la plus petite de `nesting_max_upload_mb`, `upload_max_filesize`
   et `post_max_size` de PHP. Le fichier `.user.ini` fourni fixe 64 Mo ; augmentez-le pour de très gros PNG.

Prérequis navigateur : Chrome, Edge ou Firefox récents (HTML5 Canvas, Web Worker, `CompressionStream`).
La conversion des PDF utilise pdf.js (chargé depuis `cdn.jsdelivr.net`, déjà autorisé par l'application).

### Permissions (attribuées automatiquement, modifiables dans *Rôles*)

| Permission | Accordée à | Rôle |
|---|---|---|
| `nesting.view` | rôles ayant `production.view` | Ouvrir les projets, l'historique, le calculateur |
| `nesting.manage` | rôles ayant `production.view` | Créer, modifier, envoyer des fichiers, exporter |
| `nesting.produce` | rôles ayant `production.status` | Valider / annuler une production (stock + coût) |
| `nesting.settings` | rôles ayant `stock.materials` | Supports et tarifs |

---

## 2. Utilisation

### Créer un projet
- *DTF Auto Nesting* ou *Sticker Auto Nesting* › « Nouveau projet » (client et support facultatifs) ;
- depuis un **ordre de production** ou un **ticket de vente** : bouton « Auto nesting » › DTF ou Sticker
  (le projet est lié à l'ordre et au client ; « Fichiers de la commande / du client » importe leurs PNG, SVG, PDF) ;
- depuis le **calculateur** : « Créer un projet avec ces gabarits » (l'imbrication est lancée à l'ouverture).

### Ajouter les visuels
- Bouton « Ajouter » ou glisser-déposer sur le rouleau : **PNG** (transparence conservée), **SVG**, **PDF** (1re page).
- Taille : celle enregistrée dans le fichier (pHYs du PNG, dimensions du SVG, page du PDF), sinon 300 dpi.
  Modifiable ensuite en cm (proportions verrouillables). La résolution effective est affichée ; elle passe
  en rouge sous le seuil réglé (150 dpi par défaut).
- SVG et PDF sont convertis en PNG d'impression par le navigateur (jusqu'à 600 dpi selon la taille) ;
  l'original reste téléchargeable.
- Gabarit sans fichier : pour chiffrer avant de recevoir les fichiers.

### Imbriquer
- Réglages : largeur du rouleau (fixe en DTF = largeur du support), marges, espacement, longueur maximale,
  rotation 0° / 90°, respect de l'ordre de la liste, mode **Rapide / Équilibré / Optimisation maximale**.
- **Imbrication auto** : calcul dans un Web Worker (l'interface reste fluide).
- Retouches : sélection (clic, Maj+clic, cadre), glisser (aimant 1 mm, Alt = libre), rotation `R`,
  duplication `Ctrl+D`, suppression `Suppr`, flèches (1 mm / Maj 1 cm), annuler / rétablir `Ctrl+Z` / `Ctrl+Y`,
  zoom molette + Ctrl, déplacement de la vue Espace + glisser. Un déplacement qui chevaucherait ou sortirait
  de la zone imprimable est refusé.
- Barre du bas : exemplaires placés / restants, longueur utilisée, surface, chute, % d'utilisation, coût,
  coût par exemplaire, prix et marge.
- `Ctrl+S` ou « Enregistrer » (enregistrement automatique toutes les 60 s). Le serveur **revérifie** la
  disposition (chevauchement, zone, rotation, quantités) et recalcule les statistiques qui font foi.
  Deux postes ne peuvent pas s'écraser : le second reçoit « projet modifié entre-temps ».

### Stickers : découpe
- Modes : sans découpe, mi-chair (kiss-cut), pleine chair (die-cut), mi-chair + pleine chair.
- Fond perdu et décalage de la découpe (cm). Forme par visuel : **contour du visuel** (calculé sur la
  transparence du PNG, trous bouchés, lissé), rectangle, rectangle arrondi, ellipse.
- Les traits sont exportés en tons directs (noms réglables) reconnus par les RIP / traceurs.

### Exporter
| Format | Contenu |
|---|---|
| PDF | Page = rouleau à la taille exacte (1 cm = 28,3465 pt ; `UserUnit` au-delà de 508 cm), images PNG intégrées avec transparence, traits de découpe en ton direct + surimpression (sticker) |
| PDF découpe seule | Seulement les traits de découpe |
| PNG | Transparent, résolution choisie, densité (pHYs) inscrite dans le fichier |
| TIFF | RGBA compressé (Deflate), résolution inscrite |
| SVG | Largeur / hauteur en cm, coordonnées en mm, images intégrées, calque de découpe (sticker) |
| SVG découpe seule | Seulement les contours (pour le logiciel du traceur) |

« Visuels sélectionnés » exporte uniquement la sélection. Chaque export est journalisé (`nesting_exports`).
Largeur maximale d'un PNG / TIFF : 32 000 px (ex. 100 cm à 812 dpi) ; l'écran d'export indique la taille en pixels.

### Valider la production
Menu « ⋯ › Valider la production » : choisissez l'ordre de production (ceux du client sont proposés), puis valider.
- la longueur réellement utilisée est déduite du stock de la matière liée au support (mouvement « consommation ») ;
- son coût est ajouté au **coût réel de l'ordre de production** et une ligne est écrite dans son historique ;
- une ligne est inscrite dans *Historique de production* (exemplaires, longueur, surfaces, coût, prix) ;
- une réimpression doit être confirmée ; une production peut être **annulée** avec un motif (matière remise en stock).

---

## 3. Moteur d'imbrication (`assets/js/nesting/engine.js`)

- Algorithme **MaxRects** (rectangles libres maximaux, découpe + élagage) en unités entières de 0,01 mm.
- Heuristiques : Bottom-Left, Best Short Side Fit, Best Area Fit, Contact Point, « top » ; tris par aire,
  plus grand côté, hauteur, largeur, périmètre ou ordre de la liste.
- **Rapide** : une passe. **Équilibré** : toutes les combinaisons tri × heuristique, puis 2e passe
  (compactage par gravité et réinsertion de la fin du rouleau). **Maximum** : recherche aléatoire supplémentaire
  pendant le temps réglé. Le meilleur résultat = la plus petite longueur, puis la plus grande compacité.
- Espacement : chaque encombrement et la largeur utile sont augmentés de l'espacement (aucun espacement perdu
  en bordure). Encombrement sticker = visuel + 2 × max(fond perdu, décalage de découpe).
- Le même fichier fonctionne dans le navigateur, dans le Web Worker (`worker.js`) et sous Node (tests).

---

## 4. Vérifier les dimensions physiques

Les tests automatisés et les essais de livraison ont mesuré :

| Contrôle | Attendu | Mesuré |
|---|---|---|
| PNG 30 × 65,26 cm à 150 dpi | 1 772 × 3 854 px, pHYs 5 906 px/m | 1 772 × 3 854 px, 150,01 dpi → 30,003 × 65,256 cm |
| TIFF identique | 1 772 × 3 854 px, 150 dpi, RGBA | identique |
| PDF | MediaBox 850,39 × 1 849,89 pt | identique |
| SVG | `width="30cm" height="65.26cm"` | identique |
| Rendu PDF vs PNG | mêmes pixels | 0,86 % de pixels différents (anticrénelage des bords) |
| 44 exemplaires DTF | centre de chaque exemplaire opaque à sa position | 44 / 44 |
| Vinyle 100 cm, 220 stickers | 220 contours `CutContour`, chacun dans son emplacement | 220 / 220 |

Pour vérifier vous-même : exportez un PDF, ouvrez-le dans Acrobat (*Propriétés du document › Taille de la page*)
ou imprimez une règle de test ; dans Photoshop, *Image › Taille de l'image* d'un PNG / TIFF affiche les cm et la résolution.

---

## 5. Données

| Table | Contenu |
|---|---|
| `nesting_materials` | Supports : type, largeur, matière de stock liée, prix au mètre (support, impression), encre au m², prix de vente |
| `nesting_projects` | Projet `NST-AAAA-NNNN` : type, client, vente, ordre de production, support, réglages, coûts, statistiques, statut, version |
| `nesting_items` | Visuels : fichiers (chemins privés), pixels, transparence, taille en cm, quantité, rotation, forme de découpe, positions (JSON) |
| `nesting_exports` | Journal des exports (format, portée, dpi, dimensions, taille) |
| `nesting_production_logs` | Productions et annulations (stock déduit, consommation liée, coût, prix) |

Les fichiers sont stockés dans `storage/uploads/nesting/<projet>/` (nom aléatoire, hors web, type vérifié par
le contenu, SVG contrôlé, PNG limité à 30 000 px de côté / 200 Mpx) et servis uniquement aux utilisateurs
autorisés, avec `Content-Security-Policy: sandbox`.
La remise à zéro « Production » vide les projets (les supports et tarifs sont conservés).
