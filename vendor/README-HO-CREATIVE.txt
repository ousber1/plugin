Bibliothèques tierces embarquées (aucune installation Composer nécessaire sur l'hébergement).
Installées avec : composer require dompdf/dompdf:^3.1 chillerlan/php-qrcode:^5.0
puis allégées (tests, documentation et historique git retirés). Licences d'origine conservées
dans chaque dossier :
  - dompdf/dompdf, dompdf/php-font-lib ............ LGPL-2.1
  - dompdf/php-svg-lib ............................. LGPL-3.0
  - masterminds/html5, sabberworm/php-css-parser ... MIT
  - chillerlan/php-qrcode .......................... MIT / Apache-2.0
  - chillerlan/php-settings-container .............. MIT
Assistant design IA (ajouté) : composer require anthropic-ai/sdk:^1.20
  - anthropic-ai/sdk ............................... MIT
  - guzzlehttp/guzzle, guzzlehttp/psr7, promises .... MIT
  - php-http/discovery, psr/*, ralouphie/getallheaders, symfony/deprecation-contracts,
    open-telemetry/api|context, standard-webhooks ... MIT / Apache-2.0
  Bibliothèques navigateur chargées depuis cdn.jsdelivr.net : fabric@5.3.0 (MIT),
  imagetracerjs@1.2.6 (domaine public), pdfjs-dist, utif, pako (déjà utilisées).
Le dossier est protégé par .htaccess (aucun accès web).
