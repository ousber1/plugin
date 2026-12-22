# HO CREATIVE — Suivi d'avancement

Légende : ✅ terminé et testé · 🟡 base posée (schéma prêt, interface à venir) · ⬜ à faire

## Phase 1 — Architecture ✅
- ✅ Architecture et arborescence ([ARCHITECTURE.md](ARCHITECTURE.md))
- ✅ Schéma de base complet : 87 tables, 232 clés étrangères ([DATABASE.md](DATABASE.md))
- ✅ Données de référence (rôles, 84 permissions, unités, TVA, catégories, machines, paramètres de coûts, numérotation)
- ✅ Système de configuration (`config/config.php` généré, paramètres métier en base)
- ✅ Noyau : routeur, contrôleur, vues, requête/réponse, validation FR
- ✅ Sécurité : PDO préparé, CSRF, XSS, sessions sécurisées, verrouillage anti force brute, permissions, audit ([SECURITY.md](SECURITY.md))
- ✅ Numérotation des documents sans trou (verrou de ligne, remise à zéro annuelle)
- ✅ Assistant d'installation en 6 étapes + verrouillage
- ✅ Connexion / déconnexion, page d'état du système

## Phase 2 — Fondations ✅
- ✅ Tableau de bord : CA jour/semaine/mois/année avec variation, dépenses, bénéfice estimé, marge, encours, devis en attente,
  ventes, factures (payées/partielles/impayées), clients, production (en cours/en retard/à livrer), stock faible,
  performance machines, paiements et activité récents ; graphiques CA/dépenses/bénéfice 12 mois, ventes journalières,
  ventes par catégorie et par machine ; top produits, services et clients — tout calculé depuis la base
- ✅ Navigation : barre latérale repliable filtrée par permission, fil d'Ariane, thème clair/sombre mémorisé sur le compte
- ✅ Notifications : cloche avec compteur, menu déroulant AJAX, centre de notifications, lecture individuelle
- ✅ Paramètres (11 onglets) : entreprise + logo, devise, taux de TVA, documents, numérotation (aperçu en direct,
  anti-doublon), POS, stock & production, PDF (cachet, signature), apparence, notifications, e-mail SMTP (test d'envoi), sécurité
- ✅ Utilisateurs : liste/recherche/filtres, création, modification, activation, déverrouillage, réinitialisation
  du mot de passe, suppression logique, permissions particulières par utilisateur ; protection du dernier administrateur
- ✅ Rôles : création, matrice de permissions par module, suppression des rôles personnalisés ; droits appliqués immédiatement
- ✅ Profil, changement de mot de passe, historique des connexions ; mot de passe oublié par e-mail
- ✅ Journal d'activité consultable (filtres, détail avant/après)
- ⏭ Recherche globale : livrée en Phase 3 avec les clients, produits et documents à rechercher

## Phase 3 — Gestion commerciale ✅
- ✅ Clients (CRM) : 8 types, ICE/IF/RC/CIN, recherche, filtres, tri, fiche à onglets (devis, factures, ventes,
  paiements, commandes, avoirs, fichiers, fidélité, prix négociés), solde et crédit autorisé, relevé de compte
  imprimable, WhatsApp, groupes de clients, import / export CSV
- ✅ Fournisseurs : fiche, dettes, historique d'achats, prix des matières par fournisseur, export CSV
- ✅ Catégories (sous-catégories, couleur, icône, ordre)
- ✅ Produits & services : 7 types, prix détail / pro / gros / contrat, prix minimum, coût et marge, TVA,
  code-barres, image, nomenclature matières, stock initial, bouton rapide POS, duplication, import / export CSV
- ✅ Packs : composants, valeur et coût calculés, remise, marge, période de disponibilité, visuel
- ✅ Matières premières : 16 types, laize/longueur, coût moyen pondéré, comparaison des fournisseurs, machines associées
- ✅ Stock : état et valorisation, alertes stock faible (notification), entrées / sorties / pertes / ajustements tracés,
  journal des mouvements filtrable et exportable, inventaires physiques avec validation des écarts
- ✅ Recherche globale (Ctrl+K) : clients, catalogue, packs, matières, fournisseurs, documents par numéro
- ✅ Commandes, factures, paiements et retours fournisseurs : saisie livrée en Phase 7
- ⏭ Transferts entre emplacements : un seul emplacement pour l'instant (le schéma est prêt)
- ⏭ Bon de sortie et relevé en PDF : Phase 5 (le relevé est déjà imprimable / enregistrable en PDF par le navigateur)

## Phase 4 — Point de vente ✅
- ✅ Écran POS plein écran (bureau, tablette, mobile) : recherche, scan de code-barres (Entrée), catégories, boutons rapides,
  images, packs, travaux au m² (largeur × hauteur × exemplaires), article libre avec création au catalogue
- ✅ Prix client automatiques (prix négocié → liste de prix → détail), remise de groupe, remise ligne et globale,
  prix modifiable selon permission, prix minimum, TVA par ligne
- ✅ Encaissement : espèces (rendu de monnaie), carte, virement, chèque, mobile (référence obligatoire), paiement mixte,
  partiel et à crédit (limite de crédit contrôlée)
- ✅ Ventes en attente (mise en attente / reprise / suppression), panier conservé si la page est rechargée
- ✅ Ticket thermique 58 / 80 mm (montant en lettres, ventilation TVA) et bon de vente A4
- ✅ Historique des ventes filtrable et exportable, détail, annulation (même session), retours partiels avec
  remise en stock et remboursement plafonné au montant payé (ou avoir sur le compte client)
- ✅ Caisse : ouverture (fond), dépôts / retraits / transferts, solde théorique, clôture avec comptage des billets et pièces,
  écart, rapports X et Z imprimables, historique des sessions, notification d'écart
- ✅ Stock déduit automatiquement (produits suivis, composants des packs, matières de la nomenclature)
- ✅ Points de fidélité (si activés), alerte de crédit client proche de la limite
- ✅ Facture A4 officielle depuis un ticket et conversion devis → vente : livrées en Phase 5

## Phase 5 — Documents commerciaux ✅
- ✅ Éditeur commun devis / factures : recherche catalogue (prix du client), travaux au m², lignes libres, remise ligne et
  globale, frais de design / pose / transport, TVA par ligne, totaux recalculés en direct **par le serveur**
- ✅ Devis : numérotation, validité, délai et date de livraison, suivi commercial (brouillon, envoyé, en attente, accepté,
  refusé avec motif, expiré automatiquement, converti), historique, duplication, alerte avant expiration, taux de transformation,
  coût et marge estimés (permission)
- ✅ Conversions : devis → facture, facture d'acompte (%), facture de solde (acomptes déduits automatiquement),
  bon de commande, vente au comptoir (ouverte directement au POS) ; bon de commande → facture ; ticket → facture
  (règlements du ticket imputés, réaffectation d'un ticket « comptoir » à un client)
- ✅ Factures : brouillon modifiable, validation = numéro définitif sans trou + coordonnées figées + verrouillage ;
  statuts payée / partielle / impayée / en retard (calculés), échéance, relances (e-mail, WhatsApp, appel, courrier)
- ✅ Annulation d'une facture validée par **avoir total automatique** (jamais de suppression) ; avoirs partiels par ligne
  avec remise en stock, imputés sur la facture, conservés au crédit du client ou remboursés (caisse)
- ✅ Encaissements : imputation sur plusieurs factures et tickets à crédit (manuelle ou automatique, plus anciens d'abord),
  avance client et imputation ultérieure, référence obligatoire (chèque, virement…), caisse alimentée, annulation tracée,
  reçus numérotés, export CSV
- ✅ PDF (dompdf intégré, aucune installation) : devis, factures (standard / acompte / solde), avoirs, reçus, bons de commande ;
  logo, coordonnées et mentions légales (ICE, IF, RC, patente, CNSS), ventilation TVA, montant en lettres, RIB,
  « Bon pour accord », signature, cachet, QR code de vérification, filigrane BROUILLON, pagination
- ✅ Modèles de documents personnalisables (titre, introduction, conditions, pied de page, couleur, éléments affichés)
- ✅ Envoi par e-mail (PDF joint + lien) et par WhatsApp (message pré-rempli + lien), historique des envois
- ✅ Lien de consultation sécurisé (jeton 160 bits, expiration, révocable) : le client consulte et télécharge le PDF
  sans compte et **accepte le devis en ligne** (nom, date, IP enregistrés, notification)
- ✅ Mises à jour du schéma automatiques (migrations) pour les installations existantes
- ✅ Relevé de compte client en PDF : téléchargement PDF dédié livré en Phase 7

## Complément — Remise à zéro et options du POS ✅
- ✅ *Administration › Remise à zéro* (et bouton dans *Paramètres*) : remet à zéro, au choix,
  ventes / factures / encaissements, achats fournisseurs, dépenses, production et livraisons, stock (quantités à 0)
- ✅ Clients, fournisseurs, produits, matières, machines, utilisateurs et paramètres conservés
- ✅ Sauvegarde SQL automatique avant suppression (`storage/backups/remise-a-zero-*.sql`, restaurable dans phpMyAdmin),
  confirmation « REMISE A ZERO » + mot de passe, journal d'activité, numérotation remise à 1 en option
- ✅ POS — menu *Options* (F8) : dernières ventes (réimpression, A4, détail, retour), réimpression du dernier ticket,
  entrée / sortie d'espèces, rapport X, panier → devis, remise sur toutes les lignes, affichage liste / grille,
  son, impression automatique, plein écran, aide des raccourcis
- ✅ POS — boutons de remise rapide (configurables), duplication de ligne, multiplicateur `3*code`,
  raccourcis F3 / F4 / F6 / F7 / F8 / F10 / Ctrl+P, bip sonore à l'ajout

- ✅ Import CSV enrichi : catégories créées automatiquement (avec « Catégorie parente »), colonne « Image URL »
  et récupération des photos par lots (bouton « Récupérer les images », compatible hébergement mutualisé)
- ✅ POS : catégories principales en puces, sous-catégories affichées sous la catégorie choisie
- ✅ Catalogue SupplyTech (2 089 articles dont 1 418 déclinaisons, 165 catégories) fourni en CSV prêt à importer

## Phase 6 — ERP impression ✅
- ✅ **Calculateurs de coûts** : bâche, vinyle, DTF, sublimation, laser CO2, Konica Minolta — détail ligne par ligne
  (matière, encre, gâche, temps machine, électricité, main-d'œuvre, finitions, design, pose, transport), marge, prix HT / TTC,
  bénéfice ; calcul en direct
- ✅ Tous les paramètres (prix au m², consommations d'encre, vitesses, coûts unitaires, marges…) sont **modifiables par
  l'administrateur** (*Calculateurs › Paramètres*) ; aucune valeur de consommation n'est imposée : un paramètre à 0 utilisé
  dans un calcul est signalé par un avertissement. Une matière en stock peut fournir son coût moyen réel
- ✅ Estimations enregistrées, rouvertes, converties en **devis** ou en **produit** du catalogue
- ✅ **Machines** : fiche complète, coût horaire complet (machine + électricité kW × prix du kWh + maintenance),
  amortissement linéaire estimé, heures de production, travaux, coût d'utilisation, consommables liés et consommés
- ✅ **Maintenance** : interventions (préventive, corrective, nettoyage, calibrage, pièces), coût, arrêt, intervenant ;
  prochaine échéance calculée depuis la fréquence ; rappels (notification « maintenance à prévoir / en retard ») ;
  pannes et arrêts (début / remise en service, disponibilité en %) ; vue globale échéancier + historique
- ✅ **Ordres de production** (BP-AAAA-NNNN) : client, lignes (dimensions cm, quantité, matière, machine, finition),
  priorité, échéance (par défaut + N jours, paramètre), opérateur, machine, instructions, notes
- ✅ Création depuis un **devis accepté**, un **bon de commande**, une **facture**, une **vente** (bouton « Lancer la
  production ») ; création **automatique à l'encaissement POS** des travaux à produire (paramètre « Créer un ordre de
  production à chaque vente »)
- ✅ Workflow Commande → Design → Validation design → Production → Finition → Contrôle qualité → Prêt → Livraison → Terminé
  (+ Annulé) : étapes cliquables, historique complet avec notes, bon de commande lié synchronisé
- ✅ **Kanban** (glisser-déposer ou sélecteur « Déplacer vers » sur mobile), **calendrier** mensuel des échéances
  (production + design), liste filtrable (en cours, en retard, priorité, opérateur, machine, « mes travaux »)
- ✅ Fichiers privés (PDF, JPG, PNG, WEBP, SVG, AI, EPS, ZIP) : aperçus, BAT, pièces jointes — aperçu des images et PDF,
  téléchargement contrôlé ; lignes cochées « terminées » ; bon de fabrication imprimable
- ✅ **Consommations de matières** : saisie réelle (déduite du stock immédiatement, annulable), déduction automatique de la
  nomenclature au passage à « Prêt » (une seule fois, paramètre), temps machine valorisé → **coût réel** et **marge réelle**
- ✅ Alertes : nouvel ordre, échéance proche, retard, travail prêt
- ✅ **Design** (DSG-AAAA-NNNN) : brief, type, designer, échéance, tarif, révisions incluses ; versions envoyées au client
  (maquette + commentaire), retours client, compteur de révisions avec alerte de dépassement du forfait, validation ;
  l'ordre de production lié avance automatiquement (design → validation → production)
- ✅ Rapport des consommations (par matière, par machine, détail)

## Phase 7 — Finances ✅
- ✅ **Dépenses** (DEP-AAAA-NNNNN) : date, catégorie, montant TTC + TVA récupérable (ou saisie HT + taux), mode de paiement,
  fournisseur, machine, référence, **justificatif** (PDF / image, stockage privé) ; ajout / modification / suppression selon
  les permissions ; un paiement en **espèces sort de la caisse ouverte** (modification et suppression contre-passées)
- ✅ Vues jour / mois / année / période, filtres (catégorie, mode, fournisseur, recherche), répartition par catégorie, export CSV
- ✅ **Catégories** de dépenses (Loyer, Électricité, Internet, Salaires, Transport, Matières, Maintenance, Marketing…) :
  ajout, renommage, couleur, désactivation
- ✅ **Dépenses récurrentes** (hebdomadaire, mensuelle, trimestrielle, annuelle ; date de fin) : création **automatique** à
  l'échéance (rattrapage des échéances manquées, fin de mois conservée) ou **rappel** (notification) pour saisie manuelle ;
  les paiements en espèces restent toujours manuels (caisse ouverte requise)
- ✅ **Analyse des dépenses** : 12 mois par catégorie (graphique empilé + tableau, évolution vs année précédente),
  détail journalier du mois, top fournisseurs, dépenses par machine
- ✅ **Achats fournisseurs** : bons de commande (ACH) avec lignes matière / produit / ligne libre, dernier prix fournisseur
  proposé, pré-remplissage « réapprovisionnement » (matières sous le minimum), bon imprimable / PDF ; statuts brouillon,
  envoyée, reçue partiellement, reçue, annulée
- ✅ **Réceptions** partielles ou totales : entrée en stock au coût d'achat HT, **coût moyen pondéré** mis à jour,
  **historique des prix** fournisseur alimenté (comparaison des prix)
- ✅ **Factures fournisseurs** (FF) : depuis la commande ou directes (option d'entrée en stock), n° de facture fournisseur
  (doublon refusé), échéance (délai du fournisseur par défaut), scan joint, statut payée / partielle / non payée, annulation
- ✅ **Règlements fournisseurs** (PF) : sur une facture ou **global** (imputé sur les factures les plus anciennes, reliquat en
  acompte) ; espèces → sortie de caisse ; annulation motivée (réintégration en caisse)
- ✅ **Retours fournisseurs** (RF) : brouillon puis validation → sortie de stock et **avoir** imputé sur la facture liée
  (le surplus reste au crédit du fournisseur)
- ✅ **Relevé fournisseur** (impression / PDF) et fiche fournisseur avec dette exacte, actions d'achat et règlement global
- ✅ **Dettes** : balance âgée clients et fournisseurs (non échu, 1–30, 31–60, 61–90, + 90 jours) à une date donnée,
  pièces ouvertes, relance WhatsApp, relevé, encaissement / règlement ; impression, PDF, CSV ;
  alertes d'échéance fournisseur
- ✅ **Relevé client en PDF** (téléchargement)
- ✅ **Centre des rapports** (16 rapports) : ventes par période / produit / catégorie / client / opérateur, encaissements,
  factures impayées, **résultat net estimé** mensuel et annuel, **analyse des marges** (produit, catégorie, client),
  dépenses, **synthèse TVA** (collectée − déductible, par mois et trimestre), sessions de caisse, achats (fournisseur /
  matière avec écarts de prix), valorisation du stock, production, machines
- ✅ Filtres : période, client, produit, catégorie, machine, mode de paiement, statut de facture, opérateur ;
  exports **CSV (Excel)**, **impression** et **PDF** (dompdf, paysage pour les tableaux larges)
- ✅ Caisse (ouverture, clôture, dépôts, retraits, rapprochement, historique) : livrée en Phase 4, désormais alimentée par
  les dépenses et règlements fournisseurs en espèces

## Phase 8 — Avancé ✅
- ✅ **Sauvegardes** (Administration › Sauvegardes, permission `backups.manage`) : copie complète de la base (toutes les
  tables, insertion par lots, lecture non tamponnée pour les grosses tables) en `.zip` (base + fichiers envoyés),
  `.sql.gz` ou `.sql` selon les extensions PHP disponibles ; somme SHA-256 ; note ; historique (type, taille, auteur, statut)
- ✅ Téléchargement, suppression, **import** d'une sauvegarde (en-tête vérifié, fichier quelconque refusé)
- ✅ **Restauration** : mot de passe + saisie « RESTAURER », contrôle d'intégrité, **sauvegarde automatique de l'état
  actuel juste avant**, restauration optionnelle des fichiers (dossiers autorisés uniquement, exécutables ignorés),
  migrations rejouées ensuite ; déconnexion si le compte n'existe pas dans la sauvegarde
- ✅ **Sauvegarde automatique** quotidienne ou hebdomadaire, avec ou sans fichiers, rotation (N dernières conservées)
- ✅ **Tâches planifiées** : `cron.php` (cPanel › Tâches Cron) ou URL secrète à jeton (régénérable), ou repli
  automatique lors de la visite du tableau de bord (1 fois / heure max., après l'envoi de la page) ; une seule tâche :
  factures échues, devis expirés, alertes de production et de maintenance, dépenses récurrentes, échéances fournisseurs,
  sauvegarde automatique, e-mails de notification, purge ; rapport de la dernière exécution, bouton « Exécuter maintenant »
- ✅ **Notifications par e-mail** : case « Aussi par e-mail » par type d'alerte (Paramètres › Notifications) ; envoi par
  les tâches planifiées au destinataire, au rôle visé et aux administrateurs ; une seule tentative par alerte
- ✅ **Export des données** (permission `data.export`) : 24 jeux de données (référentiels, ventes et lignes, finances,
  stock, production, journal) en CSV Excel regroupés dans un ZIP avec LISEZMOI, filtre de période ; mots de passe et
  jetons jamais exportés
- ✅ **Analyses** (permission `analytics.view`) : indicateurs N / N-1 à date égale avec évolution (CA, marge, ventes,
  panier moyen, clients actifs, résultat estimé), CA mensuel comparé, canaux (caisse / factures / avoirs), carte de
  chaleur jour × heure des tickets, clients nouveaux / fidèles, produits en progression / recul (90 j), meilleurs clients
- ✅ **Journal d'audit** : export CSV filtré (date, utilisateur, module, action, IP, valeurs avant / après) ;
  durée de conservation paramétrable avec purge automatique
- ✅ **Paramètres avancés** : onglets « Sauvegardes & tâches » et « Avancé » (mode maintenance avec message — seuls
  les administrateurs continuent de travailler, page 503 —, conservation du journal et des notifications)

## Phase 9 — Tests ✅
- Suite de tests sans dépendance `php tests/run.php` ([TESTING.md](TESTING.md)) : 111 tests, ~1 240 assertions (avec le registre des cachets et les bons de retrait)
- Base de test dédiée `*_test` recréée à chaque exécution ; journaux et sauvegardes de test isolés (`storage/logs/tests`, `storage/backups/tests`)
- Unitaires : utilitaires, calcul POS, CSV, découpage SQL, protections de déploiement, routes
- Intégration : authentification, stock, POS, devis/factures/avoirs, PDF, production, achats, finances, rapports, sauvegarde/restauration, acomptes, m², packs, remise à zéro, tâches planifiées
- HTTP : sécurité (CSRF, rôles, XSS, injection SQL, en-têtes, maintenance), parcours caissier, 12 ventes simultanées sans survente, PDF, exploration de toutes les pages pour 3 rôles
- Mobile (Playwright, optionnel) : 19 pages × iPhone / iPad sans défilement horizontal ni erreur JS
- Corrections issues des tests : l'alerte « facture échue » n'était jamais envoyée (statut déjà passé à échue lors de la validation) ; dossiers `tests/` et `install/views/` désormais interdits au web
## Phase 10 — Déploiement ✅
- Guide complet [INSTALLATION.md](INSTALLATION.md) : prérequis, préparation cPanel (PHP, base, fichiers, SSL), assistant, sécurisation, référence de `config/config.php`, droits des fichiers, cron (commande ou URL secrète), sauvegardes et restauration, mise à jour, changement d'hébergement, installation manuelle / VPS Apache / Nginx, dépannage (500, 404, base, CSRF, e-mail, PDF, envois volumineux, tiroir-caisse, mot de passe perdu), liste de contrôle de mise en production
- `.user.ini` : réglages PHP (envois 64 Mo, mémoire, `display_errors` désactivé) pour les hébergements PHP-FPM / LiteSpeed
- Guide vérifié par une installation neuve depuis le ZIP sur Apache (sous-dossier, `.htaccess`) : assistant en 6 étapes, 18 chemins privés en 403, 90 pages administrateur, cron en ligne de commande

## Ajout — Tiroir-caisse ✅
- Bouton « Ouvrir le tiroir » : barre du POS, options de la caisse (F12), page Caisse, test dans Paramètres › Point de vente
- Commande ESC/POS `ESC p` envoyée à l'imprimante ticket (prise RJ11 « DK ») : modes USB/série (Web Serial, Chrome/Edge), WebUSB, ou pilote d'impression (ticket vide)
- Ouverture automatique après une vente en espèces (paramétrable), broche 2/5 et vitesse configurables, association de l'imprimante mémorisée par le navigateur
- Permission `pos.drawer` et journalisation de chaque ouverture manuelle (migration 005)

## Ajout — Suppression de tous les produits ✅
- Bouton « Tout supprimer » sur Catalogue › Produits (permission `products.delete`), limité au filtre en cours s'il y en a un
- Confirmation en tapant SUPPRIMER ; suppression logique (documents intacts), stock remis à zéro par ajustement tracé, retrait des packs, journal d'activité

## Ajout — Point de vente v2 + correction des erreurs 500 ✅
- Erreurs 500 : avertissements et avis d'obsolescence PHP non bloquants en production, référence d'erreur, détail visible par les administrateurs, migrations rejouables, diagnostic dans État du système (fichiers manquants, base, extensions, droits, journal)
- POS : nouvelle présentation (en-tête avec horloge et compteur de session, cartes avec initiales colorées et pastille de quantité au panier, panier avec compteur, total mis en avant)
- Tablette / mobile : barre panier fixe et panier en volet plein écran
- Écran client (second écran) synchronisé en direct : panier, total, remerciement et monnaie
- Encaissement : billets 20/50/100/200 DH et pavé numérique tactile
- Consulter un prix (F1) sans ajouter au panier ; tri du catalogue (nom, prix, stock) et filtre « en stock »

## Ajout — Registre des cachets et justificatifs légaux ✅
- Fiche client : onglet « Fichiers & justificatifs » avec type de justificatif (RC, carte d'auto-entrepreneur, CIN, ICE, IF, patente, statuts, PV, récépissé d'association, autorisation d'exercice, procuration, bon de commande administratif), numéro et date de validité ; onglet « Cachets »
- Registre des cachets (Commercial › Registre des cachets) : n° CAC-, type de cachet, texte gravé, identité légale (ICE, RC, IF, n° auto-entrepreneur), demandeur (nom, CIN, qualité), BAT / empreinte
- Justificatif obligatoire selon le type : société → RC ; auto-entrepreneur → carte AE ; commerçant → RC ou patente ; profession libérale → autorisation ; association → récépissé ou statuts ; administration → bon de commande ; personnel → CIN ; justificatifs expirés refusés
- Validation des justificatifs, puis remise contre nom et CIN ; dérogation possible uniquement avec la permission `stamps.override` et un motif ; toute modification du texte ou de l'identité annule la validation
- Justificatifs rattachés à un cachet conservés comme preuve (suppression impossible) ; chaque étape journalisée
- Fiche de commande imprimable / PDF à faire signer : identité, texte, justificatifs, déclaration sur l'honneur (modifiable dans Paramètres › Cachets), remise
- Point de vente : produits marqués « Cachet / tampon » (fiche produit) → vente refusée au client comptoir, fiche créée automatiquement au registre (texte repris de la précision de la ligne) avec lien direct après l'encaissement
- Tests : 9 tests (règles par type, expiration, dérogation, vente POS, envoi réel de fichier, PDF, droits)

## Ajout — Bons de retrait / reçus d'acompte ✅
- Document remis au client quand une commande demande un délai ou qu'un acompte est versé (menu « Bons de retrait », bouton « Bon de retrait / acompte » sur une vente, une facture et l'écran de fin de vente du POS)
- Référence automatique `BR-AAAA-NNNN` (séquence annuelle) + code de retrait à 6 caractères + QR code
- Montants toujours repris de la vente ou de la facture (prix total TTC, acompte versé, reste à payer) ; solde « en direct » mis à jour après chaque encaissement
- Date de retrait prévue (jours ouvrés, dimanche exclu) et motif du délai ; conditions modifiables dans Paramètres › Documents
- Impression A4 deux exemplaires (client + agence, signatures), PDF d'une page, ticket 80/58 mm, message WhatsApp
- Retrait : refusé tant qu'un solde reste dû (sauf dérogation ; jamais pour un client comptoir), nom de la personne qui retire, annulation motivée ; recherche par numéro ou code
- Tests : 4 tests (montants, numérotation, règles de retrait, source facture, pages, PDF, droits)
- Bon **manuel** (« Nouveau bon manuel ») : sans ticket ni facture — client (ou comptoir), prix total et acompte saisis (boutons 30/50/100 %), mode de paiement ; l'acompte en espèces entre dans la caisse ouverte, le solde est encaissé au moment du retrait (mouvement de caisse), 2 tests supplémentaires

## Ajout — Auto nesting DTF & sticker ✅
- Menu Production : DTF Auto Nesting, Sticker Auto Nesting, Projets d'imbrication, Calculateur matière, Historique de production (guide complet : `docs/NESTING.md`)
- Moteur réel MaxRects (`assets/js/nesting/engine.js`) : rotation 0/90°, espacement, marges, longueur max, modes Rapide / Équilibré (2e passe : compactage + réinsertion) / Optimisation maximale ; calcul dans un Web Worker
- Éditeur Canvas : rouleau à l'échelle, règles en cm, zoom, déplacement de la vue, sélection (clic, Maj, cadre), glisser sans chevauchement (aimant 1 mm), rotation, duplication, suppression, réorganisation, annuler / rétablir, zones non utilisées, placés / restants
- Envoi PNG (transparence, résolution pHYs), SVG et PDF (convertis par le navigateur, original conservé) ; contrôle serveur du type réel, du SVG et des dimensions
- Sticker : mi-chair / pleine chair, fond perdu, décalage, contour automatique sur la transparence (ou rectangle, arrondi, ellipse)
- Exports à la taille réelle : PDF (tons directs CutContour / Thru-cut), PNG et TIFF au dpi choisi (transparence, densité inscrite), SVG en cm, SVG / PDF de découpe seule ; tout le rouleau ou la sélection
- Calculs : longueur, surface, chute, utilisation, coût (support, encre, impression, frais), coût / exemplaire, prix, marge — recalculés par le serveur (fait foi)
- Intégration : projets liés au client, à la vente et à l'ordre de production (boutons « Auto nesting »), import des fichiers de la commande, validation de production = déduction du stock + coût réel de l'ordre + historique, annulation motivée ; verrou de version contre les écrasements
- Tests : 13 tests PHP (disposition refusée, coûts calculés à la main, production / annulation, envois réels, droits, remise à zéro) + 62 assertions du moteur JavaScript ; dimensions d'export mesurées au pixel


## Ajout — Smart imposition (feuilles) ✅
- Menu Production : Smart imposition, Papiers & formats ; boutons « Smart imposition » sur l'ordre de production et la vente (guide complet : `docs/IMPOSITION.md`)
- 10 types : visuel unique, plusieurs visuels, cartes de visite, flyers & brochures, stickers & étiquettes, invitations, attestations, affiches, format personnalisé, recto / verso (préréglages modifiables)
- Feuilles A4, A3, SRA3, A5, A6, A2 ou libres ; marges, zone imprimable, gouttière, fond perdu, décalage des traits de coupe, position des repères — en mm
- Visuels PDF, PNG, JPG, TIFF, SVG (taille lue dans le fichier, fond perdu inclus reconnu), verso séparé ou page 2 d'un PDF, gabarits sans fichier ; contrôle serveur du type réel et des SVG actifs
- Moteur réel (`assets/js/imposition/impose.js`) : grilles portrait / paysage / mixtes + MaxRects, rotation 90°, tailles mélangées, montages multiples (« gang » ou séquentiel), quantités exactes, modes Rapide / Équilibré / Utilisation maximale, Web Worker
- Éditeur à l'échelle : zoom, vue, sélection, déplacement manuel contrôlé, rotation, verrouillage, duplication, suppression, recalcul, réinitialisation, annuler / rétablir, onglets de feuilles, aperçu verso + guides d'alignement
- Repères : traits de coupe, fond perdu, repérage, gamme couleur, identification, guides de massicot — jamais sur un visuel
- Découpe mi-chair / pleine chair, tracés vectoriels réels (contour de transparence, rectangle, arrondi, ellipse) en calque séparé
- Exports à la taille exacte : PDF multi-pages (calques impression / découpe), PNG et TIFF au dpi choisi, SVG en mm, PDF / SVG de découpe ; jointure au dossier de production
- Coûts : papier (prix réel par feuille ou paquet), impression et encre par face, calage, main-d'œuvre, gâche, finition, prix suggéré ou imposé, bénéfice, marge — recalculés par le serveur
- Statuts Brouillon → En cours → À valider → Validé → Exporté → En production → Terminé / Annulé ; consommation unique du papier (stock + coût + historique de l'ordre), remise en stock à l'annulation, verrou de version
- Interface française et **arabe** (droite → gauche), au choix de chaque utilisateur
- Tests : 14 tests PHP (contrôle serveur, coûts calculés à la main, feuilles multiples, lien commande, consommation unique, envois réels, droits, arabe) + 4 382 assertions du moteur (essais d'acceptation T1–T9) ; dimensions d'export mesurées

## Ajout — Assistant design IA ✅
- Menu « Assistant design IA » (13 entrées) ; bouton « Design IA » sur la vente, l'ordre de production et la demande de design (guide complet : `docs/AI_DESIGN.md`)
- Fournisseurs modulaires : OpenAI (images, retouche avec masque, transparence), Anthropic (textes, SDK officiel), Replicate (agrandissement, détourage, restauration), remove.bg (détourage) ; clés chiffrées jamais renvoyées au navigateur, test de connexion, état et échecs sur 24 h, modèles et tarifs modifiables
- Outils : générateur (brief, 12 styles, palette, format, prompt modifiable, variantes, favoris, comparaison), retouche d'image (10 opérations IA + retouches locales, avant / après, jamais d'écrasement), logo & identité (planche, logos, vectorisation automatique signalée « à redessiner », déclinaisons), studio réseaux sociaux (textes en calques modifiables FR / AR), photo produit (produit conservé au pixel près), rédacteur (11 types, FR / AR / darija / EN)
- Éditeur Fabric.js aux dimensions physiques (fond perdu, zone de sécurité, textes latins et arabes, formes, images, calques, alignement, annuler / rétablir, version contrôlée) ; contrôle d'impression PRÊT / ATTENTION / ERREUR (DPI effectif réel) ; exports PDF (TrimBox / BleedBox, traits de coupe), PNG, TIFF, JPG, SVG mesurés ; aucune conversion CMJN annoncée
- Modèles (recherche, catégories, favoris, entreprise, duplication) ; validation client par lien sécurisé ou WhatsApp (aperçu filigrané seul), accord = verrouillage, déverrouillage motivé, production refusée sans accord (dérogation motivée) avec fichier joint à l'ordre de production
- Tâches asynchrones (exécution détachée, suivi, reprise par le cron), budgets jour / mois et limite par employé vérifiés avant l'appel, journal d'usage et coûts réels / estimés par fournisseur, opération, employé, client, projet ; prix client conseillé
- Interface française et arabe ; remise à zéro (groupe dédié, clés conservées)
- Tests : 13 tests PHP contre une doublure des 4 API + vérification navigateur de chaque outil et des exports

## Ajout — Bons de livraison, fiche de suivi A5 (QR) et e-mails clients ✅
- Générateur de bons de livraison BL- depuis facture, ticket, bon de commande, ordre de production ou saisie manuelle ; livraisons partielles contrôlées.
- Impression A4 / A5 / PDF sans prix, QR code de suivi, signatures ; statuts Préparé → En livraison → Livré (réceptionnaire) ; lien avec la production.
- Fiche de suivi A5 de l'ordre de production avec QR code ; page publique `/t/<jeton>` (avancement, livraisons, sans prix).
- E-mails automatiques aux clients (étapes de production choisies, expédition, livraison avec PDF), file `customer_emails`, envoi après la page + tâche planifiée, échecs notifiés ; envoi manuel.
- Réutilise les tables `deliveries` existantes (aucun doublon). Tests : 7 nouveaux (SMTP de test réel). Doc : `docs/LIVRAISON_SUIVI.md`.

## Ajout — Messagerie WhatsApp unifiée ✅
- Boîte de réception en 3 colonnes (conversations / discussion / client & POS), API Cloud officielle de Meta, webhook signé et idempotent, médias, statuts envoyé / distribué / lu / échec, modèles approuvés, fenêtre de 24 h, nouveaux essais automatiques.
- Actions POS : fiche client (création / rattachement), devis pré-rempli, envoi PDF devis / facture / bon de commande, conversion devis → commande, production, paiements, historique d'achats.
- Gestion : attribution, transfert, statut, priorité, notes, étiquettes, relances, non-lu, historique ; visibilité par agent.
- 9 automatisations (consentement obligatoire, modèle hors 24 h, jamais deux fois) ; assistant IA (FR / AR / darija) en brouillon seulement ; tableau de bord (délai de réponse, devis et ventes issus de WhatsApp, agents).
- Interface FR / AR (RTL), mobile, mode sombre, raccourcis clavier. Tests : 13 (doublure de l'API Graph). Doc : `docs/WHATSAPP.md`.

## Ajout — Contrôle des fichiers d'impression (preflight) ✅
- Dépôt glisser-déposer PDF / PNG / JPG / TIFF / SVG avec progression ; analyse en PHP pur (boîtes PDF, polices, images et ppp effectif, RVB / CMJN / tons directs, surimpression, transparence, traits, liens, fichiers endommagés, multipage).
- 9 profils de production modifiables ; profil par produit ; note sur 100, erreurs / avertissements / contrôles réussis.
- Corrections en nouvelle version (original jamais modifié) : fond perdu miroir ou agrandi, TrimBox, ppp, niveaux de gris ; CMJN seulement avec Imagick + profil ICC et confirmation.
- Aperçu avec repères, rapport PDF, validation / refus / demande de correction, dérogation motivée, blocage de l'ordre de production, fichier validé joint à la production, historique.
- Interface FR / AR (RTL), mobile, mode sombre. Tests : 13. Doc : `docs/PREFLIGHT.md`.

## Ajout — Bon Designer Pro (bons A5 en deux exemplaires) ✅
- Chaque bon = exactement 2 pages A5 : original (copie société) puis duplicata (copie client), même numéro, mêmes données ; imposé par le moteur et par la base.
- Profil société saisi une fois (FR / AR, ICE, IF, RC, logo, couleurs) ; concepteur visuel glisser-déposer en mm avec onglets page 1 / page 2, annuler / rétablir, synchronisation qui garde les réglages propres à chaque copie, contrôle automatique.
- Champs personnalisés (13 types), tableau d'articles configurable avec calculs, montant en lettres, QR code et Code 128 ; 9 modèles prêts à l'emploi, export / import JSON.
- Séries de numérotation verrouillées (aucun doublon, même en parallèle), lots jusqu'à 2 000 bons, bon rempli ou importé d'un devis / commande, impression original / duplicata / les deux, historique.
- Moteur PDF en PHP pur (A5 exact, polices incorporées, arabe correct). Interface FR / AR (RTL), mobile. Tests : 16. Doc : `docs/BON_DESIGNER.md`.

## Ajout — Smart Numbering & Serial Designer Pro (production numérotée) ✅
- 13 types de produits + types personnalisés ; concepteur en mm recto / verso (groupes, annuler / rétablir, souche, perforation, pli, fond perdu, contrôle automatique, aperçu PDF serveur) ; 9 modèles de départ, export / import JSON.
- Séries : préfixe, suffixe, motif, pas, fin, formats décimal / lettres / alphanumérique, codes aléatoires uniques, aperçu des 20 premiers numéros ; plage réservée sous verrou, jamais réattribuée.
- Données variables (Excel, CSV, clients, produits, saisie) avec correspondance des colonnes ; QR de vérification sans donnée client ; 6 symbologies de codes-barres contrôlées.
- Imposition A4 / A3 / SRA3 / rouleau / libre, pile de coupe, placement manuel, traits de coupe, repères, tracés de découpe PDF + SVG ; lots de 100 000 traités par pas (pause, reprise, annulation, régénération), contrôle final avant téléchargement.
- Vérification par caméra, lecteur USB ou page publique ; double utilisation impossible même en simultané ; journal et historique d'impression.
- Interface FR / AR (RTL), mobile. Tests : 14. Doc : `docs/SERIAL_DESIGNER.md`.

## Ajout — Client Proof Approval Pro (BAT client) ✅
- Épreuve liée à l'ordre de production / bon de commande et à son client (jamais mélangé) ; fichiers PDF / PNG / JPG / TIFF / SVG validés (type réel, SVG sans script), stockage privé ; 11 catégories.
- Versions figées avec empreinte SHA-256, comparaison côte à côte ou en rideau, version dépassée jamais approuvable, remplacement d'une version approuvée seulement avec motif (approbation retirée, production rebloquée).
- Portail client sans compte (lien aléatoire de 48 caractères, seule son empreinte est stockée) : aperçu PDF / image / TIFF, zoom, plein écran, annotations (punaise, cadre, surligneur, flèche) avec réponses, approbation en deux étapes avec déclaration configurable FR / AR, demande de modifications, refus, code OTP optionnel, limitation des tentatives, expiration.
- Certificat d'approbation PDF (version, empreinte, IP, déclaration) ; registre des décisions et journal par épreuve chaînés (altération détectée).
- Notifications WhatsApp (modèles, consentement) et e-mail, relances 24 / 48 h, alerte d'échéance, escalade responsable, expiration, sans doublon ; arrêt dès la décision.
- Production bloquée tant que la version actuelle n'est pas approuvée ; dérogation réservée (motif obligatoire, journalisée). Bouton « BAT client » sur l'ordre de production et le bon de commande.
- Interface FR / AR (RTL), mobile. Tests : 5 (152 assertions). Doc : `docs/CLIENT_PROOFS.md`.

## Ajout — Smart Order Portal Pro (portail de commande client) ✅
- Espace client `/client` (FR / AR RTL, mobile) : inscription avec vérification, catalogue de 15 univers, configurateur avec estimation en direct calculée par le moteur de prix du POS, panier avec dépôt de fichiers et progression, livraison (retrait / ville / autre ville).
- Suivi : 16 statuts, frise, QR code et page publique sans données personnelles ; devis accepté avec signature → un seul bon de commande ; refus, questions, annulation.
- Fichiers versionnés (SHA-256, jamais modifiés) analysés par le preflight : résolution, proportions, RVB ; copiés dans l'ordre de fabrication au lancement.
- Paiements déclarés par le client puis vérifiés par l'équipe → paiement POS ; production bloquée sans acompte (dérogation journalisée) et sans BAT approuvé.
- Notifications portail / e-mail / WhatsApp sans doublon, modèles FR / darija modifiables, journal de chaque tentative, relances de devis.
- Administration : tableau de bord KPI, demandes, fiche guidée (prochaine étape), paiements à vérifier, catalogue et constructeur du configurateur, comptes et invitations, modèles, réglages.
- Paiement en ligne : interface prévue, aucun prestataire bancaire branché.
- 7 tests (238 assertions) ; suite complète 225 tests verte ; retour arrière testé sur une copie de la base.

## Ajout — Smart Stationery & Document Designer (papeterie et documents d'entreprise) ✅
- Catalogue de 46 types (entreprise, médical, comptabilité, carnets numérotés / NCR, 11 secteurs), formats A3 / A4 / A5 / A6 / Letter / DL / C5 / C4 / sur mesure ; 65 modèles de base ; bibliothèque avec filtres, favoris, récents, duplication, versions, export / import JSON.
- Profils de marque par client (plusieurs filiales / enseignes) : identité FR / AR, ICE / IF / RC / patente / CNSS, couleurs, police, réseaux, contact autorisé ; pré-remplis depuis la fiche POS.
- Design Studio SVG en mm : texte, images, formes, QR, codes-barres, tableaux, champs dynamiques ; redimensionner, pivoter, aligner / répartir, grouper, verrouiller, calques, annuler / rétablir, zoom, règles, grille et repères, recto / verso, fond perdu, zone de sécurité, polices importées, arabe RTL ; enregistrement automatique avec contrôle de version.
- Contrôle d'impression, BAT par le module BAT client (version figée SHA-256), PDF d'impression aux dimensions exactes avec traits de coupe, SVG vectoriel, PNG / JPEG 300 dpi, imposition SRA3 / A3 / A4 en ordre de coupe.
- Numérotation : séries indépendantes, remise à zéro annuelle, plages réservées sous verrou, trous / chevauchements / doublons détectés ; carnets NCR (exemplaires colorés, même numéro par jeu, perforation, reliure, couverture) avec calcul de production.
- Coûts aux tarifs réels du POS (papiers, machines, façonnage), marge, prix imposé avec motif ; devis ou commande + ordre de fabrication une seule fois ; production pilotée sur l'ordre POS avec checklist ; recommande en un clic ; alerte stock papier.
- Documents médicaux réservés aux professionnels vérifiés (aucune ordonnance, signature ou cachet générés).
- Portail B2B dans l'espace client : modèles autorisés avec aperçu, demandes, sur mesure avec logo, recommande, BAT ; isolation stricte et droits par client.
- Tableau de bord KPI, 10 rapports CSV / PDF, notifications et WhatsApp existants ; 13 permissions ; interface FR / AR (RTL), mobile.
- Tests : 10 (235 assertions) ; retour arrière testé sur une copie de la base. Doc : `docs/STATIONERY.md`.

## Ajout — Smart QR Code Generator ✅
- 16 types de contenu validés et encodés selon leur format (URL, WhatsApp, vCard 3.0, Wi-Fi, e-mail, téléphone, SMS, texte, GPS, Google Maps, document PDF hébergé, produit, menu, réseau social, événement iCalendar, paiement EPC) ; erreurs par champ.
- Studio avec aperçu en direct : modules carrés / arrondis / points, yeux, couleurs, dégradés, fond transparent, palette de marque du client, logo, cadre, légende ; correction L / M / Q / H, taille en mm, dpi, zone de silence ; contrôles de contraste, logo, capacité, taille minimale.
- **Test de lecture réel** (décodage ZXing de l'image finale à 8 et 3 px / module, contenu identique exigé) avant tout statut « prêt » ; exports SVG / PNG / PDF bloqués sinon.
- QR dynamiques : adresse courte aléatoire `/q/…`, destination modifiable sans changer l'image, activation, dates, mot de passe, limite de débit, statistiques respectueuses de la vie privée (aucune IP stockée, robots exclus).
- Campagnes (UTM, comparaison, CSV), génération en masse (CSV, Excel, saisie, produits / clients / commandes POS) avec doublons et erreurs, ZIP + rapport ; planches PDF avec traits de coupe ; 11 modèles + modèles personnalisés.
- Intégration POS : encart sur les fiches client / produit / bon de commande, insertion dans le studio de papeterie, envoi en production (ordre unique avec PDF + SVG), espace client B2B isolé.
- Interface FR / AR (RTL), mobile ; 12 permissions. Tests : 9 (≈ 470 assertions) ; retour arrière testé sur une copie de la base. Doc : `docs/QR_CODES.md`.
- Corrigé au passage : deux routes de la papeterie renvoyaient 500 au lieu de 404 pour un élément inexistant.

## Ajout — Smart NFC Business Card Studio ✅ (logiciel) / ⚠️ matériel non essayé
- Deux parcours : A carte NFC prête (PVC avec puce) et B fabrication sur mesure (matière + puce + assemblage) ; produits, matières, finitions, modèles de puces NTAG213 / 215 / 216, fournisseurs, prix par paliers, chiffrage en direct (matière, puces, impression, assemblage, main-d'œuvre, emballage, hébergement, marge).
- Stock de puces par lot et par UID (import, statuts, mouvements, alertes) ; carte vierge consommée une seule fois.
- Profils numériques hébergés sur `https://card.hocreative.shop/p/<jeton>` : FR / AR (RTL), contacts, réseaux, boutons, vCard, QR SVG / PNG / PDF décodé, versions, suspension / révocation (410 sans données), abonnements d'hébergement ; modifiables sans réécrire la puce ; espace client isolé.
- Conception 85 × 55 mm dans le studio de la papeterie, zones antenne / puce / dorure, contrôle (QR décodé dans le PDF), BAT par le module BAT client ; impression bloquée sans accord.
- Pont NFC local Python (PC/SC, ACR122U) avec API signée HMAC + anti-rejeu ; écriture NDEF URI puis **relecture décodée par le serveur** avant le statut « programmée » ; aucun verrouillage automatique ; mode DÉMO clairement signalé, interdit par défaut et exclu du contrôle qualité / de la livraison.
- Production en 11 étapes liée au devis, au bon de commande et à l'ordre de production POS ; contrôle qualité, reprise, livraison avec activation du profil ; statistiques sans IP, export CSV ; 14 pages, 12 permissions, FR / AR, mobile.
- Tests : 11 PHP (669 assertions) + 9 Python ; retour arrière testé sur une copie de la base. **Non essayé sur un vrai lecteur, de vraies puces ni des téléphones** (essai de réception décrit dans `docs/NFC_CARDS.md`). Doc : `docs/NFC_CARDS.md`.
