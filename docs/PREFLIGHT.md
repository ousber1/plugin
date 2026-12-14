# Contrôle des fichiers d'impression (preflight)

Menu **Production › Contrôle des fichiers**. Chaque fichier client déposé est analysé, noté sur 100, corrigé
automatiquement quand c'est possible, puis validé ou refusé avant la production. Le module réutilise les clients,
devis, ordres de production, utilisateurs et rôles existants.

## 1. Formats et analyse

| Format | Ce qui est lu (PHP pur, aucun outil serveur requis) |
|---|---|
| PDF | version, chiffrement, pages, MediaBox / CropBox / TrimBox / BleedBox, rotation, polices (incorporées ou non, sous-ensembles), images (pixels, couleurs, profil ICC, ppp effectif à chaque placement), couleurs RVB / CMJN / gris / Lab / tons directs, surimpression (dont blanc en surimpression), transparence, épaisseur des traits, textes près du bord, annotations, liens externes, OutputIntent / PDF/X, fichier tronqué |
| PNG / JPG / TIFF | dimensions, ppp déclarés, mode couleur (dont CMJN), profondeur, transparence réellement utilisée, profil ICC, pages TIFF, compression, fichier tronqué ou endommagé, couleur des bords |
| SVG | format en mm, textes non vectorisés, images intégrées, liens externes, tracés de découpe, contenu dangereux (script, `on*`, entités) |

## 2. Profils de production

9 profils de départ, modifiables dans **Production › Profils de contrôle** : impression numérique (défaut), cartes
de visite & flyers, stickers & étiquettes, éco-solvant, bâches grand format, DTF, tableaux muraux, découpe laser,
impression + découpe à la forme. Chacun règle : ppp minimum et recommandé, fond perdu, marge de sécurité,
tolérance de format, mode couleur attendu, sévérité des RVB / tons directs / polices / transparence /
surimpression, transparence obligatoire (DTF), vectoriel obligatoire et tracé de découpe (nom du ton direct),
épaisseur de trait, nombre de pages, formats acceptés et taille maximale.

Un produit peut avoir son profil (champ « Profil de contrôle » de la fiche produit) : il est proposé
automatiquement depuis un ordre de production.

## 3. Note et résultat

Note = 100 − 20 par erreur − 5 par avertissement (minimum 0). Résultat : **Conforme**, **Avec avertissements**
ou **Bloquant** (au moins une erreur). Les anomalies sont stockées en code + paramètres et traduites à l'affichage
(français ou arabe).

## 4. Corrections automatiques

L'original n'est **jamais** modifié : chaque correction crée une nouvelle version, contrôlée à son tour, et
est enregistrée (qui, quand, paramètres, versions source et résultat).

| Correction | Fichiers | Confirmation |
|---|---|---|
| Fond perdu par miroir des bords (contenu vectoriel conservé) | PDF, PNG, JPG | non |
| Fond perdu par agrandissement depuis le centre | PDF | **oui** |
| Définir TrimBox / BleedBox (le fond perdu est déjà dans la page) | PDF | non |
| Corriger les ppp déclarés (sans rééchantillonnage) | PNG, JPG | non |
| Niveaux de gris | PNG, JPG | **oui** |
| Conversion CMJN avec profil ICC | PNG, JPG, TIFF | **oui** — disponible seulement si l'extension PHP **Imagick** est installée **et** qu'un profil est déposé dans `storage/preflight/icc/cmyk.icc` |

Aucune conversion de couleurs n'est simulée : sans Imagick et profil ICC, l'option est affichée comme
indisponible. Les PDF et SVG ne sont jamais convertis en CMJN. Les annotations d'un PDF ne sont pas reprises
dans la copie corrigée ; un PNG 16 bits devient 8 bits.

## 5. Décision et production

- **Valider** (permission `preflight.approve`) : impossible s'il reste des erreurs, sauf avec la permission
  `preflight.override` et un motif écrit. Le validateur et la date sont enregistrés ; la version validée est
  jointe automatiquement aux fichiers de l'ordre de production lié (type « artwork »).
- **Refuser** / **Demander une correction** : commentaire obligatoire ; envoi au client par WhatsApp ou e-mail.
- **Remplacer le fichier** : nouvelle version contrôlée, l'historique est conservé.
- **Blocage de la production** (réglage `preflight_block_production`, activé par défaut) : un ordre de production
  ne peut pas passer en fabrication tant qu'un contrôle lié est bloquant. Réglage optionnel
  `preflight_require_for_production` : exiger au moins un fichier validé.
- Depuis un ordre de production ou un devis : menu **Contrôle fichiers** (nouveau contrôle pré-rempli, contrôle d'un
  fichier déjà joint, liste des contrôles liés).

## 6. Rapport

Bouton **Rapport PDF** : note, compteurs, fichier, profil, vignette, anomalies avec conseils, corrections et
décision. Le rapport PDF est toujours en français (le moteur PDF ne met pas en forme l'arabe) ; l'interface,
elle, est en français ou en arabe (bouton de langue).

## 7. Sécurité

- Type détecté par la signature du fichier et extension obligatoirement cohérente ; exécutables, scripts PHP et
  SVG actifs refusés ; taille limitée (profil, réglage `preflight_max_mb` et limites PHP).
- Noms aléatoires (`AAAA/MM/<32 hex>.ext`) dans `storage/preflight/`, inaccessible depuis le web ; les fichiers
  sont servis par l'application après contrôle des droits, avec une CSP `sandbox`.
- Permissions : `preflight.view`, `preflight.inspect`, `preflight.approve`, `preflight.override`,
  `preflight.settings`. À l'installation : administrateur et gérant ont tout ; les rôles ayant la production ou
  le POS peuvent voir et contrôler ; ceux qui modifient la production peuvent valider.
- Chaque action est inscrite dans l'historique du dossier et dans le journal d'activité.

## 8. Aperçu

L'aperçu est dessiné dans le navigateur (pdf.js 3.11.174, UTIF 3.1.0 et pako 2.1.0 depuis cdn.jsdelivr.net) avec
les repères format fini / fond perdu / zone de sécurité. Le serveur n'a besoin d'aucun outil externe.

## 9. Tables (migration `2026_12_19_015_preflight`)

`preflight_profiles`, `preflight_jobs` (dossier PF-AAAA-NNNN : client, devis, ordre de production, profil,
format attendu, statut, validateur), `preflight_results` (une ligne par version de fichier : analyse, note),
`preflight_issues`, `preflight_corrections`, `preflight_history`. Colonne ajoutée : `products.preflight_profile_id`.

**Remise à zéro** : le groupe « Production » efface aussi les contrôles ; les profils sont conservés.

## 10. Installation

Envoyez le ZIP sur l'hébergement : la migration s'applique au premier chargement. Extensions PHP : `gd`, `zlib`,
`fileinfo` (présentes sur cPanel). Optionnel : `imagick` + profil ICC pour la conversion CMJN. Pour les gros
fichiers, augmentez `upload_max_filesize` et `post_max_size` (la page des profils affiche les limites actuelles).

## 11. Tests

`php tests/run.php --filter=Preflight` — 13 tests : analyse PDF (boîtes, polices, images, couleurs, tons directs,
surimpression, transparence, découpe), tolérance et orientation, multipage, fichiers corrompus et dangereux, SVG
avec script, corrections PDF (dimensions vérifiées) et raster, original intact, validation / refus / dérogation,
blocage de l'ordre de production, fichier joint à la production, profils ; par HTTP : envoi réel, CSRF,
permissions par rôle, fichier d'un autre dossier refusé, stockage non public, rapport PDF.

## 12. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
ALTER TABLE products DROP FOREIGN KEY fk_products_pf_profile;
ALTER TABLE products DROP COLUMN preflight_profile_id;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS preflight_history, preflight_corrections, preflight_issues, preflight_results, preflight_jobs, preflight_profiles;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'preflight');
DELETE FROM permissions WHERE module = 'preflight';
DELETE FROM settings WHERE setting_group = 'preflight';
DELETE FROM notification_settings WHERE type IN ('preflight_failed', 'preflight_approved');
DELETE FROM document_sequences WHERE doc_type = 'preflight';
DELETE FROM schema_migrations WHERE version = '2026_12_19_015_preflight';
```

Supprimez ensuite le dossier `storage/preflight/`. Les fichiers déjà joints aux ordres de production restent.
