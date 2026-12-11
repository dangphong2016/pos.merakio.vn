@php
    /** @var array<string, mixed> $field */
    $key = $field['key'];
    $type = $field['type'];
    $id = 'st_'.$key;
    $invalid = $errors->has($key);
    $current = $value;
    $labelText = $field['label'];
@endphp
<div class="st-field {{ $field['col'] ?? 'col-md-6' }}" data-st-field
     data-label="{{ $labelText }} {{ $key }} {{ $field['hint'] ?? '' }}">
    @if ($type === 'toggle')
        <label class="st-switch {{ $invalid ? 'is-invalid' : '' }}" for="{{ $id }}">
            <span class="st-switch__text">
                <span class="st-switch__title">{{ $labelText }}</span>
                @if (! empty($field['hint']))
                    <span class="st-switch__hint">{{ $field['hint'] }}</span>
                @endif
                @if ($invalid)
                    <span class="st-error">{{ $errors->first($key) }}</span>
                @endif
            </span>
            <input type="hidden" name="{{ $key }}" value="0">
            <input class="st-switch__input" type="checkbox" role="switch"
                   id="{{ $id }}" name="{{ $key }}" value="1" @checked($current === '1')>
            <span class="st-switch__ui" aria-hidden="true"></span>
        </label>
    @elseif ($type === 'image')
        @php
            $imageUrl = \App\Modules\Product\Support\ImageStore::url(
                $current,
                \App\Modules\Product\Support\ImageStore::KIND_SETTINGS,
            );
        @endphp
        <div class="st-label">{{ $labelText }}</div>
        <div class="st-upload {{ $invalid ? 'is-invalid' : '' }}">
            <div class="st-upload__preview {{ $imageUrl ? 'has-image' : '' }}">
                @if ($imageUrl)
                    <img src="{{ $imageUrl }}" alt="{{ $labelText }}">
                @else
                    <i class="bi bi-image" aria-hidden="true"></i>
                    <span>Chưa có ảnh</span>
                @endif
            </div>
            <div class="st-upload__body">
                <input class="st-upload__input" type="file" id="{{ $id }}" name="{{ $key }}"
                       accept="image/png,image/jpeg,image/webp,image/gif">
                <label class="st-upload__btn" for="{{ $id }}">
                    <i class="bi bi-upload" aria-hidden="true"></i>
                    {{ $imageUrl ? 'Thay ảnh khác' : 'Chọn ảnh từ máy' }}
                </label>
                @if (! empty($field['hint']))
                    <div class="st-hint">{{ $field['hint'] }}</div>
                @endif
                @if (filled($current))
                    <label class="st-check st-upload__remove">
                        <input type="checkbox" value="1" id="remove_{{ $key }}" name="remove_{{ $key }}">
                        <span>Xoá ảnh hiện tại</span>
                    </label>
                @endif
            </div>
        </div>
        @if ($invalid)
            <div class="st-error">{{ $errors->first($key) }}</div>
        @endif
    @elseif ($type === 'select')
        @php
            $selectOptions = \App\Modules\Setting\Support\Settings::optionsFor($key) ?? ($field['options'] ?? []);
            $selectValue = (string) ($current ?? '');
        @endphp
        <label class="st-label" for="{{ $id }}">{{ $labelText }}</label>
        <select class="form-select st-select {{ $invalid ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $key }}">
            @foreach ($selectOptions as $optValue => $optLabel)
                <option value="{{ $optValue }}" @selected($selectValue === (string) $optValue)>{{ $optLabel }}</option>
            @endforeach
            @if (! array_key_exists($selectValue, $selectOptions) && $selectValue !== '')
                <option value="{{ $selectValue }}" selected>#{{ $selectValue }} (đã không còn hoạt động)</option>
            @endif
        </select>
        @if (! empty($field['hint']))
            <div class="st-hint">{{ $field['hint'] }}</div>
        @endif
        @if ($invalid)
            <div class="st-error">{{ $errors->first($key) }}</div>
        @endif
    @elseif ($type === 'textarea')
        <label class="st-label" for="{{ $id }}">{{ $labelText }}</label>
        <textarea class="form-control st-textarea {{ $invalid ? 'is-invalid' : '' }}" id="{{ $id }}" name="{{ $key }}"
                  rows="2" maxlength="{{ $field['maxlength'] ?? 500 }}">{{ $current }}</textarea>
        @if (! empty($field['hint']))
            <div class="st-hint">{{ $field['hint'] }}</div>
        @endif
        @if ($invalid)
            <div class="st-error">{{ $errors->first($key) }}</div>
        @endif
    @else
        @php
            $inputType = match ($type) {
                'email' => 'email',
                'tel' => 'tel',
                'url' => 'url',
                'time' => 'text',
                'number' => 'number',
                default => 'text',
            };
            if ($type === 'money' && $current !== null && $current !== '') {
                $display = number_format((int) $current, 0, ',', '.');
            } elseif ($type === 'percent' && $current !== null && $current !== '') {
                $display = rtrim(rtrim(number_format((float) $current, 2, '.', ''), '0'), '.');
            } else {
                $display = (string) $current;
            }
        @endphp
        <label class="st-label" for="{{ $id }}">
            {{ $labelText }}
            @if (! empty($field['required']))<span class="st-required" title="Bắt buộc">*</span>@endif
        </label>
        <div class="st-control {{ $invalid ? 'is-invalid' : '' }} {{ in_array($type, ['money', 'percent'], true) ? 'st-control--unit' : '' }}">
            <input class="form-control" type="{{ $inputType }}"
                   id="{{ $id }}" name="{{ $key }}" value="{{ $display }}"
                   @if (! empty($field['maxlength'])) maxlength="{{ $field['maxlength'] }}" @endif
                   @if ($type === 'time') maxlength="5" placeholder="HH:MM" data-time autocomplete="off" @endif
                   @if ($type === 'money') inputmode="numeric" data-money @endif
                   @if ($type === 'percent') inputmode="decimal" data-percent @endif
                   @if ($type === 'number')
                       min="{{ $field['min'] ?? 0 }}" max="{{ $field['max'] ?? 100000 }}"
                       step="1" inputmode="numeric"
                   @endif
                   @if (! empty($field['hint'])) aria-describedby="{{ $id }}_hint" @endif>
            @if ($type === 'money')
                <span class="st-control__unit">đ</span>
            @elseif ($type === 'percent')
                <span class="st-control__unit">%</span>
            @endif
        </div>
        @if (! empty($field['hint']))
            <div class="st-hint" id="{{ $id }}_hint">{{ $field['hint'] }}</div>
        @endif
        @if ($invalid)
            <div class="st-error">{{ $errors->first($key) }}</div>
        @endif
    @endif
</div>
