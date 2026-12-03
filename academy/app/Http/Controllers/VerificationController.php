<?php

namespace App\Http\Controllers;

use App\Models\IssuedCertificate;
use App\Support\Settings;
use Illuminate\Http\Request;

/**
 * Public certificate verification. Only fields approved by the academy are
 * shown; shipping records and private notes are never exposed.
 */
class VerificationController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['code' => ['nullable', 'string', 'max:40'], 'type' => ['nullable', 'in:certificate,diploma']]);
        if ($request->filled('code')) {
            return redirect()->route('verify.show', array_filter([
                'code' => IssuedCertificate::normalizeCode($request->input('code')) ?: '-',
                'type' => Settings::get('verify_kind_choice', true) ? $request->input('type') : null,
            ]));
        }

        return view('verify.index', [
            'choice' => (bool) Settings::get('verify_kind_choice', true),
            'examples' => ['certificate' => IssuedCertificate::codeExample('certificate'), 'diploma' => IssuedCertificate::codeExample('diploma')],
        ]);
    }

    public function show(Request $request, string $code)
    {
        $code = IssuedCertificate::normalizeCode($code);
        // The visitor says which document they hold; a code of the other kind is not a match.
        $type = in_array($request->query('type'), ['certificate', 'diploma'], true) ? $request->query('type') : null;
        $certificate = $code !== '' && strlen($code) <= 32 ? IssuedCertificate::where('code', $code)->first() : null;
        if ($certificate && $type && ($certificate->kind ?: 'certificate') !== $type) {
            $certificate = null;
        }

        $public = null;
        if ($certificate) {
            $fields = Settings::get('verify_public_fields') ?: [];
            $public = [
                'code' => $certificate->code,
                'kind' => $certificate->kind ?: 'certificate',
                'status' => $certificate->status,
                'holder_name' => in_array('holder_name', $fields, true) ? $certificate->holder_name : null,
                'course_title' => in_array('course_title', $fields, true) ? $certificate->course_title : null,
                'issued_on' => in_array('issued_on', $fields, true) ? $certificate->issued_on : null,
                'public_note' => $certificate->public_note,
                'revoked_at' => $certificate->revoked_at,
            ];
        }

        // Optional: the holder can download the PDF (never contains city/phone).
        $pdf = null;
        if ($certificate && ! $certificate->isRevoked() && \App\Support\CertStudio::get()['publicPdf']
            && $public['holder_name'] !== null && $public['course_title'] !== null) {
            $pdf = \App\Support\CertStudio::state($certificate);
            // Identity data stays off the public page (and its downloadable copy).
            $pdf['data']['idNumber'] = '';
            $pdf['data']['birth'] = '';
        }

        return response()->view('verify.show', ['code' => $code, 'result' => $public, 'pdf' => $pdf, 'type' => $type], $certificate ? 200 : 404)
            ->header('X-Robots-Tag', 'noindex');
    }
}
