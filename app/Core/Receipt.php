<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Justificatifs privés (dépenses, factures fournisseurs) : PDF ou image,
 * stockés hors de la racine web et servis uniquement via un contrôleur authentifié.
 */
final class Receipt
{
    public const TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
    private const MIME = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    /** Enregistre le fichier envoyé (ou null si aucun). Dossier : {module}/AAAA-MM. */
    public static function store(string $field, string $module): ?string
    {
        if (!Uploader::has($field)) {
            return null;
        }
        return Uploader::privateFile($field, $module . '/' . date('Y-m'), self::TYPES, 10 * 1024)[0];
    }

    private static function valid(?string $rel, string $module): bool
    {
        return $rel !== null && preg_match('#^' . preg_quote($module, '#') . '/\d{4}-\d{2}/[a-f0-9]{32}\.(pdf|png|jpg|webp)$#', $rel) === 1
            && is_file(BASE_PATH . '/storage/uploads/' . $rel);
    }

    public static function delete(?string $rel, string $module): void
    {
        if (self::valid($rel, $module)) {
            @unlink(BASE_PATH . '/storage/uploads/' . $rel);
        }
    }

    /** Envoie le justificatif (affichage dans le navigateur si ?inline=1). Retourne false s'il est introuvable. */
    public static function send(?string $rel, string $module, string $downloadName): bool
    {
        if (!self::valid($rel, $module)) {
            return false;
        }
        $path = BASE_PATH . '/storage/uploads/' . $rel;
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $inline = (bool) Request::get('inline');
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', $downloadName) . '.' . $ext;
        header('Content-Type: ' . ($inline ? self::MIME[$ext] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'");
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }
}
