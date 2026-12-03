<?php

namespace App\Http\Controllers\Admin;

use App\Support\Audit;
use App\Support\CertStudio;
use App\Support\Locales;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** «استوديو الشهادات»: full design control of the official, verifiable certificate. */
class CertificateStudioController extends AdminController
{
    public function edit(Request $request)
    {
        $designs = CertStudio::designs();
        $id = isset($designs[$request->query('design')]) ? $request->query('design') : 'main';
        $s = CertStudio::get($id);
        $samples = collect(['ar', 'fr', 'en'])->mapWithKeys(fn ($l) => [$l => CertStudio::sample($l, $s)])->all();

        return view('admin.certificates.studio', [
            's' => $s, 'samples' => $samples, 'designs' => $designs, 'designId' => $id, 'design' => $designs[$id],
            'defaults' => collect(array_keys(CertStudio::KINDS))->mapWithKeys(fn ($k) => [$k => CertStudio::defaultDesign($k)])->all(),
        ]);
    }

    /** New design: blank preset for a kind, or a copy of an existing design. */
    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'kind' => ['required', 'in:'.implode(',', array_keys(CertStudio::KINDS))],
            'from' => ['nullable', 'string', 'max:40'], 'template' => ['nullable', 'in:'.implode(',', CertStudio::TEMPLATES)],
        ]);
        $designs = CertStudio::designs();
        abort_if(count($designs) >= 30, 422, 'Too many designs');
        $values = isset($designs[$data['from'] ?? '']) ? CertStudio::get($data['from']) : CertStudio::get('main');
        $values['template'] = $data['template'] ?? ($data['kind'] === 'diploma' && ! isset($designs[$data['from'] ?? '']) ? 'diploma' : $values['template']);
        // A template preset starts with that template's own colours.
        $palette = ['formation' => ['#1e3a8a', '#d4a017'], 'diploma' => ['#1f3f8f', '#c2185b'], 'academic' => ['#3a2a9e', '#f5b82e'], 'premium' => ['#141b34', '#d4af37'], 'ornate' => ['#1e2235', '#b8902f']];
        if (! empty($data['template']) && isset($palette[$data['template']])) {
            [$values['color'], $values['color2']] = $palette[$data['template']];
        }
        do {
            $id = 'd'.strtolower(\Illuminate\Support\Str::random(6));
        } while (isset($designs[$id]));
        CertStudio::save($id, $values, $data['name'], $data['kind']);
        Audit::log('settings.updated', null, ['group' => 'cert_design_created', 'id' => $id]);

        return redirect()->route('admin.certificates.studio', ['design' => $id])->with('success', 'أُنشئ التصميم «'.$data['name'].'».');
    }

    public function destroy(string $design)
    {
        $designs = CertStudio::designs();
        abort_unless(isset($designs[$design]) && $design !== 'main' && empty($designs[$design]['virtual']), 404);
        $all = (array) Settings::get('cert_designs');
        unset($all[$design]);
        Settings::set(['cert_designs' => $all]);
        \App\Models\IssuedCertificate::where('design_id', $design)->update(['design_id' => null]);

        return redirect()->route('admin.certificates.studio')->with('success', 'حُذف التصميم. الوثائق التي كانت تستعمله صارت تستعمل التصميم الافتراضي.');
    }

    public function makeDefault(string $design)
    {
        $designs = CertStudio::designs();
        abort_unless(isset($designs[$design]), 404);
        if (! empty($designs[$design]['virtual'])) {
            CertStudio::save($design, $designs[$design]['s'], $designs[$design]['name'], $designs[$design]['kind']);
        }
        $defaults = (array) Settings::get('cert_default_design');
        $defaults[$designs[$design]['kind']] = $design;
        Settings::set(['cert_default_design' => $defaults]);

        return back()->with('success', 'صار «'.$designs[$design]['name'].'» التصميم الافتراضي لـ'.CertStudio::KINDS[$designs[$design]['kind']].'.');
    }

    public function update(Request $request)
    {
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $img = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'];
        $designs = CertStudio::designs();
        $id = (string) $request->input('design', 'main');
        abort_unless(isset($designs[$id]), 404);
        $data = $request->validate([
            'design_name' => ['nullable', 'string', 'max:60'], 'design_kind' => ['nullable', 'in:'.implode(',', array_keys(CertStudio::KINDS))],
            'fm' => ['nullable', 'array'], 'fm.*' => ['nullable', 'array'], 'fm.*.*' => ['nullable', 'string', 'max:600'],
            'fmFields' => ['nullable', 'array'],
            'template' => ['required', 'in:'.implode(',', CertStudio::TEMPLATES)],
            'type' => ['required', 'in:'.implode(',', CertStudio::TYPES)],
            'lang' => ['required', 'in:ar,fr,en'],
            'color' => $color, 'color2' => $color, 'ink' => $color,
            'font' => ['required', 'in:default,serif'], 'nameStyle' => ['required', 'in:bold,script,caps'],
            'qrPos' => ['required', 'in:foot,head,none'], 'qrSize' => ['required', 'integer', 'between:60,160'],
            'scale' => ['required', 'integer', 'between:80,120'], 'padX' => ['required', 'integer', 'between:30,200'], 'padY' => ['required', 'integer', 'between:30,200'],
            's1name' => ['nullable', 'string', 'max:80'], 's2name' => ['nullable', 'string', 'max:80'],
            ...$this->trRules('org', false, 120), ...$this->trRules('orgDesc', false, 160), ...$this->trRules('issueCity', false, 60),
            ...$this->trRules('s1role', false, 80), ...$this->trRules('s2role', false, 80),
            'texts' => ['nullable', 'array'], 'texts.*.title1' => ['nullable', 'string', 'max:60'], 'texts.*.title2' => ['nullable', 'string', 'max:60'],
            'texts.*.intro' => ['nullable', 'string', 'max:160'], 'texts.*.body' => ['nullable', 'string', 'max:600'],
            'wm' => ['nullable', 'integer', 'between:0,20'],
            'bi' => ['nullable', 'array'], 'bi.*' => ['nullable', 'string', 'max:900'],
            ...collect(CertStudio::IMAGES)->mapWithKeys(fn ($k) => ["upload_$k" => $k === 'bg' ? ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'] : $img])->all(),
        ], ['regex' => 'اختر لونًا صحيحًا.']);

        $s = CertStudio::get($id);
        $texts = [];
        foreach (['ar', 'fr', 'en'] as $l) {
            $texts[$l] = collect(['title1', 'title2', 'intro', 'body'])->mapWithKeys(fn ($k) => [$k => trim((string) $request->input("texts.$l.$k", ''))])->all();
        }
        $values = array_merge($s, collect($data)->only(['template', 'type', 'lang', 'color', 'color2', 'ink', 'font', 'nameStyle', 'qrPos', 'scale', 'padX', 'padY'])->all(), [
            'qrSize' => (int) $data['qrSize'],
            'prefix' => $request->boolean('prefix'), 'showLogo' => $request->boolean('showLogo'), 'showNumber' => $request->boolean('showNumber'),
            'showCode' => $request->boolean('showCode'), 'publicPdf' => $request->boolean('publicPdf'),
            's1name' => (string) ($data['s1name'] ?? ''), 's2name' => (string) ($data['s2name'] ?? ''),
            'org' => $this->trInput($request, 'org'), 'orgDesc' => $this->trInput($request, 'orgDesc'), 'issueCity' => $this->trInput($request, 'issueCity'),
            's1role' => $this->trInput($request, 's1role'), 's2role' => $this->trInput($request, 's2role'),
            'texts' => $texts,
            'wm' => (int) ($data['wm'] ?? 8),
            'bi' => collect(CertStudio::diplomaDefaults())->mapWithKeys(fn ($v, $k) => [$k => trim((string) $request->input("bi.$k", ''))])->all(),
            'fm' => collect(CertStudio::formationDefaults())->map(fn ($texts, $l) => collect($texts)->mapWithKeys(fn ($v, $k) => [$k => trim((string) $request->input("fm.$l.$k", ''))])->filter(fn ($v) => $v !== '')->all())->all(),
            'fmFields' => collect(CertStudio::FM_FIELDS)->mapWithKeys(fn ($k) => [$k => $k === 'name' || $request->boolean("fmFields.$k")])->all(),
        ]);
        foreach (CertStudio::IMAGES as $k) {
            if (($request->boolean("remove_$k") || $request->hasFile("upload_$k")) && ! empty($s[$k])) {
                // Duplicated designs share files: delete only when no other design still uses it.
                $usedElsewhere = collect($designs)->except($id)->contains(fn ($d) => in_array($s[$k], array_intersect_key($d['s'], array_flip(CertStudio::IMAGES)), true));
                if (! $usedElsewhere) {
                    Storage::disk('public')->delete($s[$k]);
                }
                $values[$k] = null;
            }
            if ($request->hasFile("upload_$k")) {
                // Signatures/stamps keep transparency (PNG); backgrounds are compressed.
                $values[$k] = $k === 'bg'
                    ? \App\Support\ImageOptimizer::store($request->file("upload_$k"), 'certificates')
                    : $request->file("upload_$k")->store('certificates', 'public');
            }
        }
        CertStudio::save($id, $values, $data['design_name'] ?? null, $id === 'main' ? null : ($data['design_kind'] ?? null));
        Audit::log('settings.updated', null, ['group' => 'cert_studio']);

        return back()->with('success', 'تم حفظ التصميم. يُطبَّق على كل الوثائق التي تستعمله (الجديدة والقديمة) عند توليد PDF.');
    }
}
