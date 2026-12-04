<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Contrôleur de base : rendu, redirections, autorisations.
 */
abstract class Controller
{
    protected Database $db;

    public function __construct()
    {
        $this->db = Database::instance();
    }

    protected function view(string $view, array $data = [], ?string $layout = 'app'): void
    {
        echo View::render($view, $data, $layout);
    }

    protected function redirect(string $route, array $query = []): never
    {
        Response::redirect(url($route, $query));
    }

    /**
     * Page imprimable (gabarit « print ») ou, avec ?format=pdf, PDF téléchargé (gabarit « pdf », dompdf).
     */
    protected function printable(string $view, array $data, string $filename, string $orientation = 'portrait'): void
    {
        if (Request::string('format') === 'pdf') {
            $html = View::render($view, $data + ['forPdf' => true, 'landscape' => $orientation === 'landscape'], 'pdf');
            $pdf = \App\Services\DocumentRenderer::pdfFromHtml($html, $orientation);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            exit;
        }
        $this->view($view, $data + ['pdfLink' => true], 'print');
    }

    protected function back(string $fallback = ''): never
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $base = (string) Config::get('app.url', '');
        // Redirection uniquement vers notre propre application (anti open-redirect)
        if ($referer !== '' && $base !== '' && str_starts_with($referer, $base)) {
            Response::redirect($referer);
        }
        $this->redirect($fallback);
    }

    protected function json(mixed $data, int $status = 200): never
    {
        Response::json($data, $status);
    }

    /** Refuse l'accès (403) si la permission manque. */
    protected function authorize(string $permission): void
    {
        if (!Auth::can($permission)) {
            AuditLog::log('access_denied', 'security', null, null, 'Permission refusée : ' . $permission);
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => 'Action non autorisée.'], 403);
            }
            http_response_code(403);
            $this->view('errors/403', ['permission' => $permission], Auth::check() ? 'app' : 'auth');
            exit;
        }
    }

    /** Message d'erreur + valeurs saisies conservées, puis redirection. */
    protected function fail(string $message, string $route, array $query = []): never
    {
        Session::flash('danger', $message);
        Session::flashInput($_POST);
        $this->redirect($route, $query);
    }

    /** Ligne existante (non supprimée) ou redirection avec message. */
    protected function findOrFail(string $table, int $id, string $redirectRoute, string $label = 'Élément'): array
    {
        Database::assertIdentifier($table);
        $hasSoftDelete = (bool) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            [$table, 'deleted_at']
        );
        $row = $this->db->fetch("SELECT * FROM `{$table}` WHERE id = ?" . ($hasSoftDelete ? ' AND deleted_at IS NULL' : ''), [$id]);
        if (!$row) {
            Session::flash('danger', $label . ' introuvable.');
            $this->redirect($redirectRoute);
        }
        return $row;
    }
}
