<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Définition déclarative des onglets de paramètres.
 * Chaque champ : [libellé, type, options/aide]. Le contrôleur génère le
 * formulaire, valide et enregistre à partir de cette seule définition.
 *
 * Types : text, textarea, email, url, phone, int, decimal, bool, select, color, password, image
 */
final class SettingsSchema
{
    public static function tabs(): array
    {
        return [
            'business' => ['Entreprise', 'bi-building'],
            'currency' => ['Devise & TVA', 'bi-cash-coin'],
            'documents' => ['Documents', 'bi-file-earmark-text'],
            'templates' => ['Modèles de documents', 'bi-file-earmark-richtext'],
            'numbering' => ['Numérotation', 'bi-123'],
            'pos' => ['Point de vente', 'bi-cart3'],
            'stamps' => ['Cachets', 'bi-patch-check'],
            'stock' => ['Stock & production', 'bi-box-seam'],
            'nesting' => ['Auto nesting', 'bi-grid-1x2'],
            'imposition' => ['Smart imposition', 'bi-grid-3x3-gap'],
            'pdf' => ['Impression & PDF', 'bi-printer'],
            'appearance' => ['Apparence', 'bi-palette'],
            'notifications' => ['Notifications', 'bi-bell'],
            'mail' => ['E-mail', 'bi-envelope'],
            'security' => ['Sécurité', 'bi-shield-lock'],
            'backup' => ['Sauvegardes & tâches', 'bi-cloud-arrow-up'],
            'advanced' => ['Avancé', 'bi-sliders'],
        ];
    }

    /** Champs par onglet. La clé du groupe en base est indiquée par 'group'. */
    public static function fields(string $tab): array
    {
        return match ($tab) {
            'business' => [
                'business_logo'     => ['Logo', 'image', ['help' => 'PNG, JPG ou WEBP, 2 Mo max. Fond transparent recommandé.', 'group' => 'business']],
                'business_name'     => ['Raison sociale', 'text', ['required' => true, 'max' => 150, 'group' => 'business']],
                'business_name_ar'  => ['Raison sociale (arabe)', 'text', ['max' => 150, 'group' => 'business', 'col' => 6]],
                'business_activity' => ['Activité', 'text', ['max' => 190, 'group' => 'business']],
                'business_activity_ar' => ['Activité (arabe)', 'text', ['max' => 190, 'group' => 'business', 'col' => 6]],
                'business_slogan'   => ['Slogan', 'text', ['max' => 190, 'group' => 'business', 'col' => 6]],
                'brand_color_primary'   => ['Couleur principale de la marque', 'color', ['group' => 'business', 'col' => 3]],
                'brand_color_secondary' => ['Couleur secondaire de la marque', 'color', ['group' => 'business', 'col' => 3]],
                'business_address'  => ['Adresse', 'text', ['max' => 255, 'group' => 'business', 'col' => 8]],
                'business_city'     => ['Ville', 'text', ['max' => 100, 'group' => 'business', 'col' => 4]],
                'business_country'  => ['Pays', 'text', ['max' => 60, 'group' => 'business', 'col' => 4]],
                'business_address_ar' => ['Adresse (arabe)', 'text', ['max' => 255, 'group' => 'business', 'col' => 8]],
                'business_phone'    => ['Téléphone', 'phone', ['group' => 'business', 'col' => 4]],
                'business_phone2'   => ['Téléphone 2', 'phone', ['group' => 'business', 'col' => 4]],
                'business_whatsapp' => ['WhatsApp', 'phone', ['group' => 'business', 'col' => 4]],
                'business_email'    => ['E-mail', 'email', ['group' => 'business']],
                'business_website'  => ['Site web', 'url', ['group' => 'business']],
                'business_ice'      => ['ICE', 'text', ['pattern' => '/^\d{15}$/', 'pattern_msg' => 'L\'ICE doit contenir exactement 15 chiffres.', 'group' => 'business', 'col' => 4]],
                'business_if'       => ['Identifiant fiscal (IF)', 'text', ['max' => 20, 'group' => 'business', 'col' => 4]],
                'business_rc'       => ['Registre de commerce (RC)', 'text', ['max' => 30, 'group' => 'business', 'col' => 4]],
                'business_patente'  => ['Patente / Taxe professionnelle', 'text', ['max' => 30, 'group' => 'business', 'col' => 4]],
                'business_cnss'     => ['CNSS', 'text', ['max' => 30, 'group' => 'business', 'col' => 4]],
                'business_capital'  => ['Capital social', 'text', ['max' => 50, 'group' => 'business', 'col' => 4]],
                'bank_name'         => ['Banque', 'text', ['max' => 100, 'group' => 'business', 'col' => 4]],
                'bank_rib'          => ['RIB', 'text', ['pattern' => '/^[0-9 ]{24,30}$/', 'pattern_msg' => 'Le RIB doit comporter 24 chiffres.', 'group' => 'business', 'col' => 5]],
                'bank_swift'        => ['Code SWIFT', 'text', ['max' => 15, 'group' => 'business', 'col' => 3]],
            ],
            'currency' => [
                'currency_code'       => ['Code devise', 'text', ['required' => true, 'pattern' => '/^[A-Z]{3}$/', 'pattern_msg' => 'Code devise : 3 lettres majuscules.', 'group' => 'currency', 'col' => 3]],
                'currency_symbol'     => ['Symbole', 'text', ['required' => true, 'max' => 5, 'group' => 'currency', 'col' => 3]],
                'currency_position'   => ['Position du symbole', 'select', ['options' => ['after' => 'Après le montant', 'before' => 'Avant le montant'], 'group' => 'currency', 'col' => 3]],
                'currency_decimals'   => ['Décimales', 'select', ['options' => ['0' => '0', '2' => '2', '3' => '3'], 'group' => 'currency', 'col' => 3]],
                'decimal_separator'   => ['Séparateur décimal', 'select', ['options' => [',' => 'Virgule (1 250,50)', '.' => 'Point (1 250.50)'], 'group' => 'currency', 'col' => 6]],
                'thousands_separator' => ['Séparateur de milliers', 'select', ['options' => [' ' => 'Espace (1 250)', '.' => 'Point (1.250)', ',' => 'Virgule (1,250)', '' => 'Aucun (1250)'], 'group' => 'currency', 'col' => 6]],
                'tax_enabled'         => ['Entreprise assujettie à la TVA', 'bool', ['group' => 'tax']],
                'prices_include_tax'  => ['Les prix du catalogue sont saisis TTC', 'bool', ['group' => 'tax']],
            ],
            'documents' => [
                'quotation_validity_days'  => ['Validité des devis (jours)', 'int', ['min' => 0, 'max' => 365, 'group' => 'documents', 'col' => 4]],
                'invoice_due_days'         => ['Échéance des factures (jours)', 'int', ['min' => 0, 'max' => 365, 'group' => 'documents', 'col' => 4]],
                'default_discount_percent' => ['Remise par défaut (%)', 'decimal', ['min' => 0, 'max' => 100, 'group' => 'documents', 'col' => 4]],
                'default_payment_terms'    => ['Conditions de paiement par défaut', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'quotation_footer'         => ['Mentions en pied de devis', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'order_slip_days'          => ['Bon de retrait : délai de retrait proposé (jours ouvrés)', 'int', ['min' => 0, 'max' => 90, 'group' => 'documents', 'col' => 6]],
                'order_slip_terms'         => ['Bon de retrait / reçu d\'acompte : conditions imprimées', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'delivery_terms'           => ['Bon de livraison : conditions imprimées', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'invoice_footer'           => ['Mentions en pied de facture', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'amount_in_words'          => ['Afficher le montant en lettres sur les factures', 'bool', ['group' => 'documents']],
                'default_deposit_percent'  => ['Acompte proposé par défaut (%)', 'int', ['min' => 1, 'max' => 99, 'group' => 'documents', 'col' => 4]],
                'share_link_days'          => ['Validité des liens de consultation (jours)', 'int', ['min' => 1, 'max' => 3650, 'group' => 'documents', 'col' => 4, 'help' => 'Liens envoyés par WhatsApp / e-mail et QR codes.']],
                'quotation_intro'          => ['Texte d\'introduction des devis', 'textarea', ['max' => 1000, 'group' => 'documents']],
                'email_signature'          => ['Signature des e-mails et messages', 'textarea', ['max' => 500, 'group' => 'documents']],
            ],
            'pos' => [
                'require_cash_session'   => ['Exiger une caisse ouverte pour vendre', 'bool', ['group' => 'pos']],
                'auto_print_receipt'     => ['Imprimer le ticket automatiquement après la vente', 'bool', ['group' => 'pos']],
                'allow_negative_stock'   => ['Autoriser la vente avec un stock insuffisant', 'bool', ['group' => 'pos']],
                'receipt_width'          => ['Largeur du ticket', 'select', ['options' => ['58' => '58 mm', '80' => '80 mm'], 'group' => 'pos', 'col' => 6]],
                'max_discount_percent'   => ['Remise maximale sans autorisation (%)', 'decimal', ['min' => 0, 'max' => 100, 'group' => 'pos', 'col' => 6]],
                'receipt_header'         => ['En-tête du ticket', 'textarea', ['max' => 500, 'group' => 'pos']],
                'receipt_footer'         => ['Pied du ticket', 'textarea', ['max' => 500, 'group' => 'pos']],
                'pos_quick_discounts'    => ['Boutons de remise rapide (%, séparés par des virgules)', 'text', ['max' => 60, 'group' => 'pos', 'col' => 6]],
                'pos_sound'              => ['Bip sonore à l\'ajout d\'un article', 'bool', ['group' => 'pos', 'col' => 6]],
                'drawer_mode'            => ['Ouverture du tiroir-caisse', 'select', ['options' => ['serial' => 'Imprimante ticket USB / série (Chrome, Edge)', 'usb' => 'Imprimante ticket USB directe (WebUSB)', 'print' => 'Via le pilote d\'impression (impression d\'un ticket vide)', 'none' => 'Désactivée'], 'group' => 'drawer', 'col' => 6, 'help' => 'Le tiroir est branché sur la prise RJ11 « DK » de l\'imprimante ticket.']],
                'drawer_pin'             => ['Broche du tiroir', 'select', ['options' => ['0' => 'Broche 2 (standard)', '1' => 'Broche 5 (second tiroir)'], 'group' => 'drawer', 'col' => 3]],
                'drawer_baud'            => ['Vitesse (bauds)', 'select', ['options' => ['9600' => '9600', '19200' => '19200', '38400' => '38400', '57600' => '57600', '115200' => '115200'], 'group' => 'drawer', 'col' => 3]],
                'drawer_auto_cash'       => ['Ouvrir le tiroir automatiquement après une vente en espèces', 'bool', ['group' => 'drawer']],
                'loyalty_enabled'        => ['Programme de fidélité actif', 'bool', ['group' => 'loyalty']],
                'points_per_amount'      => ['Points gagnés par tranche de 100 DH', 'decimal', ['min' => 0, 'max' => 1000, 'group' => 'loyalty', 'col' => 6]],
            ],
            'imposition' => [
                'imposition_default_dpi'   => ['Résolution d\'export par défaut (dpi)', 'int', ['min' => 72, 'max' => 1200, 'group' => 'imposition', 'col' => 3, 'help' => '300 dpi pour l\'impression offset / numérique.']],
                'imposition_min_dpi'       => ['Alerte résolution faible sous (dpi)', 'int', ['min' => 36, 'max' => 600, 'group' => 'imposition', 'col' => 3, 'help' => 'Un visuel sous ce seuil à son format fini est signalé.']],
                'imposition_max_upload_mb' => ['Taille max d\'un fichier (Mo)', 'int', ['min' => 1, 'max' => 512, 'group' => 'imposition', 'col' => 3, 'help' => 'Limitée aussi par upload_max_filesize / post_max_size de PHP.']],
                'imposition_time_budget'   => ['Durée du mode « utilisation maximale » (s)', 'int', ['min' => 1, 'max' => 30, 'group' => 'imposition', 'col' => 3]],
            ],
            'nesting' => [
                'nesting_default_dpi'   => ['Résolution d\'export par défaut (dpi)', 'int', ['min' => 72, 'max' => 1200, 'group' => 'nesting', 'col' => 4, 'help' => '300 dpi convient au DTF et au vinyle imprimé.']],
                'nesting_min_dpi'       => ['Alerte résolution faible sous (dpi)', 'int', ['min' => 36, 'max' => 600, 'group' => 'nesting', 'col' => 4, 'help' => 'Un visuel agrandi au-delà de ce seuil est signalé en rouge.']],
                'nesting_max_upload_mb' => ['Taille max d\'un fichier (Mo)', 'int', ['min' => 1, 'max' => 512, 'group' => 'nesting', 'col' => 4, 'help' => 'Limitée aussi par upload_max_filesize / post_max_size de PHP.']],
                'nesting_time_budget'   => ['Durée de l\'optimisation maximale (s)', 'int', ['min' => 1, 'max' => 30, 'group' => 'nesting', 'col' => 4]],
                'nesting_spot_kiss'     => ['Ton direct découpe mi-chair', 'text', ['max' => 60, 'group' => 'nesting', 'col' => 4, 'help' => 'Nom reconnu par votre RIP / traceur (ex. CutContour).']],
                'nesting_spot_die'      => ['Ton direct découpe pleine chair', 'text', ['max' => 60, 'group' => 'nesting', 'col' => 4, 'help' => 'Ex. Thru-cut, PerfCutContour.']],
            ],
            'stock' => [
                'auto_deduct_sales'       => ['Déduire automatiquement le stock lors des ventes', 'bool', ['group' => 'stock']],
                'auto_deduct_production'  => ['Déduire les matières lors de la production', 'bool', ['group' => 'stock']],
                'low_stock_alerts'        => ['Alertes de stock faible', 'bool', ['group' => 'stock']],
                'valuation_method'        => ['Valorisation du stock', 'select', ['options' => ['weighted_average' => 'Coût moyen pondéré (CMUP)', 'last_cost' => 'Dernier prix d\'achat'], 'group' => 'stock', 'col' => 6]],
                'default_deadline_days'   => ['Délai de production par défaut (jours)', 'int', ['min' => 0, 'max' => 90, 'group' => 'production', 'col' => 6]],
                'auto_create_from_sale'   => ['Créer un ordre de production pour chaque vente d\'impression', 'bool', ['group' => 'production']],
            ],
            'pdf' => [
                'paper_size'      => ['Format papier', 'select', ['options' => ['A4' => 'A4', 'A5' => 'A5', 'Letter' => 'Letter'], 'group' => 'pdf', 'col' => 6]],
                'show_qr_code'    => ['QR code de vérification sur les documents', 'bool', ['group' => 'pdf']],
                'show_signature'  => ['Zone de signature', 'bool', ['group' => 'pdf']],
                'show_stamp'      => ['Zone de cachet', 'bool', ['group' => 'pdf']],
                'stamp_image'     => ['Image du cachet', 'image', ['help' => 'PNG transparent recommandé.', 'group' => 'pdf']],
                'signature_image' => ['Image de la signature', 'image', ['help' => 'PNG transparent recommandé.', 'group' => 'pdf']],
            ],
            'appearance' => [
                'default_theme'  => ['Thème par défaut', 'select', ['options' => ['auto' => 'Automatique (système)', 'light' => 'Clair', 'dark' => 'Sombre'], 'group' => 'appearance', 'col' => 6]],
                'accent_color'   => ['Couleur d\'accent', 'color', ['group' => 'appearance', 'col' => 6]],
                'items_per_page' => ['Lignes par page dans les listes', 'select', ['options' => ['10' => '10', '25' => '25', '50' => '50', '100' => '100'], 'group' => 'appearance', 'col' => 6]],
                'date_format'    => ['Format de date', 'select', ['options' => ['d/m/Y' => '31/12/2026', 'd-m-Y' => '31-12-2026', 'Y-m-d' => '2026-12-31'], 'group' => 'system', 'col' => 6]],
            ],
            'mail' => [
                'mail_from_name'    => ['Nom de l\'expéditeur', 'text', ['max' => 100, 'group' => 'mail', 'col' => 6]],
                'mail_from_address' => ['Adresse de l\'expéditeur', 'email', ['group' => 'mail', 'col' => 6]],
                'smtp_host'         => ['Serveur SMTP', 'text', ['max' => 190, 'help' => 'Laisser vide pour utiliser la fonction mail() du serveur.', 'group' => 'mail', 'col' => 6]],
                'smtp_port'         => ['Port', 'int', ['min' => 1, 'max' => 65535, 'group' => 'mail', 'col' => 3]],
                'smtp_encryption'   => ['Chiffrement', 'select', ['options' => ['tls' => 'STARTTLS', 'ssl' => 'SSL', 'none' => 'Aucun'], 'group' => 'mail', 'col' => 3]],
                'smtp_username'     => ['Utilisateur SMTP', 'text', ['max' => 190, 'group' => 'mail', 'col' => 6]],
                'smtp_password'     => ['Mot de passe SMTP', 'password', ['help' => 'Laisser vide pour conserver le mot de passe actuel.', 'group' => 'mail', 'col' => 6]],
            ],
            'security' => [
                'session_lifetime_minutes' => ['Déconnexion après inactivité (minutes)', 'int', ['min' => 5, 'max' => 1440, 'group' => 'security', 'col' => 6]],
                'password_min_length'      => ['Longueur minimale des mots de passe', 'int', ['min' => 8, 'max' => 64, 'group' => 'security', 'col' => 6]],
                'max_login_attempts'       => ['Tentatives de connexion avant verrouillage', 'int', ['min' => 3, 'max' => 20, 'group' => 'security', 'col' => 6]],
                'lockout_minutes'          => ['Durée du verrouillage (minutes)', 'int', ['min' => 1, 'max' => 1440, 'group' => 'security', 'col' => 6]],
            ],
            'backup' => [
                'auto_backup_enabled'   => ['Sauvegarde automatique', 'bool', ['group' => 'backup', 'help' => 'Réalisée par les tâches planifiées (tâche cron, ou à défaut lors de la navigation).']],
                'auto_backup_frequency' => ['Fréquence', 'select', ['options' => ['daily' => 'Quotidienne', 'weekly' => 'Hebdomadaire'], 'group' => 'backup', 'col' => 6]],
                'backup_retention'      => ['Sauvegardes automatiques conservées', 'int', ['min' => 1, 'max' => 100, 'group' => 'backup', 'col' => 6, 'help' => 'Les plus anciennes sont supprimées. Les sauvegardes manuelles sont conservées.']],
                'backup_include_files'  => ['Inclure les fichiers envoyés (logos, justificatifs, fichiers de production) dans la sauvegarde automatique', 'bool', ['group' => 'backup']],
            ],
            'stamps' => [
                'stamp_block_walk_in'          => ['Interdire la vente d\'un cachet au client comptoir (fiche client obligatoire)', 'bool', ['group' => 'stamps']],
                'stamp_require_docs'           => ['Livraison d\'un cachet uniquement après validation des justificatifs légaux', 'bool', ['group' => 'stamps']],
                'stamp_require_requester_cin'  => ['Exiger le nom et la CIN de la personne qui commande le cachet', 'bool', ['group' => 'stamps']],
                'stamp_declaration'            => ['Déclaration sur l\'honneur imprimée sur la fiche de commande (signée par le client)', 'textarea', ['max' => 1500, 'group' => 'stamps']],
            ],
            'advanced' => [
                'maintenance_mode'            => ['Mode maintenance (seuls les administrateurs peuvent travailler)', 'bool', ['group' => 'advanced']],
                'maintenance_message'         => ['Message affiché pendant la maintenance', 'textarea', ['max' => 300, 'group' => 'advanced']],
                'log_retention_days'          => ['Conservation du journal d\'activité (jours, 0 = illimitée)', 'int', ['min' => 0, 'max' => 3650, 'group' => 'advanced', 'col' => 6]],
                'notification_retention_days' => ['Conservation des notifications (jours, 0 = illimitée)', 'int', ['min' => 0, 'max' => 3650, 'group' => 'advanced', 'col' => 6]],
            ],
            default => [],
        };
    }
}
