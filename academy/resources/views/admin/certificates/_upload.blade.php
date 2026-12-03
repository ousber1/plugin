{{-- Image upload with preview for the studio. $k, $label, $url --}}
<div class="field studio-upload" data-upload="{{ $k }}">
    <span class="label">{{ $label }}</span>
    <div class="studio-upload__row">
        <span class="studio-upload__thumb" data-thumb>@if ($url)<img src="{{ $url }}" alt="">@else<x-icon name="upload" size="20"/>@endif</span>
        <label class="btn btn--outline btn--sm">رفع صورة<input type="file" name="upload_{{ $k }}" accept="image/png,image/jpeg,image/webp" hidden data-file></label>
        @if ($url)<label class="check small"><input type="checkbox" name="remove_{{ $k }}" value="1" data-remove> حذف</label>@endif
    </div>
</div>
