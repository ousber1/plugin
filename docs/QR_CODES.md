# Smart QR Code Generator

Générateur de QR codes intégré à HO CREATIVE POS : 16 types de contenu, design de marque, QR statiques et
dynamiques, campagnes, génération en masse, planches d'impression, modèles et statistiques de scans.
Menu **QR codes** dans la barre latérale (9 pages) ; encart « QR codes » sur les fiches client, produit et
bon de commande ; rubrique « QR codes » dans l'espace client B2B.

**Règle de production :** un QR n'est marqué « prêt » (exportable, envoyable en production) qu'après un
**vrai décodage** de l'image rendue, dont le texte doit être **identique** au contenu attendu. Toute
modification du contenu ou du design invalide ce test (empreinte SHA-256 du rendu).

## 1. Types de contenu

| Type | Contenu encodé |
|---|---|
| Site web (URL) | `https://…` (schéma ajouté si absent, `javascript:` / `data:` refusés, domaines bloqués configurables) |
| WhatsApp | `https://wa.me/212…?text=…` (numéro marocain 06 / 07 / 05 normalisé en +212) |
| vCard | vCard 3.0 (caractères `; , \` échappés, lignes repliées à 75 octets) |
| Wi-Fi | `WIFI:T:WPA;S:…;P:…;H:false;;` (WPA / WEP / ouvert, échappement des caractères spéciaux) |
| E-mail / Téléphone / SMS | `mailto:` / `tel:` / `SMSTO:` |
| Texte | texte libre (UTF-8, arabe compris) |
| Position GPS | `geo:lat,lon` (bornes vérifiées) |
| Google Maps | URL Google Maps (domaine vérifié) ou construite depuis une adresse / coordonnées |
| Document PDF | lien public à jeton aléatoire vers un PDF envoyé (servi en bac à sable) ou URL externe |
| Fiche produit / Menu / Réseau social / Événement | URL (+ calendrier `BEGIN:VEVENT` pour l'événement) |
| Paiement | virement EPC SEPA (`BCD` v002) : IBAN contrôlé (mod 97), BIC, montant, référence |

## 2. Statique ou dynamique

- **Statique :** le contenu est inscrit dans le QR ; il ne peut plus changer après impression.
- **Dynamique :** le QR contient une adresse courte `https://<votre-domaine>/q/<code>` (10 caractères
  aléatoires, 62¹⁰ combinaisons). On peut ensuite changer la destination **sans réimprimer** (l'image reste
  identique, octet pour octet), activer / désactiver, fixer une date de début / d'expiration, protéger par mot
  de passe (haché, session de 30 min) et suivre les scans.

> ⚠️ **Un QR dynamique ne fonctionne que tant que HO CREATIVE reste en ligne à la même adresse.** Renseignez
> l'adresse publique définitive dans *QR codes → Réglages* avant d'imprimer. Si le site est coupé, déplacé ou
> le domaine perdu, tous les QR dynamiques imprimés cessent de fonctionner. Pour un support permanent sans
> dépendance (plaque gravée, emballage longue durée), préférez un QR statique.

Protection de la redirection publique : limite de débit par IP (30 / min par défaut, réponse 429 avec
`Retry-After`), limite des essais de mot de passe, réponses `noindex` / `no-store` / `no-referrer`, code
inconnu → 404, désactivé ou expiré → 410, destinations limitées à `http(s)` et aux domaines non bloqués.

## 3. Design

Modules carrés, arrondis, points, très arrondis ; yeux carrés, arrondis, circulaires, en feuille ; couleurs
(premier plan, fond, yeux), dégradé linéaire / radial, fond transparent, palette de marque du client
(profils de la papeterie) ; logo central (taille, fond, marge) ; cadre (bandeau, étiquette, bordure), légende
et appel à l'action ; zone de silence de 4 modules minimum.

Combinaisons refusées ou signalées :

- contraste < 3:1 ou premier plan plus clair que le fond (QR inversé) → **bloquant** ;
- logo couvrant plus que la correction d'erreur ne le permet, ou logo avec correction L → **bloquant** ; logo sans correction H → avertissement (H recommandé) ;
- zone de silence < 4 modules → avertissement ; fond transparent → avertissement ;
- module plus petit que le minimum imprimable (0,4 mm par défaut), taille sous le minimum pour la distance
  de lecture prévue (règle « distance ÷ 10 ») → avertissements ;
- capacité dépassée pour le niveau de correction → erreur claire.

## 4. Test de lecture réel

À l'enregistrement, le serveur rend le PNG final (logo compris) à 8 px / module puis à 3 px / module
(impression petite) et le décode avec le lecteur ZXing de `chillerlan/php-qrcode` (PHP pur, aucune
extension en plus de GD). Le lecteur est appelé sur plusieurs échelles de la même image (agrandie pour les
petites, réduite pour les grandes) car il rate parfois des symboles corrects ; un décodage n'est accepté que
s'il est complet (Reed-Solomon) et identique au contenu. Le rapport (passes, durée, moteur) est enregistré
et visible sur la fiche. L'aperçu du studio n'est **jamais** une garantie : seul ce test compte, et un essai
avec un vrai téléphone reste recommandé avant un gros tirage (rappel affiché dans le studio).

## 5. Exports et impression

- **SVG** vectoriel (texte échappé, servi avec une CSP stricte), **PNG** à la résolution choisie (72–1200 dpi)
  ou en pixels, **PDF** à la taille exacte en mm, avec traits de coupe et fond perdu en option.
- **Planche PDF** : plusieurs QR (copies par QR) sur A4 / A3 / SRA3 / sur mesure, gabarits (étiquettes 40 mm,
  cartes de visite 85 × 55, autocollants ronds…), marges, gouttières et traits de coupe ; le QR n'est jamais
  déformé (mise à l'échelle proportionnelle uniquement) ; un avertissement s'affiche si une case l'oblige à
  descendre sous la taille minimale imprimable.
- **Lot** : ZIP de SVG / PNG / PDF + planche + rapport CSV.
- **Studio de papeterie** : « Insérer dans un design » ajoute le QR comme élément vectoriel au design
  choisi (proportions verrouillées).
- **Production** : « Envoyer en production » crée un ordre de fabrication POS (client lié obligatoire) et y
  joint le PDF et le SVG ; un seul ordre par QR.

## 6. Génération en masse

Sources : CSV (séparateur détecté), Excel `.xlsx`, saisie collée, produits, clients ou commandes du POS.
Correspondance des colonnes automatique puis modifiable, validation ligne par ligne, doublons détectés
(même contenu), lignes invalides listées avec leur motif. Génération par tranches AJAX (pause / reprise),
chaque QR passant le test de lecture ; ZIP et rapport CSV (protégé contre l'injection de formules).
Limite configurable (5 000 lignes par défaut).

## 7. Campagnes, modèles et statistiques

- **Campagnes** : regroupent des QR (dynamiques surtout), dates, budget indicatif, paramètres UTM appliqués
  aux destinations, comparaison et export CSV.
- **Modèles** : 11 modèles fournis (carte de visite, contact WhatsApp, menu, emballage, authenticité, réseaux,
  billet, Wi-Fi, Google Maps, avis client, promotion de site) + modèles personnalisés enregistrés depuis
  n'importe quel QR.
- **Statistiques** (QR dynamiques) : scans totaux, uniques estimés, par jour / mois, appareil, système,
  navigateur, référent, pays et ville (seulement si l'en-tête d'un proxy de confiance est activé dans les réglages), QR les plus scannés,
  actifs / expirés, comparaison des campagnes.

**Vie privée :** l'adresse IP n'est **jamais** stockée ; seul un condensat SHA-256 (date du jour + clé de l'application + IP + navigateur), qui change chaque
jour, sert à estimer les scans uniques (impossible de suivre une personne d'un jour à l'autre). Aucun
cookie, aucune empreinte d'appareil. Les robots d'aperçu (WhatsApp, Facebook…) ne sont pas comptés. Les
scans sont purgés après 395 jours (réglable) par la tâche planifiée.

## 8. Base de données

Migration `database/migrations/2026_12_26_021_qr_codes.sql`, appliquée automatiquement :

| Table | Rôle |
|---|---|
| `qr_codes` | QR (numéro QR-AAAA-NNNNN, type, mode, contenu, code court, état, rapport de lecture, liens client / produit / commande / ligne / ordre de fabrication / campagne / lot) |
| `qr_code_designs` | versions du design (JSON + empreinte du rendu) |
| `qr_code_redirects` | historique des destinations dynamiques |
| `qr_code_scans` | scans (date, appareil, système, navigateur, référent, pays, condensat journalier, issue) |
| `qr_code_rate_limits` | compteurs de débit par clé hachée et minute |
| `qr_code_campaigns` | campagnes (QRC-) |
| `qr_code_templates` | modèles système et personnalisés |
| `qr_code_bulk_batches` / `qr_code_bulk_records` | lots (QRB-) et lignes |
| `qr_code_assets` | logos et PDF envoyés (noms aléatoires, hors du web) |
| `qr_code_settings` | réglages du module |
| `qr_code_activity_logs` | journal des actions |

Aucune table existante n'est modifiée. Séquences `qr_code`, `qr_campaign`, `qr_bulk` ; 12 permissions
`qr.*` (administrateur et responsable : toutes ; designer : tout sauf suppression et réglages ; production :
voir + exporter ; caisse : voir + créer des QR statiques).

## 9. Installation (cPanel)

1. Sauvegardez la base et les fichiers.
2. Envoyez les fichiers (le dossier `vendor/` contient la bibliothèque QR, aucune commande Composer).
3. Ouvrez l'application en administrateur : la migration s'applique automatiquement.
4. Extensions PHP requises : `gd` (rendu et lecture), `mbstring`, `zip` (ZIP des lots et lecture Excel).
5. *QR codes → Réglages* : renseignez l'adresse publique (`https://votre-domaine.ma`) avant d'imprimer des
   QR dynamiques ; ajustez la taille minimale, la limite de débit et la durée de conservation.
6. La purge des anciens scans s'exécute avec la tâche cron existante (`cron.php`).

## 10. Guide d'utilisation (français)

1. *QR codes → Nouveau QR* : choisissez un type (ou un modèle).
2. Remplissez le contenu ; les erreurs s'affichent sous chaque champ et l'aperçu se met à jour en direct.
3. Réglez le style, les couleurs, le logo, le cadre et la taille d'impression ; lisez les contrôles.
4. **Enregistrer et tester la lecture** : si le test réussit, le QR passe « Prêt pour la production ».
5. Depuis la fiche : exporter, imprimer une planche, lier à un client / produit / commande, insérer dans un
   design de papeterie, envoyer en production, enregistrer comme modèle, gérer la destination dynamique.

## 11. دليل الاستخدام (العربية)

1. *رموز QR ← رمز QR جديد* : اختر نوع المحتوى أو نموذجاً جاهزاً.
2. املأ المحتوى؛ تظهر الأخطاء تحت كل حقل وتتحدث المعاينة مباشرة.
3. اضبط النمط والألوان والشعار والإطار وحجم الطباعة، واقرأ نتائج الفحص.
4. **حفظ واختبار القراءة** : عند نجاح فك الترميز الفعلي يصبح الرمز «جاهزاً للإنتاج».
5. من بطاقة الرمز : التصدير (SVG / PNG / PDF)، لوحة طباعة، الربط بزبون أو منتج أو طلبية، الإدراج في
   تصميم، الإرسال إلى الإنتاج، تغيير وجهة الرمز الديناميكي دون إعادة الطباعة.

تنبيه : الرمز الديناميكي يعمل فقط ما دام نظام HO CREATIVE متاحاً على الإنترنت بنفس العنوان.

## 12. Tests

- `tests/Integration/QrCodeTest.php` (6 tests) : 16 types encodés et décodés, URL / WhatsApp / vCard /
  Wi-Fi avec logo exportés en SVG / PNG / PDF et relus (vérification croisée avec `zbarimg` si présent),
  combinaisons illisibles refusées, capacité, QR dynamique (destination changée, image identique, scans,
  mot de passe, expiration, robots), 100 QR depuis un CSV avec doublon et ligne invalide, liens POS.
- `tests/Http/QrHttpTest.php` (3 tests) : 18 pages en FR et AR sans clé non traduite, 403 par rôle, CSRF,
  dynamique refusé à la caisse, aperçu AJAX, enregistrement avec test de lecture, exports décodés,
  redirection 302, destination modifiée sans changer l'image, mot de passe (200 / 401 / 302), désactivation
  410, limite de débit 429, PDF hébergé servi et faux PDF refusé, lot manuel → ZIP + rapport, planche PDF,
  espace client (isolation entre deux comptes : 404), envoi en production unique.

## 13. Sauvegarde et retour arrière

Sauvegardez la base et `storage/uploads/qr/` avant toute mise à jour. Pour retirer le module : restaurez les
fichiers précédents puis exécutez :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS qr_code_activity_logs, qr_code_settings, qr_code_bulk_records, qr_code_templates, qr_code_rate_limits,
  qr_code_scans, qr_code_redirects, qr_code_designs, qr_codes, qr_code_bulk_batches, qr_code_campaigns, qr_code_assets;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'qr');
DELETE FROM permissions WHERE module = 'qr';
DELETE FROM document_sequences WHERE doc_type IN ('qr_code', 'qr_campaign', 'qr_bulk');
DELETE FROM schema_migrations WHERE version = '2026_12_26_021_qr_codes';
```

Supprimez ensuite `storage/uploads/qr/`. Les ordres de fabrication créés et les fichiers qui leur sont joints
restent dans le POS. Script exécuté sur une copie de la base : 220 → 208 tables, clients, produits et
commandes intacts ; la migration se réapplique ensuite sans erreur (12 tables, 12 permissions). **Attention :** tous les QR dynamiques déjà imprimés cesseront de fonctionner.

## 14. Limites connues

- Les lectures par un vrai téléphone n'ont pas été testées automatiquement (seulement les lecteurs logiciels
  ZXing / zbar) : faites un essai réel avant un grand tirage.
- Le pays / la ville des scans ne sont disponibles que derrière un proxy fournissant des en-têtes de confiance
  (Cloudflare `CF-IPCountry` / `CF-IPCity`), à activer dans les réglages ; aucune géolocalisation par IP.
- Les couleurs sont exportées en RVB ; la conversion CMJN est faite par le RIP de l'imprimante.
- Excel : seules les cellules texte / nombre de la première feuille `.xlsx` sont lues (pas de `.xls`).
- Paiement : seul le format EPC SEPA (virement en euros) est généré ; aucun standard national de QR de
  paiement marocain n'est implémenté.
