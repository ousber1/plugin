<?php

return [
    'intro' => 'Messages WhatsApp prêts à envoyer à chaque étape de la commande. Un clic ouvre WhatsApp avec le message rempli (nom, numéro de commande, suivi…) : vous n’avez plus qu’à appuyer sur « Envoyer ». Aucun abonnement payant n’est nécessaire.',
    'due' => ':n message(s) à envoyer',
    'none' => 'Aucun message à envoyer pour le moment.',
    'open' => 'Ouvrir WhatsApp',
    'message' => 'Message',
    'free_text' => 'Message libre',
    'no_phone' => 'Pas de numéro de téléphone',
    'templates' => 'Modèles de messages',
    'placeholders' => 'Variables disponibles :',
    'review_days' => 'Demander un avis X jours après la livraison',
    'step_confirm' => 'Confirmation de commande',
    'step_production' => 'En fabrication',
    'step_shipped' => 'Expédiée',
    'step_delivered' => 'Livrée',
    'step_review' => 'Demande d’avis',
    'tpl_confirm' => "Bonjour {name}, merci pour votre commande {order} chez {shop} ({total}). Pouvez-vous nous confirmer l’adresse de livraison : {address}, {city} ? Merci !",
    'tpl_production' => "Bonjour {name}, bonne nouvelle : votre commande {order} est en cours de fabrication dans notre atelier. Nous vous prévenons dès son expédition.",
    'tpl_shipped' => "Bonjour {name}, votre commande {order} est expédiée avec {carrier}. Numéro de suivi : {tracking}. Suivez-la ici : {link}",
    'tpl_delivered' => "Bonjour {name}, votre commande {order} a bien été livrée. Nous espérons qu’elle vous plaît ! Pour toute question, nous sommes là.",
    'tpl_review' => "Bonjour {name}, votre avis compte beaucoup pour {shop}. Pouvez-vous noter votre commande {order} en une minute ? {link} Merci !",
];
