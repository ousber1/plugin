# Smart Order Portal Pro — portail de commande client

Espace client en ligne (`/client`) branché directement sur le POS : chaque demande en ligne devient un **devis POS**,
puis **un seul bon de commande**, un **ordre de fabrication**, des **paiements POS** et un **bon de livraison**. Aucun
système de commande parallèle : le portail ajoute seulement une « enveloppe » (`portal_order_requests`) autour des
documents existants.

## 1. Côté client (`/client`)

| Page | Contenu |
|---|---|
| Accueil | Recherche, 15 univers, produits mis en avant, étapes de commande. Accessible sans compte. |
| Catégorie / produit | Galerie, description FR / AR, délais, configurateur (dimensions, quantité, options), **estimation en direct** HT / TVA / TTC. |
| Panier | Dépôt glisser-déposer des fichiers par article (contrôle du type et de la taille, aperçu, barre de progression), mode de livraison, adresse, date souhaitée, remarques. |
| Tableau de bord | Commandes, devis en attente, en production, prêtes, terminées, reste à payer, activité récente. |
| Commande | Frise de suivi (6 étapes) + QR code, devis (accepter avec signature / refuser / poser une question), fichiers et versions avec avertissements, BAT, paiement, livraison, messages, documents PDF. |
| Compte | Profil, langue, préférences de notification (e-mail / WhatsApp), adresses, mot de passe, appareils connectés. |
| Suivi public `/client/suivi/{jeton}` | Ouvert par le QR code : étape et dates uniquement, **aucune donnée personnelle ni montant**. |

Français et arabe (RTL, police Cairo) ; bascule dans l'en-tête ; mobile avec barre d'onglets en bas.

## 2. Prix

- Produit en ligne relié à un **produit du POS** : prix catalogue, remise client et TVA viennent de
  `PricingService` (les mêmes que la caisse). Produits au m² : largeur × hauteur × quantité.
- Sinon prix de base HT + TVA saisis sur le produit en ligne.
- Options : montant fixe, par unité, par m² ou pourcentage du prix de base.
- Produits « sur devis » : pas de prix affiché, l'équipe chiffre.
- L'estimation est **toujours recalculée côté serveur** à l'envoi ; le prix final est celui du devis.

## 3. Cycle de vie (16 statuts)

`submitted → awaiting_quote → quote_sent → awaiting_approval → awaiting_deposit → confirmed → design → proof_sent →
awaiting_proof → approved_production → production → quality_control → ready → out_for_delivery → completed`
(+ `cancelled`, motif obligatoire ; réouverture réservée à `portal.settings`).

1. Le client envoie sa demande → notification « nouvelle demande » à l'équipe.
2. L'équipe clique **Créer le devis** : devis POS pré-rempli (produit POS ou ligne libre, options, frais de transport),
   modifiable dans l'écran Devis habituel, puis **Envoyer le devis** avec le pourcentage d'acompte.
3. Le client accepte (nom du signataire + case d'accord) → **un seul bon de commande** (verrou de ligne, idempotent ;
   un deuxième clic ne crée rien). Il peut aussi refuser ou poser une question.
4. Acompte : déclaré par le client (virement / chèque + justificatif), **confirmé par l'équipe** dans
   *Paiements à vérifier* → paiement POS (`PaymentService`) imputé aux factures ouvertes. Une capture d'écran ne
   suffit jamais. L'équipe peut aussi saisir un paiement reçu au comptoir.
5. **Lancer la production** : bloqué tant que l'acompte manque (dérogation cochable et journalisée) ; crée l'ordre de
   fabrication et y copie les fichiers courants du client (jamais les versions remplacées).
6. BAT : quand le produit l'exige, `ProductionService::setStatus` refuse de passer en production tant que le BAT
   courant n'est pas approuvé (module BAT client). Le client valide depuis l'onglet BAT.
7. Les statuts de production, de BAT et du bon de livraison se reportent automatiquement sur la demande.

## 4. Fichiers

PDF, AI, EPS, SVG, PSD, TIFF, PNG, JPG, ZIP. Type contrôlé par les octets (pas seulement l'extension), exécutables
refusés, taille et nombre limités, stockage privé `storage/portal/{demande}/` (`.htaccess` interdit l'accès direct),
noms aléatoires, empreinte SHA-256, versions. Analyse avec le moteur de preflight : résolution effective trop faible,
proportions différentes de la commande, RVB, analyse impossible → vérification manuelle. **Le fichier du client n'est
jamais modifié.** Téléchargement en pièce jointe forcée pour les formats risqués, CSP sandbox.

## 5. Notifications

Événements : demande reçue, devis prêt, relance du devis, acompte demandé, paiement confirmé / refusé, BAT prêt /
approuvé, production lancée, prête, expédiée, terminée, changement de statut, message, et e-mails de compte.

- **Portail** : toujours (cloche + page Notifications).
- **E-mail** : file `CustomerMailService` (envoi après la réponse, journal des échecs).
- **WhatsApp** : automatisation `portal_update` (Cloud API configurée dans le module WhatsApp).
- Modèles français et darija modifiables (*Portail client › Modèles de messages*), variables `{customer_name}`,
  `{number}`, `{status}`, `{amount}`, `{deposit}`, `{balance}`, `{url}`, `{message}`.
- Clé d'unicité par demande / événement / canal : **jamais de doublon** ; chaque tentative est journalisée
  (onglet *Notifications* de la demande). Quand le module de production envoie déjà l'avis, le portail l'indique
  « déjà envoyé » au lieu d'envoyer deux fois.
- Relances des devis sans réponse par le cron existant (`Portail client : relances`).

## 6. Administration (menu « Portail client »)

Tableau de bord (KPI sur 7 / 30 / 90 / 365 jours, conversion devis → commande, ventes en ligne), demandes (filtres,
recherche, messages non lus), fiche demande (prochaine étape guidée, statut, responsable, notes internes, fichiers et
notes graphiste, paiements, livraison, messages, historique, journal des notifications), paiements à vérifier,
catalogue (catégories, produits, photos, constructeur du configurateur), comptes clients (invitation d'un client POS
existant, activation / désactivation), modèles de messages, réglages.

## 7. Sécurité

Mots de passe hachés (`Auth::hashPassword`), CSRF sur tous les POST, verrouillage 15 min après 5 échecs, limites par
IP (connexion, inscription, oubli, envois, jetons invalides), régénération de session, révocation des appareils,
vérification de l'e-mail (un compte relié à une fiche client existante exige **toujours** la vérification),
isolation stricte : chaque requête client filtre sur le compte connecté (404 sinon), documents téléchargeables limités
à ceux de la demande, aucune note interne exposée.

## 8. Droits

| Permission | Rôles par défaut |
|---|---|
| `portal.view` | admin, gérant, graphiste, caissier, production |
| `portal.manage` (statuts, devis, messages, fichiers) | admin, gérant, graphiste |
| `portal.payments` | admin, gérant, caissier |
| `portal.settings` (catalogue, comptes, modèles, réglages) | admin, gérant |

## 9. Tables (migration `2026_12_23_019_order_portal`)

`portal_customers`, `portal_customer_sessions`, `portal_addresses`, `portal_categories`, `portal_products`,
`portal_configurator_fields`, `portal_product_options`, `portal_order_requests`, `portal_order_items`,
`portal_configurator_values`, `portal_order_files`, `portal_order_status_history`, `portal_messages`,
`portal_payments`, `portal_notifications`, `portal_message_templates`, `portal_favorites`, `portal_activity_logs`.
Clients, produits, devis, bons de commande, factures, paiements, production et livraisons sont les tables existantes.
Série `WEB-{YYYY}-00001`. Données initiales : 15 catégories, 10 produits configurables, 34 modèles FR / darija.

## 10. Installation et configuration

1. Déposez les fichiers ; la migration s'applique au premier chargement.
2. *Portail client › Réglages* : coordonnées bancaires (RIB), acompte, frais de livraison, taille des fichiers,
   vérification de l'e-mail. Partagez l'adresse `/client` (QR code fourni).
3. *Catalogue en ligne* : reliez chaque produit à son produit POS pour que les prix suivent la caisse ; ajoutez photos
   et options.
4. E-mail : SMTP des paramètres de l'application. WhatsApp : module WhatsApp configuré (sinon seul le canal est sauté,
   c'est journalisé).
5. Aucune extension PHP supplémentaire (GD pour les vignettes).

Paiement en ligne : l'interface est prévue (`PortalPayments::onlineAvailable()`), **aucun prestataire bancaire n'est
branché** ; les paiements passent par virement / chèque déclarés puis vérifiés, ou au comptoir.

## 11. Tests

`php tests/run.php --filter=Portal` : 5 tests d'intégration (`OrderPortalTest`) et 2 HTTP (`PortalHttpTest`) :
inscription, vérification, verrouillage, réinitialisation, catalogue et estimation avec les prix POS, envoi avec
fichiers (multipart), demande visible dans le POS, devis, accord → un seul bon de commande, acompte déclaré puis
vérifié, blocage de la production sans acompte puis sans BAT, synchronisation des statuts, livraison, documents,
déduplication des notifications, isolation entre clients, suivi public sans données personnelles, arabe RTL, pages
d'administration, droits par rôle, CSRF, portail fermé.

## 12. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS portal_activity_logs, portal_favorites, portal_message_templates, portal_notifications, portal_payments,
  portal_messages, portal_order_status_history, portal_order_files, portal_configurator_values, portal_order_items,
  portal_order_requests, portal_product_options, portal_configurator_fields, portal_products, portal_categories,
  portal_addresses, portal_customer_sessions, portal_customers;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'portal');
DELETE FROM permissions WHERE module = 'portal';
DELETE FROM settings WHERE setting_group = 'portal';
DELETE FROM document_sequences WHERE doc_type = 'portal_request';
DELETE FROM wa_automations WHERE code = 'portal_update';
DELETE FROM notification_settings WHERE type LIKE 'portal\_%';
DELETE FROM schema_migrations WHERE version = '2026_12_23_019_order_portal';
```

Supprimez ensuite `storage/portal/` et `assets/uploads/portal/`. Les devis, bons de commande, paiements et ordres de
fabrication créés depuis le portail restent dans le POS (ce sont des documents normaux). Script exécuté sur une copie
de la base : 189 → 171 tables, le reste intact, et la migration se réapplique ensuite sans erreur.
