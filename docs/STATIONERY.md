# Smart Stationery & Document Designer

Module de conception et de production de papeterie et de documents d'entreprise (en-têtes, cartes de visite,
factures, bons, carnets numérotés et autocopiants, documents médicaux autorisés, documents sectoriels) intégré au
POS HO CREATIVE. Il réutilise les clients, produits, devis, bons de commande, ordres de fabrication, stock, papiers
et machines (module Imposition), le BAT client (Client Proof Approval Pro), l'espace client (Smart Order Portal Pro),
les notifications et l'intégration WhatsApp existantes. Aucun client, commande, facture ou stock n'est dupliqué.

Menu : **Smart Stationery** (14 pages) — Tableau de bord, Nouveau document, Catalogue, Design Studio, Bibliothèque
de modèles, Profils clients, Carnets & NCR, Numérotation, BAT & approbations, File de production, Calculateur de
coût, Portail B2B, Rapports, Réglages. Côté client : **Papeterie** dans l'espace `/client`.

## 1. Flux de travail

1. **Nouveau document** : choisir le type (46 types en 5 familles et 11 secteurs), le client et le profil de
   marque, puis un modèle (65 modèles de base, modèles du client, favoris, récents) ou la mise en page automatique.
2. **Design Studio** (SVG, en mm) : texte, image / logo, rectangle, ellipse, ligne, QR code, code-barres,
   tableau, champs dynamiques `{{…}}`. Déplacer, redimensionner, pivoter, aligner / répartir, grouper,
   verrouiller, masquer, calques, dupliquer, annuler / rétablir (Ctrl+Z / Ctrl+Y), zoom, règles, grille et
   magnétisme avec repères, recto / verso, fond perdu, zone de sécurité, numéros de page, polices personnalisées,
   texte arabe (RTL, façonnage) et bilingue. Enregistrement automatique (90 s) avec contrôle de version
   (deux personnes ne peuvent pas s'écraser).
3. **Contrôle** (preflight) : format, fond perdu, éléments hors page / coupés / hors zone de sécurité, texte vide
   ou trop petit, débordement, image manquante ou basse résolution, QR trop petit, champ inconnu ou vide, numéro
   manquant, verso vide, document médical non vérifié.
4. **BAT** : chaque envoi fige une version (empreinte SHA-256) et l'envoie par le module BAT client (lien sécurisé
   qui expire, e-mail / WhatsApp). L'accord du client approuve **cette** version ; une modification ultérieure de la
   mise en page exige un nouveau BAT.
5. **Chiffrage** : coûts aux tarifs réels (papiers et machines du POS + réglages de façonnage), gâche, marge,
   prix imposé avec motif (droit `stationery.pricing.edit`).
6. **Devis** ou **Commande** : un devis POS ou un bon de commande + un ordre de fabrication, **une seule fois**
   (verrou en base). Impossible sans accord client ni série de numérotation pour un document numéroté.
7. **Production** : étapes prêt → impression → finition → contrôle qualité → prêt à livrer → livré, pilotées sur
   l'ordre de fabrication POS (ses contrôles BAT / fichiers s'appliquent). L'impression exige la checklist
   (format, coordonnées, numérotation, papier). Le PDF d'impression est joint à l'ordre de fabrication.
8. **Recommande** en un clic (même version approuvée) depuis la fiche ou l'espace client.

## 2. Numérotation

Séries indépendantes (par client et / ou type) : préfixe, suffixe, séparateur, chiffres, premier / dernier numéro,
format libre (`{prefix} {suffix} {sep} {n} {yyyy} {yy} {mm}`), remise à zéro annuelle. Le moteur réutilise les
séries verrouillées de Smart Numbering : une plage est réservée sous verrou (`SELECT … FOR UPDATE` + contraintes
uniques), jamais réattribuée même annulée. Le rapport de série signale trous, chevauchements et doublons (contrôle
direct dans le moteur) et garde l'historique.

## 3. Carnets et NCR

Carnets A4 / A5 / A6 / sur mesure : jeux par carnet, nombre de carnets, 1 à 6 exemplaires par jeu (couleur de
papier, libellé FR / AR, numéro imprimé ou non par exemplaire), autocopiant, perforation (ligne / souche),
reliure, couverture, dos, pelliculage. Le même numéro figure sur tous les exemplaires d'un jeu. Le calcul donne
jeux, feuillets, faces, poses par feuille, feuilles machine, gâche, couvertures, reliures et numéros imprimés.
Imposition SRA3 / A3 / A4 / A3+ avec ordre « coupe et empilage » (après massicotage chaque pile reste dans l'ordre).

## 4. Documents médicaux

Réservés aux professionnels de santé dont le profil a été **vérifié** par un utilisateur ayant le droit
`stationery.medical.verify` (pièce présentée, auteur, date). Le système n'invente jamais d'ordonnance, de
diagnostic, de titre, de signature ou de cachet : seuls le titre, la spécialité et le n° d'inscription fournis et
vérifiés sont imprimés. Toute modification de ces données annule la vérification ; la création, le BAT et
l'impression sont alors bloqués. Les modèles médicaux sont masqués dans l'espace client tant que le profil n'est
pas vérifié.

## 5. Portail B2B

Dans l'espace client existant (`/client/papeterie`) : modèles autorisés avec aperçu à ses propres coordonnées
(filigrane « APERÇU »), commande d'un modèle, demande sur mesure avec logo, recommande, suivi des demandes et des
créations, ouverture du BAT. Chaque lecture est filtrée sur le client du compte ; un modèle propre à un client est
invisible pour les autres (404). Droits par client (commander, sur mesure, recommander, modèles masqués) sur la
fiche du profil. Limite : 15 demandes par heure et par compte.

## 6. Exports

- PDF BAT (filigrane) et PDF d'impression aux dimensions exactes (TrimBox / BleedBox, traits de coupe, polices
  incorporées) : `HO-[CLIENT]-[DOCUMENT]-[COMMANDE]-[VERSION].pdf`.
- SVG vectoriel (QR et codes-barres en tracés), PNG / JPEG 300 dpi produits dans le navigateur depuis le SVG.
- Imposition PDF ; rapports CSV (protégé contre l'injection de formules) et PDF.

## 7. Base de données

Migration `database/migrations/2026_12_24_020_stationery.sql` (19 tables, aucune table existante modifiée) :

| Table | Rôle |
|---|---|
| `stationery_categories`, `stationery_document_types` | familles, secteurs et 46 types (format, faces, numéroté, carnet, médical, produit POS) |
| `stationery_customer_profiles` | profils de marque (plusieurs par client), identifiants légaux, couleurs, police, vérification médicale |
| `stationery_fonts` | polices TTF importées |
| `stationery_templates`, `_template_versions`, `_template_favorites` | bibliothèque, versions, favoris |
| `stationery_designs`, `stationery_design_versions` | créations et versions figées (empreinte, contrôle, BAT) |
| `stationery_numbering_series`, `stationery_numbering_reservations` | séries papeterie (adossées à `serial_numbering_series`) et plages |
| `stationery_carnet_specs`, `stationery_carnet_copies` | configuration des carnets et exemplaires NCR |
| `stationery_costings` | historique des chiffrages |
| `stationery_imposition_jobs` | impositions générées |
| `stationery_production_checklists` | checklist de production |
| `stationery_portal_requests`, `stationery_customer_permissions` | demandes B2B et droits par client |
| `stationery_activity_logs` | journal de toutes les actions |

BAT, approbations, commentaires et versions client utilisent les tables du module BAT (`client_proofs…`) ; devis,
commandes, ordres de fabrication et stock utilisent les tables POS : pas de tables `stationery_proofs`,
`stationery_approvals`, etc. en double. Séries de documents `PAP-AAAA-00001` et `PAPW-AAAA-00001`.

## 8. Permissions

`stationery.view`, `.create`, `.edit`, `.delete`, `.templates.manage`, `.pricing.view`, `.pricing.edit`,
`.numbering.manage`, `.approvals.manage`, `.production.manage`, `.export`, `.portal.manage`, `.medical.verify`.
Administrateur et gérant : tout ; graphiste : conception, modèles, numérotation, BAT, export, portail ;
production : vue, production, export ; caisse : vue, création, prix (lecture).

## 9. Installation (cPanel)

1. Sauvegardez la base (phpMyAdmin › Exporter) et les fichiers.
2. Copiez les fichiers de l'archive par-dessus l'installation (le dossier `config/` n'est pas écrasé).
3. Ouvrez l'application en administrateur : la migration s'applique automatiquement (ou importez le fichier SQL
   de la migration dans phpMyAdmin).
4. Vérifiez que `storage/stationery/` est accessible en écriture (créé automatiquement, protégé par `.htaccess`).
5. Réglages › renseignez les tarifs de façonnage ; vérifiez les prix des papiers et machines (module Imposition).
6. Catalogue › associez chaque type de document à un produit POS (sinon une ligne libre est utilisée).
7. Aucune extension PHP supplémentaire (GD, mbstring et zlib déjà requises). Pas de Node.js ni de processus
   permanent.

## 10. Guide d'utilisation (français)

- **Créer** : Smart Stationery › Nouveau document › type › client › modèle › « Créer et ouvrir le studio ».
- **Concevoir** : panneau de gauche pour ajouter des éléments et des champs, panneau de droite pour les propriétés,
  calques et la page. Glisser pour déplacer, poignées pour redimensionner / pivoter, Maj pour la sélection
  multiple, flèches pour déplacer au millimètre.
- **Contrôler** puis **Envoyer le BAT** depuis la fiche ; le statut passe en « BAT en attente ».
- Après accord : onglet **Coût & prix** › Enregistrer le prix ; onglet **Numérotation** › réserver la plage ;
  **Commander** ; suivre la production et cocher la checklist.
- **Carnets** : onglet Carnet de la fiche (exemplaires, couleurs, reliure) ; le calcul se met à jour.

## 11. دليل الاستخدام (العربية)

- **إنشاء وثيقة**: القرطاسية الذكية › وثيقة جديدة › نوع الوثيقة › الزبون › النموذج › «إنشاء وفتح الاستوديو».
- **التصميم**: اللوحة اليسرى لإضافة العناصر والحقول الديناميكية، واللوحة اليمنى للخصائص والطبقات والصفحة. اسحب
  العنصر لتحريكه، واستعمل المقابض لتغيير الحجم أو التدوير، وزر Shift للتحديد المتعدد. يدعم النص العربي من اليمين
  إلى اليسار والوثائق الثنائية اللغة.
- **الفحص ثم إرسال النموذج (BAT)** من صفحة التصميم؛ تصبح الحالة «في انتظار المصادقة» ويتوصل الزبون برابط آمن.
- بعد موافقة الزبون: تبويب **التكلفة والسعر** › حفظ السعر؛ تبويب **الترقيم** › حجز نطاق الأرقام؛ ثم **طلب** لإنشاء
  طلبية الزبون وأمر الإنتاج مرة واحدة فقط.
- **الدفاتر**: تبويب الدفتر (عدد النسخ، ألوان الورق، التجليد)؛ نفس الرقم يظهر على كل نسخ المجموعة.
- **الوثائق الطبية**: لا تُنجز إلا لمهنيي الصحة الذين تم التحقق من ملفاتهم. النظام لا ينشئ أبدًا وصفة أو تشخيصًا
  أو توقيعًا أو ختمًا.
- **بوابة الشركات**: يطلب الزبون من فضائه (القرطاسية) نموذجًا جاهزًا أو تصميمًا خاصًا أو إعادة طلب، ويتابع طلباته.
- اللغة: زر «العربية / Français» أعلى كل صفحة من صفحات الوحدة.

## 12. Tests

`php tests/run.php --filter=Stationery` : 7 tests d'intégration (`StationeryTest`) et 3 HTTP
(`StationeryHttpTest`) — modèles de base, profils, création → BAT → accord → commande unique → checklist →
production, carnet NCR 2 × 25 × 3 = 150 pages PDF, coûts, numérotation (plages contiguës, chevauchement refusé,
trou détecté, annulation jamais réattribuée), règle médicale, SVG sûr, contrôle, imposition, isolation du portail,
droits, conversion unique, rapports et CSV, toutes les pages, rôles, CSRF, conflit de version du studio.

## 13. Sauvegarde et retour arrière

Sauvegardez la base et `storage/stationery/` avant toute mise à jour. Pour retirer le module : restaurez les
fichiers précédents puis exécutez :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS stationery_activity_logs, stationery_customer_permissions, stationery_portal_requests, stationery_production_checklists,
  stationery_imposition_jobs, stationery_costings, stationery_carnet_copies, stationery_carnet_specs, stationery_numbering_reservations,
  stationery_design_versions, stationery_designs, stationery_numbering_series, stationery_template_favorites, stationery_template_versions,
  stationery_templates, stationery_fonts, stationery_customer_profiles, stationery_document_types, stationery_categories;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'stationery');
DELETE FROM permissions WHERE module = 'stationery';
DELETE FROM settings WHERE setting_group = 'stationery';
DELETE FROM document_sequences WHERE doc_type IN ('stationery_design', 'stationery_request');
DELETE FROM notification_settings WHERE type LIKE 'stationery\_%';
DELETE FROM wa_automations WHERE code = 'stationery_ready';
DELETE FROM schema_migrations WHERE version = '2026_12_24_020_stationery';
```

Supprimez ensuite `storage/stationery/`. Les devis, commandes, ordres de fabrication, BAT et séries de numéros
créés restent dans le POS (documents normaux). Script exécuté sur une copie de la base : 208 → 189 tables, clients,
commandes et BAT intacts ; la migration se réapplique ensuite sans erreur (46 types, 13 permissions).

## 14. Limites connues

- Couleurs exportées en RVB : la conversion CMJN est faite par le RIP de l'imprimante (signalé par le contrôle).
- Le SVG référence les polices par leur nom (non incorporées) ; le PDF, lui, incorpore les polices.
- E-mail et WhatsApp utilisent les réglages existants ; sans serveur SMTP / compte WhatsApp, les envois sont
  journalisés en échec.
