# Guide d'utilisation — BERRADI WALL ART

Ce guide décrit le travail quotidien dans l'administration (`https://votre-domaine/admin`, ou le chemin choisi
dans `ADMIN_PATH`). Chaque membre de l'équipe ne voit que les menus autorisés par son rôle.

---

## 1. Premiers pas après l'installation

1. **Paramètres → Entreprise** : raison sociale, adresse, téléphone, WhatsApp, logo, et surtout **ICE, RC, IF**
   (obligatoires sur les factures marocaines), banque et RIB.
2. **Paramètres → E-mail** : configurez le SMTP de votre hébergeur (adresse `noreply@votre-domaine`), puis
   « Envoyer un e-mail de test ».
3. **Paramètres → Taxes** : TVA 20 % et « prix TTC » (par défaut), libellé TVA.
4. **Paramètres → Livraison** : tarif par défaut, seuil de livraison gratuite, délais. Les tarifs par ville sont
   dans **Livraison** (§ 11).
5. **Moyens de paiement** : vérifiez les textes FR/AR, le plafond éventuel du paiement à la livraison et, si vous avez
   un contrat CMI, configurez le paiement par carte (§ 13). Puis **Outils SEO** (vérification Google) et **Suivi &
   pixels** (§ 15 et 16).
6. **Supports & cadres** : vérifiez vos prix au m², prix minimum, coût de revient, et prix des cadres au mètre.
   Ces prix alimentent le configurateur photo et la génération des variantes.
7. **Équipe** : créez un compte par personne avec le bon rôle (voir § 18). Ne partagez jamais un compte.
8. **Maintenance** : si vous aviez installé le catalogue de démonstration, supprimez-le avant l'ouverture.
   Consultez le **Contrôle de sécurité** en bas de la page : tous les points doivent être verts.

---

## 2. Le tableau de bord

Il affiche les chiffres réels : chiffre d'affaires (jour, mois, total), reste à encaisser, commandes par étape,
clients, dépenses et bénéfice estimé du mois (la formule est rappelée sous les tuiles). Les graphiques ont un
lien « Voir les données » pour lire les valeurs exactes.

La **cloche** en haut à droite regroupe vos alertes : nouvelles commandes, visuels validés ou à modifier par
le client, devis acceptés, messages du formulaire de contact, stock faible, factures échues, fiches de
production en retard. Cliquer sur une alerte ouvre la commande ou la fiche concernée.

---

## 3. Traiter une commande

**Commandes** liste toutes les commandes avec des onglets par statut. Le parcours normal :

| Statut | Ce qu'il faut faire |
|---|---|
| Nouvelle | Appeler ou écrire au client (bouton WhatsApp), vérifier l'adresse |
| Confirmée | Si l'article contient une photo client : vérifier le visuel (§ 4). Sinon : « Validée pour production » |
| Validation du visuel | Attendre la réponse du client à l'épreuve |
| Validée pour production | Les fiches de production sont créées automatiquement |
| Impression → Encadrement → Contrôle qualité | Avance tout seul quand l'atelier coche les étapes (§ 5) |
| Prête à expédier | Créer l'expédition (§ 6) |
| Expédiée → Livrée | Mettre à jour le statut du colis ; enregistrer l'argent reçu (§ 7) |

* Seuls les changements possibles sont proposés. Cochez « Prévenir le client » pour lui envoyer un e-mail
  (avec votre commentaire).
* **Annuler** remet le stock et le code promo à disposition et arrête la production. L'argent déjà reçu reste
  enregistré : faites ensuite un remboursement.
* **Bon de préparation** : fiche imprimable pour l'atelier et l'emballage.
* **Nouvelle commande** (bouton en haut de la liste) : pour les commandes reçues par téléphone ou WhatsApp —
  produits du catalogue (prix boutique ou prix négocié) et articles sur mesure. Le client est retrouvé par son
  e-mail ou son téléphone.

---

## 4. Visuels clients (photos personnalisées)

Menu **Visuels clients** : chaque article personnalisé à vérifier, avec la résolution d'impression (DPI) en
couleur (rouge = trop faible).

Sur la fiche d'un visuel :

* **Valider pour l'impression** : vous approuvez vous-même.
* **Envoyer l'épreuve au client** : il reçoit un lien pour voir le rendu final et répondre « Je valide » ou
  « Demander une modification ». Si le client n'a pas d'e-mail, copiez le lien affiché (une seule fois) et
  envoyez-le par WhatsApp. Chaque lien ne sert qu'une fois.
* **Demander une modification** : notez le problème (cadrage, qualité…).
* **Fichier d'impression** : déposez le fichier préparé (PDF, TIFF, JPG, PNG) ; il reste privé.
* Quand tous les visuels d'une commande sont validés, elle passe seule en production.

Les photos des clients sont privées : chaque téléchargement de l'original est journalisé. Elles sont supprimées
automatiquement après le délai de conservation (§ 17).

---

## 5. Production

Menu **Production** : tableau par étape (contrôle photo, préparation du fichier, impression, découpe,
encadrement, contrôle qualité, emballage, expédition). Chaque carte est une fiche (un article de commande).

* **Démarrer** puis **Terminer l'étape** : les étapes se font dans l'ordre. La durée est calculée.
* **Terminer l'impression** déduit automatiquement les matières du stock (toile au m², baguette au mètre), à
  condition d'avoir relié chaque support et cadre à une matière du stock dans **Supports & cadres**.
* Sur la fiche : priorité (urgente en rouge), opérateur, machine, échéance, main-d'œuvre, autres frais, mise en
  pause. Le coût réel (matières + temps machine + main-d'œuvre) s'affiche.
* L'étape **Expédition** se termine quand vous enregistrez le colis sur la commande.
* **Machines** : déclarez vos imprimantes et machines avec leur coût horaire.

---

## 6. Expédition

Sur la commande (statut « Prête à expédier ») → **Nouvelle expédition** : transporteur (Amana, CTM…), numéro
de suivi, lien de suivi (https), coût réel payé au transporteur, montant à encaisser (contre-remboursement).
« Marquer comme expédiée » + « Prévenir le client » envoie l'e-mail avec le suivi. Mettez ensuite le colis
« Livré » (la commande passe « Livrée ») ou « Retourné ».

Le coût réel du transporteur est déduit dans le bénéfice estimé.

---

## 7. Paiements

* **Paiement reçu** (sur la commande) : uniquement l'argent réellement reçu — espèces remises par le livreur,
  virement crédité, chèque encaissé. Le montant ne peut pas dépasser le reste à payer.
* **Remboursement** (sur la commande) : jamais plus que ce qui a été encaissé. Les paiements ne se suppriment
  pas ; une erreur se corrige par un remboursement.
* Menu **Paiements** : journal de tous les encaissements et remboursements, avec filtres.

---

## 8. Devis

Menu **Devis → Nouveau devis** : client (fiche existante ou saisie libre, ICE pour une entreprise), lignes en
prix HT (quantités décimales possibles, remise par ligne, TVA par ligne), validité, conditions.

* **Envoyer par e-mail** : le client reçoit un lien pour voir le devis, télécharger le PDF et l'accepter ou le
  refuser en ligne. Vous êtes prévenu par la cloche.
* Modifier un devis déjà envoyé le remet en brouillon : il faut le renvoyer (l'ancien lien ne marche plus).
* Réponse reçue par téléphone : boutons « Accepté » / « Refusé ».
* **Créer la commande** : transforme un devis accepté en commande confirmée, avec exactement le même total.
* Les devis dépassés expirent tout seuls.

---

## 9. Factures et avoirs

* Sur une commande → **Créer la facture** : un brouillon est préparé à partir de la commande (HT, TVA, TTC).
  Complétez si besoin la société et l'ICE du client.
* **Nouvelle facture** (menu Factures) : pour une prestation sans commande (lignes saisies).
* **Émettre** : la facture reçoit son numéro définitif (FAC-2026-000001…), vos mentions légales sont figées et
  une empreinte d'intégrité est calculée. Cochez « Envoyer » pour l'adresser au client.
* **Une facture émise ne se modifie et ne se supprime jamais.** Pour corriger : **Avoir** (total ou partiel,
  avec un motif). Un avoir total annule la facture, qui reste dans vos registres.
* Le badge « Intègre » confirme que la facture n'a pas été modifiée depuis son émission.
* Les PDF sont en français ou en arabe selon la langue choisie ; les factures émises sont archivées.
* Le client retrouve ses factures dans son espace client.

---

## 10. Stock, achats, dépenses, finances

* **Stock** : matières (toiles, papiers, encres, baguettes, emballages) avec unité, seuil d'alerte et coût
  moyen pondéré. Mouvements : entrée (avec coût), sortie, perte, retour, **inventaire physique** (vous saisissez
  la quantité comptée, l'écart est enregistré).
* **Fournisseurs** et **Achats** : brouillon → commandé → **Réceptionner** (les quantités entrent en stock au
  coût d'achat) ; enregistrez les règlements fournisseur.
* **Dépenses** : loyer, salaires, électricité, publicité… en TTC avec la TVA récupérable et le justificatif
  (stocké en privé).
* **Vue financière** : ventes, facturé net, encaissements, décaissements, trésorerie nette mensuelle, TVA
  collectée − déductible (estimation à valider avec votre comptable), créances, dettes fournisseurs.
* **Rapports** : ventes, produits et marges, catégories, clients, villes, canaux, production, stock, dépenses,
  qualité du catalogue — tous exportables en CSV pour Excel.

---

## 11. Boutique : livraison, codes promo, avis, contenu, newsletter

### Livraison (zones et villes)
Menu **Livraison**. Le prix appliqué au panier :

* la ville du client a un tarif → **ce tarif** ; livraison gratuite au-delà du seuil de la ville (s'il est vide :
  celui de la zone) ;
* ville non listée → **tarif général** et seuil général (Paramètres → Livraison, rappelés en haut de la page).

* **Nouvelle zone** : nom (ex. « Moyen Atlas »), prix de référence (proposé pour chaque nouvelle ville), seuil de
  gratuité, délai en jours.
* Dans chaque zone, **Ajouter une ville** : prix TTC, seuil de gratuité (vide = celui de la zone), délai.
  Une ville ne peut avoir qu'un seul tarif : « Fès », « fes » et « FES » sont la même ville.
* Crayon = modifier, corbeille = supprimer. Décochez « Actif » pour suspendre une ville sans la perdre.
* Le client voit le prix dès qu'il choisit sa ville dans le panier ; les commandes déjà passées gardent leur prix.

### Codes promo
Menu **Codes promo → Nouveau code** :

* Type : **pourcentage** (avec plafond en DH conseillé), **montant fixe** ou **livraison gratuite**.
* Conditions facultatives : montant minimum de commande, un produit ou une catégorie, dates de début et de fin,
  nombre total d'utilisations et nombre par client.
* Le code est saisi en majuscules automatiquement ; deux codes ne peuvent pas avoir le même nom.
* Un code déjà utilisé ne se supprime pas (il figure sur des commandes) : il est **désactivé**.
* Une commande annulée rend l'utilisation du code disponible.

### Avis clients
Seul un client **dont la commande est livrée** peut laisser un avis (une note de 1 à 5 et un texte) depuis son
espace client, une fois par produit et par commande. Il porte la mention « Achat vérifié ».

* Menu **Avis clients** : onglet « À modérer » (la cloche vous prévient de chaque nouvel avis).
* **Publier** : l'avis apparaît sur la page du produit et compte dans la note moyenne (affichée aussi dans Google).
* **Mettre en avant** : l'avis apparaît aussi sur la page d'accueil.
* **Retirer** le dépublie ; **Supprimer** l'efface (pour un contenu injurieux ou des données personnelles).
* Ne modifiez jamais le texte d'un client : publiez-le tel quel ou ne le publiez pas.

### Contenu du site
Menu **Contenu boutique**, trois onglets :

* **Bannières** : grande bannière d'accueil (3 au maximum affichées) ou bandeau promo (2). Image large
  (2000 × 900 px conseillé), titre, sous-titre, texte et lien du bouton (une adresse du site comme
  `/collections`, ou un lien `https://`), dates d'affichage facultatives, version arabe.
* **Galerie clients** : photos de tableaux installés chez les clients. Une photo n'est publiée **que si vous cochez
  « Consentement écrit du client obtenu »** — gardez la preuve de cet accord (message WhatsApp, e-mail).
* **Questions fréquentes** : question et réponse en français et en arabe, ordre d'affichage. Elles apparaissent sur
  la page FAQ (et dans les résultats Google sous forme de questions).

Si la version arabe est vide, le texte français est affiché aux visiteurs arabophones.

### Newsletter
Menu **Newsletter** : inscrits (avec leur consentement, la langue et la date) et désinscrits.

* **Exporter (CSV)** pour importer la liste dans votre outil d'e-mailing (Brevo, Mailchimp…). Chaque envoi doit
  contenir un lien de désinscription.
* **Désinscrire** : à faire dès qu'une personne le demande par téléphone ou par message.

---

## 12. Cadeaux personnalisés et produits laser

La boutique a trois univers : **Tableaux**, **Cadeaux personnalisés** (mugs, gourdes, t-shirts, coussins, puzzles,
carnets…) et **Gravure laser** (bois, acrylique, cuir : prénoms découpés, lampes LED, plaques, porte-clés…).
Chaque produit appartient à un univers par son **type** (onglet Général).

### Créer un produit en un clic
**Produits → Modèles cadeaux & laser** : 19 produits prêts (mug photo, mug magique, gourde, t-shirt, coussin,
puzzle, carnet A5, porte-clés bois, planche à découper, boîte en bois, lampe LED acrylique, cadre gravé, prénom en
bois, décoration murale, sous-verres, porte-clés cuir, marque-page, plaque professionnelle). Le produit est créé
**masqué** avec des prix indicatifs : ajoutez vos photos, vérifiez prix et coûts, puis cochez « Actif ».

### Onglet « Cadeau & personnalisation » du produit
* **Options** : nom de l'option 1 et 2 (ex. Couleur / Taille), en français et en arabe. Les variantes se créent dans
  l'onglet Variantes → « Créer les variantes » (ex. `Blanc, Noir` × `S, M, L, XL`), puis prix, couleur, dimensions
  et traduction arabe de chaque valeur dans le tableau.
* **Quantité minimum / maximum**, **délai de fabrication**, **maquette (BAT) à valider** par le client.
* **Champs de personnalisation** : texte court, message, photo, police, liste de choix, date. Pour chacun : libellé
  FR/AR, obligatoire ou non, nombre de caractères, supplément de prix (ex. +5 DH pour une gravure au dos) et, pour une
  photo, la zone imprimée en cm (la résolution est vérifiée : sous 100 DPI, le client est prévenu).
* **Prix dégressifs** : ex. dès 10 pièces −10 %, dès 50 pièces −20 % (sur une même ligne du panier).
* **Matières consommées** : ce que chaque pièce utilise dans le stock (1 mug vierge + 1 feuille sublimation,
  0,02 plaque de contreplaqué + 1 anneau…). C'est déduit automatiquement à la fabrication.

### Côté client et atelier
* Le client choisit ses options, remplit la personnalisation et voit le prix se mettre à jour (suppléments et
  prix dégressifs). Sa photo reste privée. Deux prénoms différents = deux lignes dans le panier.
* La personnalisation apparaît partout : panier, e-mails, commande, **bon de préparation** (ce qu'il faut graver ou
  imprimer), fiche de production, facture.
* Une photo ou un produit « avec BAT » passe par **Visuels clients** (validation ou épreuve envoyée au client).
* **Production** : chaque famille a son parcours — sublimation : impression → **pressage à chaud** ; laser :
  **gravure / découpe laser** → finition ; tableaux : impression → découpe → encadrement. Le **Laser CO2 4040** est
  proposé automatiquement à l'étape de gravure ; les matières sont déduites quand l'objet est fabriqué.
* **Machines** : renseignez le coût horaire du laser (il s'ajoute au coût réel de chaque fiche). Sa surface de travail
  (40 × 40 cm) est contrôlée : une variante plus grande affiche un avertissement (pièce en plusieurs parties).
* **Stock** : les articles courants (mugs vierges, papier sublimation, MDF, contreplaqué, acrylique, socles LED, cuir,
  anneaux…) sont déjà créés à zéro : enregistrez vos achats pour avoir les quantités et le coût moyen.

---

## 12 bis. Navigation « boutique cadeaux » : Pour qui ?, Occasions, bandeau d'annonces

* **Menus déroulants** : chaque univers (Tableaux, Cadeaux personnalisés, Gravure laser) affiche « Je cherche… »
  (les catégories qui ont une photo), toutes les catégories, « Pour qui ? » et « Par occasion ». Ils se remplissent
  tout seuls : une catégorie apparaît dès qu'elle contient un produit actif (et en vignette si elle a une image).
* **Pour qui ? / Occasions** : dans la fiche produit, cochez les destinataires (Maman, Papa, Couple…) et les
  occasions (Anniversaire, Mariage, Aïd…). Un destinataire ou une occasion n'apparaît sur le site que s'il a au
  moins un produit actif. Les pages correspondantes : `/gifts-for/maman`, `/occasion/anniversaire`…
* **Bandeau d'annonces** : *Contenu boutique → Bandeau d'annonces* — deux messages courts (120 caractères) en
  français et en arabe, avec un lien facultatif (`/offers` ou une adresse `https://`). Laissez vide pour le masquer.
* **Cartes produit** : un produit simple s'ajoute au panier directement depuis la liste ; un produit à variantes
  affiche « Choisir », un produit personnalisable « Personnaliser ».

---

## 12 ter. Éditeur de pages (accueil, fiches produit, pages promotionnelles)

*Marketing → Éditeur de pages*. Trois types de pages :
* **Page d'accueil** : « Personnaliser la page d'accueil » reprend les 15 sections actuelles (bannières, univers,
  meilleures ventes…) sous forme de blocs. Déplacez-les, masquez-les, programmez-les et ajoutez vos propres blocs.
* **Modèles de fiche produit** : choisissez à quoi le modèle s'applique (tous les produits, un univers, une catégorie
  ou un produit précis). Le plus précis l'emporte. Le bloc « Achat » (photos, options, panier) est toujours présent.
  Écrivez `{product}` dans un texte pour afficher le nom du produit.
* **Pages d'atterrissage** (`/p/adresse`) : promotions, fête des mères, cadeaux d'entreprise… Partez d'un modèle,
  réglez le titre Google, et cochez « Lien dans le pied de page » si besoin.

Dans l'éditeur :
1. Onglet **Ajouter** : cliquez sur un bloc (il s'ajoute après le bloc sélectionné) ou glissez-le dans la structure.
2. Onglet **Structure** : glissez les blocs pour changer l'ordre ; l'œil masque un bloc ; flèches haut / bas.
3. Cliquez sur un bloc (dans la liste ou directement dans l'aperçu) : onglets **Contenu**, **Style** (fond, couleurs,
   largeur, marges, alignement) et **Avancé** (ancre, masquer sur mobile / ordinateur, animation, dates d'affichage).
4. En haut : ordinateur / tablette / mobile, **FR / ع** (vous modifiez alors le texte arabe ; vide = texte français),
   annuler / rétablir, historique des versions, aperçu dans un nouvel onglet.
5. Le brouillon s'enregistre tout seul. Rien ne change sur le site avant **Publier** (vous pouvez nommer la version).
   *Historique* permet de revenir à une version publiée ; *Mettre hors ligne* rend la mise en page par défaut.

Bon à savoir : les blocs « Produits », « Catégories » et « Avis » affichent toujours des données réelles et
disparaissent s'ils sont vides ; un compte à rebours se masque automatiquement à la fin de l'offre ; les vidéos
YouTube / Vimeo ne se chargent qu'au clic du visiteur. Raccourcis : Ctrl+Z, Ctrl+Y, Ctrl+S, Ctrl+C / Ctrl+V
(copier un bloc vers une autre page), Échap. Droit d'accès : « Modifier les pages » (rôles Administrateur,
Responsable commercial, Designer).

---

## 12 quater. Thème, widgets et popups

**Apparence → Thème** : choisissez parmi 8 thèmes (Classique BERRADI, Atelier artisan, Minimal, Bohème, Luxe,
Pastel cadeaux, Moderne, Nature). « Aperçu » ouvre la boutique avec ce thème, visible par vous seul. Vous pouvez
ensuite ajuster la couleur principale, la couleur foncée, le fond, les polices (dont la police arabe), la forme des
boutons et des cartes, et la couleur du menu et du pied de page. Un indicateur vous prévient si le texte devient
difficile à lire. « Revenir au thème d'origine » efface vos ajustements.

**Apparence → Widgets** : activez ou désactivez le bouton haut de page, l'ajout au panier fixe sur mobile, le
bouton WhatsApp (côté et petit texte), les réseaux sociaux flottants, les produits vus récemment, les moyens de
paiement sous le bouton d'achat, la barre « livraison offerte » du panier et les boutons de partage.

**Apparence → Popups** : créez une fenêtre promotionnelle (avec image et code promo choisi parmi vos codes),
une inscription à la newsletter, une annonce ou un bouton WhatsApp. Choisissez l'affichage (fenêtre centrée,
encart en coin, barre en haut ou en bas), le déclenchement (à l'ouverture, après X secondes, après X % de
défilement, quand le visiteur s'apprête à partir), les pages, les appareils, la fréquence et les dates. Les compteurs
(affichages, clics, taux de clic, fermetures) sont anonymes. Un popup ne s'affiche jamais dans le panier, la commande
ou l'espace client. Astuce : un seul popup « fenêtre » à la fois — utilisez la priorité pour choisir lequel.

**Nouveaux blocs de l'éditeur de pages** : onglets, colonnes, liste à icônes, citation, encadré info, bandeau
défilant, tuiles promo, offres & tarifs, étapes, formulaire de contact, WhatsApp, réseaux sociaux, avant / après,
carte (chargée au clic), produit vedette, vus récemment.

---

## 12 quinquies. Mise en page des thèmes et fiche produit professionnelle

**Apparence → Thème → Mise en page** : en plus des couleurs, chaque thème choisit la structure du site —
en-tête (classique, logo centré, compact), cartes produit (classique, bouton sur l'image, encadrées,
marketplace, minimal), fiche produit (grande photo + vignettes, vignettes à gauche, grille de photos), détails
(onglets ou accordéon à côté du bouton d'achat), pied de page (colonnes, centré, minimal) et espacement. Chaque
réglage peut être changé indépendamment ; « Selon le thème » garde le choix du thème.

**Fiche produit** : galerie avec flèches, zoom au survol, plein écran ; badges ; « Vous économisez » ; état du
stock réel (ou « fabriqué à la commande ») ; dates de livraison estimées calculées à partir du délai de
fabrication du produit et des délais de livraison (Paramètres) ; bouton **Acheter maintenant** qui mène
directement à la commande ; avis avec la répartition des notes. Ajoutez plusieurs photos à vos produits pour
profiter de la galerie.

**Nouveaux blocs** : diaporama, shoppez le look (placez des points sur une photo et reliez-les à vos produits),
produits en onglets, carrousel d'avis, collections, mosaïque photos, tableau comparatif (colonnes séparées par
« | », « oui » / « non » deviennent des icônes), trouveur de cadeaux (pour qui + occasion + budget).

---

## 12 sexies. Ajouter un produit complet, photo du client, optimisation

**Produits → Ajouter un produit** : tout se règle en une fois.
* *Personnalisation par le client* : « Le client envoie sa photo » ajoute un bouton « Ajouter ma photo » sur la fiche
  produit (zone imprimée, supplément, obligatoire ou non). Pour un tableau, choisissez entre ce bouton (par défaut)
  et le créateur de tableau photo (recadrage, formats). « Le client écrit un texte » ajoute un champ prénom / message (nombre de
  caractères, supplément). Décochez pour retirer.
* Onglet *Cadeau & personnalisation* : noms des options (Couleur, Taille), puis les valeurs séparées par des
  virgules (« Blanc, Noir » et « S, M, L ») : toutes les variantes sont créées avec le produit, ainsi que les prix
  dégressifs.
* *Style de la fiche produit* : grande photo + vignettes, vignettes à gauche, grille, photos empilées, galerie
  pleine largeur ou fiche centrée — sinon celui du thème.

« Sur mon mur » et l'aperçu sur un mur ne s'affichent que pour les tableaux ; les cadeaux et objets laser montrent
leur vraie photo.

**Système → Optimisation** : score de santé, vérifications du serveur (avec la solution à appliquer dans cPanel) et
de la qualité du catalogue, et actions en un clic : compresser les images, vider les caches, optimiser la base,
nettoyer les anciennes données, compléter les descriptions d'images et les descriptions Google. Lancez « Compresser
les images » plusieurs fois s'il reste des images lourdes (traitement par lots).

---

## 12 septies. Boutique « cadeaux photo » en un clic

**Produits → Créer depuis un modèle**, carte du haut :
1. Choisissez *Les 15 prioritaires* (conseillé pour démarrer), *Les 28 nouveaux produits* ou *Toute la
   bibliothèque*. Les produits déjà présents ne sont pas recréés.
2. Laissez cochée « Préparer la page d'accueil cadeaux photo » puis cliquez sur **Installer**.
3. Vous arrivez sur la liste des produits masqués : pour chacun, ajoutez vos photos (maquettes), vérifiez prix,
   coûts et délais, puis activez-le. Les nouvelles catégories (Coques, Magnets, Néons, Coffrets, Portraits,
   Affiches) apparaissent dans le menu dès qu'elles contiennent un produit actif.
4. **Apparence → Éditeur de pages** : ouvrez « Accueil — cadeaux photo » (ou « Boutique cadeaux photo » si vous
   aviez déjà une page d'accueil — copiez-y les blocs voulus), remplacez les images du diaporama, puis **Publier**.

Les prix sont indicatifs : adaptez-les à vos coûts. Les champs demandés au client (photo, prénoms, date, modèle de
téléphone…) se modifient dans l'onglet *Cadeau & personnalisation* de chaque produit.

## 12 octies. Aperçu photo en direct, favoris, comparaison, suivi et avis avec photo

* **Aperçu en direct** : sur la fiche d'un produit personnalisable, le client voit sa photo et son prénom sur une
  maquette de l'objet (mug, coque, porte-clé, puzzle, lampe, néon, coffret, affiche…) dès qu'il les ajoute. Le
  modèle est choisi automatiquement ; pour en changer ou le désactiver : **Produits → modifier → Aperçu photo en
  direct** (colonne de droite). L'aperçu est indicatif : gardez « maquette avant fabrication » pour les produits
  où le rendu final compte.
* **Favoris** : le client touche le cœur d'un produit ; il retrouve ses favoris via l'icône ♡ de l'en-tête (et sur
  tous ses appareils s'il se connecte).
* **Comparer** : bouton « Comparer » sous le bouton d'achat (4 produits maximum), puis la barre noire en bas de
  l'écran ouvre le tableau comparatif.
* **Suivi de commande** : la page *Suivi* montre l'avancement, la date de chaque étape et ce qui va se passer
  ensuite. Le texte suit automatiquement le statut que vous mettez dans **Commandes**.
* **Avis avec photo** : depuis son compte, le client peut joindre une photo à son avis. Dans **Avis clients**, la
  photo apparaît avec l'avis ; elle n'est publiée qu'après « Approuver ». « Retirer la photo » garde l'avis.

> **Mise à jour du site** : après avoir envoyé les nouveaux fichiers, ouvrez simplement le site : la base de données
> est mise à jour toute seule à la première visite (une sauvegarde est faite juste avant). Vous pouvez aussi lancer
> Maintenance → Mise à jour.

**Apparence → Thème → Mise en page** (v2.1) : *Photos des produits* (carrées par défaut, portrait, paysage ou tableau
sur un mur), *Effet au survol* (deuxième photo, zoom, carte qui se soulève, aucun) et *Animations* (activées /
désactivées). Pour l'effet « deuxième photo », ajoutez au moins deux photos au produit. Conseil : utilisez des photos
carrées d'au moins 1200 × 1200 px.

## 12 nonies. Promotions, cartes cadeaux, paniers abandonnés, fidélité, import CSV, blog

**Marketing → Promotions** : créez une promotion automatique (−15 %, −50 DH, « 2 achetés = 1 offert »,
livraison offerte dès 400 DH), choisissez sur quoi elle s'applique, les dates et un badge (« −15 % ») affiché sur les
produits. Le client n'a aucun code à taper ; la meilleure promotion s'applique seule.

**Marketing → Cartes cadeaux** : « Nouvelle carte cadeau » → montant, bénéficiaire, message, date d'expiration →
Créer. Imprimez la carte ou envoyez-la par e-mail. Le client saisit le code dans son panier (même champ que les codes
promo) : le montant est déduit comme un paiement ; le livreur encaisse seulement le reste. Si la commande est
annulée, le montant revient sur la carte. Vous pouvez corriger un solde (avec un motif) ou désactiver une carte.

**Marketing → Paniers abandonnés** : relancez par e-mail (le client reçoit un lien qui recharge son panier) ou par
WhatsApp. Pour une relance automatique, activez-la dans *Fidélité & parrainage* (une seule fois par panier).

**Marketing → Fidélité & parrainage** : activez les points (ex. 1 point pour 10 DH, 100 points = 10 DH), le
parrainage (−10 % pour le filleul, 200 points pour le parrain quand la commande est livrée) et le code
d'anniversaire. Les points se gagnent à la livraison et s'utilisent dans le panier ; ils sont repris si la
commande est annulée ou retournée. Fiche client → *Points fidélité* pour ajuster à la main.

**Produits → Importer / Exporter (CSV)** : exportez, modifiez dans Excel (gardez la colonne SKU, supprimez celles que
vous ne changez pas), importez, vérifiez l'aperçu puis confirmez. Les cases à cocher de la liste des produits
permettent aussi d'augmenter / baisser les prix d'un coup, de mettre en promo ou de fixer le stock.

**Contenu → Blog** : écrivez des articles d'idées et de conseils (guides cadeaux, déco, atelier), liez des produits,
publiez ou programmez. La page **Inspiration** montre automatiquement les photos des avis clients approuvés.

## 12 decies. Cadeaux, murs de cadres et atelier (v2.2)

* **Concepteur de cadeau** : sur l'aperçu en direct, le client zoome, déplace (glisser) et tourne sa photo, choisit la
  couleur, la taille et la position du texte. Vous retrouvez ces réglages sur la commande et dans *Visuels clients*.
* **Options cadeau** (*Marketing → Fidélité, parrainage & cadeaux*) : emballage (prix), carte message, date de
  livraison souhaitée, créateur de mur de cadres. Sur une commande cadeau : bandeau « Commande cadeau » et bouton
  **Bon de livraison & carte** (sans prix si le client l'a demandé, carte à découper).
* **Passe-partout** : proposé dans le créateur de tableau photo avec un cadre sur papier ; prix et couleurs dans
  *Produits → Options*.
* **Composer mon mur** : page `/gallery-wall` (lien dans le pied de page) ; le client choisit une composition et une
  œuvre par cadre, puis ajoute tout au panier.
* **Atelier** : *Visuels clients → Fichier d'impression (300 DPI)* prépare un fichier prêt à imprimer (format du produit
  + fond perdu). *Production → À produire (par lot)* regroupe les pièces par matière / cadre / produit, imprimable.

## 12 undecies. Packs, occasions, entreprises, SAV, WhatsApp, bénéfice (v2.3)

* **Packs** (*Marketing → Packs & suggestions*) : choisissez 2 à 6 produits et une remise. La remise s'applique toute
  seule dans le panier quand tous les produits du pack y sont. Le pack apparaît sur la fiche de ses produits. Sans
  pack, la fiche montre « Souvent achetés ensemble ». En bas de la page : jusqu'à 6 **suggestions dans le panier**
  (cartes, emballages…), ajoutées en un clic.
* **Occasions & saisons** (*Marketing → Occasions & saisons*) : indiquez la date de chaque fête. Les fêtes
  religieuses (Ramadan, Aïd) changent chaque année : **mettez leur date à jour chaque année**. Pendant le compte à
  rebours, la boutique montre un bandeau avec la date limite de commande (date − délai de fabrication − délai de
  livraison le plus long : vérifiez ces délais dans les réglages de livraison).
* **Entreprises** : page `/business` (lien dans le pied de page et l'espace client). Les demandes de devis arrivent
  dans *Ventes → Demandes de devis* ; « Créer le devis » ouvre un devis prérempli (le contact doit avoir un compte
  client). Les demandes de **compte pro** arrivent dans *Ventes → Comptes pros* : validez avec une remise (50 %
  maximum), le client reçoit un e-mail et la remise s'applique à ses commandes quand il est connecté.
* **SAV & retours** (*Ventes → SAV & retours*) : les clients ouvrent une demande depuis leur compte (retour, échange,
  réimpression, question) avec photos. Répondez dans la conversation ; une **note interne** n'est pas vue par le
  client. Pour rembourser, créez un avoir depuis la facture ; pour refaire, créez une commande ou une fiche de
  production. Délai de retour et photo obligatoire : réglages en bas de la liste. Les produits personnalisés ne sont
  pas repris pour changement d'avis (conforme à vos conditions de vente : vérifiez-les).
* **WhatsApp** (*Ventes → WhatsApp*) : liste des messages à envoyer selon l'étape de chaque commande. Cliquez sur
  « Ouvrir WhatsApp », le message est déjà écrit : appuyez sur Envoyer. Les modèles (français / arabe) se modifient
  en bas de la page. Rien n'est envoyé automatiquement.
* **Vitesse** : *Maintenance → Optimisation → Créer les copies WebP* crée des photos plus légères (les originaux sont
  gardés). Relancez si des photos restent à traiter.
* **Flux produits** : *SEO → Général → Activer le flux produits*, puis donnez l'adresse `/feed/products.xml` à Google
  Merchant Center.
* **Rapports** : *Bénéfice par commande* (ventes HT − coût de production − coût de livraison) et *Liste d'achats*
  (matières sous le stock minimum, quantité conseillée). Pour un bénéfice juste, renseignez le coût des produits et le
  coût de livraison des expéditions.

## 12 duodecies. Hero de la page d'accueil (v2.4)

* *Apparence → Hero d'accueil* : cliquez sur un design (Galerie, Mur vivant, Éditorial, Plein écran, Mosaïque,
  Cadeaux ou Classique) pour le voir dans l'aperçu (bouton ordinateur / téléphone), puis **Enregistrer et mettre en
  ligne**.
* **Textes** en français et en arabe : laissez vide pour garder le texte par défaut. Dans le titre, mettez un mot
  entre étoiles (`Des *œuvres* uniques`) pour l'afficher en couleur. Points forts : une ligne par point, 3 maximum.
* **Photos** : meilleures ventes, nouveautés, produits en vedette ou en promotion, produits choisis (dans l'ordre)
  ou une catégorie. Le design *Plein écran* utilise votre image de fond (grande photo horizontale, 2000 px) ; ajoutez
  une image verticale pour les téléphones si besoin.
* **Apparence** : fond sombre, clair, doré ou couleur personnalisée, couleur d'accent, hauteur, alignement, note
  des avis, barre de recherche, animations.
* Le hero remplace le bloc « Hero » de la page d'accueil ; sa place se règle dans l'éditeur de pages. *Classique*
  garde l'ancien hero et vos bannières (*Contenu → Bannières*).

## 12 terdecies. Paiement, vidéos produit et fiche produit « Vitrine pro » (v2.5)

* *Paiement → Paramètres généraux* : moyen sélectionné par défaut au paiement et petit message affiché au-dessus
  des moyens de paiement (français et arabe).
* Pour chaque moyen : **frais ou remise** (montant fixe ou pourcentage ; frais 20 % maximum, remise 50 % maximum),
  **étiquette** courte (« Le plus choisi »), **logo**, et *Quand ce moyen est proposé* : zones de livraison, type de
  client (tous, particuliers, professionnels validés) et « pas pour les commandes personnalisées ». Les frais
  apparaissent sur la commande comme une ligne « Frais de paiement ».
* *Produits → modifier → Vidéos* : ajoutez jusqu'à 4 vidéos (fichier MP4 ou WebM, ou lien YouTube / Vimeo), une
  image de couverture, un titre, la lecture automatique sans son (fichiers), l'ordre et la place dans la galerie.
  Si votre hébergement limite la taille des envois, le maximum réel est indiqué sous le champ.
* Sous chaque photo du produit : **texte alternatif** (décrivez la photo en quelques mots).
* Onglet Général : **Points clés**, une ligne par point (6 maximum), affichés sous la description courte.
* Style de fiche produit **Vitrine pro** (*Apparence* ou réglage du produit) : grande galerie qui reste visible et carte
  de résumé.

## 12 quaterdecies. Nouveaux widgets (v2.6)

*Apparence → Widgets* : activez un widget puis réglez-le dans *Réglages des widgets* en bas de la page.
* **Compte à rebours** : texte (FR/AR), date et heure de fin (heure du Maroc), lien facultatif. Le bandeau disparaît
  tout seul à la fin.
* **Achats récents** : se règle dans *Marketing → Achats récents* (voir 12 quindecies).
* **Onglet code promo** : choisissez un code existant (*Marketing → Codes promo*) et une accroche. L'onglet se
  masque dès que le code n'est plus valable ; un avertissement s'affiche alors ici.
* **Horaires d'ouverture** : heures d'ouverture et de fermeture, jours d'ouverture.
* **Bouton d'appel** : utilise le téléphone de *Paramètres → Entreprise*.
* **Rappel du panier dans l'onglet** et **Barre de lecture** (articles du blog) : rien à régler.

## 12 quindecies. Achats récents et chat en direct (v2.7)

> Après la mise à jour des fichiers, lancez *Maintenance → Mise à jour* (ou `php bin/console migrate`).

**Marketing → Achats récents**
* *Personnalisation* : activer, ventes utilisées (commandes du site, ventes ajoutées, ou les deux), période, pages,
  position, textes FR/AR (« :city » est remplacé par la ville), rythme et éléments affichés. L'aperçu à droite montre
  exactement ce que verront vos visiteurs.
* *Ajouter une vente faite hors du site* : pour une **vraie** vente conclue sur WhatsApp, en boutique, par téléphone,
  sur Instagram, Facebook ou un salon. Indiquez le produit, la ville du client (facultatif), la vraie date (ni dans le
  futur, ni plus de 90 jours) et cochez « Je confirme que cette vente a vraiment eu lieu ». La notification indique
  « via WhatsApp », « en boutique »… Vous pouvez masquer ou supprimer une vente à tout moment.
* N'ajoutez jamais une vente inventée : c'est une publicité trompeuse, interdite par la loi sur la protection du
  consommateur, et vos clients la remarquent.

**Ventes → Chat en direct**
* Onglet *Réglages* : cochez « Afficher le chat sur le site », puis titre, message d'accueil, message hors ligne
  (FR/AR), coordonnées demandées, réponses rapides (une par ligne) et durée de conservation.
* Onglet *Conversations* : gardez cette page ouverte pendant vos heures de travail. Le site affiche alors « En ligne »
  et les nouveaux messages arrivent tout seuls (toutes les 4 secondes). Sinon, la cloche vous prévient.
* *Entrée* envoie la réponse, *Maj + Entrée* passe à la ligne. « Terminer » ferme la conversation (le client peut
  réécrire), « Supprimer » l'efface définitivement.
* Rôle nécessaire : permission « Répondre au chat en direct » (Support et Responsable des ventes par défaut).

## 12 octovicies. Thème « Signature Business » : cadeaux d'affaires personnalisés (v4.0)

**Essayer puis activer** : *Apparence → Thème* → **Signature Business** → *Aperçu*, puis *Appliquer*.

- **En haut** : bandeau pro, votre téléphone, bouton **Demander un devis** (il mène au formulaire de devis de
  l'*Espace entreprises* ; il n'apparaît que si l'espace entreprises est activé).
- **Grand bandeau** : tant que vous n'avez pas écrit vos textes dans *Apparence → Hero d'accueil*, il affiche des
  textes pour les entreprises. Si vous avez déjà des textes (par ex. pour les particuliers), modifiez-les ou videz
  les champs pour retrouver les textes entreprise. Les 3 photos viennent de vos produits ; ajoutez une image dans
  le hero pour la mettre en grand.
- **Logos clients** : la bande « Ils nous ont confié leurs cadeaux » reste cachée tant que vous n'avez pas ajouté de
  logos (*Pages → Nouvelle page d'accueil* → bloc *Logos*). N'ajoutez que de vrais clients, avec leur accord.
- Occasions, étapes, FAQ : tous les textes se modifient comme les autres pages d'accueil.

## 12 septvicies. Accueil « Émeraude & or » comme la maquette complète (v3.9)

Rien à faire si votre boutique utilise déjà **Émeraude & or** : la nouvelle mise en page apparaît après l'envoi du
ZIP. Sinon : *Apparence → Thème* → **Émeraude & or** → *Appliquer*.

- **Bandeau du haut** : 4 garanties, choix de la langue et *DH (MAD)*.
- **Menu** : *Toutes les catégories*, Accueil, chacun de vos univers (Tableaux, Cadeaux personnalisés, Gravure
  laser) avec ses catégories, Occasions, Boutique, Offres spéciales, À propos. Les noms viennent de votre catalogue.
- **Grand bandeau** : textes et boutons de *Apparence → Hero d'accueil*. Ajoutez-y une **image** pour qu'elle
  remplisse la partie droite ; sinon c'est la photo de votre meilleure vente.
- **Inspirez-vous sur Instagram** : 7 photos de vos produits. Renseignez votre lien Instagram
  (*Paramètres → Réseaux sociaux*) pour afficher l'icône et votre @compte.
- **Avis** : seulement vos vrais avis approuvés (4 ou 5 étoiles). Aucun chiffre n'est inventé.
- **Pied de page** : colonne *Nos garanties* et vos moyens de paiement actifs (aucun logo n'est affiché pour un
  moyen de paiement que vous n'avez pas activé).

## 12 sexvicies. Panier, commande et administration au style boutique (v3.8)

**Panier** : photos plus grandes, prix, quantité et *Supprimer* à droite, ligne **Emballage cadeau** (si l'emballage
est activé dans *Marketing → Fidélité, parrainage & cadeaux*), cartes *Code promo* et *Estimation de livraison*, récapitulatif avec le total
sur fond beige et la carte **Achetez en toute confiance**.

**Commande** : la barre *Panier · Informations · Livraison · Paiement* suit le client pendant qu'il remplit la page.
Les boutons *Casablanca, Rabat, Marrakech…* remplissent la ville en un clic (ce sont vos villes de livraison).
Si le client a coché l'emballage dans le panier, les options cadeau sont déjà ouvertes.

**Administration** : nouvelle apparence **Studio** (menu bleu nuit, violet, cartes colorées, bouton *Voir la
boutique*). Pour revenir à l'ancienne : *Apparence → Thème* → *Apparence de l’administration* → **Classique** →
*Enregistrer*. Les chiffres du tableau de bord sont toujours vos vrais chiffres.

## 12 quinvicies. Accueil « Émeraude & or » remis à neuf (v3.7)

Si votre boutique utilise déjà le thème **Émeraude & or**, rien à faire : l'accueil prend la nouvelle mise en page
après la mise à jour. Sinon : *Apparence → Thème* → **Émeraude & or** → *Appliquer*.

**Dans l'ordre** : grand bandeau vert (titre blanc, mot en doré, deux boutons, 3 points), bande de confiance,
**Nos catégories** (images + nom), **Nos idées cadeaux** (prix et bouton panier carré), bannière verte
**Créez un cadeau unique qui vient du cœur**, **Pourquoi choisir votre boutique ?**, occasions en icônes rondes,
avis clients, bande de confiance, inscription à la newsletter.

- Mot en doré dans un titre : entourez-le d'astérisques, par ex. `Créez un cadeau unique *qui vient du cœur*`.
- `{brand}` dans un titre de bloc est remplacé par le nom de votre boutique.
- Le texte, les liens et l'ordre se modifient comme les autres pages d'accueil (*Pages → Nouvelle page d'accueil*).
- Aucun chiffre n'est inventé (pas de « +1 500 clients » ni de note moyenne fictive) : les avis affichés sont vos
  avis approuvés de 4 ou 5 étoiles.
- Le site est plus léger : les fichiers CSS et JavaScript du ZIP sont compressés.

## 12 quatervicies. Thème « Émeraude & or » : accueil boutique et page produit en 3 colonnes (v3.6)

**Activer** : *Apparence → Thème* → **Émeraude & or** → *Appliquer* (essayez d'abord avec *Aperçu*).

**En-tête**
- Bandeau vert en haut : *Livraison partout au Maroc · Créations 100 % personnalisées · Qualité premium*, votre
  téléphone et vos réseaux sociaux (*Paramètres → Réseaux sociaux*).
- Bouton vert **Toutes les catégories** (vos tableaux, cadeaux et gravures avec leurs catégories), puis Accueil,
  Boutique, Cadeau pour qui ?, Occasions, Personnalisation, Promotions, À propos, Contact.

**Page d'accueil** (dans l'ordre)
1. Diaporama : la 1re diapositive reprend vos textes du hero (*Apparence → Hero d'accueil*), les suivantes
   présentent vos meilleures ventes (catégorie, nom, description courte, bouton *Je personnalise*).
2. Carte de confiance (4 points), **Nos catégories populaires** avec *Voir toutes les catégories*,
   **Nos meilleures ventes** (carrousel), **Comment ça marche ?** (4 étapes), avis clients.
3. **Inspirez-vous de nos créations** : les photos de vos produits et le bouton *Suivez-nous sur Instagram*
   (si votre lien Instagram est renseigné).
4. Bandeau vert **Un cadeau unique pour chaque occasion !** avec vos occasions en icônes.
- Pour changer les textes ou l'ordre : *Pages → Nouvelle page d'accueil* démarre avec ces sections ; modifiez puis
  publiez (voir la section 12 novodecies).
- Rien n'est inventé : les avis affichés sont vos avis approuvés, aucun chiffre du type « +1 500 clients » n'est
  ajouté. Une section sans contenu (pas d'avis, pas d'occasion) n'apparaît pas.

**Page produit « Atelier 3 colonnes »**
- Photos à gauche, au centre le titre, le prix, la remise en pastille dorée, la description courte et les points
  clés, à droite une carte **Personnalisez votre cadeau** avec les choix numérotés (taille, couleur, photo,
  prénom…), la quantité, *Ajouter au panier* et *Acheter maintenant*.
- Dessous : onglets arrondis (Description, Caractéristiques, Livraison & retours, Avis) et la carte **Besoin
  d'aide ?** (WhatsApp, téléphone, horaires si le widget *Horaires* est activé).
- Pour un seul produit : fiche produit → *Style de la page* → *Atelier 3 colonnes*.

## 12 tervicies. Menu « Occasions » et page produit style marketplace (v3.5)

> Après la mise à jour : *Système → Maintenance* → **Mettre à jour maintenant** (ajoute les nouvelles occasions).

**Menu « Cadeau pour qui ? » et « Occasions »**
1. Au survol, chaque menu ouvre une liste sur deux colonnes : *Cadeaux de Noël*, *Cadeaux d'anniversaire*,
   *Cadeaux de naissance*, *Relation à distance*… et en bas **Voir toute la sélection** (pages `/occasions` et
   `/gifts-for` avec une photo par occasion).
2. Une occasion n'apparaît dans le menu que si au moins un produit actif y est rattaché : dans la fiche produit,
   cochez ses occasions et ses « Pour qui ? ». Nouvelles occasions disponibles : Noël, Baptême, Fête des
   grands-mères, Fête des grands-pères, Relation à distance.
3. L'ordre suit celui des grandes boutiques de cadeaux (Noël, anniversaire, Saint-Valentin, mariage, naissance…).
   Date de Noël, compte à rebours et texte d'introduction : *Marketing → Occasions & saisons*.

**Page produit « Marketplace » (style Etsy)**
- *Apparence → Thème* → **Page produit : Marketplace** pour toute la boutique, ou dans la fiche d'un produit →
  *Style de la page* pour ce produit seulement.
- Photos à gauche (elles restent visibles pendant que le client choisit), prix en grand, titre, nom de la boutique
  avec la note moyenne de vos avis réels, bouton noir arrondi *Ajouter au panier*, puis les volets *Détails de
  l'article*, *Caractéristiques*, *Livraison & retours* et *Découvrez la boutique* (votre logo et votre ville :
  *Paramètres → Entreprise*). Les avis clients sont affichés en dessous.

## 12 duovicies. Peignoirs brodés et lampes LED personnalisées (v3.4)

**Produits → Créer depuis un modèle** : deux nouveaux groupes, *Peignoirs & linge brodé* et *Lampes & veilleuses
LED personnalisées* (12 produits).

1. **Tout installer d'un coup** : dans la carte du haut, choisissez *Linge brodé & lampes LED (12)* puis
   **Installer**. Ou créez les produits un par un avec le bouton de chaque carte.
2. Chaque produit est créé **masqué**, complet : textes FR / AR, points forts, tailles / couleurs / socles,
   champs de personnalisation (prénoms, couleur du fil, photo, date…), prix dégressifs, « Pour qui ? » et
   occasions, **2 ou 3 illustrations** et une **vidéo de présentation** de 9 secondes dans la galerie.
3. **Vérifiez les prix** : ce sont des prix conseillés pour le Maroc (peignoir à capuche 399 DH, coffret couple
   799 DH, peignoir enfant 249 DH, veilleuse photo 229 DH, lampe lune 299 DH…). Ajustez-les selon vos coûts
   (onglet *Prix* et *Variantes*), puis activez le produit.
4. **Photos et vidéos** : depuis la v3.4.1, les images fournies sont des **rendus 3D réalistes** (peignoirs pliés
   avec le prénom brodé, lampes allumées…) créés pour la boutique, et la vidéo enchaîne ces rendus. Ce ne sont pas
   des photos de votre production : le client doit recevoir ce qu'il voit, adaptez donc couleurs et finitions si
   besoin. Les produits créés avant la v3.4.1 gardent les anciens dessins : supprimez-les et recréez-les depuis
   la bibliothèque pour obtenir les rendus. Dès que vous avez photographié ou filmé vos propres produits, ajoutez vos photos (onglet *Images*) et
   votre vidéo MP4 ou un lien YouTube (onglet *Vidéos*), puis supprimez les illustrations si vous le souhaitez.
   N'utilisez pas les photos ou vidéos d'autres boutiques (Etsy, Instagram…) : elles appartiennent à leurs
   auteurs.
5. Sur la page produit, le client voit son prénom brodé en direct sur le peignoir (dans la couleur de fil choisie)
   ou sur les serviettes, et sa photo sur la lampe.

## 12 unvicies. Confirmation des commandes, numéros bloqués et confort des clients (v3.3)

> **Mise à jour de la base obligatoire** : *Système → Maintenance* → **Mettre à jour maintenant** (migration 024).

**Confirmer avant de produire** — *Ventes → Confirmation*
1. Chaque nouvelle commande apparaît avec le client, la ville, le montant, le moyen de paiement et un **niveau de
   risque** (faible / moyen / élevé) expliqué : commandes déjà annulées ou retournées avec ce numéro, autre commande
   en attente du même numéro, numéro invalide, 1re commande élevée, appels sans réponse… Un client déjà livré est
   marqué **fiable**.
2. Appelez (lien téléphone) ou cliquez **Confirmer sur WhatsApp** (message prêt). Puis notez le résultat :
   **Confirmée**, **Pas de réponse**, **À rappeler** (choisissez la date), **Refusée** ou **Faux numéro**.
   Cochez **Bloquer ce numéro** pour une fausse commande.
3. Le filtre **À appeler maintenant** montre les commandes jamais appelées et les rappels arrivés à échéance.
4. Onglet **Performance** : taux de confirmation, taux de livraison, délai et appels par commande, par ville. Une
   ville en rouge (moins de 70 % livrés) : confirmez sur WhatsApp ou demandez une avance.
5. Onglet **Numéros bloqués** : ajoutez ou débloquez un numéro. Un numéro bloqué ne peut plus payer à la livraison
   (ou ne peut plus commander, selon *Paramètres → Boutique & commande*).

**Pour vos clients**
- **Commander à nouveau** dans « Mes commandes » : les articles reviennent dans le panier aux prix du jour (les
  articles avec photo ou texte personnalisé sont à refaire).
- **Prévenez-moi** sur un produit en rupture : le client reçoit un seul e-mail quand vous remettez du stock
  (à l'enregistrement du produit ou par la tâche automatique quotidienne).
- À la commande, le téléphone se met en forme tout seul et le client peut **mémoriser ses coordonnées sur son
  appareil** (rien n'est envoyé au serveur avant la commande).

## 12 vicies. Paramètres boutique, analyse marketing (pubs & SEO) et recherche rapide (v3.2)

> **Mise à jour de la base obligatoire** : après avoir copié les fichiers, ouvrez *Système → Maintenance* et cliquez
> **Mettre à jour maintenant** (migration 023). Rien n’est supprimé.

**Nouveaux paramètres** — *Paramètres → Boutique & commande*
- **Produits par page** (12 à 60) et **tri par défaut** de la boutique.
- **Afficher la référence (SKU)** sur la fiche produit.
- **Montant minimum de commande** : le panier indique ce qu'il manque et la commande reste fermée en dessous.
- **E-mail obligatoire** pour commander (sinon le téléphone suffit) et **champ « remarques »** affiché ou non.
- **Message de remerciement** (FR et AR) affiché sur la page de confirmation de commande.
- Onglet *SEO & maintenance* : votre **message de maintenance** (FR et AR).

**Analyse marketing** — *Marketing → Analyse marketing*
1. **Campagnes & pubs** : visites, commandes, conversion, chiffre d'affaires, panier moyen, dépense pub, **ROAS**
   (chiffre d'affaires ÷ dépense) et **coût par commande**, par canal, par source et par campagne, plus les pages
   d'arrivée qui vendent. Choisissez 7, 30, 90 ou 365 jours ou vos dates ; bouton **Exporter CSV**.
   Un « — » veut dire que le chiffre ne peut pas être calculé (pas de visite, pas de dépense…) : rien n'est inventé.
2. **Liens de campagne** : collez l'adresse d'une page, indiquez la source (facebook, instagram, google, tiktok…),
   le support (`cpc` ou `paid_social` pour une pub payante, `social` pour une publication, `email`…) et le nom de la
   campagne, puis **Générer le lien** et **Copier**. Utilisez ce lien dans la pub, la publication, l'e-mail ou le
   QR code : chaque visite et chaque commande seront rattachées à la campagne. Les liens des pubs Google, Meta,
   TikTok et Microsoft sont aussi reconnus sans balises grâce à leur identifiant de clic.
3. **Dépenses pub** : saisissez ce que vous avez payé (date, source, campagne, montant). Utilisez la **même source
   et le même nom de campagne** que dans vos liens pour que le ROAS se calcule.
4. **Recherches clients** : ce que vos visiteurs cherchent dans la boutique. Les **recherches sans résultat** sont
   des idées de produits à créer ou de mots à ajouter dans vos descriptions.
5. **Mots-clés SEO** : pour chaque produit, écrivez la recherche Google visée (en français, puis onglet العربية).
   Après **Enregistrer**, le score sur 100 et la liste des corrections s'affichent (mot-clé dans le titre Google,
   la méta-description, l'adresse, le nom, le début de la description, le texte des images, longueur…).

Votre équipe connectée et les robots ne sont jamais comptés. Aucun cookie n'est ajouté et aucune donnée personnelle
n'est enregistrée pour ces statistiques.

**Expérience plus professionnelle**
- Sur le site, la **recherche propose des produits** (photo et prix) et des catégories dès 2 lettres ; flèches ↑ ↓
  puis Entrée pour ouvrir.
- Dans l'administration, **Ctrl + K** (⌘ K sur Mac, ou la touche **/**) ou le bouton **Recherche rapide** ouvre une
  recherche : tapez un numéro de commande, un nom de client, un téléphone, un produit ou le nom d'une page.

## 12 novodecies. 15 pages d'accueil, nouveaux blocs et widgets (v3.1)

> Aucune migration : copiez simplement les nouveaux fichiers.

**Choisir sa page d'accueil**
1. *Apparence → Thème*, carte **« 15 pages d'accueil prêtes »** : chaque carte indique les sections de la page.
2. Cliquez **Aperçu** pour l'ouvrir sur votre site avec vos vrais produits (vous seul la voyez ; vos visiteurs
   continuent de voir la page actuelle).
3. Cochez la page voulue puis **Enregistrer le thème**. « Selon le thème » reprend la page d'accueil du thème actif.
4. Depuis le site, la barre d'administration propose aussi **Pages d'accueil** sur l'accueil.
5. Pour la modifier : *Pages → Nouvelle page d'accueil* démarre avec les sections du thème ; ajoutez, supprimez ou
   déplacez les blocs, puis publiez.

Nouvelles pages : Cadeaux photo, Atelier gravure, Promotions, Notre histoire, Entreprises (B2B), Lookbook,
Express (mobile) — en plus de Boutique complète, Marketplace, Galerie d'art, Magazine, Luxe, Moderne, Boutique
cadeaux et Épuré.

**8 nouveaux blocs** : Cartes de contact (reprend WhatsApp, téléphone, e-mail et adresse de *Paramètres →
Entreprise*), Bannière + produits, Mur d'images (mosaïque), Chiffres de la boutique (chiffres réels, jamais
inventés), Grille de vidéos YouTube/Vimeo, Carte cadeau, Groupe de boutons, Tableau (formats, prix, délais…).

**5 nouveaux widgets** (*Apparence → Widgets*) : suggestion de langue (selon la langue du téléphone), barre de
défilement en haut des pages, message d'accueil au-dessus du bouton WhatsApp (texte modifiable en français et en
arabe), catégories rapides sous l'en-tête sur mobile, bouton d'aide « ? » (suivi de commande, FAQ, contact,
WhatsApp). Le message WhatsApp n'apparaît que si un numéro WhatsApp est renseigné.

## 12 octodecies. Vrais thèmes, nouveaux blocs et widgets (v3.0)

> Aucune migration : copiez simplement les nouveaux fichiers.

**Un thème change maintenant tout le site**
1. *Apparence → Thème* : chaque thème a sa propre **page d'accueil** (sections et ordre), son **hero**, son
   **en-tête**, ses **cartes produit**, son **pied de page**, son **style de menu** et l'aspect de ses sections. Les
   pastilles sous chaque thème indiquent sa page d'accueil, son hero et son pied de page ; « Aperçu » l'ouvre sur le
   site.
2. Depuis le site (barre d'administration → **Thèmes**), cliquez un thème pour le voir en vrai, puis **Appliquer ce
   thème** (thème + sa page d'accueil + son hero) ou **Appliquer sans changer ma page d'accueil** si vous avez déjà
   publié votre propre accueil.
3. **Structure du thème** : « Page d'accueil affichée » = celle du thème tant que vous n'avez pas publié la vôtre
   dans l'éditeur, ou toujours celle du thème. Votre page de l'éditeur n'est jamais supprimée. « Le hero suit le
   thème » : décochez pour garder le hero réglé dans *Apparence → Hero d'accueil* (vos textes et images restent
   utilisés dans tous les cas).
4. **Mise en page** : vous pouvez aussi changer chaque élément séparément — en-tête (une ligne, minimal avec bouton
   menu, flottant arrondi, bandeau coloré…), cartes produit (polaroid, cadre de tableau, galerie…), pied de page
   (grand avec bandeau contact, marque mise en avant…), style du menu, sections de l'accueil, page d'accueil du
   thème (boutique complète, marketplace, galerie d'art, magazine, luxe, moderne, boutique cadeaux, épuré), hero,
   couleurs du hero et largeur du site.
5. Une nouvelle page d'accueil créée dans l'éditeur démarre avec les sections du thème actif : modifiez-la, puis
   publiez-la.

**8 nouveaux blocs** : Bandeau d'annonce, Bannières côte à côte, Carrousel de produits, Grand texte défilant, Mur de
photos (Instagram), Acheter par budget (liens vers la boutique filtrée par prix), Grille de catégories (avec le
nombre réel de produits), Rangées image + texte. Les blocs sans contenu ne s'affichent pas.

**4 nouveaux widgets** (*Apparence → Widgets*) : barre de navigation mobile, apparition au défilement, panier
flottant, décor saisonnier (choisissez flocons, cœurs, étoiles, confettis ou croissants de lune pour le Ramadan).

## 12 septdecies. Barre d'administration sur le site, nouveaux blocs, widgets et thèmes (v2.9)

> Aucune migration : copiez simplement les nouveaux fichiers.

**Barre d'administration (comme WordPress)**
1. Connectez-vous à l'administration puis ouvrez le site (bouton « Voir la boutique ») : une barre sombre apparaît en
   haut. Vos visiteurs et clients ne la voient jamais.
2. **Modifier la page d'accueil** ouvre l'éditeur de pages sur l'accueil. Sur une fiche produit, un article, une
   collection, une catégorie ou une page de l'éditeur, le bouton bleu devient « Modifier ce produit / cette page… ».
3. **Personnaliser** : thème et styles, éditeur de pages, widgets, bannière d'accueil, pop-ups, réglages.
4. **Thèmes** : cliquez un thème pour le voir sur la page affichée. Un bandeau bleu propose **Appliquer ce thème**
   (vos personnalisations de couleurs sont remises à zéro, comme dans l'aperçu) ou **Quitter l'aperçu**.
5. **Optimiser → Analyser cette page** : un panneau note la page sur 100 (titre, méta-description, titre H1, textes
   alternatifs des images, URL canonique, image de partage, indexation, nombre de mots, chargement différé, liens
   internes, temps de chargement). Corrigez le titre et la description dans la fiche ou dans *SEO → Pages*.
6. L'icône « œil barré » masque la barre dans votre navigateur ; le petit rond en haut la fait revenir. Pour la
   désactiver pour toute l'équipe : *Apparence → Widgets → Barre d'administration sur le site*.

**12 nouveaux blocs dans l'éditeur de pages** : Étapes, Derniers articles du blog, Badges de confiance, Équipe,
Cartes image, Séparateur décoratif, Bannière vidéo (MP4 envoyé dans la médiathèque), Cartes retournables, Image
parallaxe, Infos boutique (reprend l'adresse, le téléphone, l'e-mail et les horaires des réglages), Barres de
progression, Code promo à copier (indiquez le code d'un coupon actif : le bloc disparaît tout seul quand le coupon
expire). Les blocs vides (équipe sans personne, blog sans article) ne s'affichent pas.

**5 nouveaux widgets** (*Apparence → Widgets*) : barre d'administration, menu accessibilité (bouton dans la barre du
haut), barre newsletter (avec texte FR/AR et case de consentement), en-tête intelligent, protection des images.

**10 nouveaux thèmes** (*Apparence → Thème*) : Corporate, Prestige, Scandinave, Studio, Riad (professionnels) et Pop,
Coucher de soleil, Océan, Kraft, Néo (créatifs). Nouvelles options dans « Structure des pages » : texture du fond
(dont un motif zellige), style des titres de section, effet 3D ou halo au survol des produits ; et dans
« Personnaliser » : boutons « arrondi doux », 6 polices latines et 3 polices arabes supplémentaires.

## 12 sexdecies. YouCan Pay et YouCan Ship (v2.8)

> Après la mise à jour des fichiers, lancez *Maintenance → Mise à jour* (ou `php bin/console migrate`).

**YouCan Pay — Finance → Moyens de paiement → Carte bancaire (YouCan Pay)**
1. Dans votre compte youcanpay.com, copiez la clé privée et la clé publique (Paramètres → Clés API).
2. Pour tester : cochez « Mode test » et collez les clés **pri_sandbox_ / pub_sandbox_**. Ajoutez dans YouCan Pay le
   webhook affiché sur la fiche (adresse `…/webhooks/payments/youcanpay`, événement `transaction.paid`).
3. Activez, passez une commande et payez avec la carte de test 4242 4242 4242 4242 (date future, CVV au choix).
4. Pour vendre : décochez « Mode test » et collez vos clés **live** (pri_… sans « sandbox »).
* La commande n'est marquée payée que lorsque YouCan Pay le confirme. Les remboursements se font depuis YouCan Pay ;
  enregistrez-les ensuite dans la commande (*Paiements → Remboursement*).

**YouCan Ship — Livraison → YouCan Ship**
1. Créez votre compte vendeur sur ship.youcan.shop et une adresse de ramassage.
2. Saisissez l'e-mail et le mot de passe du compte, enregistrez, puis **Tester la connexion et charger les listes**.
3. Choisissez l'adresse de ramassage et la société de livraison, puis cochez « Activer sur les commandes ».
4. Sur une commande « Prête à expédier », bloc *Expédition* : vérifiez la ville (liste YouCan Ship) et cliquez sur
   **Créer le colis YouCan Ship**. Le montant à encaisser est le reste à payer (rien si la commande est payée).
5. Imprimez l'étiquette dans votre tableau de bord YouCan Ship. Le statut se met à jour tout seul (tâche cron) ou avec
   « Actualiser le statut » ; la commande passe à « Expédiée » puis « Livrée » d'elle-même.

## 13. Moyens de paiement et paiement par carte (CMI)

Menu **Finance → Moyens de paiement** (Super Admin et Administrator).

* Chaque moyen a un nom, une description (affichée au moment de payer) et des instructions (affichées après la
  commande), **en français et en arabe**. L'ordre d'affichage se règle avec « Ordre ».
* **Montant min. / max.** : par exemple, le paiement à la livraison seulement jusqu'à 3 000 DH. Au-delà, le client ne
  le voit plus (et le serveur le refuse aussi).
* **Ajouter un moyen de paiement** : pour un mode hors ligne (Cash Plus, chèque, paiement en agence…). Un moyen déjà
  utilisé par une commande ne se supprime pas : il est désactivé. Au moins un moyen hors ligne reste toujours actif.
* Le RIB affiché pour le virement vient des **Paramètres → Entreprise**.

### Paiement par carte bancaire (CMI)
1. Signez le contrat e-commerce avec votre banque : elle vous donne l'**identifiant marchand (clientid)** et la
   **clé de magasin (store key)**, et vous demande l'**adresse de notification** affichée sur la page (…/webhooks/payments/cmi).
2. Dans « Carte bancaire (CMI) » : saisissez les deux identifiants, laissez **Mode test** coché, activez, enregistrez.
   La clé est chiffrée et n'est plus jamais affichée (laisser le champ vide la conserve).
3. Faites une commande de test avec les cartes de test fournies par le CMI. Quand tout fonctionne, décochez Mode test.

Pour le client : après « Commander », il arrive sur la page sécurisée du CMI (code 3-D Secure de sa banque). Ses
données de carte ne passent jamais par votre site. **La commande n'est marquée « payée » que lorsque le CMI envoie
sa confirmation signée** directement à votre serveur ; vous êtes prévenu par la cloche. Si le paiement échoue,
le client peut réessayer depuis son suivi de commande (« Payer par carte »).

PayPal n'est pas proposé : PayPal n'accepte pas le dirham marocain.

---

## 14. « Sur mon mur » (aperçu du tableau chez le client)

Sur chaque fiche produit, le bouton **Sur mon mur** ouvre un studio plein écran, à taille réelle :

* **Créatif** : salon, chambre, bureau, salle à manger ou entrée dessinés à l'échelle (canapé de 2,20 m…), couleur du
  mur (ou sa propre couleur), sol, lumière de jour ou de soirée.
* **Ma photo** : le client choisit une photo de son mur.
* **Caméra (pro)** : la caméra du téléphone filme le mur en direct avec le tableau, un indicateur de niveau aide à tenir
  le téléphone droit, puis « Capturer ».
* **Taille réelle** : sur une photo, le client indique la largeur de mur visible, ou mieux, **mesure un objet connu**
  (une feuille A4 collée au mur, une porte de 204 cm) en plaçant deux points : le tableau apparaît alors exactement
  à sa taille.
* Il change de taille directement dans le studio (la fiche produit suit), déplace le tableau du doigt, puis
  **télécharge l'image** ou la **partage** (WhatsApp…).

Les photos et la caméra restent sur l'appareil du client : rien n'est envoyé au site. La caméra demande une
connexion **https** (voir le guide d'installation).

---

## 15. Outils SEO

Menu **Marketing → Outils SEO** :

* **Général** : titre et description par défaut (avec l'aperçu Google et le compteur de caractères : vert = bonne
  longueur, rouge = trop long), codes de vérification **Google Search Console**, Bing, Yandex, Pinterest, domaine
  Facebook (collez seulement le code), compte X/Twitter, **entreprise locale** (type, horaires
  « Mo-Fr 09:00-19:00, Sa 10:00-18:00 », coordonnées GPS, gamme de prix — utilise l'adresse de l'entreprise),
  règles supplémentaires du **robots.txt**. Déclarez le plan du site (…/sitemap.xml) dans Search Console.
* **Pages** : titre et description de l'accueil, de la boutique, des collections, du configurateur, de la FAQ… en
  français et en arabe, avec aperçu Google. Le titre saisi est utilisé tel quel. « Ne pas indexer » retire la page de
  Google et du plan du site. Les produits, catégories et collections ont leurs propres champs SEO (onglet « Arabe & SEO »).
* **Redirections** : quand une adresse change (produit renommé, ancienne page), redirigez l'ancienne vers la nouvelle
  en **301** pour garder le référencement. Une page qui existe n'est jamais redirigée.
* **Erreurs 404** : les adresses demandées qui n'existent pas, les plus visitées en premier, avec leur provenance.
  « Rediriger » prépare la redirection en un clic.
* **Audit** : note SEO du catalogue et liste des corrections par produit / catégorie / collection (titre trop court ou
  trop long, méta-description manquante, version arabe manquante, images sans texte alternatif, titres en double…),
  avec un bouton « Modifier ».

---

## 16. Suivi & pixels publicitaires

Menu **Marketing → Suivi & pixels**. Collez seulement les identifiants (le format est vérifié) :

| Outil | Où trouver l'identifiant |
|---|---|
| Google Analytics 4 | Admin → Flux de données → ID de mesure `G-…` |
| Google Tag Manager | Conteneur `GTM-…` |
| Microsoft Clarity | Paramètres → ID du projet |
| Meta Pixel (Facebook / Instagram) | Gestionnaire d'événements → ID du pixel (chiffres) |
| TikTok Pixel | Ads Manager → Outils → Événements |
| Google Ads | ID `AW-…` + étiquette de la conversion « Achat » |
| Snap Pixel, Pinterest Tag | Leur gestionnaire d'événements |

* **Bandeau cookies** (activé par défaut, recommandé par la loi 09-08 / CNDP) : les outils de mesure attendent
  l'accord « Mesure d'audience », les pixels publicitaires l'accord « Publicité ». Le client peut changer d'avis via
  « Gérer les cookies » en bas de page. Sans aucun identifiant, rien n'est chargé et aucun bandeau n'apparaît.
* **Événements envoyés automatiquement** à chaque outil : vue d'un produit, ajout au panier, début de commande,
  **commande passée avec son montant** (une seule fois par commande), recherche, message de contact, création de
  compte, clic WhatsApp / téléphone. Vous pouvez donc créer vos audiences et mesurer vos campagnes sans réglage technique.
* **Meta Conversions API** : ajoutez le jeton d'accès (Gestionnaire d'événements → Paramètres) pour que chaque
  commande soit aussi envoyée depuis le serveur, même si le client utilise un bloqueur de publicité — uniquement s'il a
  accepté la publicité. Le bouton « Envoyer un événement de test » vérifie la connexion (avec un code de test).
* **Domaines supplémentaires** (avancé) : si vous ajoutez dans Google Tag Manager un autre outil (Hotjar…), indiquez
  ici son adresse https:// pour que la sécurité du site l'autorise.

---

## 17. Sauvegardes, conservation des données, clients

* **Sauvegardes** : sauvegarde automatique chaque nuit (avec la tâche cron) et bouton « Sauvegarder
  maintenant ». Téléchargez régulièrement une sauvegarde sur un support sûr. Restauration : phpMyAdmin → Importer.
  Les fichiers (images, factures PDF) se sauvegardent avec l'outil Sauvegarde de cPanel.
* **Conservation** (même page) : délais après lesquels sont supprimées les photos non commandées, les photos et
  fichiers d'impression des commandes terminées, l'ancien journal d'activité, le contenu des anciens e-mails et
  les paniers abandonnés. Commandes, factures et paiements ne sont jamais supprimés.
* Fiche client → **Exporter ses données** (demande d'accès) ou **Anonymiser** (demande d'effacement).

---

## 18. Rôles de l'équipe

| Rôle | Accès principal |
|---|---|
| Super Admin | Tout (1 à 3 personnes maximum) |
| Administrator | Tout sauf la gestion des rôles |
| Sales Manager | Commandes, clients, devis, paiements (lecture), codes promo, avis, contenu boutique, newsletter, outils SEO, suivi & pixels, zones de livraison, expéditions, rapports |
| Designer | Catalogue, visuels clients (validation), production (lecture) |
| Production Manager | Production, visuels, stock, achats, fournisseurs, expéditions |
| Accountant | Factures, paiements, dépenses, finances, rapports, achats |
| Customer Support | Clients et commandes (lecture), statuts, avis, expéditions |

Les rôles se modifient dans **Rôles & droits**. Désactivez le compte d'une personne qui quitte l'entreprise
(menu Équipe).

---

## 19. En cas de problème

* **Les e-mails ne partent pas** : **Journal des e-mails** (statut, erreur, bouton « Renvoyer ») et vérifiez le SMTP.
* **Une alerte « cron » dans le contrôle de sécurité** : la tâche planifiée ne tourne pas (voir le guide
  d'installation).
* **Une mise à jour est annoncée** sur le tableau de bord : Maintenance → Mettre à jour (faites d'abord une
  sauvegarde).
* **Qui a fait quoi ?** : **Journal d'activité** (connexions, changements de statut, factures, exports…).
