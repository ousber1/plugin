<?php
/**
 * Gabarit principal (utilisateur connecté) : barre latérale repliable, barre
 * supérieure avec notifications et menu utilisateur, fil d'Ariane.
 * Variables : $content, $title, $breadcrumbs (optionnel : [[libellé, route|null], …])
 *
 * Le menu ne liste que les modules disponibles ; chaque phase y ajoute ses entrées.
 * Chaque entrée est filtrée par permission.
 */
$user = auth_user();
$current = \App\Core\Request::route();
$menu = [
    ['section' => 'Général'],
    ['route' => '', 'icon' => 'bi-grid-1x2', 'label' => 'Tableau de bord', 'perm' => 'dashboard.view'],
    ['route' => 'notifications', 'icon' => 'bi-bell', 'label' => 'Notifications', 'perm' => null, 'match' => 'notifications'],
    ['section' => 'Ventes'],
    ['route' => 'pos', 'icon' => 'bi-cart3', 'label' => 'Point de vente', 'perm' => 'pos.access', 'match' => 'pos'],
    ['route' => 'sales', 'icon' => 'bi-receipt', 'label' => 'Historique des ventes', 'perm' => 'pos.access', 'match' => 'sales'],
    ['route' => 'order-slips', 'icon' => 'bi-bag-check', 'label' => 'Bons de retrait', 'perm' => 'pos.access', 'match' => 'order-slips'],
    ['route' => 'deliveries', 'icon' => 'bi-truck', 'label' => 'Bons de livraison', 'perm' => 'deliveries.view', 'match' => 'deliveries'],
    ['route' => 'cash', 'icon' => 'bi-cash-stack', 'label' => 'Caisse', 'perm' => 'cash.view', 'match' => 'cash'],
    ['section' => 'Documents'],
    ['route' => 'quotations', 'icon' => 'bi-file-earmark-text', 'label' => 'Devis', 'perm' => 'quotations.view', 'match' => 'quotations'],
    ['route' => 'sales-orders', 'icon' => 'bi-clipboard2-check', 'label' => 'Bons de commande', 'perm' => 'quotations.view', 'match' => 'sales-orders'],
    ['route' => 'invoices', 'icon' => 'bi-file-earmark-ruled', 'label' => 'Factures', 'perm' => 'invoices.view', 'match' => 'invoices'],
    ['route' => 'credit-notes', 'icon' => 'bi-file-earmark-minus', 'label' => 'Avoirs', 'perm' => 'invoices.view', 'match' => 'credit-notes'],
    ['route' => 'payments', 'icon' => 'bi-wallet2', 'label' => 'Encaissements', 'perm' => 'payments.view', 'match' => 'payments'],
    ['section' => 'Finances'],
    ['route' => 'expenses', 'icon' => 'bi-receipt-cutoff', 'label' => 'Dépenses', 'perm' => 'expenses.view', 'match' => 'expenses'],
    ['route' => 'purchases', 'icon' => 'bi-cart-check', 'label' => 'Achats', 'perm' => 'purchases.view', 'match' => 'purchases', 'exclude' => ['purchases/payments']],
    ['route' => 'purchases/payments', 'icon' => 'bi-cash-coin', 'label' => 'Règlements fournisseurs', 'perm' => 'purchases.view', 'match' => 'purchases/payments'],
    ['route' => 'debts/customers', 'icon' => 'bi-hourglass-split', 'label' => 'Dettes clients', 'perm' => 'customers.view', 'match' => 'debts/customers'],
    ['route' => 'debts/suppliers', 'icon' => 'bi-hourglass-bottom', 'label' => 'Dettes fournisseurs', 'perm' => 'purchases.view', 'match' => 'debts/suppliers'],
    ['route' => 'reports', 'icon' => 'bi-bar-chart-line', 'label' => 'Rapports', 'perm' => 'reports.view', 'match' => 'reports'],
    ['route' => 'analytics', 'icon' => 'bi-graph-up', 'label' => 'Analyses', 'perm' => 'analytics.view', 'match' => 'analytics'],
    ['section' => 'Production'],
    ['route' => 'production', 'icon' => 'bi-gear-wide-connected', 'label' => 'Ordres de production', 'perm' => 'production.view', 'match' => 'production', 'exclude' => ['production/kanban', 'production/calendar', 'production/consumption']],
    ['route' => 'production/kanban', 'icon' => 'bi-kanban', 'label' => 'Kanban', 'perm' => 'production.view', 'match' => 'production/kanban'],
    ['route' => 'production/calendar', 'icon' => 'bi-calendar3', 'label' => 'Calendrier', 'perm' => 'production.view', 'match' => 'production/calendar'],
    ['route' => 'preflight', 'icon' => 'bi-shield-check', 'label' => t('pf.menu'), 'perm' => 'preflight.view', 'match' => 'preflight', 'exclude' => ['preflight/profiles']],
    ['route' => 'preflight/profiles', 'icon' => 'bi-sliders', 'label' => t('pf.menu_profiles'), 'perm' => 'preflight.settings', 'match' => 'preflight/profiles'],
    ['route' => 'imposition', 'icon' => 'bi-grid-3x3-gap', 'label' => 'Smart imposition', 'perm' => 'imposition.view', 'match' => 'imposition', 'exclude' => ['imposition/papers']],
    ['route' => 'imposition/papers', 'icon' => 'bi-file-earmark-ruled', 'label' => 'Papiers & formats', 'perm' => 'imposition.settings', 'match' => 'imposition/papers'],
    ['route' => 'nesting/dtf', 'icon' => 'bi-grid-1x2', 'label' => 'DTF Auto Nesting', 'perm' => 'nesting.view', 'match' => 'nesting/dtf'],
    ['route' => 'nesting/sticker', 'icon' => 'bi-scissors', 'label' => 'Sticker Auto Nesting', 'perm' => 'nesting.view', 'match' => 'nesting/sticker'],
    ['route' => 'nesting', 'icon' => 'bi-folder2-open', 'label' => 'Projets d\'imbrication', 'perm' => 'nesting.view', 'match' => 'nesting', 'exclude' => ['nesting/dtf', 'nesting/sticker', 'nesting/calculator', 'nesting/materials', 'nesting/history']],
    ['route' => 'nesting/calculator', 'icon' => 'bi-rulers', 'label' => 'Calculateur matière', 'perm' => 'nesting.view', 'match' => 'nesting/calculator'],
    ['route' => 'nesting/history', 'icon' => 'bi-clock-history', 'label' => 'Historique de production', 'perm' => 'nesting.view', 'match' => 'nesting/history'],
    ['route' => 'design', 'icon' => 'bi-palette', 'label' => 'Design', 'perm' => 'design.view', 'match' => 'design'],
    ['route' => 'calculator', 'icon' => 'bi-calculator', 'label' => 'Calculateurs', 'perm' => 'calculator.use', 'match' => 'calculator'],
    ['route' => 'machines', 'icon' => 'bi-printer', 'label' => 'Machines', 'perm' => 'machines.view', 'match' => 'machines', 'exclude' => ['machines/maintenance']],
    ['route' => 'machines/maintenance', 'icon' => 'bi-tools', 'label' => 'Maintenance', 'perm' => 'machines.view', 'match' => 'machines/maintenance'],
    ['route' => 'production/consumption', 'icon' => 'bi-layers-half', 'label' => 'Consommations', 'perm' => 'production.view', 'match' => 'production/consumption'],
    ['section' => 'Bon Designer'],
    ['route' => 'bon-designer', 'icon' => 'bi-journal-richtext', 'label' => t('bd.menu.dashboard'), 'perm' => 'bon.view'],
    ['route' => 'bon-designer/company', 'icon' => 'bi-building', 'label' => t('bd.menu.company'), 'perm' => 'bon.settings', 'match' => 'bon-designer/company'],
    ['route' => 'bon-designer/templates', 'icon' => 'bi-vector-pen', 'label' => t('bd.menu.designer'), 'perm' => 'bon.design', 'match' => 'bon-designer/templates'],
    ['route' => 'bon-designer/series', 'icon' => 'bi-123', 'label' => t('bd.menu.numbering'), 'perm' => 'bon.settings', 'match' => 'bon-designer/series'],
    ['route' => 'bon-designer/batch', 'icon' => 'bi-stack', 'label' => t('bd.menu.batch'), 'perm' => 'bon.generate', 'match' => 'bon-designer/batch'],
    ['route' => 'bon-designer/fill', 'icon' => 'bi-pencil-square', 'label' => t('bd.menu.fill'), 'perm' => 'bon.generate', 'match' => 'bon-designer/fill'],
    ['route' => 'bon-designer/documents', 'icon' => 'bi-file-earmark-pdf', 'label' => t('bd.menu.export'), 'perm' => 'bon.view', 'match' => 'bon-designer/documents'],
    ['route' => 'bon-designer/history', 'icon' => 'bi-printer', 'label' => t('bd.menu.history'), 'perm' => 'bon.view', 'match' => 'bon-designer/history'],
    ['route' => 'bon-designer/settings', 'icon' => 'bi-gear', 'label' => t('bd.menu.settings'), 'perm' => 'bon.settings', 'match' => 'bon-designer/settings'],
    ['section' => t('cp.title')],
    ['route' => 'proofs', 'icon' => 'bi-patch-check', 'label' => t('cp.menu.dashboard'), 'perm' => 'proofs.view'],
    ['route' => 'proofs/create', 'icon' => 'bi-plus-circle', 'label' => t('cp.menu.create'), 'perm' => 'proofs.manage', 'match' => 'proofs/create'],
    ['route' => 'proofs/list', 'icon' => 'bi-collection', 'label' => t('cp.menu.list'), 'perm' => 'proofs.view', 'query' => []],
    ['route' => 'proofs/list', 'icon' => 'bi-hourglass-split', 'label' => t('cp.menu.waiting'), 'perm' => 'proofs.view', 'query' => ['status' => 'waiting']],
    ['route' => 'proofs/list', 'icon' => 'bi-pencil-square', 'label' => t('cp.menu.revisions'), 'perm' => 'proofs.view', 'query' => ['status' => 'revisions']],
    ['route' => 'proofs/list', 'icon' => 'bi-check2-circle', 'label' => t('cp.menu.approved'), 'perm' => 'proofs.view', 'query' => ['status' => 'approved']],
    ['route' => 'proofs/list', 'icon' => 'bi-x-circle', 'label' => t('cp.menu.rejected'), 'perm' => 'proofs.view', 'query' => ['status' => 'rejected']],
    ['route' => 'proofs/history', 'icon' => 'bi-journal-check', 'label' => t('cp.menu.history'), 'perm' => 'proofs.view', 'match' => 'proofs/history'],
    ['route' => 'proofs/settings', 'icon' => 'bi-gear', 'label' => t('cp.menu.settings'), 'perm' => 'proofs.settings', 'match' => 'proofs/settings'],
    ['section' => t('op.menu.section')],
    ['route' => 'portal', 'icon' => 'bi-shop-window', 'label' => t('op.menu.dashboard'), 'perm' => 'portal.view'],
    ['route' => 'portal/requests', 'icon' => 'bi-inbox', 'label' => t('op.menu.requests'), 'perm' => 'portal.view', 'match' => 'portal/requests'],
    ['route' => 'portal/payments', 'icon' => 'bi-cash-coin', 'label' => t('op.menu.payments'), 'perm' => 'portal.payments', 'match' => 'portal/payments'],
    ['route' => 'portal/catalogue', 'icon' => 'bi-grid-3x3-gap', 'label' => t('op.menu.catalogue'), 'perm' => 'portal.settings', 'match' => 'portal/catalogue'],
    ['route' => 'portal/customers', 'icon' => 'bi-person-badge', 'label' => t('op.menu.customers'), 'perm' => 'portal.settings', 'match' => 'portal/customers'],
    ['route' => 'portal/templates', 'icon' => 'bi-chat-left-text', 'label' => t('op.menu.templates'), 'perm' => 'portal.settings', 'match' => 'portal/templates'],
    ['route' => 'portal/settings', 'icon' => 'bi-gear', 'label' => t('op.menu.settings'), 'perm' => 'portal.settings', 'match' => 'portal/settings'],
    ['section' => t('nfc.menu.section')],
    ['route' => 'nfc', 'icon' => 'bi-broadcast-pin', 'label' => t('nfc.menu.dashboard'), 'perm' => 'nfc.view'],
    ['route' => 'nfc/new', 'icon' => 'bi-plus-circle', 'label' => t('nfc.menu.new'), 'perm' => 'nfc.create', 'match' => 'nfc/new'],
    ['route' => 'nfc/jobs', 'icon' => 'bi-kanban', 'label' => t('nfc.menu.queue'), 'perm' => 'nfc.view', 'match' => 'nfc/jobs'],
    ['route' => 'nfc/designs', 'icon' => 'bi-vector-pen', 'label' => t('nfc.menu.designer'), 'perm' => 'nfc.design', 'match' => 'nfc/designs'],
    ['route' => 'nfc/profiles', 'icon' => 'bi-person-badge', 'label' => t('nfc.menu.profiles'), 'perm' => 'nfc.profiles', 'match' => 'nfc/profiles'],
    ['route' => 'nfc/station', 'icon' => 'bi-cpu', 'label' => t('nfc.menu.station'), 'perm' => 'nfc.program', 'match' => 'nfc/station'],
    ['route' => 'nfc/qc', 'icon' => 'bi-clipboard-check', 'label' => t('nfc.menu.qc'), 'perm' => 'nfc.qc', 'match' => 'nfc/qc'],
    ['route' => 'nfc/inventory', 'icon' => 'bi-box-seam', 'label' => t('nfc.menu.inventory'), 'perm' => 'nfc.inventory', 'match' => 'nfc/inventory'],
    ['route' => 'nfc/products', 'icon' => 'bi-credit-card-2-front', 'label' => t('nfc.menu.products'), 'perm' => 'nfc.products', 'match' => 'nfc/products'],
    ['route' => 'nfc/hardware', 'icon' => 'bi-usb-symbol', 'label' => t('nfc.menu.hardware'), 'perm' => 'nfc.hardware', 'match' => 'nfc/hardware'],
    ['route' => 'nfc/templates', 'icon' => 'bi-collection', 'label' => t('nfc.menu.templates'), 'perm' => 'nfc.design', 'match' => 'nfc/templates'],
    ['route' => 'nfc/analytics', 'icon' => 'bi-graph-up-arrow', 'label' => t('nfc.menu.analytics'), 'perm' => 'nfc.analytics', 'match' => 'nfc/analytics'],
    ['route' => 'nfc/portal', 'icon' => 'bi-people', 'label' => t('nfc.menu.portal'), 'perm' => 'nfc.profiles', 'match' => 'nfc/portal'],
    ['route' => 'nfc/settings', 'icon' => 'bi-gear', 'label' => t('nfc.menu.settings'), 'perm' => 'nfc.settings', 'match' => 'nfc/settings'],
    ['section' => t('st.menu.section')],
    ['route' => 'stationery', 'icon' => 'bi-journal-bookmark', 'label' => t('st.menu.dashboard'), 'perm' => 'stationery.view'],
    ['route' => 'stationery/new', 'icon' => 'bi-file-earmark-plus', 'label' => t('st.menu.new'), 'perm' => 'stationery.create', 'match' => 'stationery/new'],
    ['route' => 'stationery/catalog', 'icon' => 'bi-grid-1x2', 'label' => t('st.menu.catalog'), 'perm' => 'stationery.view', 'match' => 'stationery/catalog'],
    ['route' => 'stationery/designs', 'icon' => 'bi-vector-pen', 'label' => t('st.menu.studio'), 'perm' => 'stationery.view', 'match' => 'stationery/designs'],
    ['route' => 'stationery/templates', 'icon' => 'bi-collection', 'label' => t('st.menu.templates'), 'perm' => 'stationery.view', 'match' => 'stationery/templates'],
    ['route' => 'stationery/profiles', 'icon' => 'bi-person-vcard', 'label' => t('st.menu.profiles'), 'perm' => 'stationery.view', 'match' => 'stationery/profiles'],
    ['route' => 'stationery/carnets', 'icon' => 'bi-journals', 'label' => t('st.menu.carnets'), 'perm' => 'stationery.view', 'match' => 'stationery/carnets'],
    ['route' => 'stationery/numbering', 'icon' => 'bi-123', 'label' => t('st.menu.numbering'), 'perm' => 'stationery.view', 'match' => 'stationery/numbering'],
    ['route' => 'stationery/approvals', 'icon' => 'bi-patch-check', 'label' => t('st.menu.approvals'), 'perm' => 'stationery.view', 'match' => 'stationery/approvals'],
    ['route' => 'stationery/production', 'icon' => 'bi-printer', 'label' => t('st.menu.production'), 'perm' => 'stationery.view', 'match' => 'stationery/production'],
    ['route' => 'stationery/calculator', 'icon' => 'bi-calculator', 'label' => t('st.menu.calculator'), 'perm' => 'stationery.pricing.view', 'match' => 'stationery/calculator'],
    ['route' => 'stationery/portal', 'icon' => 'bi-buildings', 'label' => t('st.menu.portal'), 'perm' => 'stationery.portal.manage', 'match' => 'stationery/portal'],
    ['route' => 'stationery/reports', 'icon' => 'bi-bar-chart-line', 'label' => t('st.menu.reports'), 'perm' => 'stationery.pricing.view', 'match' => 'stationery/reports'],
    ['route' => 'stationery/settings', 'icon' => 'bi-gear', 'label' => t('st.menu.settings'), 'perm' => 'stationery.templates.manage', 'match' => 'stationery/settings'],
    ['section' => t('qr.menu.section')],
    ['route' => 'qr', 'icon' => 'bi-qr-code', 'label' => t('qr.menu.dashboard'), 'perm' => 'qr.view'],
    ['route' => 'qr/new', 'icon' => 'bi-plus-square', 'label' => t('qr.menu.new'), 'perm' => 'qr.create', 'match' => 'qr/new'],
    ['route' => 'qr/codes', 'icon' => 'bi-grid-3x3-gap', 'label' => t('qr.menu.codes'), 'perm' => 'qr.view', 'match' => 'qr/codes'],
    ['route' => 'qr/campaigns', 'icon' => 'bi-megaphone', 'label' => t('qr.menu.campaigns'), 'perm' => 'qr.view', 'match' => 'qr/campaigns'],
    ['route' => 'qr/bulk', 'icon' => 'bi-stack', 'label' => t('qr.menu.bulk'), 'perm' => 'qr.bulk', 'match' => 'qr/bulk'],
    ['route' => 'qr/sheet', 'icon' => 'bi-printer', 'label' => t('qr.menu.sheet'), 'perm' => 'qr.export', 'match' => 'qr/sheet'],
    ['route' => 'qr/analytics', 'icon' => 'bi-graph-up', 'label' => t('qr.menu.analytics'), 'perm' => 'qr.analytics.view', 'match' => 'qr/analytics'],
    ['route' => 'qr/templates', 'icon' => 'bi-collection', 'label' => t('qr.menu.templates'), 'perm' => 'qr.view', 'match' => 'qr/templates'],
    ['route' => 'qr/settings', 'icon' => 'bi-gear', 'label' => t('qr.menu.settings'), 'perm' => 'qr.settings', 'match' => 'qr/settings'],
    ['section' => t('sr.title')],
    ['route' => 'serial', 'icon' => 'bi-123', 'label' => t('sr.menu.dashboard'), 'perm' => 'serial.view'],
    ['route' => 'serial/products', 'icon' => 'bi-tags', 'label' => t('sr.menu.products'), 'perm' => 'serial.view', 'match' => 'serial/products'],
    ['route' => 'serial/designer', 'icon' => 'bi-vector-pen', 'label' => t('sr.menu.designer'), 'perm' => 'serial.design', 'match' => 'serial/designer'],
    ['route' => 'serial/series', 'icon' => 'bi-sort-numeric-down', 'label' => t('sr.menu.numbering'), 'perm' => 'serial.view', 'match' => 'serial/series'],
    ['route' => 'serial/data', 'icon' => 'bi-table', 'label' => t('sr.menu.data'), 'perm' => 'serial.generate', 'match' => 'serial/data'],
    ['route' => 'serial/codes', 'icon' => 'bi-qr-code', 'label' => t('sr.menu.codes'), 'perm' => 'serial.view', 'match' => 'serial/codes'],
    ['route' => 'serial/imposition', 'icon' => 'bi-grid-3x3', 'label' => t('sr.menu.imposition'), 'perm' => 'serial.generate', 'match' => 'serial/imposition'],
    ['route' => 'serial/batch', 'icon' => 'bi-lightning-charge', 'label' => t('sr.menu.batch'), 'perm' => 'serial.generate', 'match' => 'serial/batch', 'exclude' => ['serial/batches']],
    ['route' => 'serial/verify', 'icon' => 'bi-upc-scan', 'label' => t('sr.menu.verify'), 'perm' => 'serial.verify', 'match' => 'serial/verify'],
    ['route' => 'serial/templates', 'icon' => 'bi-collection', 'label' => t('sr.menu.templates'), 'perm' => 'serial.view', 'match' => 'serial/templates'],
    ['route' => 'serial/batches', 'icon' => 'bi-clock-history', 'label' => t('sr.menu.history'), 'perm' => 'serial.view', 'match' => 'serial/batches'],
    ['route' => 'serial/settings', 'icon' => 'bi-gear', 'label' => t('sr.menu.settings'), 'perm' => 'serial.settings', 'match' => 'serial/settings'],
    ['section' => t('ai.title')],
    ['route' => 'ai', 'icon' => 'bi-stars', 'label' => t('ai.menu.home'), 'perm' => 'ai.view'],
    ['route' => 'ai/generator', 'icon' => 'bi-magic', 'label' => t('ai.menu.generator'), 'perm' => 'ai.view', 'match' => 'ai/generator'],
    ['route' => 'ai/image-editor', 'icon' => 'bi-brush', 'label' => t('ai.menu.image-editor'), 'perm' => 'ai.view', 'match' => 'ai/image-editor'],
    ['route' => 'ai/branding', 'icon' => 'bi-gem', 'label' => t('ai.menu.branding'), 'perm' => 'ai.view', 'match' => 'ai/branding'],
    ['route' => 'ai/social', 'icon' => 'bi-instagram', 'label' => t('ai.menu.social'), 'perm' => 'ai.view', 'match' => 'ai/social'],
    ['route' => 'ai/product', 'icon' => 'bi-camera', 'label' => t('ai.menu.product'), 'perm' => 'ai.view', 'match' => 'ai/product'],
    ['route' => 'ai/copywriter', 'icon' => 'bi-chat-quote', 'label' => t('ai.menu.copywriter'), 'perm' => 'ai.view', 'match' => 'ai/copywriter'],
    ['route' => 'ai/editor', 'icon' => 'bi-vector-pen', 'label' => t('ai.menu.editor'), 'perm' => 'ai.view', 'match' => 'ai/editor'],
    ['route' => 'ai/projects', 'icon' => 'bi-folder2', 'label' => t('ai.menu.projects'), 'perm' => 'ai.view', 'match' => 'ai/projects'],
    ['route' => 'ai/templates', 'icon' => 'bi-collection', 'label' => t('ai.menu.templates'), 'perm' => 'ai.view', 'match' => 'ai/templates'],
    ['route' => 'ai/approvals', 'icon' => 'bi-person-check', 'label' => t('ai.menu.approvals'), 'perm' => 'ai.view', 'match' => 'ai/approvals'],
    ['route' => 'ai/usage', 'icon' => 'bi-speedometer2', 'label' => t('ai.menu.usage'), 'perm' => 'ai.manage', 'match' => 'ai/usage'],
    ['route' => 'ai/providers', 'icon' => 'bi-plug', 'label' => t('ai.menu.providers'), 'perm' => 'ai.manage', 'match' => 'ai/providers'],
    ['section' => 'Commercial'],
    ['section' => 'WhatsApp'],
    ['route' => 'whatsapp', 'icon' => 'bi-whatsapp', 'label' => t('wa.inbox'), 'perm' => 'whatsapp.view', 'match' => 'whatsapp', 'exclude' => ['whatsapp/dashboard', 'whatsapp/settings'], 'badge' => 'wa'],
    ['route' => 'whatsapp/dashboard', 'icon' => 'bi-graph-up-arrow', 'label' => t('wa.dashboard'), 'perm' => 'whatsapp.analytics', 'match' => 'whatsapp/dashboard'],
    ['route' => 'whatsapp/settings', 'icon' => 'bi-sliders', 'label' => t('wa.settings'), 'perm' => 'whatsapp.manage', 'match' => 'whatsapp/settings'],
    ['route' => 'customers', 'icon' => 'bi-people', 'label' => 'Clients', 'perm' => 'customers.view', 'match' => 'customers'],
    ['route' => 'stamps', 'icon' => 'bi-patch-check', 'label' => 'Registre des cachets', 'perm' => 'stamps.view', 'match' => 'stamps'],
    ['route' => 'suppliers', 'icon' => 'bi-truck', 'label' => 'Fournisseurs', 'perm' => 'suppliers.view', 'match' => 'suppliers'],
    ['section' => 'Catalogue'],
    ['route' => 'products', 'icon' => 'bi-box', 'label' => 'Produits & services', 'perm' => 'products.view', 'match' => 'products'],
    ['route' => 'categories', 'icon' => 'bi-tags', 'label' => 'Catégories', 'perm' => 'products.view', 'match' => 'categories'],
    ['route' => 'packs', 'icon' => 'bi-boxes', 'label' => 'Packs', 'perm' => 'packs.view', 'match' => 'packs'],
    ['section' => 'Stock'],
    ['route' => 'stock', 'icon' => 'bi-box-seam', 'label' => 'État du stock', 'perm' => 'stock.view', 'match' => 'stock', 'exclude' => ['stock/movements', 'stock/inventories']],
    ['route' => 'materials', 'icon' => 'bi-layers', 'label' => 'Matières premières', 'perm' => 'stock.view', 'match' => 'materials'],
    ['route' => 'stock/movements', 'icon' => 'bi-arrow-left-right', 'label' => 'Mouvements', 'perm' => 'stock.view', 'match' => 'stock/movements'],
    ['route' => 'stock/inventories', 'icon' => 'bi-clipboard-check', 'label' => 'Inventaires', 'perm' => 'stock.view', 'match' => 'stock/inventories'],
    ['section' => 'Administration'],
    ['route' => 'users', 'icon' => 'bi-people', 'label' => 'Utilisateurs', 'perm' => 'users.view', 'match' => 'users'],
    ['route' => 'roles', 'icon' => 'bi-shield-check', 'label' => 'Rôles & permissions', 'perm' => 'users.view', 'match' => 'roles'],
    ['route' => 'settings', 'icon' => 'bi-gear', 'label' => 'Paramètres', 'perm' => 'settings.manage', 'match' => 'settings'],
    ['route' => 'logs', 'icon' => 'bi-journal-text', 'label' => 'Journal d\'activité', 'perm' => 'logs.view', 'match' => 'logs'],
    ['route' => 'backups', 'icon' => 'bi-cloud-arrow-up', 'label' => 'Sauvegardes', 'perm' => 'backups.manage', 'match' => 'backups'],
    ['route' => 'exports', 'icon' => 'bi-filetype-csv', 'label' => 'Export des données', 'perm' => 'data.export', 'match' => 'exports'],
    ['route' => 'system/status', 'icon' => 'bi-activity', 'label' => 'État du système', 'perm' => 'settings.manage', 'match' => 'system/status'],
    ['route' => 'system/reset', 'icon' => 'bi-arrow-counterclockwise', 'label' => 'Remise à zéro', 'perm' => 'system.reset', 'match' => 'system/reset'],
];
// Retire les sections vides (aucune entrée autorisée)
$visible = [];
foreach ($menu as $item) {
    if (isset($item['section'])) {
        $visible[] = $item;
        continue;
    }
    if ($item['perm'] === null || can($item['perm'])) {
        $visible[] = $item;
    }
}
$visible = array_values(array_filter($visible, static function ($item, $i) use ($visible) {
    return !isset($item['section']) || (isset($visible[$i + 1]) && !isset($visible[$i + 1]['section']));
}, ARRAY_FILTER_USE_BOTH));

$isActive = static function (array $item) use ($current): bool {
    // Entrée filtrée par paramètre (ex. BAT « En attente » = proofs/list?status=waiting)
    if (array_key_exists('query', $item)) {
        $want = $item['query']['status'] ?? '';
        return $current === $item['route'] && (string) ($_GET['status'] ?? '') === $want;
    }
    if (isset($item['match'])) {
        foreach ($item['exclude'] ?? [] as $ex) {
            if ($current === $ex || str_starts_with($current, $ex . '/')) {
                return false;
            }
        }
        return $current === $item['match'] || str_starts_with($current, $item['match'] . '/');
    }
    return $current === $item['route'];
};
$initials = mb_strtoupper(implode('', array_map(static fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim((string) ($user['full_name'] ?? '?'))) ?: ['?'], 0, 2))));
$logo = (string) setting('business_logo', '');
$breadcrumbs ??= ($current !== '' && ($title ?? '') !== '') ? [[$title, null]] : [];
?>
<!doctype html>
<html lang="fr">
<head>
<?php \App\Core\View::partial('head', ['title' => $title ?? '']); ?>
</head>
<body class="hoc-app">
<a class="visually-hidden-focusable position-absolute p-2 bg-body z-3" href="#hocMainContent">Aller au contenu</a>
<div class="hoc-shell" id="hocShell">
  <aside class="hoc-sidebar" id="hocSidebar" aria-label="Navigation principale">
    <a class="hoc-sidebar-brand text-decoration-none" href="<?= e(url('')) ?>">
      <?php if ($logo !== ''): ?>
        <span class="hoc-logo-img"><img src="<?= e(asset($logo)) ?>" alt=""></span>
      <?php else: ?>
        <span class="hoc-logo-mark hoc-logo-sm">HO</span>
      <?php endif; ?>
      <span class="hoc-brand-text text-truncate"><?= e(setting('business_name', 'HO CREATIVE')) ?></span>
    </a>
    <nav class="hoc-nav">
      <?php foreach ($visible as $item):
        if (isset($item['section'])): ?>
          <div class="hoc-nav-section"><?= e($item['section']) ?></div>
        <?php else:
          $active = $isActive($item); ?>
          <a href="<?= e(url($item['route'], $item['query'] ?? [])) ?>" class="hoc-nav-link<?= $active ? ' active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?> title="<?= e($item['label']) ?>">
            <i class="bi <?= e($item['icon']) ?>"></i><span><?= e($item['label']) ?></span>
            <?php if (($item['badge'] ?? '') === 'wa'): $waUnread = \App\Services\WhatsApp\WaInbox::safeUnreadTotal(); ?>
              <span class="hoc-badge ms-auto<?= $waUnread ? '' : ' d-none' ?>" id="hocWaCount" style="position:static"><?= $waUnread > 99 ? '99+' : $waUnread ?></span>
            <?php endif; ?>
          </a>
        <?php endif;
      endforeach; ?>
    </nav>
    <div class="hoc-sidebar-foot small">HO CREATIVE ERP · v<?= e(APP_VERSION) ?></div>
  </aside>
  <div class="hoc-backdrop" id="hocBackdrop"></div>

  <div class="hoc-main">
    <header class="hoc-topbar">
      <button class="btn btn-link hoc-icon-btn" id="hocToggle" type="button" aria-label="Afficher / masquer le menu">
        <i class="bi bi-list fs-4"></i>
      </button>
      <nav aria-label="Fil d'Ariane" class="d-none d-md-block text-truncate">
        <ol class="breadcrumb mb-0 flex-nowrap">
          <li class="breadcrumb-item"><a href="<?= e(url('')) ?>"><i class="bi bi-house"></i><span class="visually-hidden">Accueil</span></a></li>
          <?php foreach ($breadcrumbs as $i => [$label, $route]):
            $last = $i === array_key_last($breadcrumbs); ?>
            <li class="breadcrumb-item<?= $last ? ' active' : '' ?>"<?= $last ? ' aria-current="page"' : '' ?>>
              <?php if (!$last && $route !== null): ?><a href="<?= e(url($route)) ?>"><?= e($label) ?></a><?php else: ?><?= e($label) ?><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </nav>
      <form class="hoc-search ms-md-3" method="get" action="<?= e(url('search')) ?>" role="search" id="hocSearch" data-url="<?= e(url('search')) ?>">
        <?= route_field('search') ?>
        <i class="bi bi-search"></i>
        <input class="form-control form-control-sm" type="search" name="q" placeholder="Rechercher… (Ctrl+K)" autocomplete="off" aria-label="Recherche globale" id="hocSearchInput">
        <div class="hoc-search-results shadow d-none" id="hocSearchResults"></div>
      </form>
      <div class="ms-auto d-flex align-items-center gap-1">
        <?php if (can('pos.access')): ?><a class="btn btn-accent btn-sm d-none d-sm-inline-flex align-items-center gap-1 me-1" href="<?= e(url('pos')) ?>"><i class="bi bi-cart3"></i><span class="d-none d-lg-inline">Point de vente</span></a><?php endif; ?>
        <button class="btn btn-link hoc-icon-btn" id="hocTheme" type="button" aria-label="Basculer le thème clair / sombre" data-url="<?= e(url('profile/theme')) ?>">
          <i class="bi bi-moon-stars"></i>
        </button>

        <div class="dropdown" id="hocNotif" data-feed="<?= e(url('notifications/feed')) ?>" data-read-all="<?= e(url('notifications/read-all')) ?>" data-read="<?= e(url('notifications/0/read')) ?>">
          <button class="btn btn-link hoc-icon-btn position-relative" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php $unread = \App\Services\NotificationService::unreadCount(); ?>
            <span class="hoc-badge<?= $unread ? '' : ' d-none' ?>" id="hocNotifCount"><?= $unread > 99 ? '99+' : (int) $unread ?></span>
          </button>
          <div class="dropdown-menu dropdown-menu-end shadow hoc-notif-menu p-0">
            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
              <strong>Notifications</strong>
              <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="hocNotifReadAll">Tout marquer comme lu</button>
            </div>
            <div id="hocNotifList" class="hoc-notif-list"><div class="p-3 text-center text-body-secondary small">Chargement…</div></div>
            <a href="<?= e(url('notifications')) ?>" class="d-block text-center py-2 border-top small text-decoration-none">Voir toutes les notifications</a>
          </div>
        </div>

        <div class="dropdown">
          <button class="btn btn-link hoc-user-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="hoc-avatar"><?= e($initials) ?></span>
            <span class="d-none d-sm-inline text-start lh-sm">
              <span class="d-block fw-semibold"><?= e($user['full_name'] ?? '') ?></span>
              <small class="text-body-secondary"><?= e($user['role_name'] ?? '') ?></small>
            </span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow">
            <li><span class="dropdown-item-text small text-body-secondary"><?= e($user['email'] ?? '') ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= e(url('profile')) ?>"><i class="bi bi-person me-2"></i>Mon profil</a></li>
            <?php if (can('settings.manage')): ?>
              <li><a class="dropdown-item" href="<?= e(url('settings')) ?>"><i class="bi bi-gear me-2"></i>Paramètres</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= e(url('logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="hoc-content" id="hocMainContent">
      <?php \App\Core\View::partial('flash'); ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php if (!empty($scripts)): foreach ((array) $scripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; endif; ?>
<?php if (can('pos.drawer') && setting('drawer_mode', 'serial') !== 'none') { \App\Core\View::partial('drawer'); } ?>
</body>
</html>
