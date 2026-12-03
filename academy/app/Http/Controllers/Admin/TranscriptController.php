<?php

namespace App\Http\Controllers\Admin;

use App\Models\IssuedCertificate;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\Transcript;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Relevé de notes: template (design) and grades per issued certificate. Admin only, never public. */
class TranscriptController extends AdminController
{
    public function template()
    {
        $t = Transcript::get();
        $sample = new IssuedCertificate(['code' => 'NB-7KQ4-M2XP', 'holder_name' => 'Yassine Benali', 'course_title' => 'Développement web', 'issued_on' => now()]);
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

    public function edit(IssuedCertificate $certificate)
    {
        return view('admin.certificates.transcript', ['cert' => $certificate, 'state' => Transcript::state($certificate)]);
    }

    public function update(Request $request, IssuedCertificate $certificate)
    {
        $max = (float) Transcript::get()['max'];
        $request->validate(['transcript' => ['required', 'json', 'max:60000']]);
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
            return back()->withErrors(['transcript' => 'أضف عمودًا واحدًا وكفاءة واحدة على الأقل.']);
        }
        $certificate->transcript = [
            'nom' => $str($in['nom'] ?? '', 80), 'prenom' => $str($in['prenom'] ?? '', 80), 'spec' => $str($in['spec'] ?? '', 160),
            'columns' => $columns, 'rows' => $rows, 'globalComment' => $str($in['globalComment'] ?? '', 40),
        ];
        $certificate->save();
        Audit::log('certificate.transcript_saved', $certificate, ['code' => $certificate->code]);

        return back()->with('success', 'تم حفظ كشف النقط.');
    }

    public function reset(IssuedCertificate $certificate)
    {
        $certificate->forceFill(['transcript' => null])->save();

        return back()->with('success', 'أُعيد كشف النقط إلى القالب الافتراضي.');
    }
}
