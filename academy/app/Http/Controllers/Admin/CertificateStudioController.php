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
    public function edit()
    {
        $s = CertStudio::get();
        $samples = collect(['ar', 'fr', 'en'])->mapWithKeys(fn ($l) => [$l => CertStudio::sample($l, $s)])->all();

        return view('admin.certificates.studio', ['s' => $s, 'samples' => $samples]);
    }

    public function update(Request $request)
    {
        $color = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $img = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'];
        $data = $request->validate([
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

        $s = CertStudio::get();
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
        ]);
        foreach (CertStudio::IMAGES as $k) {
            if (($request->boolean("remove_$k") || $request->hasFile("upload_$k")) && ! empty($s[$k])) {
                Storage::disk('public')->delete($s[$k]);
                $values[$k] = null;
            }
            if ($request->hasFile("upload_$k")) {
                // Signatures/stamps keep transparency (PNG); backgrounds are compressed.
                $values[$k] = $k === 'bg'
                    ? \App\Support\ImageOptimizer::store($request->file("upload_$k"), 'certificates')
                    : $request->file("upload_$k")->store('certificates', 'public');
            }
        }
        Settings::set(['cert_studio' => $values]);
        Audit::log('settings.updated', null, ['group' => 'cert_studio']);

        return back()->with('success', 'تم حفظ تصميم الشهادة. ستُستعمل في كل الشهادات (الجديدة والقديمة) عند توليد PDF.');
    }
}
