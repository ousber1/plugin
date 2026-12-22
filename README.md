# HO CREATIVE — POS & ERP

Logiciel de gestion (point de vente + ERP) conçu pour une agence marocaine d'impression,
de publicité, de design et de communication. Interface entièrement en français, devise MAD (DH).

**Stack :** PHP 8.2+ · MySQL/MariaDB · PDO · Bootstrap 5 · JavaScript natif / AJAX.
Aucune installation Composer requise : les bibliothèques PDF (dompdf, php-qrcode) sont incluses dans `vendor/`. Compatible hébergement mutualisé cPanel.

## Démarrage rapide

1. Copiez les fichiers sur le serveur (ex. `public_html/erp/`).
2. Créez une base MySQL vide et un utilisateur (cPanel › Bases de données MySQL).
3. Ouvrez l'URL du site : l'assistant `/install/` vous guide.

Guide complet (cPanel, cron, sauvegardes, mise à jour, dépannage, liste de contrôle) : [docs/INSTALLATION.md](docs/INSTALLATION.md)

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [Base de données](docs/DATABASE.md)
- [Sécurité](docs/SECURITY.md)
- [Auto nesting DTF & sticker](docs/NESTING.md)
- [Smart imposition (feuilles)](docs/IMPOSITION.md)
- [Assistant design IA](docs/AI_DESIGN.md)
- [Bons de livraison, suivi QR et e-mails clients](docs/LIVRAISON_SUIVI.md)
- [Messagerie WhatsApp unifiée](docs/WHATSAPP.md)
- [Contrôle des fichiers d'impression (preflight)](docs/PREFLIGHT.md)
- [Bon Designer Pro (bons A5 en deux exemplaires)](docs/BON_DESIGNER.md)
- [Smart Numbering & Serial Designer Pro (billets et cartes numérotés)](docs/SERIAL_DESIGNER.md)
- [Client Proof Approval Pro (BAT client en ligne)](docs/CLIENT_PROOFS.md)
- [Smart Order Portal Pro (commande en ligne des clients)](docs/ORDER_PORTAL.md)
- [Smart Stationery & Document Designer (papeterie, carnets NCR, documents d'entreprise)](docs/STATIONERY.md)
- [Smart QR Code Generator (QR statiques / dynamiques, campagnes, lots, planches)](docs/QR_CODES.md)
- [Smart NFC Business Card Studio (cartes NFC NTAG, profils hébergés, programmation vérifiée, production A / B)](docs/NFC_CARDS.md)
- [Tests](docs/TESTING.md)
- [Avancement](docs/PROGRESS.md)

## État

Les 10 phases sont terminées : architecture et installation, tableau de bord et paramètres, clients / fournisseurs / catalogue / stock, point de vente et caisse, devis / factures / avoirs / PDF, production et design, finances / achats / rapports, sauvegardes / notifications / analyses, tests automatisés, guide de déploiement.
Détail : [docs/PROGRESS.md](docs/PROGRESS.md).
