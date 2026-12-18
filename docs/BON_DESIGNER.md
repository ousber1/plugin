# BON DESIGNER PRO — bons A5 en deux exemplaires

Menu **Bon Designer**. Le module sert à concevoir, numéroter, remplir et imprimer des bons professionnels
(commande, livraison, réception, travail, fabrication, sortie, réparation, dépôt, paiement) sans logiciel de PAO.
Il réutilise les utilisateurs, rôles, clients, devis, commandes et paramètres société existants.

> **Règle non négociable** : chaque bon compte toujours **exactement deux pages A5** (148 × 210 mm, portrait) :
> page 1 **ORIGINAL — COPIE SOCIÉTÉ**, page 2 **DUPLICATA — COPIE CLIENT**, avec le même numéro et les mêmes
> données. Le moteur refuse tout modèle qui n'a pas deux pages ; la base l'impose aussi (`page_no IN (1, 2)`,
> clé unique `document_id + page_no`).

## 1. Navigation

| Page | Rôle |
|---|---|
| Tableau de bord | chiffres (modèles, bons, pages, impressions), dernières générations, accès rapide |
| Profil société | nom FR / AR, activité, adresses, téléphones, e-mail, site, ICE, IF, RC, logo, couleurs, slogan. Saisi une fois, repris dans tous les bons (y compris les modèles existants, sans les redessiner) |
| Concepteur | éditeur visuel A5 glisser-déposer |
| Bibliothèque | 9 modèles prêts à l'emploi, création, duplication, archivage, export / import JSON |
| Numérotation | séries (préfixe, suffixe, chiffres, départ, modèle par défaut), aperçu en direct |
| Lot | génération en masse (plage ou quantité) avec aperçu des numéros, des conflits et de l'ordre des pages |
| Export PDF | liste des bons, recherche, sélection, impression d'une plage d'une série |
| Historique | impressions et générations (qui, quand, quoi, combien de pages) |
| Réglages | mode d'impression par défaut, plafond d'un lot, marge de sécurité |

La langue (FR / AR, RTL) se change en haut de chaque page du module.

## 2. Concepteur

- **Gauche** : éléments (titre, texte, numéro, étiquette de copie, bloc société, mentions légales, logo, image,
  icône, rectangle, bandeau, ellipse, lignes, tableau, QR code, code-barres), champs personnalisés, calques.
- **Centre** : canevas A5 exact (mm), onglets **Page 1 — Original** / **Page 2 — Duplicata**, zoom, grille
  aimantée (Alt pour la désactiver), repères de centre, zone de sécurité, aperçu « données d'exemple ».
- **Droite** : position, dimensions, typographie (Sans, Serif, Mono, FR + AR), couleurs (dont jetons
  « couleur principale / secondaire » liés au profil société), visibilité (les deux pages, original, duplicata),
  verrouillage, réglages du champ ou de la page quand rien n'est sélectionné.
- **Barre** : enregistrer (contrôle de version : deux personnes ne s'écrasent pas), annuler / rétablir, dupliquer,
  aperçu PDF, **Synchroniser la mise en page**, export PDF. Raccourcis : Ctrl+S, Ctrl+Z / Y, Suppr, flèches
  (Maj = 5 mm), Ctrl+D.
- **Synchroniser** recopie dans la page 2 les éléments et positions de la page 1 **sans toucher** aux réglages
  propres à la copie : étiquette, couleur d'accent, pied de page, éléments marqués « propre à cette copie ».
- Contrôle automatique : éléments hors page ou dans la marge de sécurité, chevauchements, champ obligatoire absent,
  tableau trop haut, etc. Affiché sous le canevas et à l'enregistrement.

## 3. Champs personnalisés

Types : texte, nombre, date, case à cocher, liste, signature, image, QR code, code-barres (Code 128), texte libre,
bloc client, bloc livraison, bloc paiement. Pour chacun : libellé FR / AR, obligatoire, visible, valeur par
défaut, alignement, police et couleur, page(s) d'affichage. Les champs obligatoires sont exigés au remplissage.

## 4. Tableau des articles

Colonnes par défaut : Code article, Quantité, Désignation, Prix unitaire, Total. Colonnes ajoutables, renommables
(FR / AR), redimensionnables, réordonnables ; nombre et hauteur des lignes, couleurs d'en-tête. Calculs :
total de ligne = quantité × prix unitaire ; sous-total, remise, TVA (taux par défaut), acompte, reste et total TTC
activables séparément ; montant en lettres (« Arrêté le présent bon à la somme de … dirhams »).

## 5. Numérotation

Un numéro = un bon = deux pages. Le compteur est stocké en base, verrouillé (`SELECT … FOR UPDATE`) pendant chaque
génération et protégé par une clé unique `(series_id, number)` : aucun doublon même si plusieurs personnes
génèrent en même temps (testé avec 4 lots simultanés). Le compteur survit à la déconnexion et au redémarrage.
Un bon annulé garde son numéro (il n'est jamais réattribué). Générer une plage déjà utilisée est refusé avec la
liste des conflits.

## 6. Lot et impression

Exemple : 500 bons BC-0001 → BC-0500 = 500 bons, 1 000 pages A5, dans l'ordre
`BC-0001 original, BC-0001 duplicata, BC-0002 original, …`.

Options d'impression : **les deux copies (par défaut)**, original seul, duplicata seul ; un bon, une sélection,
un lot, ou une plage d'une série. Aucune imposition par défaut ; l'option « 2 A5 sur A4 » n'est appliquée que si
elle est cochée explicitement. Le PDF est à la taille exacte A5 (419,528 × 595,276 pt), avec
`/PrintScaling /None` pour éviter la mise à l'échelle par le lecteur : imprimez en **taille réelle (100 %)**.
Chaque impression ou téléchargement est enregistré dans l'historique.

**Bon rempli** : saisie client / livraison / paiement / articles (ou import d'un devis ou d'une commande
existants), numéro attribué à l'enregistrement, totaux calculés et figés.

## 7. Moteur PDF

Écrit en PHP pur (aucune bibliothèque externe) : polices DejaVu Sans / Serif / Mono incorporées en sous-ensembles
(licence dans `assets/fonts/bon/`), mise en forme arabe (formes contextuelles, ligatures lam-alef) et texte
bidirectionnel, copier-coller correct (ToUnicode), images PNG / JPEG / WebP / GIF (transparence conservée), QR
code, Code 128. Le contenu d'une page de modèle est mis en cache pendant un lot : 1 000 pages se génèrent en
quelques secondes.

## 8. Tables (migration `2026_12_20_016_bon_designer`)

`bon_templates`, `bon_template_pages` (2 par modèle), `bon_template_elements` (mise en page JSON),
`bon_custom_fields`, `bon_numbering_series`, `bon_generation_logs`, `bon_generated_documents`,
`bon_generated_pages` (2 par bon), `bon_print_history`. Permissions `bon.view`, `bon.generate`, `bon.design`,
`bon.settings`. Paramètres `bon_default_print_mode`, `bon_max_batch`, `bon_safe_margin` et nouveaux champs société
(`business_name_ar`, `business_activity_ar`, `business_address_ar`, `business_phone2`, `business_slogan`,
`brand_color_primary`, `brand_color_secondary`).

Droits par défaut : administrateur et gérant ont tout ; les rôles ayant accès au point de vente peuvent voir,
générer et imprimer ; le graphiste peut voir et concevoir.

## 9. Installation

Envoyez le ZIP sur l'hébergement : la migration s'applique au premier chargement. Extensions PHP : `mbstring`,
`zlib`, `gd` (présentes sur cPanel). Le dossier `storage/bon_designer/` (images des modèles) est créé
automatiquement et n'est pas servi directement ; les images passent par l'application après contrôle des droits.

## 10. Tests

`php tests/run.php --filter=BonDesigner` — 16 tests, couvrant les 15 tests d'acceptation : modèle A5, logo
automatique, champs, pages indépendantes et synchronisation, 100 bons = 200 pages dans l'ordre, même numéro sur les
deux copies, dimensions A5 exactes (pdfinfo), typographie FR / AR (pdftotext), rien de coupé, modes d'impression et
historique, continuité de la numérotation, réédition d'un modèle, bon rempli (totaux, montant en lettres,
codes-barres), import d'un devis ; par HTTP : permissions par rôle, CSRF, enregistrement avec conflit de version,
aperçu PDF, export / import, lot, impression, annulation, 4 lots simultanés sans doublon.

## 11. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS bon_print_history, bon_generated_pages, bon_generated_documents, bon_generation_logs,
  bon_numbering_series, bon_custom_fields, bon_template_elements, bon_template_pages, bon_templates;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'bon_designer');
DELETE FROM permissions WHERE module = 'bon_designer';
DELETE FROM settings WHERE setting_group = 'bon_designer';
-- facultatif : champs société ajoutés par le module
DELETE FROM settings WHERE setting_key IN ('business_name_ar', 'business_activity_ar', 'business_address_ar',
  'business_phone2', 'business_slogan', 'brand_color_primary', 'brand_color_secondary');
DELETE FROM schema_migrations WHERE version = '2026_12_20_016_bon_designer';
```

Supprimez ensuite le dossier `storage/bon_designer/`. Ce script a été exécuté sur une copie de la base : tables,
droits et paramètres retirés, le reste intact, et la migration se réapplique ensuite sans erreur.
