<?php

namespace App\Http\Controllers\Admin;

use App\Models\GradeReport;
use App\Models\IssuedCertificate;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\Transcript;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Relevés de notes: template (design) + standalone transcripts that can be created for an
 * issued certificate, a student account, or any person. Admin only, never public.
 */
class TranscriptController extends AdminController
{
    private function filtered(Request $request)
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'result' => ['nullable', 'in:pass,fail,empty'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);
        $pass = (float) Transcript::get()['passMark'];

        return GradeReport::query()
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('reference', 'like', "%$t%")->orWhere('holder_name', 'like', "%$t%")->orWhere('specialty', 'like', "%$t%")
                ->orWhereHas('certificate', fn ($c) => $c->where('code', 'like', "%$t%"))->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%$t%"))))
            ->when($request->input('result') === 'pass', fn ($q) => $q->where('average', '>=', $pass))
            ->when($request->input('result') === 'fail', fn ($q) => $q->where('average', '<', $pass))
            ->when($request->input('result') === 'empty', fn ($q) => $q->whereNull('average'))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('issued_on', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('issued_on', '<=', $d));
    }

    public function index(Request $request)
    {
        $t = Transcript::get();
        $pass = (float) $t['passMark'];

        return view('admin.transcripts.index', [
            'items' => $this->filtered($request)->with(['certificate:id,code,kind', 'user:id,name,email'])->latest()->paginate(25)->withQueryString(),
            'stats' => [
                'total' => GradeReport::count(),
                'pass' => GradeReport::where('average', '>=', $pass)->count(),
                'avg' => GradeReport::whereNotNull('average')->avg('average'),
            ],
            't' => $t,
        ]);
    }

    public function create(Request $request)
    {
        $cert = $request->filled('certificate') ? IssuedCertificate::find($request->integer('certificate')) : null;
        $student = $request->filled('student') ? User::find($request->integer('student')) : null;

        return view('admin.transcripts.create', [
            'cert' => $cert, 'student' => $student, 't' => Transcript::get(),
            'certificates' => IssuedCertificate::latest()->limit(300)->get(['id', 'code', 'holder_name', 'course_title', 'kind']),
            'students' => User::where('role', 'student')->orderBy('name')->limit(500)->get(['id', 'name', 'email']),
            'others' => GradeReport::latest()->limit(100)->get(['id', 'reference', 'holder_name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'source' => ['required', 'in:certificate,student,manual'],
            'certificate' => ['nullable', 'required_if:source,certificate', 'string', 'max:40'],
            'student_id' => ['nullable', 'required_if:source,student', 'integer', 'exists:users,id'],
            'holder_name' => ['nullable', 'required_if:source,manual', 'required_if:source,student', 'string', 'max:190'],
            'specialty' => ['nullable', 'string', 'max:160'],
            'issued_on' => ['nullable', 'date'],
            'copy_from' => ['nullable', 'integer', 'exists:transcripts,id'],
        ], ['required_if' => 'هذه الخانة مطلوبة.']);

        $cert = null;
        if ($data['source'] === 'certificate') {
            $code = IssuedCertificate::normalizeCode((string) $data['certificate']);
            $cert = IssuedCertificate::where('code', $code)->orWhere('id', ctype_digit($code) ? (int) $code : 0)->first();
            if (! $cert) {
                return back()->withErrors(['certificate' => 'لا توجد شهادة بهذا الرمز.'])->withInput();
            }
            if ($existing = GradeReport::where('issued_certificate_id', $cert->id)->first()) {
                return redirect()->route('admin.transcripts.edit', $existing)->with('info', 'لهذه الشهادة كشف نقط مسبقًا، يمكنك تعديله هنا.');
            }
        }
        $student = $data['source'] === 'student' ? User::find($data['student_id']) : null;

        $report = new GradeReport([
            'reference' => GradeReport::nextReference(),
            'issued_certificate_id' => $cert?->id,
            'user_id' => $cert?->user_id ?? $student?->id,
            'holder_name' => trim((string) ($data['holder_name'] ?? '')) ?: ($cert?->holder_name ?? $student?->name ?? ''),
            'specialty' => trim((string) ($data['specialty'] ?? '')) ?: ($cert?->course_title ?? ''),
            'issued_on' => $data['issued_on'] ?? ($cert?->issued_on ?? now()->toDateString()),
            'created_by' => $request->user()->id,
        ]);
        // Optional: reuse the competences/columns of another transcript (grades cleared).
        if (! empty($data['copy_from']) && is_array($src = GradeReport::find($data['copy_from'])?->data)) {
            $cols = array_values($src['columns'] ?? []);
            $report->data = ['columns' => $cols, 'rows' => array_map(fn ($r) => ['label' => $r['label'] ?? '', 'grades' => array_fill(0, count($cols), ''), 'comment' => ''], $src['rows'] ?? [])];
        }
        $report->save();
        Audit::log('transcript.created', $report, ['reference' => $report->reference]);

        return redirect()->route('admin.transcripts.edit', $report)->with('success', 'تم إنشاء كشف النقط '.$report->reference.'، أدخل النقط ثم احفظ.');
    }

    /** From a certificate page: open its transcript, or create one. */
    public function forCertificate(Request $request, IssuedCertificate $certificate)
    {
        $report = GradeReport::firstOrCreate(['issued_certificate_id' => $certificate->id], [
            'reference' => GradeReport::nextReference(), 'user_id' => $certificate->user_id,
            'holder_name' => $certificate->holder_name, 'specialty' => $certificate->course_title,
            'issued_on' => $certificate->issued_on, 'created_by' => $request->user()->id,
        ]);
        if ($report->wasRecentlyCreated) {
            Audit::log('transcript.created', $report, ['reference' => $report->reference]);
        }

        return redirect()->route('admin.transcripts.edit', $report);
    }

    public function edit(GradeReport $transcript)
    {
        $transcript->load(['certificate', 'user']);

        return view('admin.transcripts.edit', ['report' => $transcript, 'state' => Transcript::state($transcript)]);
    }

    public function update(Request $request, GradeReport $transcript)
    {
        $max = (float) Transcript::get()['max'];
        $request->validate(['transcript' => ['required', 'json', 'max:60000'], 'issued_on' => ['nullable', 'date']]);
        $in = json_decode($request->input('transcript'), true);
        $str = fn ($v, $len) => mb_substr(trim((string) $v), 0, $len);
        $columns = array_slice(array_values(array_filter(array_map(fn ($c) => $str($c, 40), (array) ($in['columns'] ?? [])), fn ($c) => $c !== '')), 0, Transcript::MAX_COLS);
        $errors = [];
        $rows = [];
        foreach (array_slice((array) ($in['rows'] ?? []), 0, Transcript::MAX_ROWS) as $r) {
            $label = $str($r['label'] ?? '', 160);
            if ($label === '') {
                continue;
            }
            $grades = [];
            foreach (array_keys($columns) as $i) {
                $g = trim(str_replace(',', '.', (string) ($r['grades'][$i] ?? '')));
                if ($g !== '' && (! is_numeric($g) || $g < 0 || $g > $max)) {
                    $errors[] = "النقطة «{$g}» في «{$label}» يجب أن تكون بين 0 و {$max}.";
                    $g = '';
                }
                $grades[] = $g;
            }
            $rows[] = ['label' => $label, 'grades' => $grades, 'comment' => $str($r['comment'] ?? '', 60)];
        }
        if ($errors) {
            return back()->withErrors(['transcript' => $errors])->withInput();
        }
        if (! $columns || ! $rows) {
            return back()->withErrors(['transcript' => 'أضف عمودًا واحدًا وكفاءة واحدة على الأقل.'])->withInput();
        }
        $data = [
            'nom' => $str($in['nom'] ?? '', 80), 'prenom' => $str($in['prenom'] ?? '', 80), 'spec' => $str($in['spec'] ?? '', 160),
            'columns' => $columns, 'rows' => $rows, 'globalComment' => $str($in['globalComment'] ?? '', 40),
        ];
        $name = trim($data['prenom'].' '.$data['nom']);
        $transcript->fill([
            'data' => $data, 'average' => Transcript::averageOf($data),
            'holder_name' => $name !== '' ? $name : $transcript->holder_name, 'specialty' => $data['spec'] ?: $transcript->specialty,
            'issued_on' => $request->input('issued_on') ?: $transcript->issued_on,
        ])->save();
        Audit::log('transcript.saved', $transcript, ['reference' => $transcript->reference]);

        if ($request->input('then') === 'pdf') {
            return redirect()->route('admin.transcripts.edit', [$transcript, 'download' => 1])->with('success', 'تم الحفظ، جارٍ تحميل PDF…');
        }

        return back()->with('success', 'تم حفظ كشف النقط.');
    }

    public function reset(GradeReport $transcript)
    {
        $transcript->forceFill(['data' => null, 'average' => null])->save();

        return back()->with('success', 'أُعيد كشف النقط إلى القالب الافتراضي.');
    }

    public function destroy(GradeReport $transcript)
    {
        Audit::log('transcript.deleted', null, ['reference' => $transcript->reference, 'name' => $transcript->holder_name]);
        $transcript->delete();

        return redirect()->route('admin.transcripts.index')->with('success', 'تم حذف كشف النقط.');
    }

    /** One PDF for several transcripts (selected ids or the current filter, max 200). */
    public function pdf(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($v) => (int) $v)->filter()->values();
        $items = ($ids->isNotEmpty() ? GradeReport::whereIn('id', $ids) : $this->filtered($request))->orderBy('reference')->limit(200)->get();
        abort_if($items->isEmpty(), 404);
        $t = Transcript::get();

        return view('admin.certificates.pdf', [
            'states' => $items->map(fn ($r) => Transcript::state($r, $t))->values(),
            'file' => $items->count() === 1 ? Transcript::state($items[0], $t)['file'] : 'releves-de-notes-'.now()->format('Y-m-d').'-'.$items->count(),
            'title' => 'كشف نقط',
        ]);
    }

    public function export(Request $request)
    {
        $t = Transcript::get();
        $items = $this->filtered($request)->with(['certificate:id,code', 'user:id,email', 'creator:id,name'])->orderBy('reference')->get();
        $maxRows = 0;
        foreach ($items as $r) {
            $maxRows = max($maxRows, count(Transcript::data($r, $t)['rows']));
        }
        $rows = $items->map(function (GradeReport $r) use ($t, $maxRows) {
            $d = Transcript::data($r, $t);
            $line = [$r->reference, $d['nom'], $d['prenom'], $d['spec'], $r->certificate?->code ?? '', $r->user?->email ?? '', $r->issued_on?->format('Y-m-d') ?? '',
                $r->average ?? '', Transcript::mentionFor($r->average, $t), $d['globalComment'] ?: Transcript::resultFor($r->average, $t)];
            for ($i = 0; $i < $maxRows; $i++) {
                $row = $d['rows'][$i] ?? null;
                $line[] = $row ? $row['label'].' : '.implode(' / ', array_map(fn ($g) => $g === '' ? '—' : $g, $row['grades'] ?? [])) : '';
            }
            $line[] = $r->creator?->name ?? '';
            $line[] = $r->updated_at->format('Y-m-d H:i');

            return $line;
        });
        $headers = ['المرجع', 'Nom', 'Prénom', 'التخصص', 'رمز الشهادة', 'حساب الطالب', 'التاريخ', 'المعدل العام', 'التقدير', 'النتيجة'];
        for ($i = 1; $i <= $maxRows; $i++) {
            $headers[] = 'الكفاءة '.$i;
        }
        array_push($headers, 'أُنشئ بواسطة', 'آخر تعديل');
        Audit::log('transcript.exported', null, ['count' => $items->count()]);

        return response(Xlsx::build($headers, $rows->all(), 'كشوف النقط', true), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="releves-de-notes-'.now()->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function template()
    {
        $t = Transcript::get();
        $sample = new GradeReport(['reference' => 'RN-'.now()->year.'-0001', 'holder_name' => 'Yassine Benali', 'specialty' => 'Développement web']);
        $state = Transcript::state($sample, $t);
        foreach ($state['data']['rows'] as $i => &$row) {
            $row['grades'] = array_map(fn ($j) => number_format(14 + (($i * 3 + $j * 2) % 6), 2, '.', ''), array_keys($state['data']['columns']));
        }

        return view('admin.certificates.transcript-template', ['t' => $t, 'sample' => $state]);
    }

    public function updateTemplate(Request $request)
    {
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'], 'heading' => ['nullable', 'string', 'max:160'],
            'labels' => ['required', 'array'], 'labels.*' => ['nullable', 'string', 'max:80'],
            'columns' => ['required', 'string', 'max:500'], 'rows' => ['required', 'string', 'max:4000'],
            'max' => ['required', 'numeric', 'between:1,1000'], 'decimals' => ['required', 'integer', 'between:0,3'],
            'passMark' => ['required', 'numeric', 'min:0'], 'passLabel' => ['required', 'string', 'max:40'], 'failLabel' => ['required', 'string', 'max:40'],
            'mentions' => ['nullable', 'string', 'max:1000'],
            'sigLeft' => ['nullable', 'string', 'max:160'], 'sigRight' => ['nullable', 'string', 'max:160'],
            'color' => $color, 'color2' => $color, 'font' => ['required', 'in:serif,sans'], 'wm' => ['required', 'integer', 'between:0,30'],
            ...collect(Transcript::IMAGES)->mapWithKeys(fn ($k) => ["upload_$k" => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096']])->all(),
        ], ['regex' => 'اختر لونًا صحيحًا.']);
        $lines = fn ($text, $max) => array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn ($v) => $v !== '')), 0, $max);
        $columns = $lines($data['columns'], Transcript::MAX_COLS);
        $rows = $lines($data['rows'], Transcript::MAX_ROWS);
        if (! $columns || ! $rows) {
            return back()->withErrors(['rows' => 'أضف عمودًا واحدًا وكفاءة واحدة على الأقل.'])->withInput();
        }
        $t = Transcript::get();
        $values = array_merge($t, collect($data)->except(['columns', 'rows', 'labels'])->filter(fn ($v, $k) => ! str_starts_with($k, 'upload_'))->all(), [
            'columns' => $columns, 'rows' => $rows,
            'labels' => array_replace(Transcript::defaults()['labels'], array_map(fn ($v) => (string) $v, $data['labels'])),
            'max' => (float) $data['max'], 'decimals' => (int) $data['decimals'], 'passMark' => (float) $data['passMark'], 'wm' => (int) $data['wm'],
            'heading' => (string) ($data['heading'] ?? ''), 'mentions' => (string) ($data['mentions'] ?? ''),
            'sigLeft' => (string) ($data['sigLeft'] ?? ''), 'sigRight' => (string) ($data['sigRight'] ?? ''),
            'showComments' => $request->boolean('showComments'), 'showTotal' => $request->boolean('showTotal'),
            'showCode' => $request->boolean('showCode'), 'useStudioSignatures' => $request->boolean('useStudioSignatures'),
        ]);
        foreach (Transcript::IMAGES as $k) {
            if (($request->boolean("remove_$k") || $request->hasFile("upload_$k")) && ! empty($t[$k])) {
                Storage::disk('public')->delete($t[$k]);
                $values[$k] = null;
            }
            if ($request->hasFile("upload_$k")) {
                $values[$k] = $request->file("upload_$k")->store('transcripts', 'public');
            }
        }
        Settings::set(['transcript' => $values]);
        Audit::log('settings.updated', null, ['group' => 'transcript']);

        return back()->with('success', 'تم حفظ قالب كشف النقط.');
    }
}
