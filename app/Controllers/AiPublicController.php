<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\Ai\AiDesign;

/**
 * Validation d'un design par le client via son lien sécurisé (WhatsApp) : aperçu filigrané
 * de la dernière version envoyée, accord ou demande de modifications. Aucune connexion requise ;
 * le fichier de production n'est jamais accessible par ce lien.
 */
final class AiPublicController extends Controller
{
    public function show(string $token): void
    {
        $r = AiDesign::resolveShare($token);
        header('X-Robots-Tag: noindex, nofollow');
        if (!$r) {
            http_response_code(404);
            $this->view('public/expired', ['title' => 'Lien expiré'], 'public');
            return;
        }
        AiDesign::logView((int) $r['project']['id'], (int) $r['version']['id'], Request::ip());
        $p = $r['project'];
        $this->view('ai/public', ['title' => 'Validation — ' . $p['title'], 'token' => $token, 'p' => $p, 'v' => $r['version'],
            'customer' => AiDesign::customerName($p['customer_id'] ? (int) $p['customer_id'] : null)], 'public');
    }

    public function preview(string $token): void
    {
        $r = AiDesign::resolveShare($token);
        $a = $r && $r['version']['preview_asset_id'] ? AiDesign::asset((int) $r['version']['preview_asset_id']) : null;
        if (!$a || !AiDesign::safeRel($a['file_path']) || !is_file(BASE_PATH . '/storage/uploads/' . $a['file_path'])) {
            http_response_code(404);
            exit('Aperçu indisponible.');
        }
        header('X-Robots-Tag: noindex, nofollow');
        AiController::sendFile(BASE_PATH . '/storage/uploads/' . $a['file_path'], $a['mime'], 'apercu-V' . $r['version']['version_no'] . '.png', false);
    }

    public function decision(string $token): void
    {
        $r = AiDesign::resolveShare($token);
        if (!$r) {
            http_response_code(404);
            exit('Lien invalide ou expiré.');
        }
        $decision = Request::string('decision') === 'approved' ? 'approved' : 'changes_requested';
        if ($decision === 'approved' && !Request::post('agree')) {
            Session::flash('danger', 'Cochez la case pour confirmer votre accord.');
            $this->redirect('a/' . $token);
        }
        try {
            AiDesign::decide((int) $r['project']['id'], (int) $r['version']['id'], $decision, Request::string('name'), Request::string('comment'), 'link', Request::ip());
        } catch (\DomainException $e) {
            Session::flash('danger', $e->getMessage());
            $this->redirect('a/' . $token);
        }
        Session::flash('success', $decision === 'approved'
            ? 'Merci ! Votre accord sur la version V' . $r['version']['version_no'] . ' est enregistré. Nous lançons la production.'
            : 'Merci ! Vos demandes de modification sont transmises au designer. Vous recevrez une nouvelle version.');
        $this->redirect('a/' . $token);
    }
}
