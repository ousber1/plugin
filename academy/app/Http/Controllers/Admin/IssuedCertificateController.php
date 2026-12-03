<?php

namespace App\Http\Controllers\Admin;

use App\Models\CertificateRequest;
use App\Models\Course;
use App\Models\IssuedCertificate;
use App\Support\Audit;
use App\Support\CertStudio;
use App\Support\Xlsx;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Registry of printed certificates for public verification. */
class IssuedCertificateController extends AdminController
{
    private function filtered(Request $request)
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'in:valid,revoked'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'course' => ['nullable', 'integer'], 'city' => ['nullable', 'string', 'max:80'],
            'kind' => ['nullable', 'in:'.implode(',', array_keys(CertStudio::KINDS))],
        ]);

        return IssuedCertificate::query()
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%$t%")->orWhere('holder_name', 'like', "%$t%")->orWhere('holder_name_ar', 'like', "%$t%")->orWhere('course_title', 'like', "%$t%")->orWhere('phone', 'like', "%$t%")->orWhere('id_number', 'like', "%$t%")->orWhere('serial', 'like', "%$t%")))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('kind'), fn ($q, $k) => $q->where('kind', $k))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('issued_on', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('issued_on', '<=', $d))
            ->when($request->input('course'), fn ($q, $c) => $q->where('course_id', $c))
            ->when($request->input('city'), fn ($q, $c) => $q->where('city', 'like', "%$c%"));
    }

    public function index(Request $request)
    {
        $items = $this->filtered($request)->latest()->paginate(25)->withQueryString();
        $stats = [
            'total' => IssuedCertificate::count(), 'valid' => IssuedCertificate::where('status', 'valid')->count(),
            'month' => IssuedCertificate::where('created_at', '>=', now()->startOfMonth())->count(),
        ];
        $courses = Course::orderBy('slug')->get(['id', 'title']);

        return view('admin.certificates.index', compact('items', 'stats', 'courses'));
    }

    /** Excel export of the (filtered) register, including private fields. */
    public function export(Request $request)
    {
        $rows = $this->filtered($request)->with(['course:id,title', 'request:id,reference', 'creator:id,name', 'gradeReport'])->orderBy('issued_on')->get()
            ->map(fn (IssuedCertificate $c) => [
                $c->code, $c->kindLabel(), $c->serial ?? '', $c->holder_name, $c->holder_name_ar ?? '', $c->id_number ?? '', $c->birth_date?->format('Y-m-d') ?? '',
                $c->course_title, $c->duration ?? '', $c->period ?? '', $c->issued_on->format('Y-m-d'),
                $c->city ?? '', $c->phone ?? '', $c->isRevoked() ? 'ملغاة' : 'صالحة', $c->revocation_reason ?? '',
                $c->request?->reference ?? '', $c->gradeReport?->average ?? '', $c->public_note ?? '', $c->verifyUrl(), $c->creator?->name ?? '', $c->created_at->format('Y-m-d H:i'),
            ]);
        $headers = ['رمز التحقق', 'النوع', 'الرقم المطبوع', 'الاسم', 'الاسم بالعربية', 'رقم البطاقة الوطنية', 'تاريخ الازدياد', 'الدورة / التخصص', 'المدة', 'فترة الدبلوم', 'تاريخ الإصدار', 'المدينة', 'الهاتف', 'الحالة', 'سبب الإلغاء', 'رقم الطلب', 'معدل كشف النقط', 'ملاحظة عامة', 'رابط التحقق', 'أُنشئت بواسطة', 'تاريخ التسجيل'];
        Audit::log('certificate.exported', null, ['count' => $rows->count()]);

        return response(Xlsx::build($headers, $rows->all(), 'الشهادات', true), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="certificates-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** One PDF for several certificates (selected ids or the current filter, max 200). */
    public function pdf(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($v) => (int) $v)->filter()->values();
        $items = ($ids->isNotEmpty() ? IssuedCertificate::whereIn('id', $ids) : $this->filtered($request))->orderBy('issued_on')->limit(200)->get();
        abort_if($items->isEmpty(), 404);

        return view('admin.certificates.pdf', [
            'states' => $items->map(fn ($c) => CertStudio::state($c))->values(),
            'file' => $items->count() === 1 ? 'certificate-'.$items[0]->code : 'certificates-'.now()->format('Y-m-d').'-'.$items->count(),
        ]);
    }

    public function create(Request $request)
    {
        $fromRequest = $request->filled('request') ? CertificateRequest::with(['user', 'course', 'issuedCertificate'])->find($request->input('request')) : null;
        if ($fromRequest?->issuedCertificate) {
            return redirect()->route('admin.certificates.show', $fromRequest->issuedCertificate)->with('info', 'هذه الشهادة مسجلة مسبقًا.');
        }

        return view('admin.certificates.create', [
            'fromRequest' => $fromRequest,
            'kind' => in_array($request->query('kind'), array_keys(CertStudio::KINDS), true) ? $request->query('kind') : ($fromRequest?->kind ?: 'certificate'),
            'courses' => Course::orderBy('slug')->get(['id', 'title', 'slug']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'certificate_request_id' => ['nullable', 'exists:certificate_requests,id', 'unique:issued_certificates,certificate_request_id'],
            'holder_name' => ['required', 'string', 'max:190'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'course_title' => ['required', 'string', 'max:190'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'public_note' => ['nullable', 'string', 'max:255'],
            ...$this->privateRules(),
        ]);
        $req = isset($data['certificate_request_id']) ? CertificateRequest::find($data['certificate_request_id']) : null;

        $cert = new IssuedCertificate($data + [
            'code' => IssuedCertificate::generateCode($data['kind'] ?? 'certificate'),
            'user_id' => $req?->user_id,
            'created_by' => $request->user()->id,
        ]);
        $cert->course_id = $data['course_id'] ?? $req?->course_id;
        $cert->phone = ($data['phone'] ?? null) ?: $req?->user?->phone;
        $cert->gender = $data['gender'] ?? 'm';
        $cert->kind = $data['kind'] ?? 'certificate';
        $cert->save();
        Audit::log('certificate.issued', $cert, ['code' => $cert->code]);

        return redirect()->route('admin.certificates.show', ['certificate' => $cert, 'pdf' => 1])->with('success', 'تم تسجيل الشهادة وتوليدها. يُحمَّل ملف PDF تلقائيًا.');
    }

    public function show(IssuedCertificate $certificate)
    {
        return view('admin.certificates.show', [
            'cert' => $certificate->load('request.user'),
            'state' => CertStudio::state($certificate),
        ]);
    }

    public function update(Request $request, IssuedCertificate $certificate)
    {
        $data = $request->validate([
            'holder_name' => ['required', 'string', 'max:190'],
            'course_title' => ['required', 'string', 'max:190'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'public_note' => ['nullable', 'string', 'max:255'],
            ...$this->privateRules(),
        ]);
        $certificate->fill($data)->save();
        Audit::log('certificate.updated', $certificate, ['code' => $certificate->code]);

        return back()->with('success', 'تم حفظ بيانات الشهادة.');
    }

    private function privateRules(): array
    {
        return [
            'city' => ['nullable', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:40'],
            'holder_name_ar' => ['nullable', 'string', 'max:190'], 'id_number' => ['nullable', 'string', 'max:40'],
            'birth_date' => ['nullable', 'date', 'before:today'], 'period' => ['nullable', 'string', 'max:40'],
            'serial' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', 'in:'.implode(',', array_keys(CertStudio::KINDS))],
            'design_id' => ['nullable', 'string', 'max:40', Rule::in(array_keys(CertStudio::designs()))],
            'gender' => ['nullable', 'in:m,f,n'], 'duration' => ['nullable', 'string', 'max:60'],
            'lang' => ['nullable', 'in:ar,fr,en'], 'cert_type' => ['nullable', 'in:'.implode(',', CertStudio::TYPES)],
            'template' => ['nullable', 'in:'.implode(',', CertStudio::TEMPLATES)],
        ];
    }

    /** New code in the format of the document's kind (the old code stops verifying). */
    public function regenerateCode(IssuedCertificate $certificate)
    {
        $old = $certificate->code;
        $certificate->forceFill(['code' => IssuedCertificate::generateCode($certificate->kind ?: 'certificate')]);
        if ($certificate->serial === $old) {
            $certificate->serial = $certificate->code;
        }
        $certificate->save();
        Audit::log('certificate.code_regenerated', $certificate, ['from' => $old, 'to' => $certificate->code]);

        return back()->with('success', 'رمز التحقق الجديد: '.$certificate->code.'. أعد طباعة الوثيقة لأن الرمز القديم لم يعد صالحًا.');
    }

    public function revoke(Request $request, IssuedCertificate $certificate)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $certificate->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revocation_reason' => $data['reason']])->save();
        Audit::log('certificate.revoked', $certificate, ['code' => $certificate->code, 'reason' => $data['reason']]);

        return back()->with('success', 'تم إلغاء الشهادة. ستظهر كملغاة في صفحة التحقق.');
    }

    public function restore(IssuedCertificate $certificate)
    {
        $certificate->forceFill(['status' => 'valid', 'revoked_at' => null, 'revocation_reason' => null])->save();
        Audit::log('certificate.restored', $certificate, ['code' => $certificate->code]);

        return back()->with('success', 'أُعيد تفعيل الشهادة.');
    }

    public function qr(IssuedCertificate $certificate)
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(320, 1), new SvgImageBackEnd));

        return response($writer->writeString($certificate->verifyUrl()), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-'.$certificate->code.'.svg"',
        ]);
    }
}
