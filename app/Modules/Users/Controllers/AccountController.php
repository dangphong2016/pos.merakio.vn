<?php

namespace App\Modules\Users\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Users\Requests\AccountRequest;
use App\Modules\Users\Support\UserCsvImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Quản lý tài khoản nội bộ (chỉ role=admin).
 *
 * Nguyên tắc toàn vẹn dữ liệu:
 * - "Xóa" một tài khoản đã phát sinh giao dịch = lưu trữ (soft delete) + khóa
 *   đăng nhập; hàng users vẫn còn nên orders.created_by, activity_logs.user_id,
 *   shifts.* giữ nguyên người thực hiện.
 * - Chỉ tài khoản chưa từng tham chiếu bất kỳ bản ghi nghiệp vụ nào mới được
 *   xóa vĩnh viễn (purge).
 * - Không thể tự khóa/tự xóa chính mình và không thể làm mất quản trị viên
 *   hoạt động cuối cùng của hệ thống.
 */
class AccountController extends Controller
{
    private const PER_PAGE = 15;

    /** Max rows streamed to CSV so a wide-open filter cannot exhaust memory/time. */
    private const EXPORT_LIMIT = 20000;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $accounts = $this->buildQuery($filters)->paginate(self::PER_PAGE)->withQueryString();

        $footprints = User::footprints($accounts->pluck('id')->all());

        $counts = [
            'total' => User::query()->count(),
            'active' => User::query()->where('is_active', true)->count(),
            'inactive' => User::query()->where('is_active', false)->count(),
            'archived' => User::onlyTrashed()->count(),
        ];

        return view('users::accounts.index', [
            'accounts' => $accounts,
            'filters' => $filters,
            'counts' => $counts,
            'roles' => User::ROLES,
            'footprints' => $footprints,
            'activeAdminCount' => User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->count(),
        ]);
    }

    /**
     * CSV export of the current filter (UTF-8 BOM + ";" for Vietnamese Excel).
     *
     * Đúng 6 cột của UserCsvImporter (TEMPLATE_HEADERS) nên file xuất ra nhập
     * lại được qua trang Nhập CSV. Trạng thái "Lưu trữ" được xuất dạng
     * "Đã khóa" vì CSV không chứa khái niệm soft-delete; mật khẩu không bao
     * giờ xuất ra trong file.
     */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->buildQuery($this->filters($request))->limit(self::EXPORT_LIMIT);

        $filename = 'tai-khoan-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map('csv_cell', UserCsvImporter::TEMPLATE_HEADERS), ';');

            foreach ($query->cursor() as $account) {
                fputcsv($out, [
                    csv_cell($account->username),
                    csv_cell($account->name),
                    csv_cell($account->email),
                    '',
                    csv_cell($account->role_label),
                    csv_cell($account->trashed() ? 'Đã khóa' : ($account->is_active ? 'Đang dùng' : 'Đã khóa')),
                ], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Trang nhập tài khoản từ CSV (kèm tải file mẫu). */
    public function importForm(): View
    {
        return view('users::accounts.import', [
            'result' => session('import_result'),
            'maxRows' => UserCsvImporter::MAX_ROWS,
            'roles' => User::ROLES,
        ]);
    }

    /** Tải file CSV mẫu (UTF-8 BOM, dấu ";" để mở đúng trong Excel tiếng Việt). */
    public function importTemplate(): StreamedResponse
    {
        $rows = [
            ['admin01', 'Nguyễn Văn Admin', 'admin01@sieuthitrasua.vn', 'MatKhauManh123', 'Quản trị viên', 'Đang dùng'],
            ['nv.anh', 'Trần Thị Anh', '', 'MatKhauManh123', 'Nhân viên', 'Đang dùng'],
            ['bep.hung', 'Lê Văn Hùng', 'bep.hung@sieuthitrasua.vn', 'MatKhauManh123', 'Bếp pha chế', 'Đã khóa'],
        ];

        $headers = UserCsvImporter::TEMPLATE_HEADERS;

        return response()->streamDownload(function () use ($headers, $rows) {
            echo "\xEF\xBB\xBF";

            $out = fopen('php://output', 'w');
            fputcsv($out, array_map('csv_cell', $headers), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map('csv_cell', $row), ';', '"', '');
            }

            fclose($out);
        }, 'mau-import-tai-khoan.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:2048'],
            'update_existing' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Vui lòng chọn file CSV cần nhập.',
            'file.file' => 'File tải lên không hợp lệ.',
            'file.extensions' => 'Chỉ chấp nhận file .csv hoặc .txt.',
            'file.max' => 'File CSV tối đa 2 MB.',
        ]);

        $importer = new UserCsvImporter(
            updateExisting: $request->boolean('update_existing'),
        );

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withErrors(['file' => $e->getMessage()])
                ->withInput();
        }

        if ($result['created'] + $result['updated'] > 0) {
            ActivityLogger::log(
                'user.import',
                "Nhập CSV tài khoản: {$result['created']} mới, {$result['updated']} cập nhật",
                [
                    'meta' => [
                        'created' => $result['created'],
                        'updated' => $result['updated'],
                        'skipped' => $result['skipped'],
                        'file' => $validated['file']->getClientOriginalName(),
                    ],
                ]
            );
        }

        $message = "Đã nhập CSV: thêm mới {$result['created']} tài khoản";
        if ($result['updated'] > 0) {
            $message .= ", cập nhật {$result['updated']}";
        }
        if ($result['skipped'] > 0) {
            $message .= ", bỏ qua {$result['skipped']} dòng lỗi";
        }

        return redirect()
            ->route('admin.users.import')
            ->with('import_result', $result)
            ->with($result['skipped'] > 0 ? 'error' : 'status', $message.'.');
    }

    /**
     * Resolve filters from the query string.
     *
     * @return array{q: string, role: string, status: string, sort: string}
     */
    private function filters(Request $request): array
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'role' => (string) $request->query('role', ''),
            'status' => (string) $request->query('status', ''),
            'sort' => (string) $request->query('sort', 'newest'),
        ];

        if (! array_key_exists($filters['role'], User::ROLES)) {
            $filters['role'] = '';
        }

        if (! in_array($filters['status'], ['', 'active', 'inactive', 'archived'], true)) {
            $filters['status'] = '';
        }

        if (! in_array($filters['sort'], ['newest', 'name', 'last_login', 'role'], true)) {
            $filters['sort'] = 'newest';
        }

        return $filters;
    }

    /** @param  array{q: string, role: string, status: string, sort: string}  $filters */
    private function buildQuery(array $filters): Builder
    {
        $query = $filters['status'] === 'archived' ? User::onlyTrashed()->getQuery() : User::query();

        $query
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';

                $q->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($filters['role'] !== '', fn ($q) => $q->where('role', $filters['role']))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false));

        return match ($filters['sort']) {
            'name' => $query->orderBy('name'),
            'last_login' => $query->orderByDesc('last_login_at')->orderBy('name'),
            'role' => $query->orderByRaw("field(role, 'admin', 'manager', 'staff', 'kitchen')")->orderBy('name'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };
    }

    public function create(): View
    {
        return view('users::accounts.form', [
            'account' => new User([
                'role' => User::ROLE_STAFF,
                'is_active' => true,
            ]),
            'roles' => User::ROLES,
            'mode' => 'create',
            'footprintTotal' => 0,
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $account = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'] ?: null,
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => (bool) $data['is_active'],
        ]);

        ActivityLogger::log(
            'user.create',
            'Tạo tài khoản "'.$account->username.'" ('.$account->role_label.')',
            ['meta' => ['username' => $account->username, 'role' => $account->role]],
        );

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Đã tạo tài khoản '.$account->username.'.');
    }

    public function edit(int $user): View
    {
        $account = User::withTrashed()->findOrFail($user);

        return view('users::accounts.form', [
            'account' => $account,
            'roles' => User::ROLES,
            'mode' => 'edit',
            'footprintTotal' => $account->footprintTotal(),
        ]);
    }

    public function update(AccountRequest $request, int $user): RedirectResponse
    {
        $account = User::withTrashed()->findOrFail($user);
        $actor = $request->user();
        $data = $request->validated();

        if ($account->is($actor)) {
            if ($data['role'] !== $account->role) {
                return back()
                    ->withInput()
                    ->withErrors(['role' => 'Bạn không thể tự đổi vai trò của chính mình.']);
            }

            if (! $data['is_active']) {
                return back()
                    ->withInput()
                    ->withErrors(['is_active' => 'Bạn không thể tự khóa tài khoản đang đăng nhập.']);
            }
        }

        if ($this->wouldDropLastAdmin($account, $data['role'], (bool) $data['is_active'])) {
            return back()
                ->withInput()
                ->withErrors(['role' => 'Đây là quản trị viên đang hoạt động cuối cùng. Hãy tạo hoặc kích hoạt một quản trị viên khác trước.']);
        }

        $changes = [];

        // Username bất biến sau khi tạo: không đưa vào danh sách thay đổi và luôn giữ giá trị gốc bên dưới.
        foreach (['name' => 'tên hiển thị', 'email' => 'email', 'role' => 'vai trò'] as $field => $label) {
            $new = $field === 'email' ? ($data['email'] ?: null) : $data[$field];

            if ((string) $account->{$field} !== (string) $new) {
                $changes[] = $label;
            }
        }

        $account->forceFill([
            'name' => $data['name'],
            'username' => $account->username,
            'email' => $data['email'] ?: null,
            'role' => $data['role'],
            // Tài khoản đã lưu trữ luôn bị khóa cho tới khi được khôi phục.
            'is_active' => $account->trashed() ? false : (bool) $data['is_active'],
        ]);

        if (! empty($data['password'])) {
            $account->password = $data['password'];
            $changes[] = 'mật khẩu';

            // Đổi mật khẩu ⇒ đăng xuất mọi thiết bị khác.
            $account->remember_token = null;
            DB::table('sessions')->where('user_id', $account->getKey())->delete();
        }

        $account->save();

        if (! $data['is_active'] && $account->wasChanged('is_active')) {
            DB::table('sessions')->where('user_id', $account->getKey())->delete();
        }

        if ($account->wasChanged('is_active')) {
            $changes[] = $data['is_active'] ? 'kích hoạt' : 'khóa đăng nhập';
        }

        ActivityLogger::log(
            'user.update',
            'Cập nhật tài khoản "'.$account->username.'"'.($changes !== [] ? ': '.implode(', ', $changes) : ''),
            [
                'user' => $actor,
                'meta' => ['username' => $account->username, 'role' => $account->role],
            ],
        );

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Đã cập nhật tài khoản '.$account->username.'.');
    }

    public function toggleStatus(Request $request, int $user): RedirectResponse
    {
        $account = User::query()->findOrFail($user);
        $activate = $request->boolean('is_active');

        if ($activate) {
            $account->forceFill(['is_active' => true])->save();

            ActivityLogger::log('user.activate', 'Kích hoạt lại tài khoản "'.$account->username.'"', [
                'meta' => ['username' => $account->username],
            ]);

            return back()->with('status', 'Đã kích hoạt tài khoản '.$account->username.'.');
        }

        if ($account->is($request->user())) {
            return back()->with('error', 'Bạn không thể tự khóa tài khoản đang đăng nhập.');
        }

        if ($this->wouldDropLastAdmin($account, $account->role, false)) {
            return back()->with('error', 'Không thể khóa quản trị viên đang hoạt động cuối cùng.');
        }

        $account->forceFill(['is_active' => false])->save();
        DB::table('sessions')->where('user_id', $account->getKey())->delete();

        ActivityLogger::log('user.deactivate', 'Khóa đăng nhập tài khoản "'.$account->username.'"', [
            'meta' => ['username' => $account->username],
        ]);

        return back()->with('status', 'Đã khóa đăng nhập tài khoản '.$account->username.'.');
    }

    public function archive(Request $request, int $user): RedirectResponse
    {
        $account = User::query()->findOrFail($user);

        if ($account->is($request->user())) {
            return back()->with('error', 'Bạn không thể tự xóa tài khoản đang đăng nhập.');
        }

        if ($this->wouldDropLastAdmin($account, $account->role, false)) {
            return back()->with('error', 'Không thể xóa quản trị viên đang hoạt động cuối cùng.');
        }

        $footprint = $account->footprintTotal();

        $account->forceFill([
            'is_active' => false,
            'remember_token' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $account->getKey())->delete();
        $account->delete();

        ActivityLogger::log('user.archive', 'Lưu trữ tài khoản "'.$account->username.'" (giữ '.$footprint.' bản ghi lịch sử)', [
            'user' => $request->user(),
            'meta' => ['username' => $account->username, 'role' => $account->role],
        ]);

        return back()->with(
            'status',
            $footprint > 0
                ? 'Đã lưu trữ tài khoản '.$account->username.'. Toàn bộ '.$footprint.' bản ghi lịch sử (đơn hàng, nhật ký, ca) vẫn giữ nguyên người thực hiện.'
                : 'Đã lưu trữ tài khoản '.$account->username.'. Tài khoản này chưa phát sinh giao dịch nên có thể xóa vĩnh viễn nếu cần.'
        );
    }

    public function restore(Request $request, int $user): RedirectResponse
    {
        $account = User::onlyTrashed()->findOrFail($user);

        $account->restore();
        // Khôi phục nhưng vẫn khóa đăng nhập: admin chủ động kích hoạt lại.
        $account->forceFill(['is_active' => false])->save();

        ActivityLogger::log('user.restore', 'Khôi phục tài khoản "'.$account->username.'" từ lưu trữ', [
            'user' => $request->user(),
            'meta' => ['username' => $account->username, 'role' => $account->role],
        ]);

        return redirect()
            ->route('admin.users.index', ['status' => 'archived'])
            ->with('status', 'Đã khôi phục tài khoản '.$account->username.'. Tài khoản vẫn đang bị khóa đăng nhập, hãy bấm "Kích hoạt" khi sẵn sàng.');
    }

    public function purge(Request $request, int $user): RedirectResponse
    {
        $account = User::onlyTrashed()->findOrFail($user);

        $footprint = $account->footprintTotal();

        if ($footprint > 0) {
            return back()->with(
                'error',
                'Không thể xóa vĩnh viễn '.$account->username.': tài khoản còn '.$footprint.' bản ghi nghiệp vụ tham chiếu. Chỉ có thể giữ ở dạng lưu trữ.'
            );
        }

        $username = $account->username;
        $account->forceDelete();

        ActivityLogger::log('user.purge', 'Xóa vĩnh viễn tài khoản "'.$username.'" (chưa phát sinh giao dịch)', [
            'user' => $request->user(),
            'meta' => ['username' => $username],
        ]);

        return redirect()
            ->route('admin.users.index', ['status' => 'archived'])
            ->with('status', 'Đã xóa vĩnh viễn tài khoản '.$username.'.');
    }

    /** Tài khoản là admin đang hoạt động cuối cùng và thao tác sẽ làm mất quyền đó. */
    private function wouldDropLastAdmin(User $account, string $newRole, bool $newActive): bool
    {
        if ($account->trashed() || $account->role !== User::ROLE_ADMIN || ! $account->is_active) {
            return false;
        }

        if ($newRole === User::ROLE_ADMIN && $newActive) {
            return false;
        }

        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->whereKeyNot($account->getKey())
            ->count() === 0;
    }
}
