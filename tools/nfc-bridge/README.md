# HO CREATIVE — pont NFC local

Le serveur du POS (hébergement mutualisé) ne peut pas accéder à un lecteur USB. Ce petit programme Python tourne sur le
poste de l'atelier, parle au lecteur NFC (PC/SC) et exécute les opérations demandées par la **Station de programmation**
(Cartes NFC → Station de programmation).

```
POS (HTTPS)  ⇄  bridge.py (poste atelier)  ⇄  lecteur PC/SC USB  ⇄  puce NTAG213/215/216
```

## Ce que fait le pont — et ce qu'il ne fait jamais

* Lit l'UID, la réponse GET_VERSION (si le lecteur la transmet), la page 2 (verrous) et la page 3 (CC).
* Écrit l'enregistrement NDEF URI (URL du profil hébergé) à partir de la page 4, puis **relit** la mémoire.
* Envoie au serveur les **octets bruts** relus : le serveur refait la détection du modèle, le contrôle des verrous et
  le décodage NDEF, et compare l'URL octet par octet. Une carte n'est « vérifiée » que si cette relecture correspond.
* **Ne verrouille jamais une puce** (ni verrous statiques, ni dynamiques, ni écriture du CC qui est OTP). Une puce
  dont le CC n'est pas formaté NDEF est refusée plutôt que modifiée.
* N'écrit aucune donnée personnelle sur la puce : seulement l'URL `https://card.hocreative.shop/p/<identifiant>`.

## Installation (Windows, macOS, Linux)

1. Python 3.9 ou plus récent.
2. Pilote du lecteur :
   * ACR122U / ACR1252U : pilote ACS (Windows / macOS) ; sous Linux `sudo apt install pcscd libacsccid1` puis
     `sudo systemctl enable --now pcscd`.
3. `pip install pyscard`
4. `python bridge.py --list-readers` doit afficher le lecteur.
5. Dans le POS : **Cartes NFC → Matériel → Nouveau poste**. Copiez l'identifiant et la clé (affichée **une seule fois**)
   dans `bridge.ini` (modèle : `bridge.ini.example`). Protégez ce fichier : il donne accès à la station.
6. `python bridge.py --config bridge.ini` puis lancez une tâche depuis la Station de programmation.

## Sécurité

* Chaque requête est signée : `HMAC-SHA256(clé, "v1\nPOST\n/api/nfc/bridge/<action>\n<horodatage>\n<nonce>\n<sha256(corps)>")`,
  en-têtes `X-NFC-Key`, `X-NFC-Time`, `X-NFC-Nonce`, `X-NFC-Signature`. Le serveur refuse les signatures fausses,
  les horloges décalées (fenêtre réglable, 300 s par défaut) et tout nonce déjà vu (anti-rejeu).
* HTTPS obligatoire (http:// seulement pour un serveur sur le poste lui-même).
* Un poste peut être désactivé ou recevoir une nouvelle clé à tout moment depuis le POS.

## Mode démonstration

`python bridge.py --config bridge.ini --demo` simule une puce NTAG213 en mémoire (aucun matériel). Il exige un poste
déclaré « DÉMO » dans le POS **et** le mode démo activé dans les paramètres NFC. Les cartes ainsi traitées sont
marquées DÉMO : elles ne touchent pas au stock et ne peuvent jamais passer le contrôle qualité ni être livrées.
`--demo-fail-first` corrompt la première écriture pour montrer que la relecture du serveur détecte l'erreur.

## Lecteurs

Le pilote `PcscReader` utilise les commandes de type ACR122U : `FF CA` (UID), `FF B0` (lecture 16 octets),
`FF D6` (écriture 4 octets), `FF 00 00 00 03 D4 42 60` (GET_VERSION via InCommunicateThru). D'autres lecteurs PC/SC
qui acceptent `FF B0` / `FF D6` pour les Type 2 fonctionnent en général ; si GET_VERSION n'est pas transmis, le modèle
est déterminé par le CC. **Statut : code écrit d'après la documentation des lecteurs, non encore essayé sur un lecteur
réel dans cet environnement** — faire l'essai de réception décrit dans `docs/NFC_CARDS.md` avant la production.

## Tests (sans matériel)

```
python -m unittest discover -s tools/nfc-bridge/tests -v
```
