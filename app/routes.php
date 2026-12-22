<?php
declare(strict_types=1);

/**
 * Table des routes. $router est fourni par index.php.
 * Les nouveaux modules ajoutent leurs routes ici, phase par phase.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\ActivityLogController;
use App\Controllers\AnalyticsController;
use App\Controllers\BackupController;
use App\Controllers\StampController;
use App\Controllers\OrderSlipController;
use App\Controllers\DeliveryNoteController;
use App\Controllers\TrackingController;
use App\Controllers\ImpositionController;
use App\Controllers\AiController;
use App\Controllers\BonDesignerController;
use App\Controllers\SerialController;
use App\Controllers\ProofController;
use App\Controllers\ProofPublicController;
use App\Controllers\PortalClientController;
use App\Controllers\StationeryController;
use App\Controllers\StationeryAdminController;
use App\Controllers\StationeryClientController;
use App\Controllers\QrAdminController;
use App\Controllers\QrClientController;
use App\Controllers\QrController;
use App\Controllers\QrPublicController;
use App\Controllers\PortalAdminController;
use App\Controllers\AiPublicController;
use App\Controllers\NestingController;
use App\Controllers\ExportController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\NotificationController;
use App\Controllers\PasswordResetController;
use App\Controllers\ProfileController;
use App\Controllers\RoleController;
use App\Controllers\SettingsController;
use App\Controllers\SystemController;
use App\Controllers\UserController;
use App\Controllers\CashController;
use App\Controllers\DebtController;
use App\Controllers\ExpenseController;
use App\Controllers\PurchaseController;
use App\Controllers\ReportController;
use App\Controllers\CategoryController;
use App\Controllers\CustomerController;
use App\Controllers\MaterialController;
use App\Controllers\PackController;
use App\Controllers\PosController;
use App\Controllers\ProductController;
use App\Controllers\SaleController;
use App\Controllers\SearchController;
use App\Controllers\StockController;
use App\Controllers\SupplierController;
use App\Controllers\CreditNoteController;
use App\Controllers\DocumentController;
use App\Controllers\InvoiceController;
use App\Controllers\PaymentController;
use App\Controllers\PublicDocumentController;
use App\Controllers\QuotationController;
use App\Controllers\SalesOrderController;
use App\Controllers\CalculatorController;
use App\Controllers\DesignController;
use App\Controllers\MachineController;
use App\Controllers\ProductionController;
use App\Controllers\PreflightController;
use App\Controllers\WhatsAppController;
use App\Controllers\WhatsAppSettingsController;
use App\Controllers\WhatsAppWebhookController;

// --- Authentification ---------------------------------------------------
$router->get('login',  [AuthController::class, 'showLogin'], ['guest']);
$router->post('login', [AuthController::class, 'login'],     ['guest']);
$router->post('logout', [AuthController::class, 'logout'],   ['auth']);
$router->get('password/forgot',  [PasswordResetController::class, 'showForgot'], ['guest']);
$router->post('password/forgot', [PasswordResetController::class, 'sendLink'],   ['guest']);
$router->get('password/reset',   [PasswordResetController::class, 'showReset'],  ['guest']);
$router->post('password/reset',  [PasswordResetController::class, 'reset'],      ['guest']);

// --- Tableau de bord ----------------------------------------------------
$router->get('', [DashboardController::class, 'index'], ['auth']);

// --- Profil -------------------------------------------------------------
$router->get('profile',           [ProfileController::class, 'show'],     ['auth']);
$router->post('profile',          [ProfileController::class, 'update'],   ['auth']);
$router->post('profile/password', [ProfileController::class, 'password'], ['auth']);
$router->post('profile/theme',    [ProfileController::class, 'theme'],    ['auth']);

// --- Notifications ------------------------------------------------------
$router->get('notifications',              [NotificationController::class, 'index'],   ['auth']);
$router->get('notifications/feed',         [NotificationController::class, 'feed'],    ['auth']);
$router->post('notifications/read-all',    [NotificationController::class, 'readAll'], ['auth']);
$router->post('notifications/{id}/read',   [NotificationController::class, 'read'],    ['auth']);

// --- Utilisateurs & rôles -----------------------------------------------
$router->get('users',                 [UserController::class, 'index'],    ['auth', 'can:users.view']);
$router->get('users/create',          [UserController::class, 'create'],   ['auth', 'can:users.manage']);
$router->post('users',                [UserController::class, 'store'],    ['auth', 'can:users.manage']);
$router->get('users/{id}/edit',       [UserController::class, 'edit'],     ['auth', 'can:users.manage']);
$router->post('users/{id}',           [UserController::class, 'update'],   ['auth', 'can:users.manage']);
$router->post('users/{id}/toggle',    [UserController::class, 'toggle'],   ['auth', 'can:users.manage']);
$router->post('users/{id}/unlock',    [UserController::class, 'unlock'],   ['auth', 'can:users.manage']);
$router->post('users/{id}/password',  [UserController::class, 'password'], ['auth', 'can:users.manage']);
$router->post('users/{id}/delete',    [UserController::class, 'delete'],   ['auth', 'can:users.manage']);
$router->get('roles',                 [RoleController::class, 'index'],    ['auth', 'can:users.view']);
$router->get('roles/create',          [RoleController::class, 'create'],   ['auth', 'can:users.manage']);
$router->post('roles',                [RoleController::class, 'store'],    ['auth', 'can:users.manage']);
$router->get('roles/{id}/edit',       [RoleController::class, 'edit'],     ['auth', 'can:users.manage']);
$router->post('roles/{id}',           [RoleController::class, 'update'],   ['auth', 'can:users.manage']);
$router->post('roles/{id}/delete',    [RoleController::class, 'delete'],   ['auth', 'can:users.manage']);

// --- Paramètres ---------------------------------------------------------
$router->get('settings',               [SettingsController::class, 'index'],       ['auth', 'can:settings.manage']);
$router->post('settings/taxes',        [SettingsController::class, 'saveTax'],     ['auth', 'can:settings.manage']);
$router->post('settings/mail-test',    [SettingsController::class, 'testMail'],    ['auth', 'can:settings.manage']);
$router->post('settings/image-remove', [SettingsController::class, 'removeImage'], ['auth', 'can:settings.manage']);
$router->get('settings/{slug}',        [SettingsController::class, 'show'],        ['auth', 'can:settings.manage']);
$router->post('settings/{slug}',       [SettingsController::class, 'save'],        ['auth', 'can:settings.manage']);

// --- Journal & système --------------------------------------------------
$router->get('logs',          [ActivityLogController::class, 'index'], ['auth', 'can:logs.view']);
$router->get('logs/export',   [ActivityLogController::class, 'export'], ['auth', 'can:logs.view']);

// ---- Phase 8 — Avancé : sauvegardes, tâches planifiées, export, analyses
$router->get('backups',                [BackupController::class, 'index'],           ['auth', 'can:backups.manage']);
$router->post('backups',               [BackupController::class, 'store'],           ['auth', 'can:backups.manage']);
$router->post('backups/import',        [BackupController::class, 'import'],          ['auth', 'can:backups.manage']);
$router->post('backups/run-tasks',     [BackupController::class, 'runTasks'],        ['auth', 'can:backups.manage']);
$router->post('backups/token',         [BackupController::class, 'regenerateToken'], ['auth', 'can:backups.manage']);
$router->get('backups/{id}/download',  [BackupController::class, 'download'],        ['auth', 'can:backups.manage']);
$router->post('backups/{id}/restore',  [BackupController::class, 'restore'],         ['auth', 'can:backups.manage']);
$router->post('backups/{id}/delete',   [BackupController::class, 'delete'],          ['auth', 'can:backups.manage']);
$router->get('cron/{slug}',            [BackupController::class, 'cron']);
$router->get('exports',                [ExportController::class, 'index'],           ['auth', 'can:data.export']);
$router->post('exports',               [ExportController::class, 'download'],        ['auth', 'can:data.export']);
$router->get('analytics',              [AnalyticsController::class, 'index'],        ['auth', 'can:analytics.view']);
$router->get('system/status', [SystemController::class, 'status'],     ['auth', 'can:settings.manage']);
$router->get('system/reset',  [SystemController::class, 'reset'],      ['auth', 'can:system.reset']);
$router->post('system/reset', [SystemController::class, 'resetRun'],   ['auth', 'can:system.reset']);

/* ======================================================================
   Phase 3 — Gestion commerciale
   ====================================================================== */

// --- Recherche globale --------------------------------------------------
$router->get('search', [SearchController::class, 'index'], ['auth']);

// --- Clients ------------------------------------------------------------
$router->get('customers',                         [CustomerController::class, 'index'],        ['auth', 'can:customers.view']);
$router->get('customers/lookup',                  [CustomerController::class, 'lookup'],       ['auth', 'can:customers.view']);
$router->get('customers/export',                  [CustomerController::class, 'export'],       ['auth', 'can:customers.export']);
$router->get('customers/import',                  [CustomerController::class, 'importForm'],   ['auth', 'can:customers.import']);
$router->post('customers/import',                 [CustomerController::class, 'import'],       ['auth', 'can:customers.import']);
$router->get('customers/import-template',         [CustomerController::class, 'template'],     ['auth', 'can:customers.import']);
$router->get('customers/groups',                  [CustomerController::class, 'groupsIndex'],  ['auth', 'can:customers.view']);
$router->post('customers/groups',                 [CustomerController::class, 'saveGroup'],    ['auth', 'can:customers.edit']);
$router->post('customers/groups/{id}/delete',     [CustomerController::class, 'deleteGroup'],  ['auth', 'can:customers.delete']);
$router->get('customers/create',                  [CustomerController::class, 'create'],       ['auth', 'can:customers.create']);
$router->post('customers',                        [CustomerController::class, 'store'],        ['auth', 'can:customers.create']);
$router->get('customers/{id}',                    [CustomerController::class, 'show'],         ['auth', 'can:customers.view']);
$router->get('customers/{id}/edit',               [CustomerController::class, 'edit'],         ['auth', 'can:customers.edit']);
$router->post('customers/{id}',                   [CustomerController::class, 'update'],       ['auth', 'can:customers.edit']);
$router->post('customers/{id}/delete',            [CustomerController::class, 'delete'],       ['auth', 'can:customers.delete']);
$router->get('customers/{id}/statement',          [CustomerController::class, 'statement'],    ['auth', 'can:customers.view']);
$router->post('customers/{id}/files',             [CustomerController::class, 'uploadFile'],   ['auth', 'can:customers.edit']);
$router->get('customers/{id}/files/{id2}',        [CustomerController::class, 'downloadFile'], ['auth', 'can:customers.view']);
$router->post('customers/{id}/files/{id2}/delete',[CustomerController::class, 'deleteFile'],   ['auth', 'can:customers.edit']);
$router->post('customers/{id}/loyalty',           [CustomerController::class, 'loyalty'],      ['auth', 'can:customers.edit']);
$router->post('customers/{id}/prices',            [CustomerController::class, 'savePrice'],    ['auth', 'can:customers.edit']);
$router->post('customers/{id}/prices/{id2}/delete', [CustomerController::class, 'deletePrice'], ['auth', 'can:customers.edit']);

// --- Registre des cachets (justificatifs légaux) ------------------------
$router->get('stamps',                             [StampController::class, 'index'],     ['auth', 'can:stamps.view']);
$router->get('stamps/export',                      [StampController::class, 'export'],    ['auth', 'can:stamps.view', 'can:reports.export']);
$router->get('stamps/create',                      [StampController::class, 'create'],    ['auth', 'can:stamps.manage']);
$router->post('stamps',                            [StampController::class, 'store'],     ['auth', 'can:stamps.manage']);
$router->get('stamps/{id}',                        [StampController::class, 'show'],      ['auth', 'can:stamps.view']);
$router->get('stamps/{id}/edit',                   [StampController::class, 'edit'],      ['auth', 'can:stamps.manage']);
$router->post('stamps/{id}',                       [StampController::class, 'update'],    ['auth', 'can:stamps.manage']);
$router->get('stamps/{id}/print',                  [StampController::class, 'print'],     ['auth', 'can:stamps.view']);
$router->post('stamps/{id}/documents',             [StampController::class, 'upload'],    ['auth', 'can:stamps.manage']);
$router->post('stamps/{id}/attach',                [StampController::class, 'attach'],    ['auth', 'can:stamps.manage']);
$router->get('stamps/{id}/documents/{id2}',        [StampController::class, 'document'],  ['auth', 'can:stamps.view']);
$router->post('stamps/{id}/documents/{id2}/detach',[StampController::class, 'detach'],    ['auth', 'can:stamps.manage']);
$router->post('stamps/{id}/proof',                 [StampController::class, 'proof'],     ['auth', 'can:stamps.manage']);
$router->get('stamps/{id}/proof',                  [StampController::class, 'proofFile'], ['auth', 'can:stamps.view']);
$router->post('stamps/{id}/verify',                [StampController::class, 'verify'],    ['auth', 'can:stamps.verify']);
$router->post('stamps/{id}/deliver',               [StampController::class, 'deliver'],   ['auth', 'can:stamps.verify']);
$router->post('stamps/{id}/cancel',                [StampController::class, 'cancel'],    ['auth', 'can:stamps.manage']);

// --- Fournisseurs -------------------------------------------------------
$router->get('suppliers',                          [SupplierController::class, 'index'],       ['auth', 'can:suppliers.view']);
$router->get('suppliers/lookup',                   [SupplierController::class, 'lookup'],      ['auth', 'can:suppliers.view']);
$router->get('suppliers/export',                   [SupplierController::class, 'export'],      ['auth', 'can:suppliers.view']);
$router->get('suppliers/create',                   [SupplierController::class, 'create'],      ['auth', 'can:suppliers.create']);
$router->post('suppliers',                         [SupplierController::class, 'store'],       ['auth', 'can:suppliers.create']);
$router->get('suppliers/{id}/statement',           [PurchaseController::class, 'statement'],   ['auth', 'can:purchases.view']);
$router->get('suppliers/{id}',                     [SupplierController::class, 'show'],        ['auth', 'can:suppliers.view']);
$router->get('suppliers/{id}/edit',                [SupplierController::class, 'edit'],        ['auth', 'can:suppliers.edit']);
$router->post('suppliers/{id}',                    [SupplierController::class, 'update'],      ['auth', 'can:suppliers.edit']);
$router->post('suppliers/{id}/delete',             [SupplierController::class, 'delete'],      ['auth', 'can:suppliers.delete']);
$router->post('suppliers/{id}/prices',             [SupplierController::class, 'savePrice'],   ['auth', 'can:suppliers.edit']);
$router->post('suppliers/{id}/prices/{id2}/delete',[SupplierController::class, 'deletePrice'], ['auth', 'can:suppliers.edit']);

// --- Catégories ---------------------------------------------------------
$router->get('categories',              [CategoryController::class, 'index'],  ['auth', 'can:products.view']);
$router->post('categories',             [CategoryController::class, 'save'],   ['auth', 'can:products.edit']);
$router->post('categories/{id}/delete', [CategoryController::class, 'delete'], ['auth', 'can:products.delete']);

// --- Produits & services ------------------------------------------------
$router->get('products',                 [ProductController::class, 'index'],      ['auth', 'can:products.view']);
$router->get('products/lookup',          [ProductController::class, 'lookup'],     ['auth', 'can:products.view']);
$router->get('products/export',          [ProductController::class, 'export'],     ['auth', 'can:products.export']);
$router->get('products/import',          [ProductController::class, 'importForm'], ['auth', 'can:products.import']);
$router->post('products/import',         [ProductController::class, 'import'],     ['auth', 'can:products.import']);
$router->get('products/import-template', [ProductController::class, 'template'],   ['auth', 'can:products.import']);
$router->post('products/delete-all',      [ProductController::class, 'deleteAll'],   ['auth', 'can:products.delete']);
$router->post('products/fetch-images',    [ProductController::class, 'fetchImages'], ['auth', 'can:products.import']);
$router->get('products/create',          [ProductController::class, 'create'],     ['auth', 'can:products.create']);
$router->post('products',                [ProductController::class, 'store'],      ['auth', 'can:products.create']);
$router->get('products/{id}',            [ProductController::class, 'show'],       ['auth', 'can:products.view']);
$router->get('products/{id}/edit',       [ProductController::class, 'edit'],       ['auth', 'can:products.edit']);
$router->post('products/{id}',           [ProductController::class, 'update'],     ['auth', 'can:products.edit']);
$router->post('products/{id}/delete',    [ProductController::class, 'delete'],     ['auth', 'can:products.delete']);

// --- Packs --------------------------------------------------------------
$router->get('packs',              [PackController::class, 'index'],  ['auth', 'can:packs.view']);
$router->get('packs/lookup',       [PackController::class, 'lookup'], ['auth', 'can:packs.view']);
$router->get('packs/create',       [PackController::class, 'create'], ['auth', 'can:packs.manage']);
$router->post('packs',             [PackController::class, 'store'],  ['auth', 'can:packs.manage']);
$router->get('packs/{id}',         [PackController::class, 'show'],   ['auth', 'can:packs.view']);
$router->get('packs/{id}/edit',    [PackController::class, 'edit'],   ['auth', 'can:packs.manage']);
$router->post('packs/{id}',        [PackController::class, 'update'], ['auth', 'can:packs.manage']);
$router->post('packs/{id}/delete', [PackController::class, 'delete'], ['auth', 'can:packs.manage']);

// --- Matières -----------------------------------------------------------
$router->get('materials',              [MaterialController::class, 'index'],  ['auth', 'can:stock.view']);
$router->get('materials/lookup',       [MaterialController::class, 'lookup'], ['auth', 'can:stock.view']);
$router->get('materials/export',       [MaterialController::class, 'export'], ['auth', 'can:stock.view']);
$router->get('materials/create',       [MaterialController::class, 'create'], ['auth', 'can:stock.materials']);
$router->post('materials',             [MaterialController::class, 'store'],  ['auth', 'can:stock.materials']);
$router->get('materials/{id}',         [MaterialController::class, 'show'],   ['auth', 'can:stock.view']);
$router->get('materials/{id}/edit',    [MaterialController::class, 'edit'],   ['auth', 'can:stock.materials']);
$router->post('materials/{id}',        [MaterialController::class, 'update'], ['auth', 'can:stock.materials']);
$router->post('materials/{id}/delete', [MaterialController::class, 'delete'], ['auth', 'can:stock.materials']);

// --- Stock --------------------------------------------------------------
$router->get('stock',                          [StockController::class, 'index'],           ['auth', 'can:stock.view']);
$router->get('stock/movements',                [StockController::class, 'movements'],       ['auth', 'can:stock.view']);
$router->get('stock/movements/export',         [StockController::class, 'exportMovements'], ['auth', 'can:stock.view']);
$router->get('stock/movements/create',         [StockController::class, 'createMovement'],  ['auth', 'can:stock.movements']);
$router->post('stock/movements',               [StockController::class, 'storeMovement'],   ['auth', 'can:stock.movements']);
$router->get('stock/inventories',              [StockController::class, 'inventories'],     ['auth', 'can:stock.view']);
$router->post('stock/inventories',             [StockController::class, 'startInventory'],  ['auth', 'can:stock.inventory']);
$router->get('stock/inventories/{id}',         [StockController::class, 'showInventory'],   ['auth', 'can:stock.view']);
$router->post('stock/inventories/{id}',        [StockController::class, 'saveInventory'],   ['auth', 'can:stock.movements']);
$router->post('stock/inventories/{id}/cancel', [StockController::class, 'cancelInventory'], ['auth', 'can:stock.inventory']);

/* ======================================================================
   Phase 4 — Point de vente, ventes et caisse
   ====================================================================== */
$router->get('pos',                       [PosController::class, 'index'],       ['auth', 'can:pos.access']);
$router->get('pos/products',              [PosController::class, 'products'],    ['auth', 'can:pos.access']);
$router->post('pos/prices',               [PosController::class, 'prices'],      ['auth', 'can:pos.access']);
$router->get('pos/customer/{id}',         [PosController::class, 'customer'],    ['auth', 'can:pos.access']);
$router->post('pos/checkout',             [PosController::class, 'checkout'],    ['auth', 'can:pos.access']);
$router->post('pos/suspend',              [PosController::class, 'suspend'],     ['auth', 'can:pos.access']);
$router->get('pos/drafts',                [PosController::class, 'drafts'],      ['auth', 'can:pos.access']);
$router->get('pos/drafts/{id}',           [PosController::class, 'resume'],      ['auth', 'can:pos.access']);
$router->post('pos/drafts/{id}/delete',   [PosController::class, 'deleteDraft'], ['auth', 'can:pos.access']);
$router->get('pos/recent',                [PosController::class, 'recent'],      ['auth', 'can:pos.access']);
$router->get('pos/display',               [PosController::class, 'display'],     ['auth', 'can:pos.access']);
$router->get('pos/report',                [PosController::class, 'report'],      ['auth', 'can:pos.access']);
$router->post('pos/cash-movement',        [PosController::class, 'cashMovement'],['auth', 'can:pos.access']);
$router->post('pos/drawer',               [PosController::class, 'drawer'],      ['auth', 'can:pos.drawer']);
$router->post('pos/quote',                [PosController::class, 'quote'],       ['auth', 'can:pos.access']);

$router->get('sales',                [SaleController::class, 'index'],       ['auth', 'can:pos.access']);
$router->get('sales/export',         [SaleController::class, 'export'],      ['auth', 'can:pos.access']);
$router->get('sales/{id}',           [SaleController::class, 'show'],        ['auth', 'can:pos.access']);
// --- Bons de retrait / reçus d'acompte ----------------------------------
// Bons de livraison
$router->get('deliveries',               [DeliveryNoteController::class, 'index'],   ['auth', 'can:deliveries.view']);
$router->get('deliveries/create',        [DeliveryNoteController::class, 'create'],  ['auth', 'can:deliveries.manage']);
$router->post('deliveries',              [DeliveryNoteController::class, 'store'],   ['auth', 'can:deliveries.manage']);
$router->get('deliveries/{id}',          [DeliveryNoteController::class, 'show'],    ['auth', 'can:deliveries.view']);
$router->get('deliveries/{id}/print',    [DeliveryNoteController::class, 'print'],   ['auth', 'can:deliveries.view']);
$router->post('deliveries/{id}/ship',    [DeliveryNoteController::class, 'ship'],    ['auth', 'can:deliveries.manage']);
$router->post('deliveries/{id}/deliver', [DeliveryNoteController::class, 'deliver'], ['auth', 'can:deliveries.manage']);
$router->post('deliveries/{id}/email',   [DeliveryNoteController::class, 'email'],   ['auth', 'can:deliveries.manage']);
$router->post('deliveries/{id}/cancel',  [DeliveryNoteController::class, 'cancel'],  ['auth', 'can:deliveries.cancel']);

$router->get('order-slips',               [OrderSlipController::class, 'index'],   ['auth', 'can:pos.access']);
$router->get('order-slips/create',        [OrderSlipController::class, 'create'],  ['auth', 'can:pos.access']);
$router->post('order-slips',              [OrderSlipController::class, 'store'],   ['auth', 'can:pos.access']);
$router->get('order-slips/{id}',          [OrderSlipController::class, 'show'],    ['auth', 'can:pos.access']);
$router->get('order-slips/{id}/print',    [OrderSlipController::class, 'print'],   ['auth', 'can:pos.access']);
$router->get('order-slips/{id}/ticket',   [OrderSlipController::class, 'ticket'],  ['auth', 'can:pos.access']);
$router->post('order-slips/{id}/collect', [OrderSlipController::class, 'collect'], ['auth', 'can:pos.access']);
$router->post('order-slips/{id}/cancel',  [OrderSlipController::class, 'cancel'],  ['auth', 'can:pos.cancel']);
$router->get('sales/{id}/receipt',   [SaleController::class, 'receipt'],     ['auth', 'can:pos.access']);
$router->get('sales/{id}/print',     [SaleController::class, 'printA4'],     ['auth', 'can:pos.access']);
$router->post('sales/{id}/cancel',   [SaleController::class, 'cancel'],      ['auth', 'can:pos.cancel']);
$router->get('sales/{id}/return',    [SaleController::class, 'returnForm'],  ['auth', 'can:pos.refund']);
$router->post('sales/{id}/return',   [SaleController::class, 'returnStore'], ['auth', 'can:pos.refund']);

$router->get('cash',                 [CashController::class, 'index'],    ['auth', 'can:cash.view']);
$router->post('cash/open',           [CashController::class, 'open'],     ['auth', 'can:cash.open']);
$router->post('cash/movements',      [CashController::class, 'movement'], ['auth', 'can:cash.movements']);
$router->post('cash/close',          [CashController::class, 'close'],    ['auth', 'can:cash.close']);
$router->get('cash/sessions',        [CashController::class, 'sessions'], ['auth', 'can:cash.view']);
$router->get('cash/sessions/{id}',   [CashController::class, 'show'],     ['auth', 'can:cash.view']);

/* ======================================================================
   Phase 5 — Devis, factures, avoirs, encaissements, documents PDF
   ====================================================================== */

// --- Outils communs des documents --------------------------------------
$router->get('documents/catalog',               [DocumentController::class, 'catalog'], ['auth']);
$router->post('documents/prices',               [DocumentController::class, 'prices'],  ['auth']);
$router->post('documents/compute',              [DocumentController::class, 'compute'], ['auth']);
$router->get('documents/{slug}/{id}/pdf',       [DocumentController::class, 'pdf'],     ['auth']);
$router->get('documents/{slug}/{id}/preview',   [DocumentController::class, 'preview'], ['auth']);
$router->post('documents/{slug}/{id}/email',    [DocumentController::class, 'email'],   ['auth']);
$router->post('documents/{slug}/{id}/whatsapp', [DocumentController::class, 'whatsapp'],['auth']);
$router->post('documents/{slug}/{id}/revoke',   [DocumentController::class, 'revoke'],  ['auth']);

// --- Consultation publique (lien sécurisé envoyé au client) -------------
$router->get('d/{slug}',         [PublicDocumentController::class, 'show']);
$router->get('t/{slug}',         [TrackingController::class, 'show']);
$router->get('d/{slug}/html',    [PublicDocumentController::class, 'html']);
$router->get('d/{slug}/pdf',     [PublicDocumentController::class, 'pdf']);
$router->post('d/{slug}/accept', [PublicDocumentController::class, 'accept']);

// --- Devis --------------------------------------------------------------
$router->get('quotations',                       [QuotationController::class, 'index'],     ['auth', 'can:quotations.view']);
$router->get('quotations/create',                [QuotationController::class, 'create'],    ['auth', 'can:quotations.create']);
$router->post('quotations',                      [QuotationController::class, 'store'],     ['auth', 'can:quotations.create']);
$router->get('quotations/{id}',                  [QuotationController::class, 'show'],      ['auth', 'can:quotations.view']);
$router->get('quotations/{id}/edit',             [QuotationController::class, 'edit'],      ['auth', 'can:quotations.edit']);
$router->post('quotations/{id}',                 [QuotationController::class, 'update'],    ['auth', 'can:quotations.edit']);
$router->post('quotations/{id}/status',          [QuotationController::class, 'status'],    ['auth', 'can:quotations.edit']);
$router->post('quotations/{id}/duplicate',       [QuotationController::class, 'duplicate'], ['auth', 'can:quotations.create']);
$router->post('quotations/{id}/delete',          [QuotationController::class, 'delete'],    ['auth', 'can:quotations.delete']);
$router->post('quotations/{id}/convert/{slug}',  [QuotationController::class, 'convert'],   ['auth', 'can:quotations.view']);

// --- Bons de commande ---------------------------------------------------
$router->get('sales-orders',               [SalesOrderController::class, 'index'],   ['auth', 'can:quotations.view']);
$router->get('sales-orders/{id}',          [SalesOrderController::class, 'show'],    ['auth', 'can:quotations.view']);
$router->post('sales-orders/{id}/status',  [SalesOrderController::class, 'status'],  ['auth', 'can:quotations.convert']);
$router->post('sales-orders/{id}/invoice', [SalesOrderController::class, 'invoice'], ['auth', 'can:invoices.create']);

// --- Factures -----------------------------------------------------------
$router->get('invoices',                    [InvoiceController::class, 'index'],    ['auth', 'can:invoices.view']);
$router->get('invoices/export',             [InvoiceController::class, 'export'],   ['auth', 'can:invoices.view']);
$router->get('invoices/create',             [InvoiceController::class, 'create'],   ['auth', 'can:invoices.create']);
$router->post('invoices',                   [InvoiceController::class, 'store'],    ['auth', 'can:invoices.create']);
$router->get('invoices/{id}',               [InvoiceController::class, 'show'],     ['auth', 'can:invoices.view']);
$router->get('invoices/{id}/edit',          [InvoiceController::class, 'edit'],     ['auth', 'can:invoices.edit']);
$router->post('invoices/{id}',              [InvoiceController::class, 'update'],   ['auth', 'can:invoices.edit']);
$router->post('invoices/{id}/validate',     [InvoiceController::class, 'validate'], ['auth', 'can:invoices.validate']);
$router->post('invoices/{id}/delete',       [InvoiceController::class, 'delete'],   ['auth', 'can:invoices.edit']);
$router->post('invoices/{id}/cancel',       [InvoiceController::class, 'cancel'],   ['auth', 'can:invoices.cancel']);
$router->post('invoices/{id}/remind',       [InvoiceController::class, 'remind'],   ['auth', 'can:invoices.view']);
$router->post('sales/{id}/invoice',         [InvoiceController::class, 'fromSale'], ['auth', 'can:invoices.create']);
$router->post('sales/{id}/customer',        [SaleController::class, 'changeCustomer'], ['auth', 'can:invoices.create']);

// --- Avoirs -------------------------------------------------------------
$router->get('credit-notes',                [CreditNoteController::class, 'index'],  ['auth', 'can:invoices.view']);
$router->get('credit-notes/{id}',           [CreditNoteController::class, 'show'],   ['auth', 'can:invoices.view']);
$router->get('invoices/{id}/credit-note',   [CreditNoteController::class, 'create'], ['auth', 'can:invoices.credit_note']);
$router->post('invoices/{id}/credit-note',  [CreditNoteController::class, 'store'],  ['auth', 'can:invoices.credit_note']);
$router->post('credit-notes/{id}/apply',    [CreditNoteController::class, 'apply'],  ['auth', 'can:invoices.credit_note']);
$router->post('credit-notes/{id}/refund',   [CreditNoteController::class, 'refund'], ['auth', 'can:payments.refund']);

// --- Encaissements ------------------------------------------------------
$router->get('payments',                 [PaymentController::class, 'index'],    ['auth', 'can:payments.view']);
$router->get('payments/export',          [PaymentController::class, 'export'],   ['auth', 'can:payments.view']);
$router->get('payments/create',          [PaymentController::class, 'create'],   ['auth', 'can:payments.create']);
$router->post('payments',                [PaymentController::class, 'store'],    ['auth', 'can:payments.create']);
$router->get('payments/{id}',            [PaymentController::class, 'show'],     ['auth', 'can:payments.view']);
$router->post('payments/{id}/allocate',  [PaymentController::class, 'allocate'], ['auth', 'can:payments.create']);
$router->post('payments/{id}/cancel',    [PaymentController::class, 'cancel'],   ['auth', 'can:payments.cancel']);

// --- Phase 6 : ERP impression --------------------------------------------
// Calculateurs de coûts (routes spécifiques avant calculator/{slug})
$router->get('calculator',                        [CalculatorController::class, 'index'],          ['auth', 'can:calculator.use']);
$router->get('calculator/estimates',              [CalculatorController::class, 'estimates'],      ['auth', 'can:calculator.use']);
$router->get('calculator/estimates/{id}',         [CalculatorController::class, 'estimate'],       ['auth', 'can:calculator.use']);
$router->post('calculator/estimates/{id}/quote',  [CalculatorController::class, 'toQuote'],        ['auth', 'can:quotations.create']);
$router->post('calculator/estimates/{id}/product',[CalculatorController::class, 'toProduct'],      ['auth', 'can:products.create']);
$router->post('calculator/estimates/{id}/delete', [CalculatorController::class, 'deleteEstimate'], ['auth', 'can:calculator.use']);
$router->get('calculator/settings',               [CalculatorController::class, 'settings'],       ['auth', 'can:calculator.settings']);
$router->post('calculator/settings',              [CalculatorController::class, 'saveSettings'],   ['auth', 'can:calculator.settings']);
$router->get('calculator/{slug}',                 [CalculatorController::class, 'show'],           ['auth', 'can:calculator.use']);
$router->post('calculator/{slug}/compute',        [CalculatorController::class, 'compute'],        ['auth', 'can:calculator.use']);
$router->post('calculator/{slug}/save',           [CalculatorController::class, 'save'],           ['auth', 'can:calculator.use']);

// Machines et maintenance
$router->get('machines',                       [MachineController::class, 'index'],           ['auth', 'can:machines.view']);
$router->get('machines/create',                [MachineController::class, 'create'],          ['auth', 'can:machines.manage']);
$router->post('machines',                      [MachineController::class, 'store'],           ['auth', 'can:machines.manage']);
$router->get('machines/maintenance',           [MachineController::class, 'maintenance'],     ['auth', 'can:machines.view']);
$router->get('machines/{id}',                  [MachineController::class, 'show'],            ['auth', 'can:machines.view']);
$router->get('machines/{id}/edit',             [MachineController::class, 'edit'],            ['auth', 'can:machines.manage']);
$router->post('machines/{id}',                 [MachineController::class, 'update'],          ['auth', 'can:machines.manage']);
$router->post('machines/{id}/delete',          [MachineController::class, 'delete'],          ['auth', 'can:machines.manage']);
$router->post('machines/{id}/maintenance',     [MachineController::class, 'maintenanceStore'],['auth', 'can:machines.maintenance']);
$router->post('machines/{id}/downtime',        [MachineController::class, 'downtimeStart'],   ['auth', 'can:machines.maintenance']);
$router->post('machines/{id}/downtime/end',    [MachineController::class, 'downtimeEnd'],     ['auth', 'can:machines.maintenance']);
$router->post('machines/{id}/usage',           [MachineController::class, 'usageStore'],      ['auth', 'can:production.status']);

// Production
// Smart File Preflight (contrôle des fichiers d'impression)
$router->get('preflight',                                   [PreflightController::class, 'index'],              ['auth', 'can:preflight.view']);
$router->post('preflight',                                  [PreflightController::class, 'store'],              ['auth', 'can:preflight.inspect']);
$router->post('preflight/locale',                           [PreflightController::class, 'locale'],             ['auth', 'can:preflight.view']);
$router->get('preflight/profiles',                          [PreflightController::class, 'profiles'],           ['auth', 'can:preflight.settings']);
$router->post('preflight/profiles',                         [PreflightController::class, 'profileStore'],       ['auth', 'can:preflight.settings']);
$router->post('preflight/profiles/{id}',                    [PreflightController::class, 'profileUpdate'],      ['auth', 'can:preflight.settings']);
$router->post('preflight/rules',                            [PreflightController::class, 'rules'],              ['auth', 'can:preflight.settings']);
$router->post('preflight/from-file/{id}',                   [PreflightController::class, 'fromProductionFile'], ['auth', 'can:preflight.inspect']);
$router->get('preflight/{id}',                              [PreflightController::class, 'show'],               ['auth', 'can:preflight.view']);
$router->get('preflight/{id}/file/{id2}',                   [PreflightController::class, 'file'],               ['auth', 'can:preflight.view']);
$router->get('preflight/{id}/thumb/{id2}',                  [PreflightController::class, 'thumb'],              ['auth', 'can:preflight.view']);
$router->post('preflight/{id}/thumb/{id2}',                 [PreflightController::class, 'thumb'],              ['auth', 'can:preflight.view']);
$router->get('preflight/{id}/report',                       [PreflightController::class, 'report'],             ['auth', 'can:preflight.view']);
$router->post('preflight/{id}/replace',                     [PreflightController::class, 'replace'],            ['auth', 'can:preflight.inspect']);
$router->post('preflight/{id}/correct',                     [PreflightController::class, 'correct'],            ['auth', 'can:preflight.inspect']);
$router->post('preflight/{id}/update',                      [PreflightController::class, 'update'],             ['auth', 'can:preflight.inspect']);
$router->post('preflight/{id}/reinspect',                   [PreflightController::class, 'reinspect'],          ['auth', 'can:preflight.inspect']);
$router->post('preflight/{id}/decide',                      [PreflightController::class, 'decide'],             ['auth', 'can:preflight.approve']);
$router->post('preflight/{id}/cancel',                      [PreflightController::class, 'cancel'],             ['auth', 'can:preflight.approve']);

// Smart imposition (feuilles)
$router->get('imposition',                                  [ImpositionController::class, 'index'],          ['auth', 'can:imposition.view']);
$router->post('imposition/create',                          [ImpositionController::class, 'store'],          ['auth', 'can:imposition.manage']);
$router->post('imposition/locale',                          [ImpositionController::class, 'locale'],         ['auth', 'can:imposition.view']);
$router->get('imposition/papers',                           [ImpositionController::class, 'papers'],         ['auth', 'can:imposition.settings']);
$router->post('imposition/papers',                          [ImpositionController::class, 'paperStore'],     ['auth', 'can:imposition.settings']);
$router->post('imposition/papers/{id}',                     [ImpositionController::class, 'paperUpdate'],    ['auth', 'can:imposition.settings']);
$router->post('imposition/from-production/{id}',            [ImpositionController::class, 'fromProduction'], ['auth', 'can:imposition.manage']);
$router->post('imposition/from-sale/{id}',                  [ImpositionController::class, 'fromSale'],       ['auth', 'can:imposition.manage']);
$router->get('imposition/items/{id}/file',                  [ImpositionController::class, 'file'],           ['auth', 'can:imposition.view']);
$router->get('imposition/{id}',                             [ImpositionController::class, 'show'],           ['auth', 'can:imposition.view']);
$router->get('imposition/{id}/sources',                     [ImpositionController::class, 'sources'],        ['auth', 'can:imposition.view']);
$router->get('imposition/{id}/sources/{slug}/{id2}',        [ImpositionController::class, 'source'],         ['auth', 'can:imposition.view']);
$router->post('imposition/{id}/save',                       [ImpositionController::class, 'save'],           ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/items',                      [ImpositionController::class, 'upload'],         ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/placeholders',               [ImpositionController::class, 'placeholder'],    ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/items/{id2}/back',           [ImpositionController::class, 'uploadBack'],     ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/items/{id2}/back-delete',    [ImpositionController::class, 'deleteBack'],     ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/items/{id2}/duplicate',      [ImpositionController::class, 'duplicateItem'],  ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/items/{id2}/delete',         [ImpositionController::class, 'deleteItem'],     ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/exports',                    [ImpositionController::class, 'export'],         ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/status',                     [ImpositionController::class, 'status'],         ['auth', 'can:imposition.view']);
$router->post('imposition/{id}/duplicate',                  [ImpositionController::class, 'duplicate'],      ['auth', 'can:imposition.manage']);
$router->post('imposition/{id}/delete',                     [ImpositionController::class, 'delete'],         ['auth', 'can:imposition.manage']);

// --- Assistant de design IA ------------------------------------------------
$router->get('ai',                                [AiController::class, 'home'],          ['auth', 'can:ai.view']);
$router->get('ai/projects',                       [AiController::class, 'projects'],      ['auth', 'can:ai.view']);
$router->post('ai/projects',                      [AiController::class, 'store'],         ['auth', 'can:ai.generate']);
$router->get('ai/projects/{id}',                  [AiController::class, 'show'],          ['auth', 'can:ai.view']);
$router->get('ai/projects/{id}/editor',           [AiController::class, 'editor'],        ['auth', 'can:ai.view']);
$router->post('ai/projects/{id}/settings',        [AiController::class, 'settings'],      ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/scene',           [AiController::class, 'scene'],         ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/duplicate',       [AiController::class, 'duplicate'],     ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/delete',          [AiController::class, 'delete'],        ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/upload',          [AiController::class, 'upload'],        ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/main',            [AiController::class, 'setMain'],       ['auth', 'can:ai.generate']);
$router->get('ai/projects/{id}/check',            [AiController::class, 'check'],         ['auth', 'can:ai.view']);
$router->post('ai/projects/{id}/versions',        [AiController::class, 'versionStore'],  ['auth', 'can:ai.generate']);
$router->post('ai/projects/{id}/send',            [AiController::class, 'send'],          ['auth', 'can:ai.approve']);
$router->post('ai/projects/{id}/decision',        [AiController::class, 'decision'],      ['auth', 'can:ai.approve']);
$router->post('ai/projects/{id}/unlock',          [AiController::class, 'unlock'],        ['auth', 'can:ai.approve']);
$router->post('ai/projects/{id}/production',      [AiController::class, 'production'],    ['auth', 'can:ai.approve']);
$router->post('ai/projects/{id}/template',        [AiController::class, 'templateStore'], ['auth', 'can:ai.generate']);
$router->get('ai/assets/{id}/file',               [AiController::class, 'file'],          ['auth', 'can:ai.view']);
$router->post('ai/assets/{id}/favorite',          [AiController::class, 'favorite'],      ['auth', 'can:ai.generate']);
$router->post('ai/assets/{id}/delete',            [AiController::class, 'deleteAsset'],   ['auth', 'can:ai.generate']);
$router->post('ai/jobs',                          [AiController::class, 'dispatch'],      ['auth', 'can:ai.generate']);
$router->post('ai/jobs/{id}/run',                 [AiController::class, 'run'],           ['auth', 'can:ai.generate']);
$router->get('ai/jobs/{id}',                      [AiController::class, 'job'],           ['auth', 'can:ai.view']);
$router->post('ai/prompt',                        [AiController::class, 'prompt'],        ['auth', 'can:ai.generate']);
$router->post('ai/from/{slug}/{id}',              [AiController::class, 'fromOrder'],     ['auth', 'can:ai.generate']);
$router->get('ai/editor',                         [AiController::class, 'editorHome'],    ['auth', 'can:ai.view']);
$router->get('ai/templates',                      [AiController::class, 'templates'],     ['auth', 'can:ai.view']);
$router->get('ai/templates/{id}/thumb',           [AiController::class, 'templateThumb'], ['auth', 'can:ai.view']);
$router->post('ai/templates/{id}/use',            [AiController::class, 'templateUse'],   ['auth', 'can:ai.generate']);
$router->post('ai/templates/{id}/{slug}',         [AiController::class, 'templateAction'],['auth', 'can:ai.generate']);
$router->get('ai/approvals',                      [AiController::class, 'approvals'],     ['auth', 'can:ai.view']);
$router->get('ai/usage',                          [AiController::class, 'usage'],         ['auth', 'can:ai.manage']);
$router->post('ai/usage/budgets',                 [AiController::class, 'saveBudgets'],   ['auth', 'can:ai.manage']);
$router->get('ai/providers',                      [AiController::class, 'providers'],     ['auth', 'can:ai.manage']);
$router->post('ai/providers/{id}',                [AiController::class, 'providerSave'],  ['auth', 'can:ai.manage']);
$router->post('ai/providers/{id}/test',           [AiController::class, 'providerTest'],  ['auth', 'can:ai.manage']);
$router->post('ai/models',                        [AiController::class, 'modelSave'],     ['auth', 'can:ai.manage']);
$router->post('ai/models/{id}',                   [AiController::class, 'modelSave'],     ['auth', 'can:ai.manage']);
$router->post('ai/models/{id}/delete',            [AiController::class, 'modelDelete'],   ['auth', 'can:ai.manage']);
$router->post('ai/locale',                        [AiController::class, 'locale'],        ['auth', 'can:ai.view']);
$router->get('ai/{slug}',                         [AiController::class, 'tool'],          ['auth', 'can:ai.view']);

// Validation client d'un design (lien sécurisé, sans connexion)
$router->get('a/{slug}',                          [AiPublicController::class, 'show']);
$router->get('a/{slug}/preview',                  [AiPublicController::class, 'preview']);
$router->post('a/{slug}/decision',                [AiPublicController::class, 'decision']);

// Auto nesting DTF & sticker
$router->get('nesting',                                  [NestingController::class, 'index'],            ['auth', 'can:nesting.view']);
$router->get('nesting/dtf',                              [NestingController::class, 'dtf'],              ['auth', 'can:nesting.view']);
$router->get('nesting/sticker',                          [NestingController::class, 'sticker'],          ['auth', 'can:nesting.view']);
$router->get('nesting/history',                          [NestingController::class, 'history'],          ['auth', 'can:nesting.view']);
$router->get('nesting/calculator',                       [NestingController::class, 'calculator'],       ['auth', 'can:nesting.view']);
$router->post('nesting/calculator',                      [NestingController::class, 'fromCalculator'],   ['auth', 'can:nesting.manage']);
$router->get('nesting/materials',                        [NestingController::class, 'materials'],        ['auth', 'can:nesting.settings']);
$router->post('nesting/materials',                       [NestingController::class, 'materialStore'],    ['auth', 'can:nesting.settings']);
$router->post('nesting/materials/{id}',                  [NestingController::class, 'materialUpdate'],   ['auth', 'can:nesting.settings']);
$router->post('nesting/create',                          [NestingController::class, 'store'],            ['auth', 'can:nesting.manage']);
$router->post('nesting/from-production/{id}',            [NestingController::class, 'fromProduction'],   ['auth', 'can:nesting.manage']);
$router->post('nesting/from-sale/{id}',                  [NestingController::class, 'fromSale'],         ['auth', 'can:nesting.manage']);
$router->get('nesting/items/{id}/file',                  [NestingController::class, 'file'],             ['auth', 'can:nesting.view']);
$router->get('nesting/{id}',                             [NestingController::class, 'show'],             ['auth', 'can:nesting.view']);
$router->get('nesting/{id}/data',                        [NestingController::class, 'data'],             ['auth', 'can:nesting.view']);
$router->get('nesting/{id}/sources',                     [NestingController::class, 'sources'],          ['auth', 'can:nesting.view']);
$router->get('nesting/{id}/sources/{slug}/{id2}',        [NestingController::class, 'source'],           ['auth', 'can:nesting.view']);
$router->post('nesting/{id}/save',                       [NestingController::class, 'save'],             ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/items',                      [NestingController::class, 'upload'],           ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/placeholders',               [NestingController::class, 'placeholder'],      ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/items/{id2}/duplicate',      [NestingController::class, 'duplicateItem'],    ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/items/{id2}/delete',         [NestingController::class, 'deleteItem'],       ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/exports',                    [NestingController::class, 'export'],           ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/produce',                    [NestingController::class, 'produce'],          ['auth', 'can:nesting.produce']);
$router->post('nesting/{id}/productions/{id2}/cancel',   [NestingController::class, 'cancelProduction'], ['auth', 'can:nesting.produce']);
$router->post('nesting/{id}/duplicate',                  [NestingController::class, 'duplicate'],        ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/archive',                    [NestingController::class, 'archive'],          ['auth', 'can:nesting.manage']);
$router->post('nesting/{id}/delete',                     [NestingController::class, 'delete'],           ['auth', 'can:nesting.manage']);

$router->get('production',                         [ProductionController::class, 'index'],       ['auth', 'can:production.view']);
$router->get('production/kanban',                  [ProductionController::class, 'kanban'],      ['auth', 'can:production.view']);
$router->get('production/calendar',                [ProductionController::class, 'calendar'],    ['auth', 'can:production.view']);
$router->get('production/consumption',             [ProductionController::class, 'consumption'], ['auth', 'can:production.view']);
$router->get('production/create',                  [ProductionController::class, 'create'],      ['auth', 'can:production.create']);
$router->post('production',                        [ProductionController::class, 'store'],       ['auth', 'can:production.create']);
$router->post('production/from/{slug}/{id}',       [ProductionController::class, 'from'],        ['auth', 'can:production.create']);
$router->get('production/files/{id}',              [ProductionController::class, 'file'],        ['auth']);
$router->post('production/files/{id}/delete',      [ProductionController::class, 'deleteFile'],  ['auth']);
$router->get('production/{id}',                    [ProductionController::class, 'show'],        ['auth', 'can:production.view']);
$router->get('production/{id}/edit',               [ProductionController::class, 'edit'],        ['auth', 'can:production.edit']);
$router->get('production/{id}/print',              [ProductionController::class, 'print'],       ['auth', 'can:production.view']);
$router->get('production/{id}/sheet',              [ProductionController::class, 'sheet'],       ['auth', 'can:production.view']);
$router->post('production/{id}/email',             [ProductionController::class, 'email'],       ['auth', 'can:production.status']);
$router->post('production/{id}',                   [ProductionController::class, 'update'],      ['auth', 'can:production.edit']);
$router->post('production/{id}/status',            [ProductionController::class, 'status'],      ['auth', 'can:production.status']);
$router->post('production/{id}/assign',            [ProductionController::class, 'assign'],      ['auth', 'can:production.edit']);
$router->post('production/{id}/items/{id2}/toggle',[ProductionController::class, 'toggleItem'],  ['auth', 'can:production.status']);
$router->post('production/{id}/files',             [ProductionController::class, 'upload'],      ['auth', 'can:production.status']);
$router->post('production/{id}/consume',           [ProductionController::class, 'consume'],     ['auth', 'can:production.status']);
$router->post('production/{id}/deduct',            [ProductionController::class, 'deduct'],      ['auth', 'can:production.status']);
$router->post('production/{id}/consumptions/{id2}/delete', [ProductionController::class, 'deleteConsumption'], ['auth', 'can:production.edit']);
$router->post('production/{id}/cancel',            [ProductionController::class, 'cancel'],      ['auth', 'can:production.status']);
$router->post('production/{id}/delete',            [ProductionController::class, 'delete'],      ['auth', 'can:production.delete']);

// Design
$router->get('design',                  [DesignController::class, 'index'],    ['auth', 'can:design.view']);
$router->get('design/create',           [DesignController::class, 'create'],   ['auth', 'can:design.manage']);
$router->post('design',                 [DesignController::class, 'store'],    ['auth', 'can:design.manage']);
$router->get('design/{id}',             [DesignController::class, 'show'],     ['auth', 'can:design.view']);
$router->get('design/{id}/edit',        [DesignController::class, 'edit'],     ['auth', 'can:design.manage']);
$router->post('design/{id}',            [DesignController::class, 'update'],   ['auth', 'can:design.manage']);
$router->post('design/{id}/status',     [DesignController::class, 'status'],   ['auth', 'can:design.manage']);
$router->post('design/{id}/revisions',  [DesignController::class, 'revision'], ['auth', 'can:design.manage']);
$router->post('design/{id}/feedback',   [DesignController::class, 'feedback'], ['auth', 'can:design.manage']);
$router->post('design/{id}/files',      [DesignController::class, 'upload'],   ['auth', 'can:design.manage']);
$router->post('design/{id}/delete',     [DesignController::class, 'delete'],   ['auth', 'can:design.manage']);

// Dépenses
$router->get('expenses',                          [ExpenseController::class, 'index'],          ['auth', 'can:expenses.view']);
$router->get('expenses/export',                   [ExpenseController::class, 'export'],         ['auth', 'can:reports.export']);
$router->get('expenses/create',                   [ExpenseController::class, 'create'],         ['auth', 'can:expenses.create']);
$router->post('expenses',                         [ExpenseController::class, 'store'],          ['auth', 'can:expenses.create']);
$router->get('expenses/analytics',                [ExpenseController::class, 'analytics'],      ['auth', 'can:expenses.view']);
$router->get('expenses/categories',               [ExpenseController::class, 'categories'],     ['auth', 'can:expenses.edit']);
$router->post('expenses/categories',              [ExpenseController::class, 'saveCategory'],   ['auth', 'can:expenses.edit']);
$router->get('expenses/recurring',                [ExpenseController::class, 'recurring'],      ['auth', 'can:expenses.view']);
$router->post('expenses/recurring',               [ExpenseController::class, 'saveRecurring'],  ['auth', 'can:expenses.edit']);
$router->post('expenses/recurring/{id}/generate', [ExpenseController::class, 'generate'],       ['auth', 'can:expenses.create']);
$router->post('expenses/recurring/{id}/delete',   [ExpenseController::class, 'deleteRecurring'],['auth', 'can:expenses.edit']);
$router->get('expenses/{id}/edit',                [ExpenseController::class, 'edit'],           ['auth', 'can:expenses.edit']);
$router->get('expenses/{id}/attachment',          [ExpenseController::class, 'attachment'],     ['auth', 'can:expenses.view']);
$router->post('expenses/{id}',                    [ExpenseController::class, 'update'],         ['auth', 'can:expenses.edit']);
$router->post('expenses/{id}/delete',             [ExpenseController::class, 'delete'],         ['auth', 'can:expenses.delete']);

// Achats fournisseurs
$router->get('purchases',                         [PurchaseController::class, 'index'],          ['auth', 'can:purchases.view']);
$router->get('purchases/price',                   [PurchaseController::class, 'price'],          ['auth', 'can:purchases.view']);
$router->get('purchases/create',                  [PurchaseController::class, 'create'],         ['auth', 'can:purchases.manage']);
$router->post('purchases',                        [PurchaseController::class, 'store'],          ['auth', 'can:purchases.manage']);
$router->get('purchases/invoices',                [PurchaseController::class, 'invoices'],       ['auth', 'can:purchases.view']);
$router->get('purchases/invoices/export',         [PurchaseController::class, 'exportInvoices'], ['auth', 'can:reports.export']);
$router->get('purchases/invoices/create',         [PurchaseController::class, 'createInvoice'],  ['auth', 'can:purchases.manage']);
$router->post('purchases/invoices',               [PurchaseController::class, 'storeInvoice'],   ['auth', 'can:purchases.manage']);
$router->get('purchases/invoices/{id}',           [PurchaseController::class, 'showInvoice'],    ['auth', 'can:purchases.view']);
$router->get('purchases/invoices/{id}/edit',      [PurchaseController::class, 'editInvoice'],    ['auth', 'can:purchases.manage']);
$router->get('purchases/invoices/{id}/attachment',[PurchaseController::class, 'attachment'],     ['auth', 'can:purchases.view']);
$router->post('purchases/invoices/{id}',          [PurchaseController::class, 'updateInvoice'],  ['auth', 'can:purchases.manage']);
$router->post('purchases/invoices/{id}/cancel',   [PurchaseController::class, 'cancelInvoice'],  ['auth', 'can:purchases.manage']);
$router->get('purchases/payments',                [PurchaseController::class, 'payments'],       ['auth', 'can:purchases.view']);
$router->post('purchases/payments',               [PurchaseController::class, 'pay'],            ['auth', 'can:purchases.pay']);
$router->post('purchases/payments/{id}/cancel',   [PurchaseController::class, 'cancelPayment'],  ['auth', 'can:purchases.pay']);
$router->get('purchases/returns',                 [PurchaseController::class, 'returns'],        ['auth', 'can:purchases.view']);
$router->get('purchases/returns/create',          [PurchaseController::class, 'createReturn'],   ['auth', 'can:purchases.manage']);
$router->post('purchases/returns',                [PurchaseController::class, 'storeReturn'],    ['auth', 'can:purchases.manage']);
$router->get('purchases/returns/{id}',            [PurchaseController::class, 'showReturn'],     ['auth', 'can:purchases.view']);
$router->post('purchases/returns/{id}/validate',  [PurchaseController::class, 'validateReturn'], ['auth', 'can:purchases.manage']);
$router->post('purchases/returns/{id}/cancel',    [PurchaseController::class, 'cancelReturn'],   ['auth', 'can:purchases.manage']);
$router->get('purchases/{id}',                    [PurchaseController::class, 'show'],           ['auth', 'can:purchases.view']);
$router->get('purchases/{id}/edit',               [PurchaseController::class, 'edit'],           ['auth', 'can:purchases.manage']);
$router->get('purchases/{id}/print',              [PurchaseController::class, 'print'],          ['auth', 'can:purchases.view']);
$router->post('purchases/{id}',                   [PurchaseController::class, 'update'],         ['auth', 'can:purchases.manage']);
$router->post('purchases/{id}/status',            [PurchaseController::class, 'status'],         ['auth', 'can:purchases.manage']);
$router->post('purchases/{id}/receive',           [PurchaseController::class, 'receive'],        ['auth', 'can:purchases.manage']);
$router->post('purchases/{id}/invoice',           [PurchaseController::class, 'toInvoice'],      ['auth', 'can:purchases.manage']);

// Dettes et rapports
$router->get('debts/customers',  [DebtController::class, 'customers'], ['auth', 'can:customers.view']);
$router->get('debts/suppliers',  [DebtController::class, 'suppliers'], ['auth', 'can:purchases.view']);
$router->get('reports',          [ReportController::class, 'index'],   ['auth', 'can:reports.view']);
$router->get('reports/{slug}',   [ReportController::class, 'show'],    ['auth', 'can:reports.view']);

// Messagerie WhatsApp unifiée (API WhatsApp Cloud de Meta)

// Webhook public : signature HMAC de Meta au lieu de la session et du jeton CSRF
$router->get('whatsapp/webhook',  [WhatsAppWebhookController::class, 'verify'],  ['webhook']);
$router->post('whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'], ['webhook']);

$waView = ['auth', 'can:whatsapp.view'];
$waReply = ['auth', 'can:whatsapp.reply'];
$router->get('whatsapp',                                     [WhatsAppController::class, 'index'],          $waView);
$router->get('whatsapp/dashboard',                           [WhatsAppController::class, 'dashboard'],      ['auth', 'can:whatsapp.analytics']);
$router->get('whatsapp/media/{id}',                          [WhatsAppController::class, 'media'],          $waView);
$router->get('whatsapp/api/conversations',                   [WhatsAppController::class, 'conversations'],  $waView);
$router->get('whatsapp/api/poll',                            [WhatsAppController::class, 'poll'],           $waView);
$router->get('whatsapp/api/conversations/{id}/messages',     [WhatsAppController::class, 'messages'],       $waView);
$router->get('whatsapp/api/conversations/{id}/panel',        [WhatsAppController::class, 'panel'],          $waView);
$router->get('whatsapp/api/conversations/{id}/history',      [WhatsAppController::class, 'history'],        $waView);
$router->get('whatsapp/api/conversations/{id}/draft-text',   [WhatsAppController::class, 'draftText'],      $waView);
$router->post('whatsapp/api/conversations/{id}/read',        [WhatsAppController::class, 'read'],           $waView);
$router->post('whatsapp/api/conversations/{id}/unread',      [WhatsAppController::class, 'unread'],         $waView);
$router->post('whatsapp/api/conversations/{id}/send',        [WhatsAppController::class, 'send'],           $waReply);
$router->post('whatsapp/api/conversations/{id}/send-file',   [WhatsAppController::class, 'sendFile'],       $waReply);
$router->post('whatsapp/api/conversations/{id}/send-template', [WhatsAppController::class, 'sendTemplate'], $waReply);
$router->post('whatsapp/api/conversations/{id}/send-document', [WhatsAppController::class, 'sendDocument'], $waReply);
$router->post('whatsapp/api/conversations/{id}/convert-quotation', [WhatsAppController::class, 'convertQuotation'], $waReply);
$router->post('whatsapp/api/conversations/{id}/assign',      [WhatsAppController::class, 'assign'],         $waReply);
$router->post('whatsapp/api/conversations/{id}/status',      [WhatsAppController::class, 'status'],         $waReply);
$router->post('whatsapp/api/conversations/{id}/priority',    [WhatsAppController::class, 'priority'],       $waReply);
$router->post('whatsapp/api/conversations/{id}/tags',        [WhatsAppController::class, 'tags'],           $waReply);
$router->post('whatsapp/api/conversations/{id}/notes',       [WhatsAppController::class, 'note'],           $waReply);
$router->post('whatsapp/api/conversations/{id}/notes/{id2}/delete', [WhatsAppController::class, 'deleteNote'], $waReply);
$router->post('whatsapp/api/conversations/{id}/followups',   [WhatsAppController::class, 'followup'],       $waReply);
$router->post('whatsapp/api/conversations/{id}/followups/{id2}/done', [WhatsAppController::class, 'followupDone'], $waReply);
$router->post('whatsapp/api/conversations/{id}/consent',     [WhatsAppController::class, 'consent'],        $waReply);
$router->post('whatsapp/api/conversations/{id}/customer',    [WhatsAppController::class, 'linkCustomer'],   $waReply);
$router->post('whatsapp/api/conversations/{id}/customer/create', [WhatsAppController::class, 'createCustomer'], $waReply);
$router->post('whatsapp/api/conversations/{id}/ai/analyze',  [WhatsAppController::class, 'analyze'],        $waReply);
$router->post('whatsapp/api/conversations/{id}/ai/quotation', [WhatsAppController::class, 'draftQuotation'], $waReply);
$router->post('whatsapp/api/messages/{id}/retry',            [WhatsAppController::class, 'retry'],          $waReply);
$router->post('whatsapp/api/messages/{id}/forward',          [WhatsAppController::class, 'forward'],        $waReply);
$router->post('whatsapp/api/start',                          [WhatsAppController::class, 'start'],          $waReply);
$router->post('whatsapp/locale',                             [WhatsAppController::class, 'locale'],         $waView);
$router->post('whatsapp/api/me',                             [WhatsAppController::class, 'me'],             $waView);

$waManage = ['auth', 'can:whatsapp.manage'];
$router->get('whatsapp/settings',                            [WhatsAppSettingsController::class, 'index'],         $waManage);
$router->post('whatsapp/settings/account',                   [WhatsAppSettingsController::class, 'saveAccount'],   $waManage);
$router->post('whatsapp/settings/account/{id}/test',         [WhatsAppSettingsController::class, 'testAccount'],   $waManage);
$router->post('whatsapp/settings/account/{id}/templates',    [WhatsAppSettingsController::class, 'syncTemplates'], $waManage);
$router->post('whatsapp/settings/automations/{slug}',        [WhatsAppSettingsController::class, 'saveAutomation'], $waManage);
$router->post('whatsapp/settings/tags',                      [WhatsAppSettingsController::class, 'saveTag'],       $waManage);
$router->post('whatsapp/settings/tags/{id}/delete',          [WhatsAppSettingsController::class, 'deleteTag'],     $waManage);
$router->post('whatsapp/settings/agents',                    [WhatsAppSettingsController::class, 'saveAgents'],    $waManage);
$router->post('whatsapp/settings/general',                   [WhatsAppSettingsController::class, 'saveGeneral'],   $waManage);
$router->post('whatsapp/settings/events/{id}/retry',         [WhatsAppSettingsController::class, 'retryEvent'],    $waManage);

// ------------------------------------------------------------------ BON DESIGNER PRO (bons A5 deux pages)
$router->get('bon-designer',                                [BonDesignerController::class, 'dashboard'],      ['auth', 'can:bon.view']);
$router->post('bon-designer/locale',                        [BonDesignerController::class, 'locale'],         ['auth', 'can:bon.view']);
$router->get('bon-designer/company',                        [BonDesignerController::class, 'company'],        ['auth', 'can:bon.settings']);
$router->post('bon-designer/company',                       [BonDesignerController::class, 'companySave'],    ['auth', 'can:bon.settings']);
$router->get('bon-designer/templates',                      [BonDesignerController::class, 'templates'],      ['auth', 'can:bon.design']);
$router->post('bon-designer/templates',                     [BonDesignerController::class, 'templateCreate'], ['auth', 'can:bon.design']);
$router->post('bon-designer/templates/import',              [BonDesignerController::class, 'templateImport'], ['auth', 'can:bon.design']);
$router->get('bon-designer/templates/{id}',                 [BonDesignerController::class, 'designer'],       ['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}',                [BonDesignerController::class, 'templateSave'],   ['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/preview',        [BonDesignerController::class, 'templatePreview'],['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/check',          [BonDesignerController::class, 'templateCheck'],  ['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/duplicate',      [BonDesignerController::class, 'templateDuplicate'],['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/archive',        [BonDesignerController::class, 'templateArchive'],['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/restore',        [BonDesignerController::class, 'templateRestore'],['auth', 'can:bon.design']);
$router->post('bon-designer/templates/{id}/delete',         [BonDesignerController::class, 'templateDelete'], ['auth', 'can:bon.design']);
$router->get('bon-designer/templates/{id}/export',          [BonDesignerController::class, 'templateExport'], ['auth', 'can:bon.design']);
$router->post('bon-designer/assets',                        [BonDesignerController::class, 'assetUpload'],    ['auth', 'can:bon.design']);
$router->get('bon-designer/asset',                          [BonDesignerController::class, 'assetShow'],      ['auth', 'can:bon.view']);
$router->get('bon-designer/series',                         [BonDesignerController::class, 'series'],         ['auth', 'can:bon.settings']);
$router->post('bon-designer/series',                        [BonDesignerController::class, 'seriesCreate'],   ['auth', 'can:bon.settings']);
$router->post('bon-designer/series/{id}',                   [BonDesignerController::class, 'seriesUpdate'],   ['auth', 'can:bon.settings']);
$router->post('bon-designer/series/{id}/delete',            [BonDesignerController::class, 'seriesDelete'],   ['auth', 'can:bon.settings']);
$router->get('bon-designer/series/{id}/preview',            [BonDesignerController::class, 'seriesPreview'],  ['auth', 'can:bon.generate']);
$router->get('bon-designer/batch',                          [BonDesignerController::class, 'batch'],          ['auth', 'can:bon.generate']);
$router->post('bon-designer/batch',                         [BonDesignerController::class, 'batchRun'],       ['auth', 'can:bon.generate']);
$router->get('bon-designer/generations/{id}',               [BonDesignerController::class, 'generation'],     ['auth', 'can:bon.view']);
$router->get('bon-designer/fill',                           [BonDesignerController::class, 'fill'],           ['auth', 'can:bon.generate']);
$router->post('bon-designer/fill',                          [BonDesignerController::class, 'fillSave'],       ['auth', 'can:bon.generate']);
$router->get('bon-designer/documents',                      [BonDesignerController::class, 'documents'],      ['auth', 'can:bon.view']);
$router->get('bon-designer/documents/{id}',                 [BonDesignerController::class, 'document'],       ['auth', 'can:bon.view']);
$router->post('bon-designer/documents/{id}/cancel',         [BonDesignerController::class, 'documentCancel'], ['auth', 'can:bon.generate']);
$router->post('bon-designer/documents/{id}/update',         [BonDesignerController::class, 'documentUpdate'], ['auth', 'can:bon.generate']);
$router->get('bon-designer/print',                          [BonDesignerController::class, 'print'],          ['auth', 'can:bon.view']);
$router->post('bon-designer/print',                         [BonDesignerController::class, 'print'],          ['auth', 'can:bon.view']);
$router->get('bon-designer/history',                        [BonDesignerController::class, 'history'],        ['auth', 'can:bon.view']);
$router->get('bon-designer/settings',                       [BonDesignerController::class, 'settings'],       ['auth', 'can:bon.settings']);
$router->post('bon-designer/settings',                      [BonDesignerController::class, 'settingsSave'],   ['auth', 'can:bon.settings']);

// SMART NUMBERING & SERIAL DESIGNER PRO
$router->get('serial',                                    [SerialController::class, 'dashboard'], ['auth', 'can:serial.view']);
$router->post('serial/locale',                             [SerialController::class, 'locale'], ['auth', 'can:serial.view']);
$router->get('serial/products',                           [SerialController::class, 'products'], ['auth', 'can:serial.view']);
$router->post('serial/products',                           [SerialController::class, 'productSave'], ['auth', 'can:serial.settings']);
$router->post('serial/products/{id}',                      [SerialController::class, 'productUpdate'], ['auth', 'can:serial.settings']);
$router->post('serial/products/{id}/delete',               [SerialController::class, 'productDelete'], ['auth', 'can:serial.settings']);
$router->get('serial/designer',                          [SerialController::class, 'openDesigner'], ['auth', 'can:serial.design']);
$router->get('serial/templates',                          [SerialController::class, 'templates'], ['auth', 'can:serial.view']);
$router->post('serial/templates',                          [SerialController::class, 'templateCreate'], ['auth', 'can:serial.design']);
$router->post('serial/templates/import',                   [SerialController::class, 'templateImport'], ['auth', 'can:serial.design']);
$router->get('serial/templates/{id}',                     [SerialController::class, 'designer'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}',                     [SerialController::class, 'templateSave'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}/preview',             [SerialController::class, 'templatePreview'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}/check',               [SerialController::class, 'templateCheck'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}/duplicate',           [SerialController::class, 'templateDuplicate'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}/default',             [SerialController::class, 'templateDefault'], ['auth', 'can:serial.design']);
$router->post('serial/templates/{id}/archive',             [SerialController::class, 'templateArchive'], ['auth', 'can:serial.design']);
$router->get('serial/templates/{id}/export',              [SerialController::class, 'templateExport'], ['auth', 'can:serial.design']);
$router->post('serial/assets',                             [SerialController::class, 'assetUpload'], ['auth', 'can:serial.design']);
$router->get('serial/asset',                              [SerialController::class, 'assetShow'], ['auth', 'can:serial.view']);
$router->get('serial/series',                             [SerialController::class, 'series'], ['auth', 'can:serial.view']);
$router->get('serial/series/preview',                     [SerialController::class, 'seriesPreview'], ['auth', 'can:serial.view']);
$router->post('serial/series/preview',                     [SerialController::class, 'seriesPreview'], ['auth', 'can:serial.view']);
$router->post('serial/series',                             [SerialController::class, 'seriesCreate'], ['auth', 'can:serial.settings']);
$router->post('serial/series/{id}',                        [SerialController::class, 'seriesUpdate'], ['auth', 'can:serial.settings']);
$router->post('serial/series/{id}/delete',                 [SerialController::class, 'seriesDelete'], ['auth', 'can:serial.settings']);
$router->get('serial/data',                               [SerialController::class, 'data'], ['auth', 'can:serial.generate']);
$router->post('serial/data',                               [SerialController::class, 'dataUpload'], ['auth', 'can:serial.generate']);
$router->get('serial/data/customers',                     [SerialController::class, 'searchCustomers'], ['auth', 'can:serial.generate']);
$router->get('serial/data/products',                      [SerialController::class, 'searchProducts'], ['auth', 'can:serial.generate']);
$router->get('serial/data/template/{id}',                 [SerialController::class, 'dataTemplateXlsx'], ['auth', 'can:serial.generate']);
$router->get('serial/data/{id}',                          [SerialController::class, 'dataShow'], ['auth', 'can:serial.generate']);
$router->post('serial/data/{id}/mapping',                  [SerialController::class, 'dataMapping'], ['auth', 'can:serial.generate']);
$router->post('serial/data/{id}/delete',                   [SerialController::class, 'dataDelete'], ['auth', 'can:serial.generate']);
$router->get('serial/codes',                              [SerialController::class, 'codes'], ['auth', 'can:serial.view']);
$router->post('serial/codes',                              [SerialController::class, 'codesRender'], ['auth', 'can:serial.view']);
$router->get('serial/imposition',                         [SerialController::class, 'imposition'], ['auth', 'can:serial.generate']);
$router->post('serial/imposition/compute',                 [SerialController::class, 'impositionCompute'], ['auth', 'can:serial.generate']);
$router->post('serial/imposition/proof',                   [SerialController::class, 'impositionProof'], ['auth', 'can:serial.generate']);
$router->get('serial/batch',                              [SerialController::class, 'batch'], ['auth', 'can:serial.generate']);
$router->post('serial/batch',                              [SerialController::class, 'batchCreate'], ['auth', 'can:serial.generate']);
$router->post('serial/batch/preview',                      [SerialController::class, 'batchPreview'], ['auth', 'can:serial.generate']);
$router->get('serial/batches',                            [SerialController::class, 'batches'], ['auth', 'can:serial.view']);
$router->get('serial/batches/{id}',                       [SerialController::class, 'batchShow'], ['auth', 'can:serial.view']);
$router->post('serial/batches/{id}/tick',                  [SerialController::class, 'batchTick'], ['auth', 'can:serial.view']);
$router->get('serial/batches/{id}/status',                [SerialController::class, 'batchStatus'], ['auth', 'can:serial.view']);
$router->post('serial/batches/{id}/pause',                 [SerialController::class, 'batchPause'], ['auth', 'can:serial.generate']);
$router->post('serial/batches/{id}/resume',                [SerialController::class, 'batchResume'], ['auth', 'can:serial.generate']);
$router->post('serial/batches/{id}/cancel',                [SerialController::class, 'batchCancel'], ['auth', 'can:serial.generate']);
$router->post('serial/batches/{id}/regenerate',            [SerialController::class, 'batchRegenerate'], ['auth', 'can:serial.generate']);
$router->post('serial/batches/{id}/approve',               [SerialController::class, 'batchApprove'], ['auth', 'can:serial.generate']);
$router->get('serial/batches/{id}/file',                  [SerialController::class, 'batchFile'], ['auth', 'can:serial.generate']);
$router->get('serial/batches/{id}/csv',                   [SerialController::class, 'batchCsv'], ['auth', 'can:serial.generate']);
$router->get('serial/verify',                             [SerialController::class, 'verify'], ['auth', 'can:serial.verify']);
$router->post('serial/verify/lookup',                      [SerialController::class, 'verifyLookup'], ['auth', 'can:serial.verify']);
$router->get('serial/records/{id}',                       [SerialController::class, 'recordShow'], ['auth', 'can:serial.verify']);
$router->get('serial/records/{id}/pdf',                   [SerialController::class, 'recordPdf'], ['auth', 'can:serial.generate']);
$router->post('serial/records/{id}/act',                   [SerialController::class, 'recordAct'], ['auth', 'can:serial.verify']);
$router->get('serial/settings',                           [SerialController::class, 'settings'], ['auth', 'can:serial.settings']);
$router->post('serial/settings',                           [SerialController::class, 'settingsSave'], ['auth', 'can:serial.settings']);
$router->post('serial/settings/purge',                     [SerialController::class, 'settingsPurge'], ['auth', 'can:serial.settings']);
$router->get('v/{token}',                                  [SerialController::class, 'publicVerify']);

// CLIENT PROOF APPROVAL PRO — validation des maquettes (BAT)
$router->get('proofs',                                     [ProofController::class, 'dashboard'], ['auth', 'can:proofs.view']);
$router->post('proofs/locale',                             [ProofController::class, 'locale'], ['auth', 'can:proofs.view']);
$router->get('proofs/list',                                [ProofController::class, 'index'], ['auth', 'can:proofs.view']);
$router->get('proofs/history',                             [ProofController::class, 'history'], ['auth', 'can:proofs.view']);
$router->get('proofs/create',                              [ProofController::class, 'create'], ['auth', 'can:proofs.manage']);
$router->post('proofs',                                    [ProofController::class, 'store'], ['auth', 'can:proofs.manage']);
$router->get('proofs/settings',                            [ProofController::class, 'settings'], ['auth', 'can:proofs.settings']);
$router->post('proofs/settings',                           [ProofController::class, 'settingsSave'], ['auth', 'can:proofs.settings']);
$router->get('proofs/{id}',                                [ProofController::class, 'show'], ['auth', 'can:proofs.view']);
$router->post('proofs/{id}',                               [ProofController::class, 'update'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/files',                         [ProofController::class, 'upload'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/draft',                         [ProofController::class, 'newDraft'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/files/{id2}/delete',            [ProofController::class, 'fileDelete'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/files/{id2}/move',              [ProofController::class, 'fileMove'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/files/{id2}/thumb',             [ProofController::class, 'fileThumb'], ['auth', 'can:proofs.view']);
$router->get('proofs/{id}/file/{id2}',                     [ProofController::class, 'file'], ['auth', 'can:proofs.view']);
$router->get('proofs/{id}/thumb/{id2}',                    [ProofController::class, 'thumb'], ['auth', 'can:proofs.view']);
$router->post('proofs/{id}/publish',                       [ProofController::class, 'publish'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/send',                          [ProofController::class, 'send'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/link',                          [ProofController::class, 'link'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/revoke',                        [ProofController::class, 'revoke'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/remind',                        [ProofController::class, 'remind'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/comments',                      [ProofController::class, 'comment'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/comments/{id2}/resolve',        [ProofController::class, 'resolve'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/record-decision',               [ProofController::class, 'recordDecision'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/revision',                      [ProofController::class, 'revision'], ['auth', 'can:proofs.manage']);
$router->post('proofs/{id}/override',                      [ProofController::class, 'override'], ['auth', 'can:proofs.override']);
$router->post('proofs/{id}/override/revoke',               [ProofController::class, 'overrideRevoke'], ['auth', 'can:proofs.override']);
$router->post('proofs/{id}/cancel',                        [ProofController::class, 'cancel'], ['auth', 'can:proofs.manage']);
$router->get('proofs/{id}/certificate/{id2}',              [ProofController::class, 'certificate'], ['auth', 'can:proofs.view']);
// Portail client (sans compte) : lien sécurisé « bat/<jeton> »
$router->get('bat/{slug}',                                 [ProofPublicController::class, 'show']);
$router->get('bat/{slug}/file',                            [ProofPublicController::class, 'file']);
$router->get('bat/{slug}/certificate',                     [ProofPublicController::class, 'certificate']);
$router->post('bat/{slug}/lang',                           [ProofPublicController::class, 'lang']);
$router->post('bat/{slug}/comment',                        [ProofPublicController::class, 'comment']);
$router->post('bat/{slug}/decision',                       [ProofPublicController::class, 'decision']);
$router->post('bat/{slug}/otp/send',                       [ProofPublicController::class, 'otpSend']);
$router->post('bat/{slug}/otp/verify',                     [ProofPublicController::class, 'otpVerify']);

// SMART ORDER PORTAL PRO — espace client (connexion propre au portail, vérifiée dans le contrôleur)
$router->get('client',                                        [PortalClientController::class, 'home']);
$router->get('client/login',                                  [PortalClientController::class, 'loginForm']);
$router->post('client/login',                                  [PortalClientController::class, 'login']);
$router->post('client/logout',                                 [PortalClientController::class, 'logout']);
$router->get('client/register',                               [PortalClientController::class, 'registerForm']);
$router->post('client/register',                               [PortalClientController::class, 'register']);
$router->get('client/verify/{token}',                         [PortalClientController::class, 'verify']);
$router->get('client/forgot',                                 [PortalClientController::class, 'forgotForm']);
$router->post('client/forgot',                                 [PortalClientController::class, 'forgot']);
$router->get('client/reset/{token}',                          [PortalClientController::class, 'resetForm']);
$router->post('client/reset/{token}',                          [PortalClientController::class, 'reset']);
$router->post('client/lang',                                   [PortalClientController::class, 'lang']);
$router->get('client/c/{slug}',                               [PortalClientController::class, 'category']);
$router->get('client/search',                                 [PortalClientController::class, 'search']);
$router->get('client/p/{slug}',                               [PortalClientController::class, 'product']);
$router->post('client/estimate',                               [PortalClientController::class, 'estimate']);
$router->post('client/favorite/{id}',                          [PortalClientController::class, 'favorite']);
$router->get('client/cart',                                   [PortalClientController::class, 'cartView']);
$router->post('client/cart',                                   [PortalClientController::class, 'cartAdd']);
$router->post('client/cart/remove',                            [PortalClientController::class, 'cartRemove']);
$router->post('client/checkout',                               [PortalClientController::class, 'checkout']);
$router->get('client/dashboard',                              [PortalClientController::class, 'dashboard']);
$router->get('client/orders',                                 [PortalClientController::class, 'orders']);
$router->get('client/orders/{token}',                         [PortalClientController::class, 'show']);
$router->post('client/orders/{token}/files',                   [PortalClientController::class, 'upload']);
$router->get('client/orders/{token}/file/{id}',               [PortalClientController::class, 'file']);
$router->post('client/orders/{token}/message',                 [PortalClientController::class, 'message']);
$router->post('client/orders/{token}/quote',                   [PortalClientController::class, 'decide']);
$router->post('client/orders/{token}/cancel',                  [PortalClientController::class, 'cancel']);
$router->post('client/orders/{token}/pay',                     [PortalClientController::class, 'pay']);
$router->get('client/orders/{token}/doc/{slug}/{id}',         [PortalClientController::class, 'document']);
$router->get('client/account',                                [PortalClientController::class, 'account']);
$router->post('client/account',                                [PortalClientController::class, 'accountSave']);
$router->post('client/account/password',                       [PortalClientController::class, 'password']);
$router->post('client/account/address',                        [PortalClientController::class, 'addressSave']);
$router->post('client/account/address/{id}/delete',            [PortalClientController::class, 'addressDelete']);
$router->post('client/account/sessions',                       [PortalClientController::class, 'sessionsRevoke']);
$router->get('client/favorites',                              [PortalClientController::class, 'favorites']);
$router->get('client/files',                                  [PortalClientController::class, 'files']);
$router->get('client/notifications',                          [PortalClientController::class, 'notifications']);
$router->get('client/suivi/{token}',                          [PortalClientController::class, 'track']);

// SMART ORDER PORTAL PRO — administration
$router->get('portal',                                        [PortalAdminController::class, 'dashboard'], ['auth', 'can:portal.view']);
$router->get('portal/requests',                               [PortalAdminController::class, 'index'], ['auth', 'can:portal.view']);
$router->get('portal/requests/{id}',                          [PortalAdminController::class, 'show'], ['auth', 'can:portal.view']);
$router->post('portal/requests/{id}/status',                   [PortalAdminController::class, 'status'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/assign',                   [PortalAdminController::class, 'assign'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/quote',                    [PortalAdminController::class, 'quote'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/send-quote',               [PortalAdminController::class, 'sendQuote'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/production',               [PortalAdminController::class, 'production'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/delivery',                 [PortalAdminController::class, 'delivery'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/message',                  [PortalAdminController::class, 'message'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/files',                    [PortalAdminController::class, 'upload'], ['auth', 'can:portal.manage']);
$router->post('portal/requests/{id}/files/{id2}/note',         [PortalAdminController::class, 'fileNote'], ['auth', 'can:portal.manage']);
$router->get('portal/requests/{id}/file/{id2}',               [PortalAdminController::class, 'file'], ['auth', 'can:portal.view']);
$router->post('portal/requests/{id}/payment',                  [PortalAdminController::class, 'payRecord'], ['auth', 'can:portal.payments']);
$router->get('portal/payments',                               [PortalAdminController::class, 'payments'], ['auth', 'can:portal.payments']);
$router->post('portal/payments/{id}/confirm',                  [PortalAdminController::class, 'payConfirm'], ['auth', 'can:portal.payments']);
$router->post('portal/payments/{id}/reject',                   [PortalAdminController::class, 'payReject'], ['auth', 'can:portal.payments']);
$router->get('portal/payments/{id}/proof',                    [PortalAdminController::class, 'payProof'], ['auth', 'can:portal.payments']);
$router->get('portal/catalogue',                              [PortalAdminController::class, 'catalogue'], ['auth', 'can:portal.settings']);
$router->post('portal/catalogue/category',                     [PortalAdminController::class, 'categorySave'], ['auth', 'can:portal.settings']);
$router->post('portal/catalogue/move',                         [PortalAdminController::class, 'move'], ['auth', 'can:portal.settings']);
$router->post('portal/catalogue/delete',                       [PortalAdminController::class, 'remove'], ['auth', 'can:portal.settings']);
$router->get('portal/products/create',                        [PortalAdminController::class, 'productCreate'], ['auth', 'can:portal.settings']);
$router->get('portal/products/{id}',                          [PortalAdminController::class, 'productEdit'], ['auth', 'can:portal.settings']);
$router->post('portal/products',                               [PortalAdminController::class, 'productSave'], ['auth', 'can:portal.settings']);
$router->post('portal/products/{id}/field',                    [PortalAdminController::class, 'fieldSave'], ['auth', 'can:portal.settings']);
$router->post('portal/products/{id}/option',                   [PortalAdminController::class, 'optionSave'], ['auth', 'can:portal.settings']);
$router->get('portal/customers',                              [PortalAdminController::class, 'customers'], ['auth', 'can:portal.settings']);
$router->post('portal/customers/invite',                       [PortalAdminController::class, 'invite'], ['auth', 'can:portal.settings']);
$router->post('portal/customers/{id}/status',                  [PortalAdminController::class, 'customerStatus'], ['auth', 'can:portal.settings']);
$router->get('portal/templates',                              [PortalAdminController::class, 'templates'], ['auth', 'can:portal.settings']);
$router->post('portal/templates/{id}',                         [PortalAdminController::class, 'templateSave'], ['auth', 'can:portal.settings']);
$router->get('portal/settings',                               [PortalAdminController::class, 'settings'], ['auth', 'can:portal.settings']);
$router->post('portal/settings',                               [PortalAdminController::class, 'settingsSave'], ['auth', 'can:portal.settings']);

// ---------------------------------------------------------------------------
// SMART STATIONERY & DOCUMENT DESIGNER (papeterie et documents commerciaux)
// ---------------------------------------------------------------------------
$S = StationeryController::class;
$A = StationeryAdminController::class;
$router->get('stationery',                                     [$S, 'dashboard'],      ['auth', 'can:stationery.view']);
$router->post('stationery/locale',                              [$S, 'locale'],         ['auth', 'can:stationery.view']);
$router->get('stationery/new',                                 [$S, 'create'],         ['auth', 'can:stationery.create']);
$router->post('stationery/designs',                            [$S, 'store'],          ['auth', 'can:stationery.create']);
$router->get('stationery/designs',                             [$S, 'index'],          ['auth', 'can:stationery.view']);
$router->get('stationery/production',                          [$S, 'production'],     ['auth', 'can:stationery.view']);
$router->get('stationery/approvals',                           [$S, 'approvals'],      ['auth', 'can:stationery.view']);
$router->get('stationery/designs/{id}',                        [$S, 'show'],           ['auth', 'can:stationery.view']);
$router->post('stationery/designs/{id}',                       [$S, 'update'],         ['auth', 'can:stationery.edit']);
$router->post('stationery/designs/{id}/status',                [$S, 'status'],         ['auth', 'can:stationery.edit']);
$router->post('stationery/designs/{id}/duplicate',             [$S, 'duplicate'],      ['auth', 'can:stationery.create']);
$router->post('stationery/designs/{id}/reorder',               [$S, 'reorder'],        ['auth', 'can:stationery.create']);
$router->post('stationery/designs/{id}/delete',                [$S, 'delete'],         ['auth', 'can:stationery.delete']);
$router->get('stationery/designs/{id}/studio',                 [$S, 'studio'],         ['auth', 'can:stationery.edit']);
$router->post('stationery/designs/{id}/layout',                [$S, 'saveLayout'],     ['auth', 'can:stationery.edit']);
$router->post('stationery/designs/{id}/preview',               [$S, 'preview'],        ['auth', 'can:stationery.view']);
$router->post('stationery/designs/{id}/check',                 [$S, 'check'],          ['auth', 'can:stationery.view']);
$router->get('stationery/designs/{id}/svg',                    [$S, 'svg'],            ['auth', 'can:stationery.export']);
$router->post('stationery/designs/{id}/svg',                   [$S, 'svg'],            ['auth', 'can:stationery.export']);
$router->get('stationery/designs/{id}/pdf',                    [$S, 'pdf'],            ['auth', 'can:stationery.export']);
$router->get('stationery/designs/{id}/versions/{id2}/pdf',     [$S, 'versionPdf'],     ['auth', 'can:stationery.view']);
$router->post('stationery/designs/{id}/save-template',         [$S, 'saveAsTemplate'], ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/designs/{id}/proof',                 [$S, 'sendProof'],      ['auth', 'can:stationery.approvals.manage']);
$router->post('stationery/designs/{id}/proof-sync',            [$S, 'syncProof'],      ['auth', 'can:stationery.view']);
$router->post('stationery/designs/{id}/quote',                 [$S, 'quote'],          ['auth', 'can:stationery.pricing.view']);
$router->post('stationery/designs/{id}/order',                 [$S, 'order'],          ['auth', 'can:stationery.production.manage']);
$router->post('stationery/designs/{id}/production',            [$S, 'productionStep'], ['auth', 'can:stationery.production.manage']);
$router->post('stationery/designs/{id}/checklist',             [$S, 'toggleCheck'],    ['auth', 'can:stationery.production.manage']);
$router->post('stationery/designs/{id}/carnet',                [$S, 'carnetSave'],     ['auth', 'can:stationery.edit']);
$router->post('stationery/designs/{id}/costing',               [$S, 'costing'],        ['auth', 'can:stationery.pricing.view']);
$router->post('stationery/designs/{id}/reserve',               [$S, 'reserve'],        ['auth', 'can:stationery.numbering.manage']);
$router->post('stationery/designs/{id}/impose-preview',        [$S, 'imposePreview'],  ['auth', 'can:stationery.view']);
$router->post('stationery/designs/{id}/impose',                [$S, 'impose'],         ['auth', 'can:stationery.production.manage']);
$router->get('stationery/designs/{id}/imposition/{id2}',       [$S, 'imposedPdf'],     ['auth', 'can:stationery.export']);
$router->post('stationery/assets',                             [$S, 'assetUpload'],    ['auth', 'can:stationery.edit']);
$router->get('stationery/asset',                               [$S, 'assetShow'],      ['auth', 'can:stationery.view']);
$router->get('stationery/profiles/{id}/logo',                  [$S, 'profileLogo'],    ['auth', 'can:stationery.view']);
$router->get('stationery/font/{id}',                           [$S, 'font'],           ['auth', 'can:stationery.view']);
$router->get('stationery/catalog',                             [$A, 'catalog'],        ['auth', 'can:stationery.view']);
$router->post('stationery/catalog/{id}',                       [$A, 'typeSave'],       ['auth', 'can:stationery.templates.manage']);
$router->get('stationery/templates',                           [$A, 'templates'],      ['auth', 'can:stationery.view']);
$router->post('stationery/templates',                          [$A, 'templateCreate'], ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/templates/import',                   [$A, 'templateImport'], ['auth', 'can:stationery.templates.manage']);
$router->get('stationery/templates/{id}/studio',               [$A, 'templateStudio'], ['auth', 'can:stationery.view']);
$router->post('stationery/templates/{id}/layout',              [$A, 'templateSaveLayout'], ['auth', 'can:stationery.templates.manage']);
$router->get('stationery/templates/{id}/preview',              [$A, 'templatePreview'],['auth', 'can:stationery.view']);
$router->post('stationery/templates/{id}/preview',             [$A, 'templatePreview'],['auth', 'can:stationery.view']);
$router->get('stationery/templates/{id}/svg',                  [$A, 'templateSvg'],    ['auth', 'can:stationery.view']);
$router->post('stationery/templates/{id}/meta',                [$A, 'templateMeta'],   ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/templates/{id}/duplicate',           [$A, 'templateDuplicate'], ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/templates/{id}/archive',             [$A, 'templateArchive'],['auth', 'can:stationery.templates.manage']);
$router->post('stationery/templates/{id}/favorite',            [$A, 'templateFavorite'],['auth', 'can:stationery.view']);
$router->get('stationery/templates/{id}/versions',             [$A, 'templateVersions'],['auth', 'can:stationery.view']);
$router->post('stationery/templates/{id}/restore',             [$A, 'templateRestore'],['auth', 'can:stationery.templates.manage']);
$router->get('stationery/templates/{id}/export',               [$A, 'templateExport'], ['auth', 'can:stationery.templates.manage']);
$router->get('stationery/profiles',                            [$A, 'profiles'],       ['auth', 'can:stationery.view']);
$router->get('stationery/profiles/new',                        [$A, 'profileForm'],    ['auth', 'can:stationery.edit']);
$router->post('stationery/profiles',                           [$A, 'profileSave'],    ['auth', 'can:stationery.edit']);
$router->get('stationery/profiles/{id}',                       [$A, 'profileForm'],    ['auth', 'can:stationery.view']);
$router->post('stationery/profiles/{id}',                      [$A, 'profileSave'],    ['auth', 'can:stationery.edit']);
$router->post('stationery/profiles/{id}/verify',               [$A, 'profileVerify'],  ['auth', 'can:stationery.medical.verify']);
$router->post('stationery/profiles/{id}/delete',               [$A, 'profileDelete'],  ['auth', 'can:stationery.delete']);
$router->post('stationery/customers/{id}/portal',              [$A, 'portalPermissions'], ['auth', 'can:stationery.portal.manage']);
$router->get('stationery/carnets',                             [$A, 'carnets'],        ['auth', 'can:stationery.view']);
$router->get('stationery/calculator',                          [$A, 'calculator'],     ['auth', 'can:stationery.pricing.view']);
$router->post('stationery/calculator',                         [$A, 'estimate'],       ['auth', 'can:stationery.pricing.view']);
$router->get('stationery/numbering',                           [$A, 'numbering'],      ['auth', 'can:stationery.view']);
$router->post('stationery/numbering',                          [$A, 'numberingCreate'],['auth', 'can:stationery.numbering.manage']);
$router->get('stationery/numbering/{id}',                      [$A, 'numberingShow'],  ['auth', 'can:stationery.view']);
$router->post('stationery/numbering/{id}',                     [$A, 'numberingUpdate'],['auth', 'can:stationery.numbering.manage']);
$router->post('stationery/reservations/{id}/cancel',           [$A, 'reservationCancel'], ['auth', 'can:stationery.numbering.manage']);
$router->get('stationery/portal',                              [$A, 'portal'],         ['auth', 'can:stationery.portal.manage']);
$router->get('stationery/portal/requests/{id}',                [$A, 'portalRequest'],  ['auth', 'can:stationery.portal.manage']);
$router->post('stationery/portal/requests/{id}/convert',       [$A, 'portalConvert'],  ['auth', 'can:stationery.portal.manage']);
$router->post('stationery/portal/requests/{id}/cancel',        [$A, 'portalCancel'],   ['auth', 'can:stationery.portal.manage']);
$router->get('stationery/portal/requests/{id}/logo',           [$A, 'portalLogo'],     ['auth', 'can:stationery.portal.manage']);
$router->get('stationery/reports',                             [$A, 'reports'],        ['auth', 'can:stationery.pricing.view']);
$router->get('stationery/settings',                            [$A, 'settings'],       ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/settings',                           [$A, 'settingsSave'],   ['auth', 'can:stationery.pricing.edit']);
$router->post('stationery/fonts',                              [$A, 'fontUpload'],     ['auth', 'can:stationery.templates.manage']);
$router->post('stationery/fonts/{id}/delete',                  [$A, 'fontDelete'],     ['auth', 'can:stationery.templates.manage']);
// Portail B2B papeterie (compte de l'espace client, vérifié dans le contrôleur)
$router->get('client/papeterie',                               [StationeryClientController::class, 'index']);
$router->get('client/papeterie/t/{id}',                        [StationeryClientController::class, 'template']);
$router->get('client/papeterie/t/{id}/preview',                [StationeryClientController::class, 'preview']);
$router->post('client/papeterie/request',                      [StationeryClientController::class, 'submit']);
$router->post('client/papeterie/requests/{id}/cancel',         [StationeryClientController::class, 'cancel']);
$router->post('client/papeterie/designs/{id}/proof',           [StationeryClientController::class, 'proof']);
unset($S, $A);

// ---------------------------------------------------------------- SMART QR CODE GENERATOR
$Q = QrController::class;
$QA = QrAdminController::class;
$router->get('qr',                                   [$Q, 'dashboard'],     ['auth', 'can:qr.view']);
$router->post('qr/locale',                           [$QA, 'locale'],       ['auth', 'can:qr.view']);
$router->get('qr/codes',                             [$Q, 'index'],         ['auth', 'can:qr.view']);
$router->get('qr/new',                               [$Q, 'create'],        ['auth', 'can:qr.create']);
$router->post('qr/preview',                          [$Q, 'preview'],       ['auth', 'can:qr.view']);
$router->post('qr/codes',                            [$Q, 'store'],         ['auth', 'can:qr.create']);
$router->get('qr/codes/{id}',                        [$Q, 'show'],          ['auth', 'can:qr.view']);
$router->get('qr/codes/{id}/edit',                   [$Q, 'edit'],          ['auth', 'can:qr.edit']);
$router->post('qr/codes/{id}',                       [$Q, 'update'],        ['auth', 'can:qr.edit']);
$router->post('qr/codes/{id}/verify',                [$Q, 'verify'],        ['auth', 'can:qr.view']);
$router->get('qr/codes/{id}/export',                 [$Q, 'export'],        ['auth', 'can:qr.export']);
$router->post('qr/codes/{id}/destination',           [$Q, 'destination'],   ['auth', 'can:qr.dynamic.manage']);
$router->post('qr/codes/{id}/active',                [$Q, 'active'],        ['auth', 'can:qr.dynamic.manage']);
$router->post('qr/codes/{id}/access',                [$Q, 'access'],        ['auth', 'can:qr.dynamic.manage']);
$router->post('qr/codes/{id}/duplicate',             [$Q, 'duplicate'],     ['auth', 'can:qr.create']);
$router->post('qr/codes/{id}/archive',               [$Q, 'archive'],       ['auth', 'can:qr.edit']);
$router->post('qr/codes/{id}/delete',                [$Q, 'delete'],        ['auth', 'can:qr.delete']);
$router->post('qr/codes/{id}/link',                  [$Q, 'link'],          ['auth', 'can:qr.edit']);
$router->post('qr/codes/{id}/stationery',            [$Q, 'stationery'],    ['auth', 'can:stationery.edit']);
$router->post('qr/codes/{id}/production',            [$Q, 'production'],    ['auth', 'can:qr.production']);
$router->post('qr/codes/{id}/template',              [$Q, 'saveTemplate'],  ['auth', 'can:qr.templates.manage']);
$router->get('qr/sheet',                             [$Q, 'sheetForm'],     ['auth', 'can:qr.export']);
$router->post('qr/sheet',                            [$Q, 'sheet'],         ['auth', 'can:qr.export']);
$router->post('qr/assets',                           [$Q, 'assetUpload'],   ['auth', 'can:qr.create']);
$router->get('qr/assets/{id}',                       [$Q, 'assetShow'],     ['auth', 'can:qr.view']);
$router->post('qr/assets/{id}/delete',               [$Q, 'assetDelete'],   ['auth', 'can:qr.settings']);
$router->get('qr/campaigns',                         [$QA, 'campaigns'],    ['auth', 'can:qr.view']);
$router->post('qr/campaigns',                        [$QA, 'campaignSave'], ['auth', 'can:qr.campaigns.manage']);
$router->get('qr/campaigns/{id}',                    [$QA, 'campaign'],     ['auth', 'can:qr.view']);
$router->post('qr/campaigns/{id}',                   [$QA, 'campaignSave'], ['auth', 'can:qr.campaigns.manage']);
$router->post('qr/campaigns/{id}/attach',            [$QA, 'campaignAttach'], ['auth', 'can:qr.campaigns.manage']);
$router->post('qr/campaigns/{id}/apply',             [$QA, 'campaignApply'], ['auth', 'can:qr.dynamic.manage']);
$router->get('qr/campaigns/{id}/report',             [$QA, 'campaignReport'], ['auth', 'can:qr.analytics.view']);
$router->get('qr/bulk',                              [$QA, 'bulkIndex'],    ['auth', 'can:qr.bulk']);
$router->post('qr/bulk',                             [$QA, 'bulkStore'],    ['auth', 'can:qr.bulk']);
$router->get('qr/bulk/{id}',                         [$QA, 'bulkShow'],     ['auth', 'can:qr.bulk']);
$router->post('qr/bulk/{id}/mapping',                [$QA, 'bulkMapping'],  ['auth', 'can:qr.bulk']);
$router->post('qr/bulk/{id}/generate',               [$QA, 'bulkGenerate'], ['auth', 'can:qr.bulk']);
$router->post('qr/bulk/{id}/zip',                    [$QA, 'bulkZip'],      ['auth', 'can:qr.export']);
$router->get('qr/bulk/{id}/report',                  [$QA, 'bulkReport'],   ['auth', 'can:qr.bulk']);
$router->get('qr/analytics',                         [$QA, 'analytics'],    ['auth', 'can:qr.analytics.view']);
$router->get('qr/templates',                         [$QA, 'templates'],    ['auth', 'can:qr.view']);
$router->post('qr/templates/{id}/delete',            [$QA, 'templateDelete'], ['auth', 'can:qr.templates.manage']);
$router->get('qr/settings',                          [$QA, 'settings'],     ['auth', 'can:qr.settings']);
$router->post('qr/settings',                         [$QA, 'settingsSave'], ['auth', 'can:qr.settings']);
// Public : redirection des QR dynamiques et documents hébergés (sans connexion)
$router->get('q/{code}',                             [QrPublicController::class, 'go']);
$router->post('q/{code}',                            [QrPublicController::class, 'unlock']);
$router->get('qr/f/{token}',                         [QrPublicController::class, 'document']);
// Espace client B2B
$router->get('client/qr',                            [QrClientController::class, 'index']);
$router->get('client/qr/{id}',                       [QrClientController::class, 'show']);
$router->get('client/qr/{id}/export',                [QrClientController::class, 'export']);
unset($Q, $QA);
// ---------------------------------------------------------------- Cartes NFC : API du pont local (signée HMAC, sans session)
$router->post('api/nfc/bridge/hello',                [\App\Controllers\NfcBridgeController::class, 'hello'],  ['webhook']);
$router->post('api/nfc/bridge/next',                 [\App\Controllers\NfcBridgeController::class, 'next'],   ['webhook']);
$router->post('api/nfc/bridge/report',               [\App\Controllers\NfcBridgeController::class, 'report'], ['webhook']);
// ---------------------------------------------------------------- Cartes NFC : personnel
$N = \App\Controllers\NfcController::class;
$NA = \App\Controllers\NfcAdminController::class;
$nv = ['auth', 'can:nfc.view'];
$router->get('nfc',                                  [$N, 'dashboard'],      $nv);
$router->post('nfc/locale',                          [$NA, 'locale'],        $nv);
$router->get('nfc/new',                              [$N, 'create'],         ['auth', 'can:nfc.create']);
$router->post('nfc/quote',                           [$N, 'quote'],          ['auth', 'can:nfc.create']);
$router->post('nfc/jobs',                            [$N, 'store'],          ['auth', 'can:nfc.create']);
$router->get('nfc/jobs',                             [$N, 'jobs'],           $nv);
$router->get('nfc/jobs/{id}',                        [$N, 'show'],           $nv);
$router->post('nfc/jobs/{id}/advance',               [$N, 'advance'],        ['auth', 'can:nfc.production']);
$router->post('nfc/jobs/{id}/order',                 [$N, 'order'],          ['auth', 'can:nfc.create']);
$router->post('nfc/jobs/{id}/assembly',              [$N, 'assembly'],       ['auth', 'can:nfc.production']);
$router->post('nfc/jobs/{id}/profile',               [$N, 'assignProfile'],  ['auth', 'can:nfc.profiles']);
$router->post('nfc/jobs/{id}/cancel',                [$N, 'cancel'],         ['auth', 'can:nfc.production']);
$router->post('nfc/jobs/{id}/deliver',               [$N, 'deliver'],        ['auth', 'can:nfc.production']);
$router->post('nfc/jobs/{id}/design',                [$N, 'designCreate'],   ['auth', 'can:nfc.design']);
$router->get('nfc/jobs/{id}/print.pdf',              [$N, 'printPdf'],       ['auth', 'can:nfc.production']);
$router->post('nfc/units/{id}/defective',            [$N, 'unitDefective'],  ['auth', 'can:nfc.qc']);
$router->post('nfc/units/{id}/reprogram',            [$N, 'unitReprogram'],  ['auth', 'can:nfc.program']);
$router->get('nfc/designs',                          [$N, 'designs'],        ['auth', 'can:nfc.design']);
$router->post('nfc/designs/{id}/check',              [$N, 'designCheck'],    ['auth', 'can:nfc.design']);
$router->post('nfc/designs/{id}/zones',              [$N, 'designZones'],    ['auth', 'can:nfc.design']);
$router->post('nfc/designs/{id}/proof',              [$N, 'designProof'],    ['auth', 'can:nfc.design']);
$router->post('nfc/designs/{id}/template',           [$N, 'designTemplate'], ['auth', 'can:nfc.design']);
$router->get('nfc/qc',                               [$N, 'qc'],             ['auth', 'can:nfc.qc']);
$router->post('nfc/jobs/{id}/qc',                    [$N, 'qcRecord'],       ['auth', 'can:nfc.qc']);
$router->post('nfc/jobs/{id}/qc/pass',               [$N, 'qcPass'],         ['auth', 'can:nfc.qc']);
$router->get('nfc/station',                          [$N, 'station'],        ['auth', 'can:nfc.program']);
$router->post('nfc/station',                         [$N, 'stationStart'],   ['auth', 'can:nfc.program']);
$router->post('nfc/station/{id}/cancel',             [$N, 'stationCancel'],  ['auth', 'can:nfc.program']);
$router->get('nfc/station/status',                   [$N, 'stationStatus'],  ['auth', 'can:nfc.program']);
$router->get('nfc/hardware',                         [$N, 'hardware'],       ['auth', 'can:nfc.hardware']);
$router->post('nfc/hardware',                        [$N, 'readerStore'],    ['auth', 'can:nfc.hardware']);
$router->post('nfc/hardware/{id}/secret',            [$N, 'readerRegenerate'], ['auth', 'can:nfc.hardware']);
$router->post('nfc/hardware/{id}/toggle',            [$N, 'readerToggle'],   ['auth', 'can:nfc.hardware']);
$router->get('nfc/hardware/bridge.zip',              [$N, 'bridgeZip'],      ['auth', 'can:nfc.hardware']);
$router->get('nfc/profiles',                         [$NA, 'profiles'],      ['auth', 'can:nfc.profiles']);
$router->post('nfc/profiles',                        [$NA, 'profileStore'],  ['auth', 'can:nfc.profiles']);
$router->get('nfc/profiles/{id}',                    [$NA, 'profile'],       ['auth', 'can:nfc.profiles']);
$router->post('nfc/profiles/{id}',                   [$NA, 'profileUpdate'], ['auth', 'can:nfc.profiles']);
$router->post('nfc/profiles/{id}/media',             [$NA, 'profileMedia'],  ['auth', 'can:nfc.profiles']);
$router->post('nfc/profiles/{id}/status',            [$NA, 'profileStatus'], ['auth', 'can:nfc.profiles']);
$router->post('nfc/profiles/{id}/subscription',      [$NA, 'profileSubscription'], ['auth', 'can:nfc.profiles']);
$router->get('nfc/profiles/{id}/qr',                 [$NA, 'profileQr'],     ['auth', 'can:nfc.profiles']);
$router->get('nfc/profiles/{id}/preview',            [$NA, 'profilePreview'], ['auth', 'can:nfc.profiles']);
$router->get('nfc/inventory',                        [$NA, 'inventory'],     ['auth', 'can:nfc.inventory']);
$router->post('nfc/inventory/batches',               [$NA, 'batchStore'],    ['auth', 'can:nfc.inventory']);
$router->post('nfc/inventory/batches/{id}/uids',     [$NA, 'batchUids'],     ['auth', 'can:nfc.inventory']);
$router->post('nfc/inventory/chips/{id}/status',     [$NA, 'chipStatus'],    ['auth', 'can:nfc.inventory']);
$router->get('nfc/products',                         [$NA, 'products'],      ['auth', 'can:nfc.products']);
$router->post('nfc/products/{id}',                   [$NA, 'productSave'],   ['auth', 'can:nfc.products']);
$router->post('nfc/materials/{id}',                  [$NA, 'materialSave'],  ['auth', 'can:nfc.products']);
$router->post('nfc/finishings/{id}',                 [$NA, 'finishingSave'], ['auth', 'can:nfc.products']);
$router->post('nfc/chip-models/{id}',                [$NA, 'chipModelSave'], ['auth', 'can:nfc.products']);
$router->post('nfc/suppliers',                       [$NA, 'supplierSave'],  ['auth', 'can:nfc.products']);
$router->get('nfc/analytics',                        [$NA, 'analytics'],     ['auth', 'can:nfc.analytics']);
$router->get('nfc/templates',                        [$NA, 'templates'],     ['auth', 'can:nfc.design']);
$router->post('nfc/templates/{id}/toggle',           [$NA, 'templateToggle'], ['auth', 'can:nfc.design']);
$router->get('nfc/templates/{id}/preview',           [$NA, 'templatePreview'], ['auth', 'can:nfc.design']);
$router->get('nfc/portal',                           [$NA, 'portal'],        ['auth', 'can:nfc.profiles']);
$router->get('nfc/settings',                         [$NA, 'settings'],      ['auth', 'can:nfc.settings']);
$router->post('nfc/settings',                        [$NA, 'settingsSave'],  ['auth', 'can:nfc.settings']);
// Profil public (URL écrite dans la puce et imprimée en QR)
$router->get('p/{token}',                            [\App\Controllers\NfcPublicController::class, 'show']);
$router->get('p/{token}/vcard',                      [\App\Controllers\NfcPublicController::class, 'vcard']);
$router->get('p/{token}/go/{id}',                    [\App\Controllers\NfcPublicController::class, 'go']);
$router->get('p/{token}/media/{slug}',               [\App\Controllers\NfcPublicController::class, 'media']);
// Espace client
$router->get('client/nfc',                           [\App\Controllers\NfcClientController::class, 'index']);
$router->get('client/nfc/{id}',                      [\App\Controllers\NfcClientController::class, 'show']);
$router->post('client/nfc/{id}',                     [\App\Controllers\NfcClientController::class, 'update']);
$router->post('client/nfc/{id}/media',               [\App\Controllers\NfcClientController::class, 'media']);
$router->post('client/nfc/{id}/suspend',             [\App\Controllers\NfcClientController::class, 'suspend']);
$router->get('client/nfc/{id}/qr',                   [\App\Controllers\NfcClientController::class, 'qr']);
unset($N, $NA, $nv);
