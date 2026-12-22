# HO CREATIVE — Schéma de base de données

**87 tables InnoDB, 232 clés étrangères**, `utf8mb4_unicode_ci`.
Sources : [`database/schema.sql`](../database/schema.sql) (structure) et [`database/seed.sql`](../database/seed.sql) (référentiels).

## Domaines et tables

| Domaine | Tables |
|---|---|
| **Sécurité** | `roles`, `permissions`, `role_permissions`, `users`, `user_permissions`, `password_resets`, `login_attempts`, `activity_logs` |
| **Configuration** | `settings`, `document_sequences`, `document_templates`, `notifications`, `notification_reads`, `notification_settings`, `backups`, `schema_migrations` |
| **Référentiels** | `units`, `taxes`, `payment_methods`, `categories`, `price_lists`, `customer_groups` |
| **CRM** | `customers`, `customer_files` (fichiers de travail et justificatifs légaux typés : `doc_type`, `doc_number`, `expires_at`), `customer_prices`, `loyalty_transactions` |
| **Bons de retrait** | `order_slips` (référence BR, code de retrait, montants figés à l'émission, date prévue, retrait / annulation) |
| **Auto nesting** | `nesting_materials` (supports et tarifs, matière de stock liée), `nesting_projects` (projet NST, réglages, statistiques, version), `nesting_items` (visuels, positions JSON), `nesting_exports`, `nesting_production_logs` |
| **Smart imposition** | `imposition_papers` (papiers, prix réels, matière de stock liée), `imposition_projects` (projet IMP, feuille, repères, recto / verso, découpe, coûts, statut, consommation, version), `imposition_items` (visuels recto / verso), `imposition_sheets` (montages, tirages), `imposition_positions` (poses x / y / rotation / verrou), `imposition_exports` ; `users.locale` (fr / ar) |
| **Assistant design IA** | `ai_providers` (clé chiffrée), `ai_models` (tarifs), `ai_design_projects` (projet AID, client, vente, ordre de production, demande de design, format physique, scène de l'éditeur, statut, verrou, lien de validation), `ai_generation_jobs` (tâches asynchrones), `ai_design_assets` (fichiers, parent), `ai_design_versions`, `ai_design_approvals` (historique de validation), `ai_design_templates`, `ai_usage_logs` (usage et coûts) |
| **Contrôle des fichiers** | `preflight_profiles` (9 profils), `preflight_jobs` (dossier PF- lié au client, devis, ordre de production), `preflight_results` (versions du fichier, analyse, note), `preflight_issues`, `preflight_corrections`, `preflight_history` ; colonne `products.preflight_profile_id` |
| **Messagerie WhatsApp** | `wa_accounts` (numéros, jeton et clé secrète chiffrés), `wa_contacts` (wa_id, client, consentement), `wa_conversations` (statut, priorité, agent, non-lus), `wa_messages` (wamid unique, sens, type, statut, nouvel essai, automatisation unique), `wa_attachments`, `wa_templates`, `wa_message_status`, `wa_agents`, `wa_tags`, `wa_conversation_tags`, `wa_notes`, `wa_automations`, `wa_followups`, `wa_webhook_events` (empreinte unique), `wa_conversation_events`, `wa_conversation_documents` |
| **Production numérotée** | `serial_products`, `serial_templates`, `serial_template_elements`, `serial_dynamic_fields`, `serial_numbering_series` (compteur verrouillé), `serial_number_allocations` (plages réservées, jamais supprimées), `serial_import_batches` / `serial_import_rows`, `serial_production_batches`, `serial_generated_records` (numéro et jeton uniques, statut), `serial_qr_codes`, `serial_barcode_records`, `serial_print_sheets`, `serial_verification_logs`, `serial_print_history` |
| **BAT client** | `client_proofs` (épreuve liée au client / ordre / commande, statut, version actuelle et approuvée, dérogation), `client_proof_versions` (figée + SHA-256), `client_proof_files`, `client_proof_tokens` (empreinte du jeton, OTP), `client_proof_annotations`, `client_proof_comments`, `client_proof_approvals` (registre chaîné, certificat), `client_proof_revisions`, `client_proof_notifications`, `client_proof_reminders`, `client_proof_audit_logs` (journal chaîné), `client_proof_access_attempts` |
| **Portail client** | `portal_customers` (compte relié à la fiche client POS, mot de passe haché, vérification, verrouillage), `portal_customer_sessions`, `portal_addresses`, `portal_categories`, `portal_products` (lien produit POS, prix au m² / unité, BAT obligatoire), `portal_configurator_fields`, `portal_product_options`, `portal_order_requests` (16 statuts, devis / bon de commande / ordre de fabrication / livraison liés, acompte), `portal_order_items`, `portal_configurator_values`, `portal_order_files` (versions, SHA-256, avertissements), `portal_order_status_history`, `portal_messages`, `portal_payments` (déclaré / confirmé / refusé → paiement POS), `portal_notifications` (unicité par événement et canal), `portal_message_templates` (FR / darija), `portal_favorites`, `portal_activity_logs` |
| **Bon Designer** | `bon_templates` (modèle, type, version), `bon_template_pages` (2 par modèle : original, duplicata), `bon_template_elements` (mise en page JSON), `bon_custom_fields`, `bon_numbering_series` (compteur verrouillé), `bon_generation_logs` (lots), `bon_generated_documents` (numéro unique par série, données figées), `bon_generated_pages` (2 par bon), `bon_print_history` |
| **Cachets** | `stamp_orders` (registre : identité légale, demandeur, validation, remise), `stamp_order_documents` (justificatifs présentés) |
| **Fournisseurs & achats** | `suppliers`, `supplier_material_prices`, `purchase_orders`, `purchase_order_items`, `purchase_invoices`, `purchase_invoice_items`, `supplier_payments`, `supplier_returns`, `supplier_return_items` |
| **Catalogue** | `products`, `product_prices`, `product_materials` (nomenclature), `materials`, `packs`, `pack_items` |
| **Machines** | `machines`, `machine_maintenance`, `machine_downtimes`, `machine_usage`, `machine_consumables` |
| **Calculateur** | `cost_parameters` (valeurs saisies par l'administrateur), `cost_estimates` (calculs enregistrés, entrées + détail JSON) |
| **Devis & commandes** | `quotations`, `quotation_items`, `quotation_history`, `sales_orders`, `sales_order_items` |
| **POS & caisse** | `sales`, `sale_items`, `sale_returns`, `sale_return_items`, `cash_registers`, `cash_sessions`, `cash_movements` |
| **Facturation** | `invoices` (facture / acompte / solde), `invoice_items`, `invoice_deposits`, `credit_notes`, `credit_note_items`, `credit_note_allocations` |
| **Paiements** | `payments`, `payment_allocations`, `payment_reminders` |
| **Dépenses** | `expense_categories`, `expenses`, `recurring_expenses` |
| **Stock** | `stock_locations`, `stock_levels`, `stock_movements`, `inventory_counts`, `inventory_count_items` |
| **Production & design** | `production_orders`, `production_order_items`, `production_status_history`, `production_files`, `material_consumption`, `design_orders`, `design_revisions` |
| **Livraison** | `deliveries`, `delivery_items`, `delivery_status_history` |

## Règles de conception

- **Numérotation** : `document_sequences` (préfixe, format à jetons `{PREFIX} {YYYY} {YY} {MM} {SEQ}`, remise à zéro annuelle/mensuelle/jamais). Chaque table de document a une contrainte `UNIQUE` sur `number`. Les brouillons de factures/avoirs/ventes n'ont **pas** de numéro (colonne `NULL`) : le numéro est attribué à la validation pour garantir une suite continue.
- **Documents figés** : `customer_snapshot` / `business_snapshot` (JSON) conservent les coordonnées au moment de la validation ; `is_locked` interdit toute modification.
- **Facture d'acompte / de solde** : `invoices.invoice_type` + `invoice_deposits` (acomptes déduits d'une facture de solde).
- **Chiffre d'affaires** (défini une seule fois dans `App\Services\Analytics`) : tickets POS terminés non facturés + factures validées − avoirs validés, en HT. Un ticket converti en facture n'est compté qu'une fois. Une facture de solde porte des lignes négatives de déduction des acomptes, son total est donc net. Bénéfice estimé = CA HT − coût de revient des lignes vendues − dépenses HT (les achats de stock passent par les factures fournisseurs, pas par les dépenses).
- **Avoirs** : table dédiée, imputables sur facture (`credit_note_allocations`) ou remboursables (`payments.direction = 'refund'`).
- **Paiement mixte** : plusieurs lignes `payments` partageant le même `payment_group` ; ventilation sur factures via `payment_allocations` ; avance non affectée dans `unallocated_amount`.
- **Caisse** : une seule session ouverte par caisse, garantie par l'index unique `(cash_register_id, open_flag)` (open_flag = 1 si ouverte, NULL si clôturée). Montants de `cash_movements` signés.
- **Stock** : un article est un produit **ou** une matière (`product_id` / `material_id`). Quantités signées dans `stock_movements` (+ entrée / − sortie), `balance_after` pour l'historique, `unit_cost` pour la valorisation (coût moyen pondéré).
- **Stock (règles d'écriture)** : toute modification passe par `App\Services\StockService::move()` (verrou de ligne, refus du stock négatif, CMUP, alerte). Un inventaire applique l'écart *compté − théorique à l'ouverture*, pas une valeur absolue.
- **Compte client** (`App\Services\CustomerService`) : débit = factures validées + tickets non facturés + remboursements ; crédit = paiements + avoirs ; solde = débit − crédit.
- **Ventes POS** (`App\Services\SaleService`) : les montants de ligne enregistrés (`line_subtotal`, `line_tax`, `line_total`) intègrent la remise globale répartie au prorata ; `sales.subtotal` est le total HT avant remise globale. `paid_amount` = montant affecté à la vente (hors monnaie rendue, stockée dans `change_amount`) ; reste dû = `total − paid_amount`. Une vente en attente (`suspended`) n'a ni numéro, ni paiement, ni mouvement de stock.
- **Caisse** : `cash_movements` reçoit tous les encaissements de la session avec leur mode ; seuls les modes `affects_cash = 1` et les mouvements sans mode (dépôts, retraits) composent le solde théorique du tiroir.
- **Coûts** : chaque ligne de document conserve `unit_cost` au moment de la vente → calcul du bénéfice réel, même si les coûts évoluent.
- **Machines** : coût horaire, électricité, maintenance par heure et amortissement linéaire estimé (`purchase_cost`, `salvage_value`, `useful_life_years`).
- **Calculateur** : aucune valeur de consommation n'est imposée ; les 51 paramètres sont créés à **0** et saisis par l'administrateur.

## Données initiales (seed)

6 rôles · 84 permissions · 18 unités · 5 taux de TVA marocains (20/14/10/7/0 %) · 6 modes de paiement · 23 catégories · 4 listes de prix · 4 groupes clients · client comptoir · 14 catégories de dépenses · 1 emplacement de stock · 1 caisse · 7 machines du parc (coûts à 0) · 51 paramètres de coûts · 23 séquences de numérotation · 12 modèles de documents · 11 types de notifications · ~80 paramètres applicatifs.

## Évolutions du schéma

Les évolutions sont livrées sous forme de fichiers `database/migrations/AAAA_MM_JJ_NNN_description.sql`.
`App\Core\Migrator` les applique **automatiquement** à la première requête qui suit la mise à jour des fichiers
(verrou MySQL `GET_LOCK` contre les exécutions simultanées), puis les enregistre dans `schema_migrations` ;
l'empreinte `storage/cache/schema.version` évite toute requête supplémentaire ensuite. L'assistant d'installation
applique les mêmes migrations sur une nouvelle base. Les scripts sont rejouables (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`).

| Migration | Contenu |
|---|---|
| `2026_11_26_001_documents_partage_envoi` | `document_shares` (liens de consultation sécurisés : jeton, expiration, révocation, compteur de vues), `document_emails` (journal des envois e-mail / WhatsApp), paramètres `share_link_days`, `default_deposit_percent`, `quotation_intro`, `email_signature` |
| `2026_12_04_001_remise_a_zero_pos` | permission `system.reset`, paramètres POS `pos_quick_discounts`, `pos_sound` |
| `2026_12_04_002_images_catalogue` | `products.image_source_url` (image à récupérer après un import CSV) |
| `2026_12_04_004_finances` | `purchase_invoices.returned_amount` (avoirs de retours imputés), `purchase_invoices.stock_received` (facture directe entrée en stock), notification `expense_recurring` |
| `2026_12_05_005_tiroir_caisse` | Permission `pos.drawer` (accordée aux rôles ayant `pos.access`), paramètres `drawer_mode`, `drawer_pin`, `drawer_baud`, `drawer_auto_cash` |
| `2026_12_10_006_avance` | `notification_settings.send_email`, `notifications.email_pending` (file d'envoi e-mail), permissions `data.export` et `analytics.view` (Administrateur, Manager), paramètres `backup_include_files`, `cron_token` (jeton aléatoire), `scheduler_last_run`, `log_retention_days`, `notification_retention_days`, `maintenance_mode`, `maintenance_message` ; paramètres de sauvegarde regroupés dans l'onglet « Sauvegardes & tâches » |
| `2026_12_11_007_cachets` | `customer_files.doc_type / doc_number / expires_at`, `products.requires_legal_docs`, tables `stamp_orders` et `stamp_order_documents`, séquence `CAC`, permissions `stamps.view`, `stamps.manage`, `stamps.verify` (rôles ayant `pos.access`) et `stamps.override` (administrateur), paramètres `stamp_block_walk_in`, `stamp_require_docs`, `stamp_require_requester_cin`, `stamp_declaration` |
| `2026_12_12_008_bons_retrait` | table `order_slips`, séquence `BR`, paramètres `order_slip_days`, `order_slip_terms` |
| `2026_12_14_010_auto_nesting` | tables `nesting_materials`, `nesting_projects`, `nesting_items`, `nesting_exports`, `nesting_production_logs` ; supports « Film DTF 30 cm » et « Vinyle adhésif 100 cm » ; séquence `NST` ; permissions `nesting.view`, `nesting.manage`, `nesting.produce`, `nesting.settings` ; paramètres `nesting_*` (voir `docs/NESTING.md`) |
| `2026_12_13_009_bons_retrait_manuels` | `order_slips.is_manual`, `deposit_method_id`, `final_payment`, `final_method_id` (bons sans ticket ni facture) |
| `2026_12_15_011_smart_imposition` | tables `imposition_papers`, `imposition_projects`, `imposition_items`, `imposition_sheets`, `imposition_positions`, `imposition_exports` ; colonne `users.locale` ; papiers SRA3 / A3 / A4 / A2 ; séquence `IMP` ; permissions `imposition.view`, `imposition.manage`, `imposition.approve`, `imposition.produce`, `imposition.settings` ; paramètres `imposition_default_dpi`, `imposition_min_dpi`, `imposition_max_upload_mb`, `imposition_time_budget` (voir `docs/IMPOSITION.md`) |
| `2026_12_16_012_ai_design` | tables `ai_providers`, `ai_models`, `ai_design_projects`, `ai_generation_jobs`, `ai_design_assets`, `ai_design_versions`, `ai_design_approvals`, `ai_design_templates`, `ai_usage_logs` ; 4 fournisseurs (sans clé) et 12 modèles ; séquence `AID` ; permissions `ai.view`, `ai.generate`, `ai.approve`, `ai.override`, `ai.manage` ; paramètres `ai_*` ; notification `design_feedback` (voir `docs/AI_DESIGN.md`) |
| `2026_12_17_013_livraison_suivi` | complète `deliveries` (`tracking_token`, `sale_id`, `shipped_at`, `delivered_by`, `cancel_reason`) et `delivery_items` (`product_id`, `source_item_id`, `dimensions`, `unit`, `ordered_quantity`, `sort_order`) ; table `customer_emails` (file des e-mails clients, unique par document et événement) ; `production_orders.tracking_token` ; permission `deliveries.cancel` ; paramètres `delivery_terms`, `customer_email_*` ; notifications `delivery_done`, `production_status`, `customer_email_failed` (voir `docs/LIVRAISON_SUIVI.md`) |
| `2026_12_18_014_whatsapp` | 16 tables `wa_*` (voir ci-dessus) ; 5 étiquettes et 9 automatisations (désactivées) ; permissions `whatsapp.view`, `whatsapp.reply` (rôles ayant le POS ou la création de devis), `whatsapp.assign`, `whatsapp.manage`, `whatsapp.analytics` (administrateur, gérant) ; paramètres `wa_*` ; notifications `wa_new_contact`, `wa_assigned`, `wa_followup_due`, `wa_send_failed` (voir `docs/WHATSAPP.md`) |
| `2026_12_19_015_preflight` | 6 tables `preflight_*` ; `products.preflight_profile_id` ; 9 profils ; numérotation PF- ; permissions `preflight.view`, `preflight.inspect`, `preflight.approve`, `preflight.override`, `preflight.settings` ; paramètres `preflight_block_production`, `preflight_require_for_production`, `preflight_max_mb` ; notifications `preflight_failed`, `preflight_approved` (voir `docs/PREFLIGHT.md`) |
| `2026_12_20_016_bon_designer` | 9 tables `bon_*` ; série BC- ; permissions `bon.view`, `bon.generate` (rôles ayant le POS), `bon.design` (graphiste), `bon.settings` ; paramètres `bon_default_print_mode`, `bon_max_batch`, `bon_safe_margin` et champs société `business_name_ar`, `business_activity_ar`, `business_address_ar`, `business_phone2`, `business_slogan`, `brand_color_primary`, `brand_color_secondary` (voir `docs/BON_DESIGNER.md`) |
| `2026_12_21_017_serial_designer` | 15 tables `serial_*` ; 14 types de produits ; série SER- ; permissions `serial.view`, `serial.design`, `serial.generate`, `serial.verify`, `serial.settings` ; 8 paramètres `serial_*` (voir `docs/SERIAL_DESIGNER.md`) |
| `2026_12_22_018_client_proofs` | 12 tables `client_proof*` ; séries BAT- et CERT- ; 7 automatisations WhatsApp `proof_*` ; 7 notifications ; permissions `proofs.view`, `proofs.manage`, `proofs.override`, `proofs.settings` ; 13 paramètres `proof_*` (voir `docs/CLIENT_PROOFS.md`) |
| `2026_12_23_019_order_portal` | 18 tables `portal_*` ; série WEB- ; 15 catégories, 10 produits, 25 champs, 49 options ; 34 modèles de messages FR / darija ; automatisation WhatsApp `portal_update` ; 3 notifications ; permissions `portal.view`, `portal.manage`, `portal.payments`, `portal.settings` ; 16 paramètres `portal_*` (voir `docs/ORDER_PORTAL.md`) |
| `2026_12_24_020_stationery` | 19 tables `stationery_*` (catalogue, profils de marque, polices, modèles et versions, créations et versions figées, séries et plages, carnets NCR, chiffrages, impositions, checklist, demandes B2B, droits, journal) ; séries PAP- et PAPW- ; 16 familles / secteurs, 46 types ; 13 permissions `stationery.*` ; 20 paramètres `st_*` ; 3 notifications ; automatisation WhatsApp `stationery_ready`. Aucune table existante modifiée (voir `docs/STATIONERY.md`) |
| `2026_12_26_021_qr_codes` | 12 tables `qr_code*` (QR, versions du design, historique des destinations, scans sans IP, limites de débit, campagnes, modèles, lots et lignes, fichiers, réglages, journal) ; séries QR-, QRC-, QRB- ; 12 permissions `qr.*` ; 12 réglages. Aucune table existante modifiée (voir `docs/QR_CODES.md`) |
| `2026_12_28_022_nfc_cards` | 32 tables `nfc_*` (fournisseurs, modèles de puces NTAG213/215/216, matières, lots, finitions, produits, profils hébergés et leurs médias / contacts / réseaux / boutons / versions / statistiques / abonnements, commandes de cartes, puces et affectations, mouvements de stock, modèles, conceptions, zones, versions, approbations, lecteurs et journal matériel, tâches et journal de programmation, enregistrements NDEF, assemblage, contrôles qualité, livraisons) ; séries NFC-, NFP-, NFL- ; type papeterie « Carte de visite NFC » ; 12 permissions `nfc.*` ; 10 réglages `nfc_*`. Aucune table existante modifiée (voir `docs/NFC_CARDS.md`) |
| `2026_12_04_003_production_erp` | `production_orders.materials_deducted_at` (nomenclature déduite une seule fois), notifications `production_new`, `production_ready`, `design_validation` |

## Règles comptables des documents (Phase 5)

- Une facture **brouillon** n'a pas de numéro et n'entre ni dans le chiffre d'affaires ni dans le solde client.
- La **validation** attribue le numéro (séquence sans trou, sous verrou), fige les coordonnées client et entreprise (`*_snapshot`) et verrouille la facture (`is_locked`).
- Une facture validée ne se modifie ni ne se supprime : elle se corrige par un **avoir**. L'annulation émet un avoir total ; la facture annulée et son avoir restent dans le chiffre d'affaires et le solde client, où ils se compensent.
- `paid_amount`, `credited_amount`, `balance_due` et le statut (payée, partielle, impayée, en retard) sont recalculés à partir de `payment_allocations` et `credit_note_allocations`.
- Facture de solde = lignes du devis + une ligne négative par taux de TVA et par facture d'acompte (`invoice_deposits`) ; la remise globale ne s'applique jamais aux lignes négatives.
- Un règlement non imputé reste une avance (`payments.unallocated_amount`) imputable plus tard ; un ticket facturé transmet ses règlements à la facture.

## Règles de production (Phase 6)

- **Coût horaire machine** = `hourly_cost` + électricité (`electricity_cost_per_hour`, sinon `power_kw` × prix du kWh
  paramétré) + `maintenance_cost_per_hour`. `machine_usage.cost` = heures × coût horaire au moment de la saisie.
- **Coût réel d'un ordre** (`production_orders.actual_cost`) = Σ `material_consumption.total_cost` + Σ `machine_usage.cost`,
  recalculé à chaque saisie / annulation.
- **Consommations** : chaque ligne de `material_consumption` est liée à son mouvement de stock (`stock_movement_id`,
  type « consumption ») ; l'annulation crée un ajustement positif. La nomenclature (`product_materials` : quantité par unité
  vendue + gâche %) est déduite une fois (`materials_deducted_at`) au passage à « Prêt » si `auto_deduct_production` est actif ;
  une matière au m² sans dimensions n'est jamais estimée.
- **Ventes POS** : avec `auto_create_from_sale`, les lignes de type travail d'impression / design / pose / produit fini
  créent un ordre et la nomenclature n'est plus déduite à la vente (la production s'en charge) : pas de double sortie.
- **Calculateurs** : `cost_parameters` (par calculateur, valeur, unité, matière liée facultative). Les valeurs par défaut sont 0 ;
  un paramètre à 0 utilisé est signalé. `cost_estimates` conserve entrées, détail et résultats de chaque estimation.

## Règles financières (Phase 7)

- **Chiffre d'affaires HT** (une seule définition, `Analytics::revenueSql()`) : tickets POS non facturés (au prorata des
  remboursements) + factures validées − avoirs. **Résultat net estimé** = CA HT − coût des ventes − dépenses HT
  (`amount − tax_amount`). Les achats de matières ne sont pas déduits une seconde fois : ils entrent dans le coût des ventes
  via le coût unitaire enregistré sur chaque ligne vendue.
- **Dépenses** : `amount` est le TTC payé, `tax_amount` la TVA récupérable. Un mode de paiement « espèces » exige une caisse
  ouverte et crée un mouvement `expense` (négatif) ; une modification ou suppression passe un mouvement `adjustment` inverse
  (jamais de suppression de mouvement de caisse). Suppression logique (`deleted_at`).
- **Dépenses récurrentes** : `next_date` avance selon la fréquence (pas de débordement de mois ; une échéance en fin de mois
  reste en fin de mois). Création automatique seulement si `auto_create` et mode hors espèces ; sinon notification.
- **Achats** : la réception d'une ligne de commande appelle `StockService::move(…, 'purchase', coût HT)` → coût moyen pondéré ;
  une ligne libre ne se réceptionne pas. Un écart de prix crée une ligne `supplier_material_prices`.
- **Dette fournisseur** = Σ factures non annulées − Σ règlements valides − Σ retours validés (`PurchaseService::BALANCE_SQL`).
  **Reste d'une facture** = `total − paid_amount − returned_amount` ; `paid_amount` est recalculé depuis `supplier_payments`.
- Un règlement global est réparti en un bon par facture (plus anciennes d'abord) ; le reliquat est un acompte
  (`purchase_invoice_id` NULL). Une facture réglée, retournée ou entrée en stock n'est plus modifiable ; une facture directe
  annulée contre-passe son entrée en stock.
- **Retour fournisseur** validé : mouvement `supplier_return` (sortie au coût moyen) et avoir imputé sur la facture liée
  dans la limite de son reste dû.
- **Balance âgée** (`DebtService`) : règlements et avoirs imputés FIFO sur les pièces les plus anciennes ; retard calculé par
  rapport à l'échéance de chaque pièce (date du ticket pour le POS).
- **TVA** : collectée = TVA des tickets et factures − TVA des avoirs ; déductible = TVA des factures fournisseurs + TVA
  récupérable des dépenses (régime des débits).
