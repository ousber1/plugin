# Assistant design IA

Module qui relie la génération d'images et de textes par IA au flux réel de l'agence : brief client →
concepts → retouche → mise en page aux dimensions réelles → contrôle d'impression → validation client
(lien ou WhatsApp) → fichier de production joint à l'ordre de production. Il est intégré aux clients, ventes,
ordres de production, demandes de design, notifications, droits et sauvegardes existants : aucune application
séparée, aucun client ou commande en double.

Menu **Assistant design IA** : Tableau de bord IA, Générateur IA, Retouche d'image, Logo & identité, Studio
réseaux sociaux, Photo produit, Rédacteur IA, Éditeur de design, Projets design, Modèles, Validations client,
Usage & coûts IA, Fournisseurs IA. Bouton **Design IA** sur la fiche d'une vente, d'un ordre de production et
d'une demande de design.

Langues : **français et arabe** (droite → gauche), au choix de chaque utilisateur (bouton de langue en haut
des pages du module, enregistré sur son compte). Les messages d'erreur renvoyés par le serveur restent en
français, comme dans le reste de l'application.

**Aucun résultat simulé** : chaque génération appelle un fournisseur réellement configuré. Sans clé d'API, les
outils d'IA affichent « Fournisseur requis » ; l'éditeur, les retouches locales, les modèles, le contrôle
d'impression, les exports et la validation client fonctionnent sans IA.

---

## 1. Installation / mise à jour

1. **Sauvegarde d'abord** : *Administration › Sauvegardes › Créer une sauvegarde*, puis téléchargez-la.
2. Envoyez les fichiers du ZIP (dont le dossier `vendor/`) ; ne remplacez pas `config/`.
3. Ouvrez l'application : la migration `database/migrations/2026_12_16_012_ai_design.sql` s'applique
   automatiquement. Elle crée 9 tables, 4 fournisseurs (sans clé), 12 modèles avec des tarifs indicatifs,
   la séquence `AID`, 5 permissions, 10 paramètres et le type de notification « Validation client d'un design ».
4. *Assistant design IA › Fournisseurs IA* : collez vos clés d'API, cochez **Actif**, **Enregistrer**, puis
   **Tester la connexion** (voir § 2).
5. *Usage & coûts IA › Budgets & limites* : budget quotidien et mensuel (MAD), nombre de générations par
   employé et par jour, taux USD → MAD, marge, prix client, résolution minimale, filigrane des aperçus.
6. **Tâche planifiée** : le cron horaire existant (`cron.php`, voir `docs/INSTALLATION.md` § 7) exécute aussi
   « IA : tâches en attente » (générations dont le navigateur a été fermé) et « IA : fichiers temporaires ».

### Prérequis

| Élément | Détail |
|---|---|
| PHP | 8.2 à 8.4 (testé en 8.4) ; extensions `curl`, `sodium` (chiffrement des clés), `gd`, `fileinfo`, `mbstring`, `pdo_mysql` — présentes sur cPanel |
| `config/config.php` | `app.key` non vide (créé par l'installateur) : sert à chiffrer les clés d'API. **Ne la changez pas**, sinon les clés enregistrées devront être ressaisies |
| Réseau sortant | HTTPS vers `api.openai.com`, `api.anthropic.com`, `api.replicate.com` (+ `replicate.delivery`), `api.remove.bg` selon les fournisseurs utilisés |
| Bibliothèques PHP | SDK officiel Anthropic (`anthropic-ai/sdk` 1.20) et Guzzle, **déjà inclus** dans `vendor/` (aucun Composer sur l'hébergement) |
| Navigateur | Chrome, Edge ou Firefox récents ; chargés depuis `cdn.jsdelivr.net` : Fabric.js 5.3.0 (éditeur), imagetracerjs 1.2.6 (vectorisation), polices Google Fonts |
| Durée d'une génération | jusqu'à ~2 min : la tâche est exécutée en arrière-plan (`fastcgi_finish_request` si disponible) et suivie par le navigateur ; `max_execution_time` ≥ 120 s conseillé |

### Permissions (attribuées automatiquement, modifiables dans *Rôles*)

| Permission | Accordée à | Rôle |
|---|---|---|
| `ai.view` | rôles ayant `design.manage`, Administrateur | Voir le module, les projets, les modèles |
| `ai.generate` | idem | Créer / modifier, lancer des générations (consomme le budget) |
| `ai.approve` | idem | Envoyer au client, enregistrer sa réponse, déverrouiller, passer en production |
| `ai.override` | Administrateur | Passer en production **sans** validation client (motif obligatoire, tracé) |
| `ai.manage` | Administrateur | Fournisseurs, clés d'API, modèles, tarifs, budgets, usage & coûts |

---

## 2. Fournisseurs (capacités vérifiées)

Chaque opération n'est proposée que par les fournisseurs qui la prennent réellement en charge ; un fournisseur
peut être ajouté en écrivant un pilote (`app/Services/Ai/Drivers/`, interface `AiDriver`) et en l'inscrivant
dans `AiProviders::DRIVERS`.

| Fournisseur | Opérations | Modèles préréglés |
|---|---|---|
| **OpenAI** (Images API) | génération d'image, retouche avec masque, fond transparent, variantes | `gpt-image-2` (défaut), `gpt-image-1.5`, `gpt-image-1-mini` |
| **Anthropic** (Messages API, SDK officiel) | textes publicitaires, identité de marque (JSON structuré), prompts | `claude-opus-5-5` (défaut), `claude-sonnet-5-5`, `claude-haiku-5-5` |
| **Replicate** | agrandissement (Real-ESRGAN ×2/×4), détourage, restauration de photos (GFPGAN) | modèles publics, la dernière version publiée est utilisée |
| **remove.bg** | détourage (PNG transparent) | `removebg` |

- Les clés sont **chiffrées** (libsodium, clé dérivée de `app.key`), jamais renvoyées au navigateur ni écrites
  dans les journaux ; seule une indication (`…3456`) est affichée.
- *Tester la connexion* vérifie la clé et mesure la latence ; l'état (Connecté / Erreur), la dernière erreur et
  le nombre d'appels et d'échecs sur 24 h sont affichés (surveillance de disponibilité).
- Les **tarifs** des modèles sont indicatifs : vérifiez-les sur le site du fournisseur et modifiez-les dans le
  tableau des modèles. Le coût **réel** est enregistré quand l'API renvoie l'usage (jetons Anthropic, durée
  Replicate) ; sinon l'estimation est utilisée et signalée comme telle.
- Le champ « Adresse de l'API » permet un proxy d'entreprise (HTTPS obligatoire).

## 3. Utilisation

| Outil | Ce qu'il fait réellement |
|---|---|
| **Générateur IA** | brief (catégorie, description, 12 styles, palette, format en mm ou px, langue, public, marque, instructions), prompt construit et **modifiable**, 1 à 4 concepts, variantes, régénération, favoris, comparaison côte à côte ; avec une image de référence ou un logo, l'outil passe en retouche d'image |
| **Retouche d'image** | détourer, changer le fond, effacer un objet (masque peint), agrandir le cadre, améliorer, augmenter la résolution, restaurer, isoler, corriger les couleurs, variantes ; retouches **locales sans IA** (luminosité, contraste, saturation, chaleur, agrandissement ×2, retrait d'un fond uni) ; comparateur avant / après |
| **Logo & identité** | noms, palette, typographies, accroches, concept, pistes de logo ; concepts de logo générés ; **vectorisation automatique** en SVG ; déclinaisons carte de visite, papier à en-tête, visuel réseaux sociaux (mises en page modifiables) et maquettes packaging / enseigne / présentation (images IA) |
| **Studio réseaux sociaux** | formats Instagram (1080×1080, 1080×1350, 1080×1920), Facebook, bannières, libre ; textes et fonds générés en parallèle ; titre, texte, appel à l'action, logo et coordonnées en **calques modifiables** (français ou arabe) ; légende à copier ; ouverture dans l'éditeur |
| **Photo produit** | détourage (IA, fond uni local ou PNG déjà détouré), 10 scènes + scène libre, 5 éclairages ; le produit est **collé tel quel** sur le fond généré (ses pixels, logos et étiquettes ne sont pas modifiés) ; fusion IA optionnelle, signalée « à vérifier » |
| **Rédacteur IA** | 11 types (titres, descriptions, légendes, slogans, CTA, brochure, flyer, packaging, script vidéo, voix off en darija, marketing), français / arabe / darija / anglais, ton, public, plateforme, longueur, variantes |
| **Éditeur de design** | Fabric.js à l'échelle physique (mm ou px), fond perdu et zone de sécurité, textes (24 polices latines et arabes, RTL), formes, images, calques (ordre, masquer, verrouiller), alignement, rotation, opacité, annuler / rétablir, enregistrement automatique avec contrôle de version, duplication, modèle |
| **Modèles** | recherche, catégories, dimensions, favoris, modèles d'entreprise, duplication, renommage ; images intégrées au modèle |
| **Validations client** | suivi des versions envoyées et des réponses |

### Règles de sécurité des fichiers
- **Jamais d'écrasement** : chaque retouche crée un nouveau fichier lié à son original ; « Définir comme
  principal » change seulement le fichier de référence (avec confirmation), l'original reste disponible.
- Envois contrôlés côté serveur (type réel, taille, SVG sans script ni lien externe), stockés hors du web
  (`storage/uploads/ai/`), servis uniquement aux utilisateurs autorisés avec `nosniff` et une politique de
  sécurité stricte.

## 4. Préparation à l'impression

- Le **contrôle d'impression** (bouton *Vérifier* dans l'éditeur, et sur chaque fichier du projet) affiche
  **PRÊT / ATTENTION / ERREUR** : résolution effective de chaque image au format fini (fond perdu compris)
  comparée au DPI demandé et au minimum, proportions, textes hors zone de sécurité, éléments hors page ou sans
  fond perdu, polices non chargées, textes < 6 pt, profil couleur et transparence.
- **Couleurs** : les fichiers produits sont en **RVB**. Aucune conversion CMJN n'est faite ni annoncée : quand le
  projet attend du CMJN, un avertissement le rappelle ; la séparation est faite par le RIP de l'imprimante ou
  en PAO avec le profil de l'imprimeur.
- **Exports** (dimensions mesurées, voir § 7) : PDF (page = format + fond perdu, `TrimBox` / `BleedBox`, traits
  de coupe optionnels sur une marge de 12 mm), PNG (densité inscrite, transparence possible), TIFF, JPG
  (densité JFIF), SVG en mm ; sélection seule possible. Le PDF contient la page rendue en image haute
  définition (les textes y sont pixellisés à la résolution choisie).
- **Vectorisation** : le tracé automatique d'un logo est une base de travail, étiquetée « à redessiner » ; une
  image IA n'est jamais présentée comme un logo vectoriel modifiable.

## 5. Validation client et production

1. Dans l'éditeur, **Nouvelle version** : la mise en page est enregistrée et figée avec un aperçu réduit
   (1 600 px) **filigrané**.
2. Sur la page du projet, **Envoyer par WhatsApp** (numéro converti au format international, message
   modifiable) ou **Copier le lien**. Le lien (jeton de 160 bits, expiration selon *Paramètres › partage*)
   n'expose que l'aperçu, jamais les fichiers de travail ni le fichier de production.
3. Le client **approuve** (nom + case « Bon à tirer » obligatoires) ou **demande des modifications** (commentaire
   obligatoire). Une réponse reçue par téléphone peut être saisie par l'équipe. Consultations, réponses, nom,
   date et adresse IP sont historisés ; une notification est envoyée.
4. L'accord **verrouille** la version approuvée (plus de modification, d'envoi ni de nouvelle version) ;
   le déverrouillage exige un motif et est tracé.
5. **Envoyer en production** : le PDF d'impression (fond perdu) est joint à l'ordre de production ou à la
   demande de design liée. Refusé tant que le client n'a pas approuvé, sauf permission `ai.override` avec motif
   (mention « SANS validation client » sur le fichier et dans le journal).

Les demandes de design liées suivent automatiquement : *Envoyé pour validation*, *Validé*, *Révision*.

## 6. Usage, coûts et limites

- Chaque appel est journalisé : fournisseur, modèle, opération, images, taille, jetons, durée, coût estimé et
  réel, employé, client, projet, succès / erreur. *Usage & coûts IA* : totaux du jour et du mois, onglets par
  fournisseur, opération, employé, client, projet, jour ; export CSV.
- **Budgets** quotidien et mensuel et **nombre de générations par employé et par jour** : vérifiés **avant**
  l'appel au fournisseur (tâches en cours comprises) ; au-delà, la demande est refusée sans coût.
- Coût d'un projet et **prix client conseillé** (coût × (1 + marge), ou prix fixe par image) sur la page du projet.
- Tâches asynchrones : une tâche terminée n'est jamais relancée (pas de double facturation) ; une tâche bloquée
  plus de 15 min est marquée en échec par la tâche planifiée.
- Nettoyage : masques temporaires après 1 jour, fichiers des projets supprimés après la durée de conservation.

## 7. Tests et mesures

- `php tests/run.php --filter=AiDesign` : 13 tests (10 d'intégration, 3 HTTP) contre une **doublure** des quatre
  API (`tests/lib/ai_stub.php`, lancée automatiquement) qui reproduit leurs formats documentés et refuse les
  requêtes mal formées. Couvre : chiffrement et non-divulgation des clés, test de connexion, capacités par
  fournisseur, génération (2 images, taille respectée, coût 0,08 USD → 0,80 MAD), retouche / détourage /
  agrandissement sans toucher l'original, textes FR et AR structurés, coût réel sur les jetons, refus du
  modèle signalé, budgets et limites, résolution effective (300 dpi PRÊT, 139 dpi ERREUR), verrou de version,
  validation client complète par la page publique, production refusée puis acceptée, lien ordre de production
  (14,8 × 21 cm → 148 × 210 mm), modèles, duplication, remise à zéro, dictionnaires FR / AR, droits par rôle,
  CSRF, faux fichiers et SVG actifs refusés.
- Exports d'une carte de visite 85 × 55 mm + 3 mm, mesurés : PDF `MediaBox` 257,95 × 172,91 pt (91 × 61 mm),
  `TrimBox` 85 × 55 mm ; avec traits de coupe 115 × 85 mm et boîtes inchangées ; PNG 1075 × 720 px à
  11 811 px/m (300 dpi) = 91,0 × 61,0 mm ; JPG sans fond perdu 1004 × 650 px à 300 dpi = 85,0 × 55,0 mm ;
  TIFF 537 × 360 px à 150 dpi ; SVG `width="91mm" height="61mm"`.
- **Non testé avec les vrais services** : aucune clé réelle n'était disponible pendant le développement. Faites
  un essai de chaque fournisseur après avoir saisi vos clés (*Tester la connexion*, puis une génération).

## 8. Données

| Table | Contenu |
|---|---|
| `ai_providers` | fournisseur, clé chiffrée + indice, adresse, actif, état, latence, dernière erreur |
| `ai_models` | modèle par opération, tarif (par appel / image / million de jetons / seconde), options, défaut |
| `ai_design_projects` | projet AID-, type, catégorie, client, vente, ordre de production, demande de design, format, DPI, fond perdu, zone de sécurité, mode couleur, brief, scène de l'éditeur + version, fichier principal, statut, verrou, version approuvée, lien de partage, fichier de production |
| `ai_generation_jobs` | tâche asynchrone, opération, prompt, paramètres, statut, résultat, erreur, coût estimé |
| `ai_design_assets` | fichiers (envoi, référence, logo, généré, retouché, rendu, export, vecteur), parent, pixels, transparence, profil ICC, favori |
| `ai_design_versions` | versions numérotées : aperçu, scène figée, note, statut, décision, commentaire du client |
| `ai_design_approvals` | historique : envoi, consultation, accord, modifications, verrou, déverrouillage, production (canal, nom, IP) |
| `ai_design_templates` | modèles (catégorie, format, scène autonome, vignette, mots-clés, favori, entreprise, utilisations) |
| `ai_usage_logs` | journal d'usage et de coûts |

« Remise à zéro › Assistant design IA » vide projets, fichiers, versions, validations, tâches, journal et
modèles de mise en page (fournisseurs, clés et modèles d'IA conservés).

## 9. Retour arrière (rollback)

1. Restaurez la sauvegarde faite avant la mise à jour, ou
2. sans perdre les autres données : remettez les fichiers de la version précédente, puis exécutez :

```sql
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS ai_usage_logs, ai_design_approvals, ai_design_versions, ai_generation_jobs, ai_design_templates,
  ai_design_assets, ai_design_projects, ai_models, ai_providers;
SET FOREIGN_KEY_CHECKS = 1;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code LIKE 'ai.%');
DELETE FROM user_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code LIKE 'ai.%');
DELETE FROM permissions WHERE code LIKE 'ai.%';
DELETE FROM settings WHERE setting_key LIKE 'ai\_%';
DELETE FROM notification_settings WHERE type = 'design_feedback';
DELETE FROM document_sequences WHERE doc_type = 'ai_design_project';
DELETE FROM schema_migrations WHERE version = '2026_12_16_012_ai_design';
```

Supprimez ensuite le dossier `storage/uploads/ai/`.
