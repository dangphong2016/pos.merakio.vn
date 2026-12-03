<?php

namespace App\Modules\Setting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Product\Support\ImageStore;
use App\Modules\Setting\Models\Setting;
use App\Modules\Setting\Requests\SettingsRequest;
use App\Modules\Setting\Support\SettingSchema;
use App\Modules\Setting\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Màn hình cấu hình hệ thống (/admin/settings). Chỉ quản trị viên.
 *
 * Mọi trường được khai báo trong SettingSchema — controller chỉ lo validate,
 * upload ảnh và lưu. Thêm cấu hình mới không cần sửa controller hay view.
 */
class SettingController extends Controller
{
    public function index(Request $request): View
    {
        $groups = SettingSchema::groups();
        $active = (string) $request->query('g', array_key_first($groups));

        if (! array_key_exists($active, $groups)) {
            $active = (string) array_key_first($groups);
        }

        $overrides = Setting::query()
            ->selectRaw('group_key, count(*) as total')
            ->groupBy('group_key')
            ->pluck('total', 'group_key')
            ->all();

        return view('setting::index', [
            'groups' => $groups,
            'activeGroup' => $active,
            'fields' => SettingSchema::fields($active),
            'sections' => SettingSchema::sectionsFor($active),
            'values' => Settings::valuesForGroup($active),
            'overrides' => $overrides,
        ]);
    }

    public function update(SettingsRequest $request, string $group): RedirectResponse
    {
        $groups = SettingSchema::groups();
        abort_unless(array_key_exists($group, $groups), 404);

        $fields = SettingSchema::fields($group);

        // Ảnh chụp giá trị đang dùng trước khi ghi, để chỉ ghi nhật ký khi có thay đổi thật.
        $before = [];
        foreach ($fields as $key => $field) {
            $before[$key] = Settings::valueOf($key);
        }

        $values = [];

        foreach ($fields as $key => $field) {
            if ($field['type'] === SettingSchema::TYPE_TOGGLE) {
                // Checkbox không gửi lên = tắt.
                $value = $request->boolean($key) ? '1' : '0';
                $values[$key] = $value === SettingSchema::defaultValue($field) ? null : $value;

                continue;
            }

            if ($field['type'] === SettingSchema::TYPE_IMAGE) {
                continue;
            }

            $normalised = SettingSchema::normalise($field, $request->input($key));

            // Giá trị trùng mặc định thì không cần lưu ghi đè (giữ bộ đếm "tuỳ chỉnh" đúng).
            if ($normalised !== null && $normalised === SettingSchema::defaultValue($field)) {
                $normalised = null;
            }

            $values[$key] = $normalised;
        }

        foreach ($fields as $key => $field) {
            if ($field['type'] !== SettingSchema::TYPE_IMAGE) {
                continue;
            }

            $current = Settings::get($key);

            if ($request->boolean('remove_'.$key)) {
                if ($current !== null) {
                    ImageStore::delete((string) $current);
                }

                $values[$key] = null;

                continue;
            }

            if ($request->hasFile($key)) {
                $values[$key] = ImageStore::store($request->file($key), ImageStore::KIND_SETTINGS);

                if ($current !== null) {
                    ImageStore::delete((string) $current);
                }
            }
        }

        Settings::put($values, $request->user()?->id);

        $changed = [];
        foreach ($fields as $key => $field) {
            if (Settings::valueOf($key) !== $before[$key]) {
                $changed[] = (string) ($field['label'] ?? $key);
            }
        }

        if ($changed === []) {
            // Bấm lưu nhiều lần nhưng không sửa gì: không tạo thêm bản ghi nhật ký.
            return redirect()
                ->route('admin.settings.index', ['g' => $group])
                ->with('status', 'Không có thay đổi nào để lưu.');
        }

        ActivityLogger::log(
            'settings.update',
            'Cập nhật cấu hình: '.$groups[$group]['title'],
            ['meta' => ['group' => $group, 'changed' => $changed]],
        );

        return redirect()
            ->route('admin.settings.index', ['g' => $group])
            ->with('status', 'Đã lưu cấu hình '.$groups[$group]['title'].'.');
    }

    public function reset(Request $request, string $group): RedirectResponse
    {
        $groups = SettingSchema::groups();
        abort_unless(array_key_exists($group, $groups), 404);

        foreach (SettingSchema::fields($group) as $key => $field) {
            if ($field['type'] !== SettingSchema::TYPE_IMAGE) {
                continue;
            }

            $current = Settings::get($key);

            if ($current !== null) {
                ImageStore::delete((string) $current);
            }
        }

        Settings::resetGroup($group);

        ActivityLogger::log(
            'settings.reset',
            'Khôi phục mặc định cấu hình: '.$groups[$group]['title'],
            ['meta' => ['group' => $group]],
        );

        return redirect()
            ->route('admin.settings.index', ['g' => $group])
            ->with('status', 'Đã khôi phục mặc định nhóm '.$groups[$group]['title'].'.');
    }
}
