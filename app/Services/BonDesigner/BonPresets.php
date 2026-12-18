<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

/**
 * Bibliothèque de modèles prêts à l'emploi : 9 types de bons, chacun en deux pages A5
 * (page 1 ORIGINAL — copie société, page 2 DUPLICATA — copie client), bilingues français / arabe.
 * Les informations société sont des placeholders ({company.name}…) : elles suivent le profil société.
 */
final class BonPresets
{
    public const TYPES = [
        'commande' => ['Bon de commande', 'وصل الطلبية', 'BC-'],
        'livraison' => ['Bon de livraison', 'وصل التسليم', 'BL-'],
        'reception' => ['Bon de réception', 'وصل الاستلام', 'BRC-'],
        'travail' => ['Bon de travail', 'وصل الأشغال', 'BT-'],
        'fabrication' => ['Bon de fabrication', 'وصل التصنيع', 'BF-'],
        'sortie' => ['Bon de sortie', 'وصل الإخراج', 'BS-'],
        'reparation' => ['Bon de réparation', 'وصل الإصلاح', 'BRP-'],
        'depot' => ['Bon de dépôt', 'وصل الإيداع', 'BD-'],
        'paiement' => ['Bon de paiement', 'وصل الأداء', 'BPA-'],
    ];

    private static int $seq = 0;

    private static function el(string $type, float $x, float $y, float $w, float $h, array $props = [], array $extra = []): array
    {
        return ['id' => 'e' . (++self::$seq), 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'props' => $props] + $extra + ['show_on' => 'both', 'copy_specific' => false, 'locked' => false, 'hidden' => false];
    }

    private static function text(float $x, float $y, float $w, float $h, string $t, array $st = [], array $extra = []): array
    {
        return self::el('text', $x, $y, $w, $h, ['text' => $t] + $st + ['font' => 'sans', 'size' => 8, 'color' => '#222222', 'align' => 'left', 'valign' => 'top', 'lh' => 1.2], $extra);
    }

    private static function field(string $key, float $x, float $y, float $w, float $h, array $st = []): array
    {
        return self::el('field', $x, $y, $w, $h, ['key' => $key] + $st + ['label_pos' => 'left', 'label_size' => 7, 'value_size' => 8.5, 'style' => 'line', 'lines' => 1, 'font' => 'sans']);
    }

    /** Définition de champ. */
    private static function def(string $key, string $type, string $label, array $extra = []): array
    {
        return [$key => $extra + ['key' => $key, 'type' => $type, 'label' => $label, 'required' => false, 'visible' => true, 'default' => '', 'options' => [], 'show_on' => 'both']];
    }

    private const LINES = [
        'customer' => [['key' => 'name', 'label' => 'Nom / الاسم'], ['key' => 'phone', 'label' => 'Tél. / الهاتف'], ['key' => 'address', 'label' => 'Adresse / العنوان'], ['key' => 'ice', 'label' => 'ICE']],
        'shipping' => [['key' => 'address', 'label' => 'Adresse / العنوان'], ['key' => 'city', 'label' => 'Ville / المدينة'], ['key' => 'date', 'label' => 'Date / التاريخ'], ['key' => 'contact', 'label' => 'Contact']],
        'payment' => [['key' => 'mode', 'label' => 'Mode / الطريقة'], ['key' => 'deposit', 'label' => 'Acompte / التسبيق'], ['key' => 'balance', 'label' => 'Reste / الباقي']],
    ];

    /** Catalogue des lignes possibles des blocs client / livraison / paiement (clé → libellé). */
    public const LINE_CATALOG = [
        'customer' => ['name' => 'Nom', 'company' => 'Société', 'phone' => 'Téléphone', 'address' => 'Adresse', 'city' => 'Ville', 'ice' => 'ICE', 'email' => 'E-mail'],
        'shipping' => ['address' => 'Adresse', 'city' => 'Ville', 'date' => 'Date', 'contact' => 'Contact', 'carrier' => 'Transporteur', 'vehicle' => 'Véhicule'],
        'payment' => ['mode' => 'Mode', 'terms' => 'Conditions', 'deposit' => 'Acompte', 'balance' => 'Reste à payer', 'reference' => 'Référence', 'due_date' => 'Échéance'],
    ];

    public static function list(): array
    {
        $out = [];
        foreach (self::TYPES as $code => [$fr, $ar, $prefix]) {
            $out[$code] = ['code' => $code, 'name' => $fr, 'name_ar' => $ar, 'prefix' => $prefix];
        }
        return $out;
    }

    /**
     * Modèle complet : ['name','doc_type','settings','fields','pages'=>[2 pages]].
     */
    public static function build(string $code): array
    {
        if (!isset(self::TYPES[$code])) {
            $code = 'commande';
        }
        self::$seq = 0;
        [$fr, $ar] = self::TYPES[$code];
        $title = mb_strtoupper($fr, 'UTF-8');
        $els = [];
        $fields = [];

        // ---- En-tête commun
        $els[] = self::el('rect', 0, 0, 148, 3, ['fill' => 'accent', 'stroke' => null], ['name' => 'Bande haute']);
        $els[] = self::el('image', 6, 7, 30, 16, ['src' => 'logo', 'fit' => 'contain', 'align' => 'left'], ['name' => 'Logo']);
        $els[] = self::text(38, 6.5, 60, 6, '{company.name}', ['size' => 11.5, 'bold' => true, 'color' => 'brand', 'lh' => 1.1], ['name' => 'Raison sociale']);
        $els[] = self::text(38, 12.5, 60, 4, '{company.activity}', ['size' => 6.8, 'color' => '#555555', 'italic' => true], ['name' => 'Activité']);
        $els[] = self::text(38, 16.4, 60, 8.2, "{company.address} {company.city}\nTél. {company.phone} {company.phone2} · {company.email}", ['size' => 6.2, 'color' => '#444444', 'lh' => 1.25], ['name' => 'Coordonnées']);
        $els[] = self::el('rect', 100, 6, 42, 11.5, ['fill' => 'accent', 'radius' => 1.6], ['name' => 'Cadre titre']);
        $els[] = self::text(100, 6.6, 42, 5.6, $title, ['size' => 9.6, 'bold' => true, 'color' => '#ffffff', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0], ['name' => 'Titre']);
        $els[] = self::text(100, 11.8, 42, 5.2, $ar, ['size' => 8.4, 'bold' => true, 'color' => '#ffffff', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0, 'dir' => 'rtl'], ['name' => 'Titre arabe']);
        $els[] = self::el('rect', 100, 18.6, 42, 7.4, ['stroke' => 'accent', 'stroke_w' => 0.5, 'radius' => 1.6, 'fill' => '#ffffff'], ['name' => 'Cadre numéro']);
        $els[] = self::text(100, 18.6, 42, 7.4, 'N° {number}', ['size' => 12, 'bold' => true, 'color' => '#c0392b', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0], ['name' => 'Numéro']);
        // Indicateur de copie (propre à chaque page)
        $els[] = self::el('rect', 6, 28, 136, 5.4, ['fill' => 'accent', 'radius' => 2.7], ['name' => 'Bandeau copie', 'copy_specific' => true]);
        $els[] = self::text(6, 28, 136, 5.4, '{copy_label}   ·   {copy_label_ar}', ['size' => 7.4, 'bold' => true, 'color' => '#ffffff', 'align' => 'center', 'valign' => 'middle', 'lh' => 1.0], ['name' => 'Libellé copie', 'copy_specific' => true]);

        $fields += self::def('date', 'date', 'Date / التاريخ :');
        $els[] = self::field('date', 6, 36, 44, 6);

        $y = 45.0;
        $tableCols = null;
        $totals = [];
        $rows = 9;
        $sign = ['Visa société / توقيع الشركة', 'Signature client / توقيع الزبون'];
        $conditions = 'Merci de vérifier ce bon avant signature. Toute réclamation doit être faite à la réception.';
        $blocks = ['customer' => 'CLIENT / الزبون'];

        switch ($code) {
            case 'commande':
                $fields += self::def('ref', 'text', 'Réf. :') + self::def('delivery_date', 'date', 'Livraison prévue :');
                $els[] = self::field('delivery_date', 54, 36, 50, 6);
                $els[] = self::field('ref', 108, 36, 34, 6);
                $blocks['shipping'] = 'LIVRAISON / التسليم';
                $tableCols = [['key' => 'code', 'label' => 'Code', 'type' => 'code', 'w' => 13], ['key' => 'qty', 'label' => 'Qté / الكمية', 'type' => 'qty', 'w' => 12], ['key' => 'designation', 'label' => 'Désignation / البيان', 'type' => 'designation', 'w' => 45], ['key' => 'unit_price', 'label' => 'P.U. / الثمن', 'type' => 'price', 'w' => 15], ['key' => 'total', 'label' => 'Total / المجموع', 'type' => 'total', 'w' => 17]];
                $totals = ['subtotal' => true, 'tax' => true, 'tax_rate' => 20, 'total' => true];
                $conditions = 'Acompte de 50 % à la commande. Délai selon validation du BAT. Toute commande validée ne peut être annulée.';
                break;
            case 'livraison':
                $fields += self::def('order_ref', 'text', 'Commande N° :') + self::def('vehicle', 'text', 'Véhicule :');
                $els[] = self::field('order_ref', 54, 36, 46, 6);
                $els[] = self::field('vehicle', 104, 36, 38, 6);
                $blocks['shipping'] = 'LIVRAISON / التسليم';
                $tableCols = [['key' => 'code', 'label' => 'Code', 'type' => 'code', 'w' => 14], ['key' => 'designation', 'label' => 'Désignation / البيان', 'type' => 'designation', 'w' => 52], ['key' => 'qty', 'label' => 'Qté cdée', 'type' => 'qty', 'w' => 13], ['key' => 'delivered', 'label' => 'Qté livrée', 'type' => 'text', 'w' => 13, 'align' => 'right']];
                $rows = 11;
                $sign = ['Livreur / المسلّم', 'Réceptionnaire / المستلم'];
                $conditions = 'Marchandise reçue en bon état et conforme, sauf réserves écrites ci-dessus.';
                break;
            case 'reception':
                $blocks = ['customer' => 'FOURNISSEUR / المورد'];
                $fields += self::def('supplier_ref', 'text', 'BL fournisseur :') + self::def('store', 'dropdown', 'Dépôt :', ['options' => ['Magasin', 'Atelier', 'Réserve']]);
                $els[] = self::field('supplier_ref', 54, 36, 46, 6);
                $els[] = self::field('store', 104, 36, 38, 6, ['value_size' => 6.8]);
                $tableCols = [['key' => 'code', 'label' => 'Code', 'type' => 'code', 'w' => 14], ['key' => 'designation', 'label' => 'Désignation / البيان', 'type' => 'designation', 'w' => 50], ['key' => 'qty', 'label' => 'Qté reçue', 'type' => 'qty', 'w' => 13], ['key' => 'state', 'label' => 'État', 'type' => 'text', 'w' => 15]];
                $rows = 11;
                $sign = ['Magasinier / أمين المخزن', 'Fournisseur / المورد'];
                $conditions = 'Réception sous réserve de contrôle qualité. Les écarts sont signalés au fournisseur sous 48 h.';
                break;
            case 'travail':
                $fields += self::def('priority', 'dropdown', 'Priorité :', ['options' => ['Normale', 'Urgente']]) + self::def('technician', 'text', 'Technicien :');
                $els[] = self::field('priority', 54, 36, 46, 6, ['value_size' => 7]);
                $els[] = self::field('technician', 104, 36, 38, 6);
                $fields += self::def('site', 'text', 'Lieu d\'intervention / مكان التدخل', []);
                $tableCols = [['key' => 'index', 'label' => 'N°', 'type' => 'index', 'w' => 7], ['key' => 'designation', 'label' => 'Travaux réalisés / الأشغال', 'type' => 'designation', 'w' => 55], ['key' => 'hours', 'label' => 'Temps', 'type' => 'text', 'w' => 12, 'align' => 'center'], ['key' => 'by', 'label' => 'Par', 'type' => 'text', 'w' => 16]];
                $rows = 10;
                $sign = ['Technicien / التقني', 'Client / الزبون'];
                $conditions = 'Le client reconnaît que les travaux ci-dessus ont été réalisés et acceptés.';
                break;
            case 'fabrication':
                $blocks = [];
                $fields += self::def('product', 'text', 'Produit / المنتوج :') + self::def('quantity', 'number', 'Quantité :') + self::def('size', 'text', 'Format :')
                    + self::def('material', 'dropdown', 'Support :', ['options' => ['Papier', 'Vinyle', 'Bâche', 'Textile', 'Autre']]) + self::def('deadline', 'date', 'Délai :') + self::def('customer_name', 'text', 'Client / الزبون :');
                $els[] = self::field('deadline', 54, 36, 44, 6);
                $els[] = self::field('quantity', 102, 36, 40, 6);
                $els[] = self::field('customer_name', 6, 45, 136, 6.5);
                $els[] = self::field('product', 6, 52.5, 136, 6.5);
                $els[] = self::field('size', 6, 60, 56, 6.5);
                $els[] = self::field('material', 66, 60, 76, 6.5, ['value_size' => 6.8]);
                $y = 70;
                $tableCols = [['key' => 'designation', 'label' => 'Étape / المرحلة', 'type' => 'designation', 'w' => 34], ['key' => 'machine', 'label' => 'Machine', 'type' => 'text', 'w' => 20], ['key' => 'operator', 'label' => 'Opérateur', 'type' => 'text', 'w' => 18], ['key' => 'start', 'label' => 'Début', 'type' => 'text', 'w' => 12], ['key' => 'end', 'label' => 'Fin', 'type' => 'text', 'w' => 12]];
                $rows = 10;
                $sign = ['Chef d\'atelier / رئيس الورشة', 'Contrôle qualité / المراقبة'];
                $conditions = 'Vérifier le BAT validé, le support et les quantités avant lancement.';
                break;
            case 'sortie':
                $blocks = [];
                $fields += self::def('reason', 'dropdown', 'Motif / السبب :', ['options' => ['Vente', 'Production', 'Échantillon', 'Casse', 'Transfert']]) + self::def('requester', 'text', 'Demandeur / الطالب :') + self::def('destination', 'text', 'Destination :');
                $els[] = self::field('requester', 54, 36, 88, 6);
                $els[] = self::field('reason', 6, 45, 136, 6.5, ['value_size' => 7.5]);
                $els[] = self::field('destination', 6, 53, 136, 6.5);
                $y = 63;
                $tableCols = [['key' => 'code', 'label' => 'Code', 'type' => 'code', 'w' => 15], ['key' => 'designation', 'label' => 'Désignation / البيان', 'type' => 'designation', 'w' => 55], ['key' => 'qty', 'label' => 'Qté / الكمية', 'type' => 'qty', 'w' => 14], ['key' => 'unit', 'label' => 'Unité', 'type' => 'text', 'w' => 12]];
                $rows = 12;
                $sign = ['Magasinier / أمين المخزن', 'Demandeur / الطالب'];
                $conditions = 'Toute sortie de stock doit être signée par le magasinier et le demandeur.';
                break;
            case 'reparation':
                $fields += self::def('device', 'text', 'Appareil / الجهاز :') + self::def('serial', 'text', 'N° série :') + self::def('issue', 'text', 'Panne déclarée / العطب :')
                    + self::def('accepted', 'checkbox', 'Devis accepté par le client / قبول الزبون') + self::def('ready_date', 'date', 'Prêt le :');
                $els[] = self::field('ready_date', 54, 36, 46, 6);
                $blocks = ['customer' => 'CLIENT / الزبون'];
                $tableCols = [['key' => 'designation', 'label' => 'Pièces & main d\'œuvre', 'type' => 'designation', 'w' => 50], ['key' => 'qty', 'label' => 'Qté', 'type' => 'qty', 'w' => 10], ['key' => 'unit_price', 'label' => 'P.U.', 'type' => 'price', 'w' => 15], ['key' => 'total', 'label' => 'Total', 'type' => 'total', 'w' => 17]];
                $rows = 6;
                $totals = ['total' => true, 'deposit' => true, 'balance' => true];
                $conditions = 'Appareil non retiré 90 jours après avis de fin de réparation : il ne pourra plus être réclamé.';
                break;
            case 'depot':
                $fields += self::def('pickup_date', 'date', 'Retrait prévu :') + self::def('deposit_paid', 'number', 'Avance :', ['decimals' => true]);
                $els[] = self::field('pickup_date', 54, 36, 46, 6);
                $els[] = self::field('deposit_paid', 104, 36, 38, 6);
                $tableCols = [['key' => 'index', 'label' => 'N°', 'type' => 'index', 'w' => 7], ['key' => 'designation', 'label' => 'Objet déposé / الشيء المودع', 'type' => 'designation', 'w' => 48], ['key' => 'qty', 'label' => 'Qté', 'type' => 'qty', 'w' => 10], ['key' => 'state', 'label' => 'État / الحالة', 'type' => 'text', 'w' => 25]];
                $rows = 9;
                $sign = ['Réceptionné par / استلمه', 'Déposant / المودع'];
                $conditions = 'Présenter ce bon pour tout retrait. Objet non retiré sous 90 jours : la société décline toute responsabilité.';
                break;
            case 'paiement':
                $blocks = ['customer' => 'PAYÉ PAR / المؤدي'];
                $fields += self::def('amount', 'number', 'Montant / المبلغ (DH) :', ['decimals' => true]) + self::def('amount_words', 'text', 'Arrêté à la somme de / المبلغ بالحروف :')
                    + self::def('mode', 'dropdown', 'Mode / الطريقة :', ['options' => ['Espèces', 'Chèque', 'Virement', 'Carte']]) + self::def('reference', 'text', 'Chèque / Réf. N° :')
                    + self::def('purpose', 'text', 'Motif / السبب :') + self::def('invoice_ref', 'text', 'Facture / Commande N° :');
                $els[] = self::field('invoice_ref', 54, 36, 88, 6);
                $tableCols = null;
                $sign = ['Caissier / أمين الصندوق', 'Payeur / المؤدي'];
                $conditions = 'Ce reçu ne vaut quittance qu\'après encaissement effectif du chèque ou du virement.';
                break;
        }

        // ---- Blocs client / livraison
        if ($blocks) {
            $n = count($blocks);
            $bw = $n === 1 ? 136 : 66;
            $bx = 6;
            foreach ($blocks as $type => $label) {
                $fields += self::def($type, $type, $label, ['lines' => self::LINES[$type]]);
                $els[] = self::field($type, $bx, $y, $bw, $n === 1 ? 24 : 26, ['radius' => 1.6, 'title_bg' => 'accent', 'label_size' => 6.6, 'value_size' => 8]);
                $bx += $bw + 4;
            }
            $y += ($n === 1 ? 24 : 26) + 4;
        }
        if ($code === 'reparation') {
            $els[] = self::field('device', 6, $y, 86, 6.5);
            $els[] = self::field('serial', 96, $y, 46, 6.5);
            $els[] = self::field('issue', 6, $y + 7.5, 136, 13, ['lines' => 2]);
            $els[] = self::field('accepted', 6, $y + 21.5, 90, 5);
            $y += 29;
        }
        if ($code === 'travail') {
            $els[] = self::field('site', 6, $y, 136, 6.5);
            $y += 9;
        }

        // ---- Tableau
        if ($tableCols !== null) {
            $tp = ['columns' => $tableCols, 'rows' => $rows, 'row_h' => 6, 'header_h' => 7, 'header_bg' => 'accent', 'header_color' => '#ffffff', 'header_size' => 6.6,
                'size' => 7.6, 'border' => '#8a9099', 'border_w' => 0.25, 'stripe' => '#f4f6f9', 'auto_calc' => true, 'totals' => $totals,
                'totals_w' => 54, 'currency' => 'DH', 'labels' => ['subtotal' => 'Total HT', 'discount' => 'Remise', 'tax' => 'TVA', 'total' => 'Total TTC', 'deposit' => 'Acompte', 'balance' => 'Reste à payer'], 'font' => 'sans', 'radius' => 0];
            $th = BonRenderer::tableHeight($tp);
            $els[] = self::el('table', 6, $y, 136, $th, $tp, ['name' => 'Tableau']);
            if ($totals) {
                // Bloc paiement à gauche des totaux
                $tabBottom = $y + 7 + $rows * 6;
                $fields += self::def('payment', 'payment', 'PAIEMENT / الأداء', ['lines' => self::LINES['payment']]);
                $els[] = self::field('payment', 6, $tabBottom + 1.2, 78, $th - 7 - $rows * 6 - 1.2 < 14 ? 16 : $th - 7 - $rows * 6 - 1.2, ['radius' => 1.4, 'title_bg' => 'accent', 'label_size' => 6.4, 'value_size' => 7.5]);
                $y = max($y + $th, $tabBottom + 1.2 + 16) + 2.5;
            } else {
                $y += $th + 3;
            }
        } else {
            // Bon de paiement : montant mis en avant
            $els[] = self::el('rect', 6, $y, 136, 13, ['fill' => '#f4f6f9', 'stroke' => 'accent', 'stroke_w' => 0.4, 'radius' => 2], ['name' => 'Cadre montant']);
            $els[] = self::field('amount', 9, $y + 2.5, 130, 8, ['value_size' => 14, 'label_size' => 9, 'style' => 'none']);
            $y += 16;
            $els[] = self::field('amount_words', 6, $y, 136, 13, ['label_pos' => 'top', 'lines' => 1]);
            $els[] = self::field('mode', 6, $y + 15, 136, 6.5, ['value_size' => 7.5]);
            $els[] = self::field('reference', 6, $y + 23, 66, 6.5);
            $els[] = self::field('purpose', 76, $y + 23, 66, 6.5);
            $y += 33;
        }

        // ---- Montant en lettres (commande / réparation)
        if (in_array($code, ['commande', 'reparation'], true)) {
            $fields += self::def('total_words', 'text', 'Arrêté le présent bon à la somme de :');
            $els[] = self::field('total_words', 6, $y, 136, 6.5, ['label_size' => 6.6]);
            $y += 9;
        }

        // ---- Conditions + signatures
        $fields += self::def('conditions', 'free_text', 'Conditions / الشروط', ['default' => $conditions]);
        $sigTop = max($y, 160.0);
        $sigH = min(24.0, 189.5 - $sigTop);
        $els[] = self::field('conditions', 6, $sigTop, 62, $sigH, ['style' => 'box', 'label_pos' => 'top', 'value_size' => 6.3, 'label_size' => 6.6]);
        $fields += self::def('sign_company', 'signature', $sign[0]) + self::def('sign_client', 'signature', $sign[1]);
        $els[] = self::field('sign_company', 71, $sigTop, 34, $sigH, ['label_size' => 6.2, 'radius' => 1.4]);
        $els[] = self::field('sign_client', 108, $sigTop, 34, $sigH, ['label_size' => 6.2, 'radius' => 1.4]);

        // ---- Pied de page
        $els[] = self::el('line', 6, 191, 136, 1, ['stroke' => 'accent', 'stroke_w' => 0.35, 'orient' => 'h'], ['name' => 'Filet']);
        $els[] = self::text(6, 192.6, 136, 7, "{company.name} · ICE {company.ice} · IF {company.if} · RC {company.rc}\n{company.website} · {company.slogan}", ['size' => 5.8, 'color' => '#555555', 'align' => 'center', 'lh' => 1.25], ['name' => 'Mentions légales']);
        $els[] = self::text(6, 200, 100, 4, '{footer}', ['size' => 5.8, 'italic' => true, 'color' => 'accent'], ['name' => 'Pied de copie', 'copy_specific' => true]);
        $els[] = self::text(106, 200, 36, 4, '{number} · Page {page}/{pages}', ['size' => 5.8, 'color' => '#777777', 'align' => 'right'], ['name' => 'Pagination']);
        $els[] = self::el('rect', 0, 207, 148, 3, ['fill' => 'accent'], ['name' => 'Bande basse']);

        $p2 = array_map(static fn($e) => $e, $els);
        return [
            'name' => $fr,
            'doc_type' => $code,
            'description' => $fr . ' — ' . $ar . ' : 2 pages A5 (original société + duplicata client).',
            'settings' => ['safe_margin' => 5, 'grid' => 1, 'font' => 'sans'],
            'fields' => $fields,
            'pages' => [
                ['page_no' => 1, 'copy' => 'original', 'label' => 'ORIGINAL — COPIE SOCIÉTÉ', 'label_ar' => 'الأصل — نسخة الشركة', 'accent' => 'brand',
                    'footer' => 'Exemplaire à conserver par la société.', 'settings' => ['watermark' => false, 'bg' => null], 'elements' => $els],
                ['page_no' => 2, 'copy' => 'duplicate', 'label' => 'DUPLICATA — COPIE CLIENT', 'label_ar' => 'نسخة الزبون', 'accent' => '#5b6b7f',
                    'footer' => 'Exemplaire remis au client — merci de votre confiance.', 'settings' => ['watermark' => true, 'watermark_text' => 'DUPLICATA', 'bg' => null], 'elements' => $p2],
            ],
        ];
    }
}
