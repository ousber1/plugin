# Messagerie WhatsApp unifiée

Boîte de réception WhatsApp intégrée au POS : conversations clients en trois colonnes, réponses depuis le logiciel
via l'**API Cloud officielle de Meta**, actions POS (devis, factures, commandes, production, paiements), automatisations
conformes aux règles de WhatsApp, assistant IA (brouillons seulement) et statistiques.

Menu : **WhatsApp › Boîte de réception / Tableau de bord / Réglages**.

---

## 1. Prérequis

- Un compte **Meta Business** vérifié et une application de type « Business » sur <https://developers.facebook.com>.
- Le produit **WhatsApp** ajouté à l'application, avec un numéro de téléphone **dédié** (un numéro déjà utilisé
  dans l'application WhatsApp ou WhatsApp Business du téléphone doit d'abord en être supprimé).
- Le site en **HTTPS** avec un certificat valide (Meta refuse les webhooks en HTTP).
- PHP : extensions `curl`, `openssl` (chiffrement des secrets) et `fileinfo`, déjà requises par le logiciel.
- La tâche planifiée (cron) déjà configurée pour le logiciel (`docs/INSTALLATION.md`, section 7).

## 2. Configuration chez Meta

1. **Identifiants** — Dans l'application Meta › WhatsApp › *Configuration de l'API*, relevez :
   - *Phone number ID* (identifiant du numéro) ;
   - *WhatsApp Business Account ID* (WABA ID).
2. **Jeton permanent** — Ne pas utiliser le jeton temporaire de 24 h. Dans *Meta Business Suite › Paramètres de
   l'entreprise › Utilisateurs système* : créez un utilisateur système (rôle Admin), attribuez-lui l'application et le
   compte WhatsApp, puis *Générer un jeton* avec les autorisations `whatsapp_business_messaging` et
   `whatsapp_business_management`, durée « Jamais ».
3. **Clé secrète de l'application** — *Paramètres de l'application › Général › Clé secrète*. Elle sert à vérifier la
   signature de chaque webhook : **obligatoire**, sans elle les messages entrants sont refusés.

## 3. Configuration dans le logiciel

**WhatsApp › Réglages › Compte** :

| Champ | Valeur |
|---|---|
| Nom | libellé interne (ex. « Agence Casablanca ») |
| Phone Number ID / WABA ID | relevés à l'étape 2.1 |
| Jeton d'accès | jeton permanent (2.2) — chiffré en base, jamais réaffiché ni envoyé au navigateur |
| Clé secrète de l'application | (2.3) — chiffrée en base |
| Jeton de vérification | généré automatiquement ; vous pouvez le remplacer (12 à 64 caractères) |
| Version de l'API | `v21.0` par défaut |

Laisser un champ secret **vide** conserve la valeur enregistrée. Cliquez sur **Tester** : le nom vérifié et le numéro
affiché doivent apparaître. Plusieurs numéros peuvent être ajoutés (« Ajouter un numéro ») ; celui marqué « par défaut »
est utilisé pour les nouvelles conversations et les automatisations.

### Webhook

Dans l'application Meta › WhatsApp › *Configuration* › **Webhook** :

- **URL de rappel** : celle affichée dans les réglages, par exemple `https://votre-domaine.ma/whatsapp/webhook`
  (ou `https://votre-domaine.ma/index.php?route=whatsapp/webhook` sans réécriture d'URL) ;
- **Jeton de vérification** : celui affiché dans les réglages ;
- cliquez sur *Vérifier et enregistrer*, puis **abonnez le champ `messages`**.

Envoyez un message au numéro depuis un téléphone : il apparaît dans la boîte en quelques secondes. L'onglet
**Évènements** des réglages liste les webhooks reçus (traité / ignoré / en échec, avec relance manuelle).

### Modèles de messages

Hors de la **fenêtre de 24 h** qui suit le dernier message du client, WhatsApp n'autorise que des **modèles
approuvés par Meta** (créés dans *WhatsApp Manager › Modèles de messages*). Onglet **Modèles** › *Synchroniser* :
les modèles sont importés avec leur statut ; seuls les modèles `APPROVED` sont proposés à l'envoi. Les variables
`{{1}}`, `{{2}}`… sont demandées à l'agent (ou remplies par l'automatisation).

### Agents, étiquettes, réglages généraux

- **Agents** : disponibilité, répartition automatique (tour de rôle, plafond de conversations ouvertes), signature
  ajoutée aux messages.
- **Étiquettes** : nom et couleur (5 fournies).
- **Général** : activation, horaires d'ouverture par jour, consentement implicite (voir §6), intervalle de
  rafraîchissement, taille maximale des médias, assistant IA, durée de conservation des évènements.

## 4. Droits (Rôles)

| Permission | Effet | Par défaut |
|---|---|---|
| `whatsapp.view` | voir la boîte (conversations non attribuées + les siennes) | rôles ayant le POS ou la création de devis |
| `whatsapp.reply` | répondre, notes, étiquettes, relances, actions POS | idem |
| `whatsapp.assign` | voir **toutes** les conversations, attribuer, transférer | administrateur, gérant |
| `whatsapp.manage` | réglages (compte, modèles, automatisations…) | administrateur, gérant |
| `whatsapp.analytics` | tableau de bord | administrateur, gérant |

Les actions POS respectent en plus les permissions existantes (`customers.create`, `quotations.create`,
`quotations.convert`, `invoices.view`…).

## 5. Utilisation

**Colonne gauche** — conversations triées (urgentes d'abord), non-lus, recherche (nom, numéro, contenu), filtres
(boîte : toutes / les miennes / non attribuées / non lues / à relancer ; statut ; priorité ; étiquette ; agent).

**Centre** — historique paginé, photos / vidéos / audio / documents, positions, réponses citées, messages transférés,
statuts ✓ envoyé, ✓✓ distribué, ✓✓ bleu lu, ⚠ échec (avec « Renvoyer »). Saisie avec emoji, pièces jointes
(16 Mo max), réponses rapides (« / »), modèles, réponse et transfert. Un bandeau indique quand la fenêtre de 24 h est
fermée (seuls les modèles restent possibles).

**Droite** — fiche client (solde, achats, factures en retard), devis, commandes en cours, factures impayées,
production, achats récents, notes internes, étiquettes, consentement, relances, et **actions rapides** :
créer / rattacher la fiche client, nouveau devis (pré-rempli et lié à la conversation), envoyer le PDF d'un devis,
d'une facture ou d'un bon de commande, convertir un devis en commande, texte prêt à envoyer sur l'avancement de
production ou la situation de paiement, historique de la conversation.

**Gestion** — attribuer / transférer, ouvrir / en attente / clore (un message du client rouvre), priorité, relance
programmée (notification à l'heure prévue), marquer non lu ; chaque action est tracée (historique et journal
d'activité).

**Raccourcis clavier** : `/` recherche, `Alt+↑ / Alt+↓` conversation précédente / suivante, `Entrée` envoyer,
`Maj+Entrée` nouvelle ligne, `Échap` fermer.

**Langue** : bouton FR / ع dans l'en-tête de la boîte ; l'arabe passe toute l'interface de droite à gauche.

## 6. Automatisations et règles de WhatsApp

Onglet **Automatisations** (toutes **désactivées** à l'installation) :

| Code | Déclencheur |
|---|---|
| `welcome` | premier message d'un nouveau contact (une fois) |
| `business_hours` | message reçu hors horaires (une fois par jour et par conversation) |
| `new_customer` | notification interne : numéro inconnu |
| `quotation_followup` | devis envoyé sans réponse depuis N jours |
| `order_confirmation` | devis converti en bon de commande |
| `production_status` | ordre de production : fabrication, livraison, terminé |
| `ready_pickup` | ordre de production prêt à retirer |
| `payment_reminder` | facture échue depuis N jours (au plus une fois par semaine) |
| `feedback` | N jours après une livraison |

Règles appliquées :

- les messages à l'initiative de l'agence (commande, production, rappels, avis) ne partent **que si le client a
  donné son accord** (consentement « Accepté » : saisi par l'agent avec sa source, mot-clé `START`, ou — si le réglage
  est activé — premier message du client) ; le mot-clé **`STOP`** (ou ARRÊT, توقف…) désinscrit le client ;
- dans la fenêtre de 24 h, le texte libre est envoyé ; **au-delà, uniquement le modèle approuvé** choisi pour
  l'automatisation (sinon rien n'est envoyé et la raison est indiquée) ;
- chaque évènement n'est envoyé **qu'une seule fois** (unicité en base) ;
- variables disponibles : `{customer_name}`, `{company}`, `{number}`, `{total}`, `{balance}`, `{due_date}`,
  `{status}`, `{tracking_url}`.

## 7. Assistant IA (optionnel)

Utilise le fournisseur de texte configuré dans **Assistant design IA › Fournisseurs** (Anthropic). Bouton ✨ :
intention, langue (français, arabe, darija), résumé, articles demandés (quantité, dimensions, matière, finition),
informations manquantes, réponse suggérée **placée dans la zone de saisie** (jamais envoyée seule), produits du
catalogue correspondants avec le prix calculé par les règles du POS pour ce client.

« Préparer le devis » crée un devis **brouillon** (prix et remises calculés par le POS, jamais par l'IA), lié à la
conversation, à vérifier puis envoyer par un agent. La consigne interdit à l'IA d'annoncer ou de confirmer un prix,
un paiement, un délai ou une commande. Les coûts d'IA sont suivis dans *Usage & coûts* et soumis aux budgets.

## 8. Fonctionnement technique

- **Webhook** `POST /whatsapp/webhook` : signature `X-Hub-Signature-256` (HMAC-SHA256 avec la clé secrète) vérifiée
  avant tout, corps limité à 3 Mo, pas de session ni de jeton CSRF (seule route exemptée). L'évènement est
  enregistré (empreinte unique → renvoi de Meta ignoré), acquitté immédiatement (`200`), puis traité ; chaque message
  est dédoublonné par son identifiant `wamid`. Les statuts arrivés dans le désordre ne font jamais reculer un message.
- **Envois** : enregistrés puis transmis à Meta ; erreurs temporaires (limite de débit, réseau, 5xx) relancées
  automatiquement (1, 2, 4, 8 min environ, 4 essais) puis abandon notifié ; erreurs définitives traduites en français.
- **Médias reçus** : téléchargés depuis l'URL signée de Meta (hôtes Meta uniquement, empreinte SHA-256 vérifiée,
  taille limitée) dans `storage/whatsapp/AAAA/MM/` (interdit au web), servis seulement aux agents autorisés,
  dans un bac à sable (`Content-Security-Policy: sandbox`). Envois : types acceptés par WhatsApp vérifiés par le
  contenu réel du fichier.
- **Rafraîchissement** : une requête légère toutes les 5 s (modifiable), seulement si l'onglet est visible ; badge du
  menu mis à jour.
- **Tâche planifiée** (cron) : file d'envoi, relance des webhooks en échec et purge, médias en attente,
  automatisations planifiées, relances d'agents. Un cron **toutes les 5 à 15 minutes** est conseillé pour que les
  nouveaux essais et relances partent rapidement (toutes les heures fonctionne aussi, plus lentement).

## 9. Tables (migration `2026_12_18_014_whatsapp`)

`wa_accounts`, `wa_contacts`, `wa_conversations`, `wa_messages`, `wa_attachments`, `wa_templates`,
`wa_message_status`, `wa_agents`, `wa_tags`, `wa_conversation_tags`, `wa_notes`, `wa_automations`, `wa_followups`,
`wa_webhook_events`, plus `wa_conversation_events` (historique des actions) et `wa_conversation_documents` (devis,
commandes et factures liés à une conversation, pour les statistiques). Aucune table existante n'est modifiée ;
les clients, devis, commandes et factures sont ceux du POS.

**Remise à zéro** : le groupe « WhatsApp » efface conversations, messages, médias et évènements ; le compte, les
modèles, les automatisations, les étiquettes et les agents sont conservés.

## 10. Tests

`php tests/run.php --filter=WhatsApp` — 13 tests contre une doublure de l'API Graph (`tests/lib/wa_stub.php`) :
secrets chiffrés, test de connexion, modèles paginés, vérification et signature du webhook, idempotence, tous les
types de messages, médias téléchargés, statuts dans le désordre, fenêtre de 24 h, modèles et variables, limite de
débit puis nouvel essai, échec définitif notifié, transfert, consentement STOP/START, automatisations sans doublon,
devis PDF, conversion en commande, visibilité entre agents, assistant IA (brouillon au prix du POS), statistiques,
remise à zéro, permissions et CSRF par HTTP, interface arabe.

**Non testé ici** : l'API réelle de Meta (aucun compte ni accès réseau à `graph.facebook.com` dans l'environnement de
développement). Faites le test de la section 3 sur votre serveur.

## 11. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
DROP TABLE IF EXISTS wa_conversation_documents, wa_conversation_events, wa_webhook_events, wa_followups,
  wa_automations, wa_notes, wa_conversation_tags, wa_tags, wa_agents, wa_message_status, wa_templates,
  wa_attachments, wa_messages, wa_conversations, wa_contacts, wa_accounts;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'whatsapp');
DELETE FROM permissions WHERE module = 'whatsapp';
DELETE FROM settings WHERE setting_group = 'whatsapp';
DELETE FROM notification_settings WHERE type IN ('wa_new_contact','wa_assigned','wa_followup_due','wa_send_failed');
DELETE FROM schema_migrations WHERE version = '2026_12_18_014_whatsapp';
```

Supprimez ensuite le dossier `storage/whatsapp/` et retirez le webhook dans l'application Meta.
