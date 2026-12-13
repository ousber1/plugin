<?php
declare(strict_types=1);

namespace App\Services\Ai\Drivers;

/**
 * Contrat d'un fournisseur d'IA. Chaque pilote déclare les opérations que SON API permet réellement
 * (aucune opération n'est supposée) et renvoie le résultat et l'usage déclaré par le fournisseur.
 *
 * Entrée $in : prompt, system, images (chemins), mask (chemin), n, size, quality, background,
 *              output_format, max_tokens, schema (JSON Schema pour les textes), options (du modèle).
 * Sortie : ['images' => [['bytes', 'mime']], 'text' => ?string, 'data' => ?array,
 *           'usage' => ['input_tokens', 'output_tokens', 'units', 'images'], 'served_model' => ?string]
 */
interface AiDriver
{
    /** @return list<string> */
    public static function operations(): array;

    public function __construct(string $apiKey, ?string $baseUrl = null);

    public function run(string $operation, string $model, array $in): array;

    /** Vérifie la clé et la disponibilité (appel léger, sans coût). @return array{ok:bool,message:string} */
    public function test(): array;
}
