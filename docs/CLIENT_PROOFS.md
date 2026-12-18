# Client Proof Approval Pro — BAT client en ligne

Le client relit sa maquette sur un lien sécurisé (sans compte), l'annote, demande des modifications, la refuse ou
l'approuve. Chaque approbation porte sur **une version figée précise** (empreinte SHA-256) et produit un certificat PDF.
**Aucun ordre de production lié ne peut passer en fabrication** tant que la version actuelle n'est pas approuvée, sauf
dérogation motivée d'un responsable.

## 1. Navigation (menu « BAT client »)

| Page | Route | Droit |
|---|---|---|
| Tableau de bord (indicateurs, épreuves récentes, dernières décisions) | `proofs` | `proofs.view` |
| Créer un BAT | `proofs/create` (`?production=ID` ou `?sales_order=ID`) | `proofs.manage` |
| Toutes les épreuves / En attente / Demandes de modification / Approuvés / Refusés | `proofs/list?status=…` | `proofs.view` |
| Historique des approbations (registre chaîné + dérogations) | `proofs/history` | `proofs.view` |
| Réglages | `proofs/settings` | `proofs.settings` |
| Éditeur d'une épreuve | `proofs/{id}` | `proofs.view` |
| Portail client | `bat/{jeton}` | aucun (lien) |

Filtres de la liste : recherche, statut ou groupe, client, employé, catégorie, période, échéance (dépassée,
aujourd'hui, sous 7 jours). Un bouton **BAT client** apparaît sur chaque ordre de production et bon de commande
(épreuves liées, alerte de blocage, création préremplie).

## 2. Éditeur (3 colonnes)

- **Gauche** : commande et client, catégorie, graphiste, échéance, instructions, notes internes ; fichiers du
  brouillon (glisser-déposer, ordre, retrait, reprise d'une pièce jointe de l'ordre) ; publication ; liste des versions.
- **Centre** : visionneuse (PDF via pdf.js, TIFF via UTIF, PNG / JPG / SVG), pages, zoom, plein écran, onglets de
  fichiers, comparaison **côte à côte** ou **en rideau** avec une autre version, annotations (punaise, cadre,
  surligneur, flèche, 5 couleurs), détails de la version (empreinte, intégrité).
- **Droite** : barrière de production, lien (copier, nouveau lien, révoquer), envoi / relance, démarrage de révision,
  décision reçue hors portail, dérogation, annulation ; commentaires (réponses, résolu, notes internes) ;
  décisions et certificats ; notifications et relances ; journal chaîné ; liens d'accès.

## 3. Cycle de vie

`Brouillon → Épreuve prête → Envoyée → Consultée → En relecture → Approuvée`, avec
`Modifications demandées → Révision en cours → Renvoyée`, `Refusée`, `Expirée`, `Annulée`.

- **Publier** fige la version : empreinte SHA-256 de chaque fichier et de la version, plus aucune modification.
- **Nouvelle version** : la précédente devient « remplacée », ses commentaires restent visibles ; le client est
  notifié. Une version dépassée **ne peut jamais être approuvée** (contrôle serveur sous verrou).
- **Remplacer une version approuvée** exige un motif ; l'approbation est retirée de l'épreuve (le registre la
  conserve) et la production est rebloquée.
- Avant chaque décision, les fichiers sont recontrôlés sur le disque : un fichier altéré bloque la décision.

## 4. Portail client

Lien `bat/<48 caractères hexadécimaux>` : seule l'empreinte SHA-256 du jeton est stockée (plus une copie chiffrée
pour pouvoir recopier le lien). Pas d'identifiant séquentiel, `noindex`, `no-referrer`, fichiers servis en bac à
sable (CSP `sandbox`, `nosniff`) et uniquement pour les versions publiées de cette épreuve. Téléchargement seulement
s'il est autorisé.

- Identité de l'entreprise (logo, couleurs, coordonnées), langue FR / AR (RTL), mobile.
- Annotations et commentaires (nom demandé une fois), réponses de l'équipe.
- **Approuver** en deux étapes : déclaration lue + case cochée, puis confirmation finale. Le texte accepté doit être
  exactement celui affiché (contrôle d'empreinte côté serveur).
- **Demander des modifications** / **Refuser** : explication ou annotations obligatoires.
- **OTP optionnel** (par épreuve) : code à 6 chiffres par e-mail ou WhatsApp (fenêtre de 24 h), 10 minutes, 5 essais.
- Limitation : 20 jetons invalides / 10 min par IP, 60 actions / 10 min, 5 codes / heure.
- Lien expiré ou révoqué : page 410 avec les coordonnées de l'entreprise ; lien inconnu : 404.

## 5. Approbation et certificat

Chaque décision est enregistrée dans `client_proof_approvals` : version, empreinte, nom, contact, déclaration exacte
et langue, méthode (portail, portail + OTP, saisie par l'équipe), IP (paramétrable), navigateur, commentaire. Les
enregistrements sont **chaînés** (`record_hash` = SHA-256 de l'enregistrement + du précédent) : toute modification en
base est signalée dans l'historique. Chaque épreuve a aussi son journal chaîné (`client_proof_audit_logs`).

Le certificat PDF (A4, FR + AR) reprend la commande, l'épreuve, la version et son identifiant, le client, l'approbateur,
la date, la méthode, l'IP, l'empreinte, la déclaration et la liste des fichiers avec leur SHA-256. Il est joint à
l'e-mail de confirmation et téléchargeable depuis le portail.

## 6. Notifications et relances

| Évènement | Client (WhatsApp + e-mail) | Équipe |
|---|---|---|
| Envoi / nouvelle version | `proof_ready`, `proof_new_version` | — |
| Consultation | — | créateur |
| Modifications demandées | `proof_changes` | graphiste ou responsable de l'ordre |
| Approuvé / refusé | `proof_approved` (+ certificat), `proof_rejected` | créateur, responsables |
| Relances (24 h, 48 h par défaut), échéance proche | `proof_reminder`, `proof_deadline` | — |
| Escalade (72 h), expiration | — | responsables, créateur |

WhatsApp passe par les automatisations existantes (consentement, modèle approuvé hors fenêtre de 24 h). Les textes
se modifient dans **WhatsApp › Réglages › Automatisations**. Chaque message est enregistré une seule fois
(`client_proof_notifications`, clé unique) ; les relances s'arrêtent dès la décision. La tâche planifiée
« BAT : relances et échéances » s'exécute avec `cron.php`.

## 7. Production

`ProductionService::setStatus` appelle `ProofService::assertProductionAllowed` : passage en fabrication refusé si un BAT
lié n'est pas approuvé sur sa version actuelle (`proof_block_production`). Option : exiger un BAT approuvé pour
tout ordre (`proof_require_for_production`). La **dérogation** (`proofs.override`, administrateurs et responsables)
exige un motif de 10 caractères, vaut pour la version actuelle seulement et est journalisée (journal, audit, notification).

## 8. Droits

| Droit | Administrateur | Responsable | Graphiste | Production |
|---|---|---|---|---|
| `proofs.view` | ✔ | ✔ | ✔ | ✔ |
| `proofs.manage` | ✔ | ✔ | ✔ | |
| `proofs.override` | ✔ | ✔ | | |
| `proofs.settings` | ✔ | ✔ | | |

## 9. Tables (migration `2026_12_22_018_client_proofs`)

`client_proofs`, `client_proof_versions`, `client_proof_files`, `client_proof_tokens`, `client_proof_annotations`,
`client_proof_comments`, `client_proof_approvals`, `client_proof_revisions`, `client_proof_notifications`,
`client_proof_reminders`, `client_proof_audit_logs`, `client_proof_access_attempts`. Clients, employés, commandes et
notifications réutilisent les tables existantes. Séries `BAT-{YYYY}-` et `CERT-{YYYY}-`.

## 10. Installation

1. Déposez les fichiers ; la migration s'applique automatiquement au premier chargement d'une page.
2. Le dossier `storage/proofs/` est créé automatiquement avec un `.htaccess` qui interdit l'accès direct.
3. Le cron existant (`cron.php`) traite les relances. Aucune extension supplémentaire : GD pour les vignettes PNG / JPG
   (les vignettes PDF / TIFF / SVG sont produites par le navigateur) ; `pdfinfo` facultatif pour le nombre de pages.
4. Réglez les délais, la déclaration FR / AR et le blocage dans **BAT client › Réglages**.

## 11. Tests

`php tests/run.php --filter=Proof` : 3 tests d'intégration (`ClientProofTest`) et 2 HTTP (`ProofHttpTest`) couvrant
les 18 essais d'acceptation (création depuis un ordre, lien, portail sans compte, aperçus, annotations, modifications,
nouvelle version, comparaison, approbation de la bonne version, certificat, empreinte, notifications, blocage de la
production, remplacement non silencieux, dérogation, expiration, mobile, historique).

## 12. Retour arrière

Restaurez les fichiers précédents puis (après sauvegarde) :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS client_proof_access_attempts, client_proof_audit_logs, client_proof_reminders, client_proof_notifications,
  client_proof_revisions, client_proof_approvals, client_proof_comments, client_proof_annotations, client_proof_tokens,
  client_proof_files, client_proof_versions, client_proofs;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'proofs');
DELETE FROM permissions WHERE module = 'proofs';
DELETE FROM settings WHERE setting_group = 'proofs';
DELETE FROM document_sequences WHERE doc_type IN ('client_proof', 'proof_certificate');
DELETE FROM wa_automations WHERE code LIKE 'proof\_%';
DELETE FROM notification_settings WHERE type LIKE 'proof\_%';
DELETE FROM schema_migrations WHERE version = '2026_12_22_018_client_proofs';
```

Supprimez ensuite le dossier `storage/proofs/`. Ce script a été exécuté sur une copie de la base : les 12 tables, les
droits, paramètres, automatisations et séries sont retirés (171 → 159 tables), le reste est intact, et la migration
se réapplique ensuite sans erreur.
