# Smart NFC Business Card Studio

Module de cartes de visite NFC intégré à HO CREATIVE POS : produits et matières, stock de puces NTAG à l'UID,
profil numérique hébergé (`https://card.hocreative.shop`), conception recto / verso, BAT client, station de
programmation reliée à un vrai lecteur USB par un pont local, production (deux parcours), contrôle qualité,
livraison, coûts et statistiques. Menu **Cartes NFC** (14 pages) ; rubrique « Cartes NFC » dans l'espace client.

## 1. Rapport d'architecture (audit avant développement)

### 1.1 Ce que le POS fournit déjà (réutilisé, jamais dupliqué)

| Besoin NFC | Composant existant réutilisé |
|---|---|
| Clients, contacts | `customers` (+ `CustomerService`) — aucun fichier client NFC séparé |
| Articles vendus | `products` : chaque produit NFC est un **produit POS** (`nfc_card_products.product_id`) |
| Stock de puces et de cartes vierges | `materials` + `StockService::move()` (CMUP, alertes, mouvements `stock_movements`) ; chaque modèle de puce et chaque matière NFC pointe vers une matière POS |
| Fournisseurs | `suppliers` (`nfc_suppliers` ne garde que les infos propres au NFC : délais, modèles fournis) |
| Devis / bons de commande / factures | `QuotationService`, `sales_orders`, `InvoiceService` (lignes de commande normales, prix calculé par le module) |
| Fabrication | `production_orders` (`ProductionService::fromSalesOrder`, statuts, historique, fichiers joints, consommations) |
| Conception de la carte | **Studio de la papeterie** (`StationeryDesigns`, éditeur SVG en mm, recto / verso, fond perdu, zone de sécurité, QR, images, versions figées, PDF d'impression) — type de document « Carte de visite NFC » 85 × 55 mm ajouté ; zones antenne / puce affichées comme repères non imprimés |
| BAT et accord client | Module **BAT client** (`ProofService` via `StationeryWorkflow::sendProof`) : lien sans compte, version figée SHA-256, certificat |
| QR code | Moteur du **générateur QR** (`QrEngine`, `QrRender`, `QrVerify` : décodage réel) |
| Espace client | Portail client (`PortalAuth`, mise en page `portal_client`) |
| Bons de livraison | `DeliveryNoteService` (le bon de livraison POS est lié à l'enregistrement de livraison NFC) |
| Droits, CSRF, sessions, journal | `Auth`, middleware `can:`, `AuditLog`, `Logger` |
| Secrets chiffrés | `AiCrypto` (clé de signature des postes de programmation) |
| Tâches planifiées | `Scheduler` (expiration des abonnements, purge des statistiques) |

### 1.2 Contraintes matérielles (non inventées)

- Le serveur PHP (cPanel) **ne peut pas** accéder à un lecteur USB branché sur un PC Windows. La programmation
  passe par un **pont local** (`tools/nfc-bridge/`, Python 3 + PC/SC) installé sur le poste équipé du lecteur.
- Lecteurs visés : lecteurs PC/SC compatibles ACR122U / ACR1252U (commandes « pseudo-APDU » `FF CA` (UID),
  `FF B0` (lecture), `FF D6` (écriture de page de 4 octets)). Une couche d'abstraction permet d'en ajouter d'autres.
- Puces : NTAG213 (144 octets utiles), NTAG215 (504), NTAG216 (888), identifiées par le **conteneur de
  capacité** (page 3 : `E1 10 12|3E|6D`). Contenu écrit : un enregistrement **NDEF URI** (TNF 1, type `U`,
  préfixe `https://` code `0x04`) dans un TLV `03`, terminé par `FE`, à partir de la page 4.
- **Aucun verrouillage** : le pont n'écrit jamais les octets de verrouillage (page 2, octets dynamiques) ni le
  mot de passe ; le conteneur de capacité (OTP) n'est jamais modifié.
- Le serveur **re-décode lui-même** les octets relus par le lecteur et ne marque « vérifiée » une puce que
  si l'URL relue est identique à l'URL attendue. Un lecteur de démonstration existe pour la formation : il
  est **signalé partout « DÉMO »**, interdit par défaut, et ses cartes ne peuvent jamais passer le contrôle
  qualité ni être livrées.
- Une URL partagée ne permet pas de distinguer un toucher NFC d'un scan QR : la puce et le QR imprimé
  contiennent **la même URL du profil** ; les statistiques comptent des visites du profil, sans attribuer
  la source NFC / QR (le référent et l'appareil sont affichés quand ils sont connus).

### 1.3 Plan de migration

Migration unique `database/migrations/2026_12_28_022_nfc_cards.sql` : 32 tables `nfc_*` (InnoDB, utf8mb4,
clés étrangères vers `customers`, `products`, `materials`, `suppliers`, `sales_orders`, `production_orders`,
`users`, `stationery_designs`, `client_proofs`), montants en `DECIMAL`, statuts en `ENUM`, horodatages ; séries
`NFC-` (commandes de cartes) et `NFP-` (profils) ; 12 permissions `nfc.*` ; un type de document papeterie
« Carte de visite NFC » ; réglages `nfc_*`. **Aucune table existante n'est modifiée** (seulement des lignes
ajoutées : permissions, séries, type de document, réglages).

### 1.4 Ordre de réalisation

1. Base de données, produits, matières, finitions, modèles de puces, fournisseurs, lots, puces (UID), mouvements.
2. Profils numériques hébergés : page publique FR / AR, vCard, boutons, historique, suspension / révocation.
3. Conception : création depuis un modèle, studio de la papeterie, zones NFC, contrôle, BAT client.
4. Pont NFC et station de programmation : postes signés, tâches, écriture, relecture, journal, reprises.
5. Production (parcours A et B), contrôle qualité, reprise, livraison, activation du profil.
6. Coûts, statistiques, sécurité, espace client, déploiement.

## 2. Pages (menu « Cartes NFC »)

| Page | Route | Permission | Rôle |
|---|---|---|---|
| Tableau de bord | `nfc` | `nfc.view` | KPI, commandes en cours, alertes de stock de puces |
| Nouvelle commande | `nfc/new` | `nfc.create` | produit, quantité, finitions, chiffrage en direct, profil numérique, devis + bon de commande + ordre de production POS |
| File de production | `nfc/jobs`, `nfc/jobs/{id}` | `nfc.view` | 11 étapes, onglets Vue d'ensemble / Cartes / Conception & BAT / Fabrication / Contrôle qualité / Livraison / Journal |
| Conceptions | `nfc/designs` | `nfc.design` | conceptions 85 × 55 mm dans le studio de la papeterie, zones techniques (antenne, puce, dorure), contrôle, BAT |
| Profils | `nfc/profiles` | `nfc.profiles` | profils hébergés, QR SVG / PNG / PDF, aperçu, activation / suspension / révocation, abonnement d'hébergement |
| Station de programmation | `nfc/station` | `nfc.program` | tâche d'écriture, état du poste, résultat de chaque carte (rafraîchi toutes les 2,5 s) |
| Matériel | `nfc/hardware` | `nfc.hardware` | postes et lecteurs, clés du pont, journal matériel |
| Stock de puces | `nfc/inventory` | `nfc.inventory` | lots, import des UID, statuts (disponible, réservée, programmée, défectueuse…) |
| Contrôle qualité | `nfc/qc` | `nfc.qc` | contrôles visuel, lecture NFC, scan QR, impression, finitions |
| Produits & coûts | `nfc/products` | `nfc.products` | produits, matières, finitions, modèles de puces, fournisseurs, prix par paliers |
| Statistiques | `nfc/analytics` | `nfc.analytics` | visites, actions (appel, e-mail, WhatsApp, vCard…), appareils, export CSV |
| Modèles | `nfc/templates` | `nfc.design` | modèles de cartes, aperçu PDF |
| Espace client | `nfc/portal` | `nfc.profiles` | demandes des clients (modifications, suspension) |
| Paramètres | `nfc/settings` | `nfc.settings` | domaine public, démo, tentatives, fenêtre de signature, hébergement, rétention |

Pages publiques (sans connexion) : `p/{jeton}` (profil), `p/{jeton}/vcard`, `p/{jeton}/go/{bouton}`, `p/{jeton}/media/{fichier}`.
Espace client : `client/nfc` (mes cartes, modification du profil, QR, demande de suspension).

## 3. Parcours de production

**A — Carte NFC prête (`ready_made`)** : carte PVC blanche avec puce intégrée → impression / personnalisation →
programmation → contrôle qualité → livraison. La carte vierge est sortie du stock **une seule fois**.

**B — Fabrication sur mesure (`custom`)** : matière (bois, métal, PVC…) + puce (autocollant / inlay) → impression ou
gravure → assemblage (position de la puce, zone d'antenne, collage) → programmation → contrôle → livraison.

Règles communes :
- L'impression est bloquée tant qu'aucun BAT n'a été envoyé **et** approuvé par le client (module BAT client).
- Une carte n'est « programmée » que si le serveur a **relu et décodé** l'URL écrite et qu'elle est identique.
- Une carte en échec peut être reprise jusqu'au nombre maximal de tentatives (réglage), puis la puce est déclarée défectueuse.
- Une carte DÉMO ne peut jamais passer le contrôle qualité ni être livrée.
- À la livraison, le profil est activé (si demandé) ; ensuite le client le modifie sans réécrire la puce.

## 4. Installation

1. **Sauvegarde** de la base et des fichiers (cPanel → Sauvegarde, ou `mysqldump`).
2. Copier les fichiers du ZIP (ils n'écrasent aucun fichier client : `config/config.php` et `storage/` ne sont pas dans le ZIP).
3. Se connecter en administrateur : la migration `2026_12_28_022_nfc_cards` s'applique automatiquement
   (ou : `mysql -u USER -p BASE < database/migrations/2026_12_28_022_nfc_cards.sql`).
4. **Sous-domaine des profils** : dans cPanel, créer `card.hocreative.shop` avec **la même racine de documents**
   que le POS, puis activer le certificat SSL (AutoSSL). Les URL `https://card.hocreative.shop/p/<jeton>` sont
   servies par la même application. Le domaine est modifiable dans **Paramètres NFC** (https obligatoire) ;
   **attention** : changer le domaine après programmation rend les puces déjà écrites inutilisables, car l'URL
   est gravée dans la puce.
5. Paramètres NFC : vérifier le domaine, le prix d'hébergement, laisser le **mode démo désactivé** en production.
6. Produits & coûts : ajuster les prix des matières, des puces et les tarifs horaires (valeurs initiales indicatives).
7. Matériel : créer un poste par PC d'atelier et installer le pont (section 5).
8. Tâche cron existante (`cron.php`) : elle gère aussi l'expiration des abonnements d'hébergement, la purge des statistiques et les alertes de stock de puces.

Prérequis : PHP 8.2+ (8.4 testé), extensions `pdo_mysql`, `mbstring`, `gd`, `json`, `openssl` (déjà requises par le POS).
Aucune nouvelle dépendance Composer.

## 5. Pont NFC (poste de l'atelier)

Voir `tools/nfc-bridge/README.md` : Python 3.9+, `pip install pyscard`, pilote du lecteur (ACR122U / ACR1252U),
`bridge.ini` avec la clé du poste (affichée une seule fois), puis `python bridge.py --config bridge.ini`.
Requêtes signées HMAC-SHA256 avec horodatage et nonce (anti-rejeu), HTTPS obligatoire.

**Essai de réception obligatoire avant la production** (non réalisé dans cet environnement, faute de matériel) :
1. `python bridge.py --list-readers` affiche le lecteur.
2. Poser une NTAG213 vierge : la Station affiche l'UID et le modèle détecté.
3. Programmer une carte de test → statut « vérifiée ».
4. Toucher la carte avec un Android (NFC activé) et un iPhone XS ou plus récent : le profil s'ouvre.
5. Modifier le profil dans le POS → la carte affiche la nouvelle version sans réécriture.
6. Répéter avec NTAG215 et NTAG216 ; tester une carte métal (la puce doit être sur ferrite).

## 6. Sécurité et vie privée

- La puce ne contient que l'URL du profil (aucune donnée personnelle). Le jeton du profil est aléatoire (16 car.).
- **Aucun verrouillage automatique** des puces (ni statique, ni dynamique) ; le CC (OTP) n'est jamais écrit.
- L'UID n'est jamais utilisé comme secret d'authentification (il sert seulement à tracer la puce).
- Page publique : `noindex`, CSP sans script, `X-Frame-Options: DENY`, limite de débit par IP ; profil suspendu
  ou révoqué → 410 sans aucune donnée ; brouillon → 404. Boutons redirigés seulement vers `tel:`, `mailto:`,
  `https://wa.me`, cartes ou `https://`.
- Statistiques sans IP stockée ; robots exclus ; rétention réglable (395 jours par défaut).
- Espace client : chaque client ne voit et ne modifie **que ses profils** (contrôlé côté serveur, 404 sinon).
- Toutes les actions sensibles sont journalisées (journal du POS + journal NFC).

## 7. Tests

| Suite | Tests | Contenu |
|---|---|---|
| `tests/Integration/NfcCardsTest.php` | 7 | NDEF (encodage / décodage, NTAG213/215/216, capacité), chiffrage, stock, parcours A et B complets, programmation avec relecture, échecs et reprises, démo bloquée au contrôle, profils et versions |
| `tests/Http/NfcBridgeHttpTest.php` | 2 | API du pont : signature, horloge, rejeu, poste désactivé, écriture + relecture |
| `tests/Http/NfcHttpTest.php` | 2 | 14 pages et onglets en FR et AR (aucune clé non traduite, aucun avertissement PHP), commande par le formulaire, CSRF, droits par rôle, page publique (404 / 200 / 410), vCard, boutons, **QR PNG décodé**, isolation entre clients |
| `tools/nfc-bridge/tests` (Python) | 9 | pont : NDEF, détection du modèle, refus d'un CC non NDEF, absence de verrouillage, signature |

`php tests/run.php --filter=Nfc` → 11 tests, 669 assertions. `python3 -m unittest discover -s tools/nfc-bridge/tests`.

## 8. Limites connues (honnêteté)

- **Non testé sur du matériel réel** : aucun lecteur PC/SC, aucune puce NTAG ni aucun téléphone n'étaient
  disponibles ici. Le pont est écrit d'après les documentations NXP (NTAG213/215/216) et ACS (ACR122U) et testé
  avec un lecteur simulé. Faire l'essai de réception (section 5) avant toute production.
- Les verrous ne sont que lus (page 2) ; le module ne propose volontairement pas de verrouillage.
- Une même URL sur la puce et le QR : impossible de distinguer un toucher NFC d'un scan QR ; les statistiques
  comptent des visites de profil.
- iPhone : la lecture NFC en arrière-plan exige un iPhone XS ou plus récent ; certains étuis métalliques bloquent le champ.
- Paiement en ligne de l'hébergement : non branché (facturation par le POS).

## 9. Guide rapide

**FR** — 1) Cartes NFC → Nouvelle commande : choisir le client, le produit, la quantité ; remplir le profil ;
« Créer la commande ». 2) Onglet Conception & BAT : « Créer la conception », ouvrir le studio, « Contrôler »,
« Envoyer le BAT ». 3) Après l'approbation du client : avancer les étapes (impression, personnalisation /
assemblage). 4) Station de programmation : lancer la tâche, poser les cartes une à une. 5) Contrôle qualité,
puis livraison (le profil s'active). Le client modifie ensuite son profil depuis son espace client.

**AR** — ١) بطاقات NFC ← طلب جديد: اختر الزبون والمنتج والكمية، املأ الملف الرقمي ثم «إنشاء الطلب».
٢) تبويب التصميم والموافقة: «إنشاء التصميم»، افتح الاستوديو، «فحص»، ثم «إرسال نموذج الموافقة».
٣) بعد موافقة الزبون: انقل الطلب عبر المراحل (طباعة، تخصيص / تجميع). ٤) محطة البرمجة: ابدأ المهمة وضع
البطاقات واحدة تلو الأخرى. ٥) مراقبة الجودة ثم التسليم (يُفعَّل الملف). بعد ذلك يعدّل الزبون ملفه من فضائه
دون إعادة برمجة الشريحة.

## 10. Sauvegarde et retour arrière

Avant l'installation : sauvegarde complète (`mysqldump BASE > avant-nfc.sql` + archive des fichiers).

Retour arrière (testé sur une copie de la base : 32 tables supprimées, aucune autre donnée touchée, migration
réapplicable ensuite) :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS nfc_card_delivery_records,nfc_quality_checks,nfc_card_assembly_records,nfc_ndef_records,nfc_programming_logs,nfc_programming_jobs,nfc_hardware_logs,nfc_readers,nfc_design_approvals,nfc_card_design_versions,nfc_card_design_elements,nfc_card_designs,nfc_card_assets,nfc_card_templates,nfc_inventory_transactions,nfc_chip_assignments,nfc_chips,nfc_card_production_jobs,nfc_profile_subscriptions,nfc_profile_analytics,nfc_profile_versions,nfc_profile_buttons,nfc_profile_social_links,nfc_profile_contacts,nfc_profile_media,nfc_digital_profiles,nfc_card_products,nfc_finishing_options,nfc_chip_batches,nfc_card_materials,nfc_chip_models,nfc_suppliers;
SET FOREIGN_KEY_CHECKS = 1;
DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.module = 'nfc';
DELETE FROM permissions WHERE module = 'nfc';
DELETE FROM settings WHERE setting_key LIKE 'nfc\_%';
DELETE FROM document_sequences WHERE doc_type IN ('nfc_job', 'nfc_profile', 'nfc_batch');
-- Type papeterie conservé s'il porte déjà des conceptions (elles restent dans la papeterie)
DELETE FROM stationery_document_types WHERE code = 'nfc_business_card'
  AND id NOT IN (SELECT document_type_id FROM stationery_designs WHERE document_type_id IS NOT NULL);
DELETE FROM schema_migrations WHERE version = '2026_12_28_022_nfc_cards';
```

Puis supprimer les fichiers ajoutés : `app/Controllers/Nfc*.php`, `app/Services/Nfc/`, `app/Views/nfc/`,
`assets/css/nfc.css`, `assets/js/nfc.js`, `tools/nfc-bridge/`, et restaurer depuis la sauvegarde les fichiers
modifiés (`app/routes.php`, `app/Lang/fr.php`, `app/Lang/ar.php`, `app/Views/layouts/app.php`,
`app/Views/layouts/portal_client.php`, `app/Services/ProductionService.php`, `app/Services/Proof/ProofService.php`,
`app/Services/Scheduler.php`, `app/Controllers/StationeryController.php`, `assets/js/stationery-studio.js`).
Les fichiers téléversés des profils restent dans `storage/uploads/nfc/` (à supprimer manuellement si souhaité).
