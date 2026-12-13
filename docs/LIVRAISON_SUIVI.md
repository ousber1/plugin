# Bons de livraison, fiche de suivi A5 (QR code) et e-mails aux clients

## Installation
Envoyez les fichiers sur l'hébergement : la migration `2026_12_17_013_livraison_suivi` s'applique toute seule au premier chargement.
Elle **complète** les tables `deliveries` / `delivery_items` qui existaient déjà (sans interface), crée la file `customer_emails`,
ajoute un jeton de suivi aux ordres de production, la permission `deliveries.cancel` et les paramètres d'e-mail client.
Aucune extension PHP nouvelle. Pour les e-mails : **Paramètres › E-mail** (SMTP conseillé) doit être configuré.

## Bon de livraison (BL-AAAA-NNNN)
- **Où ?** Bouton « Bon de livraison » sur une facture validée, un ticket, un bon de commande ou un ordre de production ;
  ou **Ventes › Bons de livraison › Nouveau bon manuel** (client à choisir, lignes libres).
- **Livraisons partielles :** le formulaire affiche commandé / déjà livré / reste. Impossible de livrer plus que le reste.
  Annuler un bon remet ses quantités « à livrer ».
- **Statuts :** Préparé → En livraison (livreur) → Livré (nom de la personne qui réceptionne, date/heure, jamais dans le futur) ; Annulé (motif).
  Un bon livré ne peut être annulé que par un administrateur. Historique dans `delivery_status_history`.
- **Liens :** départ en livraison → l'ordre de production lié passe en « Livraison » ; tout livré → « Terminé ».
  Bon de commande entièrement livré → « Livré ».
- **Impression :** A4 ou A5, PDF, **sans prix**, avec QR code de suivi, signatures « Pour l'agence » et « Réception client »,
  conditions modifiables dans **Paramètres › Documents**.
- **Recherche :** scannez le QR d'un bon dans la recherche de la liste : il s'ouvre directement.

## Fiche de suivi A5 (ordre de production)
Bouton **« Fiche de suivi A5 »** sur l'ordre de production (impression ou PDF A5). Elle accompagne le travail dans l'atelier :
numéro, priorité, client, échéance, lignes (dimensions, quantités, matière, finition), instructions, grille « Étape / Date / Visa »
et **QR code** vers la page de suivi.

## Page de suivi publique `/t/<jeton>`
Ouverte par le QR (fiche A5 ou bon de livraison) ou le lien envoyé par e-mail / WhatsApp. Sans connexion, sans prix, sans fichier ;
seulement l'avancement, les dates, les livraisons. Le client n'est désigné que par sa société ou son prénom.
Le personnel connecté y voit un bouton « Ouvrir la fiche interne ». Jeton aléatoire de 128 bits, `noindex`.

## E-mails automatiques aux clients
**Paramètres › Notifications › E-mails automatiques aux clients** :
- étapes de production qui déclenchent un e-mail (par défaut : Fabrication, Prête, En livraison, Terminée) ;
- e-mail au départ en livraison et à la livraison (PDF du bon joint, désactivable).

Règles : jamais au client comptoir ; adresse de la fiche client ; **un seul e-mail par étape et par commande** ;
envoi après l'affichage de la page (ne ralentit pas la caisse) et repris par la tâche planifiée « E-mails aux clients ».
Un échec SMTP est enregistré (une seule tentative) et crée la notification « E-mail au client non envoyé ».
Bouton **Envoyer** sur l'ordre et le bon pour un envoi immédiat (adresse modifiable). Historique sur chaque fiche.

Notifications internes ajoutées : « Bon de livraison livré », « Changement de statut d'un ordre de production » (désactivée par défaut),
« E-mail au client non envoyé » — chacune avec l'option « Aussi par e-mail ».

## Tests
`tests/Integration/DeliveryTrackingTest.php` (5 tests, serveur SMTP de test `tests/lib/smtp_sink.php` : e-mails réellement reçus, PDF joint)
et `tests/Http/DeliveryHttpTest.php` (2 tests : pages, A4/A5/PDF mesurés, suivi public, permissions, CSRF).

## Retour arrière
Restaurez les fichiers précédents puis (après sauvegarde) :
```sql
DROP TABLE IF EXISTS customer_emails;
ALTER TABLE production_orders DROP INDEX uq_prod_token, DROP COLUMN tracking_token;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code = 'deliveries.cancel');
DELETE FROM permissions WHERE code = 'deliveries.cancel';
DELETE FROM settings WHERE setting_key IN ('delivery_terms','customer_email_enabled','customer_email_statuses','customer_email_delivery','customer_email_attach_pdf');
DELETE FROM notification_settings WHERE type IN ('delivery_done','production_status','customer_email_failed');
DELETE FROM schema_migrations WHERE version = '2026_12_17_013_livraison_suivi';
```
Les colonnes ajoutées à `deliveries` / `delivery_items` peuvent rester (l'ancienne version les ignore).
