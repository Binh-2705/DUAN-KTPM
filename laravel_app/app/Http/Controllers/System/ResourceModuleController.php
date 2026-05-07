<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;

use App\Services\GenericResourceModuleService;
use App\Services\InternalApiClient;
use App\Services\ServiceResourceGateway;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;
use LogicException;

class ResourceModuleController extends Controller
{
    public function __construct(
        private GenericResourceModuleService $modules,
        private InternalApiClient $client,
        private ServiceResourceGateway $gateway,
    ) {}

    public function index(Request $request, string $module): View
    {
        $meta = $this->modules->describe($module);

        $filters = $request->only(['q']);

        // NhanVien can only see their own records for personal modules
        if (in_array($module, ['employee-profiles', 'assignments', 'contracts', 'leave-requests', 'insurances'], true)) {
            $account = (array) session('taikhoan', []);
            $role = strtolower(trim((string) ($account['VaiTro'] ?? '')));
            $ownMaNV = (int) ($account['MaNV'] ?? 0);
            if ($role === 'nhanvien' && $ownMaNV > 0) {
                $filters['ma_nv'] = $ownMaNV;
            }
        }

        $items = $this->modules->paginate($module, $filters);
        $items->appends($request->query());

        return view($this->resolveModuleView($module, 'index'), [
            'moduleKey' => $module,
            'routeKey' => $meta['module']['legacy_name'] ?? $module,
            'moduleConfig' => $meta['module'],
            'resourceConfig' => $meta['resource'],
            'items' => $items,
            'filters' => $request->only(['q']),
            'isSelfView' => isset($filters['ma_nv']),
        ]);
    }

    public function create(string $module): View
    {
        $meta = $this->modules->describe($module);
        abort_if($meta['resource']['read_only'] ?? false, 404);

        // Auto-fill MaNV for NhanVien role
        $defaultRecord = [];
        if (!empty($meta['module']['auto_fill_ma_nv'])) {
            $account = (array) session('taikhoan', []);
            $role = strtolower(trim((string) ($account['VaiTro'] ?? '')));
            if ($role === 'nhanvien' && ($account['MaNV'] ?? 0) > 0) {
                $defaultRecord['MaNV'] = (int) $account['MaNV'];
            }
        }

        return view($this->resolveModuleView($module, 'form'), [
            'mode' => 'create',
            'moduleKey' => $module,
            'routeKey' => $meta['module']['legacy_name'] ?? $module,
            'moduleConfig' => $meta['module'],
            'resourceConfig' => $meta['resource'],
            'record' => $defaultRecord,
            'recordId' => null,
            'fieldLookups' => $this->loadFieldLookups($meta['module']),
        ]);
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        $meta = $this->modules->describe($module);
        abort_if($meta['resource']['read_only'] ?? false, 404);
        $routeKey = $meta['module']['legacy_name'] ?? $module;

        if ($module === 'contracts') {
            $dateError = $this->validateContractDates($request);
            if ($dateError) {
                return back()->withInput()->withErrors(['NgayKetThuc' => $dateError]);
            }
        }

        try {
            $payload = $this->buildPayload($request, $meta['resource'], $meta['module'], false);

            // For accounts: capture plain-text password before it gets hashed in the gateway
            $plainPassword = null;
            if ($module === 'accounts' && isset($payload['MatKhau']) && $payload['MatKhau'] !== '') {
                $plainPassword = $payload['MatKhau'];
            }

            $recordId = $this->modules->create($module, $payload);

            if ($module === 'employee-profiles') {
                $this->syncEmployeeProfileToRelatedModules($payload);
            }

            $successMsg = 'Đã tạo bản ghi thành công.';
            if ($plainPassword !== null) {
                $username = $payload['TenDangNhap'] ?? ('#' . $recordId);
                $successMsg = "Đã tạo tài khoản <strong>{$username}</strong> thành công. Mật khẩu ban đầu: <strong>{$plainPassword}</strong> — vui lòng ghi lại và đưa cho nhân viên.";
            }

            return redirect()->route("{$routeKey}.edit", ['record' => $recordId])
                ->with('success', $successMsg);
        } catch (QueryException|LogicException $exception) {
            return back()->withInput()->withErrors(['form' => 'Khong the tao ban ghi: ' . $exception->getMessage()]);
        }
    }

    public function edit(string $module, string $record): View
    {
        $meta = $this->resolveMetaWithFallback($module);
        abort_if($meta['resource']['read_only'] ?? false, 404);
        $item = $this->modules->find($module, $record);

        if ($item === null) {
            $item = $this->findRecordDirectly($meta, $record);
        }

        // Fallback for employee profiles: load directly from DB when API lookup fails.
        if ($item === null && $module === 'employee-profiles' && ctype_digit($record)) {
            $conn = (string) config('service_registry.services.hr.connection', config('database.default'));

            $byProfileId = DB::connection($conn)
                ->table('hosonhanvien')
                ->where('MaHoSo', (int) $record)
                ->first();

            if ($byProfileId !== null) {
                $item = (array) $byProfileId;
                $item['__resource_id'] = (string) ($item['MaHoSo'] ?? $record);
            }
        }

        // Backward-compatible fallback: some legacy links pass MaNV instead of MaHoSo.
        if ($item === null && $module === 'employee-profiles' && ctype_digit($record)) {
            $conn = (string) config('service_registry.services.hr.connection', config('database.default'));

            $byEmployeeId = DB::connection($conn)
                ->table('hosonhanvien')
                ->where('MaNV', (int) $record)
                ->first();

            if ($byEmployeeId !== null) {
                $item = (array) $byEmployeeId;
                $record = (string) ($item['MaHoSo'] ?? $record);
                $item['__resource_id'] = $record;
            }
        }

        abort_if($item === null, 404);

        return view($this->resolveModuleView($module, 'form'), [
            'mode' => 'edit',
            'moduleKey' => $module,
            'routeKey' => $meta['module']['legacy_name'] ?? $module,
            'moduleConfig' => $meta['module'],
            'resourceConfig' => $meta['resource'],
            'record' => $item,
            'recordId' => $record,
            'fieldLookups' => $this->loadFieldLookups($meta['module']),
        ]);
    }

    private function loadFieldLookups(array $moduleConfig): array
    {
        $result = [];
        foreach ($moduleConfig['field_lookups'] ?? [] as $field => $def) {
            $conn = (string) config("service_registry.services.{$def['service']}.connection", config('database.default'));
            try {
                $rows = DB::connection($conn)
                    ->table($def['table'])
                    ->orderBy($def['label_col'])
                    ->get([$def['value_col'], $def['label_col']]);
                $result[$field] = $rows->map(fn ($r) => [
                    'value' => $r->{$def['value_col']},
                    'label' => $r->{$def['label_col']},
                ])->all();
            } catch (\Throwable) {
                $result[$field] = [];
            }
        }
        return $result;
    }

    private function findRecordDirectly(array $meta, string $record): ?array
    {
        $service = (string) data_get($meta, 'module.service', '');
        $resource = (string) data_get($meta, 'module.resource', '');
        $resourceDef = (array) config("service_registry.services.{$service}.resources.{$resource}", []);

        $table = (string) ($resourceDef['table'] ?? '');
        $primaryKey = $resourceDef['primary_key'] ?? null;
        $conn = (string) config("service_registry.services.{$service}.connection", config('database.default'));

        if ($table === '' || !is_string($primaryKey) || $primaryKey === '') {
            return null;
        }

        $row = DB::connection($conn)
            ->table($table)
            ->where($primaryKey, urldecode($record))
            ->first();

        if ($row === null) {
            return null;
        }

        $item = (array) $row;
        $item['__resource_id'] = (string) ($item[$primaryKey] ?? $record);

        return $item;
    }

    private function resolveMetaWithFallback(string $module): array
    {
        try {
            return $this->modules->describe($module);
        } catch (\Throwable) {
            $moduleConfig = $this->modules->module($module);
            $resourceConfig = $this->gateway->describeResource(
                (string) $moduleConfig['service'],
                (string) $moduleConfig['resource']
            );
            $resourceConfig['read_only'] = (bool) (($moduleConfig['read_only'] ?? false) || ($resourceConfig['read_only'] ?? false));

            return [
                'module' => $moduleConfig,
                'resource' => $resourceConfig,
            ];
        }
    }

    public function update(Request $request, string $module, string $record): RedirectResponse
    {
        $meta = $this->resolveMetaWithFallback($module);
        abort_if($meta['resource']['read_only'] ?? false, 404);
        $routeKey = $meta['module']['legacy_name'] ?? $module;

        if ($module === 'contracts') {
            $dateError = $this->validateContractDates($request);
            if ($dateError) {
                return back()->withInput()->withErrors(['NgayKetThuc' => $dateError]);
            }
        }

        try {
            $payload = $this->buildPayload($request, $meta['resource'], $meta['module'], true);

            if ($module === 'assignments' && ctype_digit($record)) {
                $updated = $this->updateRecordDirectly($meta, $record, $payload);
                if ($updated) {
                    return redirect()->route("{$routeKey}.edit", ['record' => $record])
                        ->with('success', 'Da cap nhat ban ghi thanh cong.');
                }
            }

            $this->modules->update($module, $record, $payload);

            if ($module === 'employee-profiles') {
                $current = $this->modules->find($module, $record) ?? [];
                $this->syncEmployeeProfileToRelatedModules(array_merge($current, $payload));
            }

            return redirect()->route("{$routeKey}.edit", ['record' => $record])
                ->with('success', 'Da cap nhat ban ghi thanh cong.');
        } catch (ModelNotFoundException $exception) {
            if ($module === 'assignments' && ctype_digit($record) && isset($payload) && is_array($payload)) {
                $updated = $this->updateRecordDirectly($meta, $record, $payload);
                if ($updated) {
                    return redirect()->route("{$routeKey}.edit", ['record' => $record])
                        ->with('success', 'Da cap nhat ban ghi thanh cong.');
                }
            }

            return back()->withInput()->withErrors(['form' => 'Khong tim thay ban ghi de cap nhat.']);
        } catch (QueryException|LogicException $exception) {
            return back()->withInput()->withErrors(['form' => 'Khong the cap nhat ban ghi: ' . $exception->getMessage()]);
        }
    }

    private function updateRecordDirectly(array $meta, string $record, array $payload): bool
    {
        $service = (string) data_get($meta, 'module.service', '');
        $resource = (string) data_get($meta, 'module.resource', '');
        $resourceDef = (array) config("service_registry.services.{$service}.resources.{$resource}", []);

        $table = (string) ($resourceDef['table'] ?? '');
        $primaryKey = $resourceDef['primary_key'] ?? null;
        $conn = (string) config("service_registry.services.{$service}.connection", config('database.default'));

        if ($table === '' || !is_string($primaryKey) || $primaryKey === '') {
            return false;
        }

        $affected = DB::connection($conn)
            ->table($table)
            ->where($primaryKey, urldecode($record))
            ->update($payload);

        if ($affected > 0) {
            return true;
        }

        $exists = DB::connection($conn)
            ->table($table)
            ->where($primaryKey, urldecode($record))
            ->exists();

        return $exists;
    }

    public function destroy(string $module, string $record): RedirectResponse
    {
        $meta = $this->modules->describe($module);
        abort_if($meta['resource']['read_only'] ?? false, 404);
        $routeKey = $meta['module']['legacy_name'] ?? $module;

        try {
            $this->modules->delete($module, $record);

            return redirect()->route("{$routeKey}.index")
                ->with('success', 'Da xoa ban ghi thanh cong.');
        } catch (QueryException|LogicException $exception) {
            return back()->withErrors(['form' => 'Khong the xoa ban ghi: ' . $exception->getMessage()]);
        }
    }

    public function destroyLegacy(string $module, string $record): RedirectResponse
    {
        return $this->destroy($module, $record);
    }

    public function assignmentHistory(Request $request): RedirectResponse
    {
        $employeeCode = trim((string) $request->query('manv', $request->query('MaNV', '')));

        return redirect()->route('phancong.index', $employeeCode !== '' ? ['q' => $employeeCode] : []);
    }

    public function deactivateInsurance(string $module, string $record): RedirectResponse
    {
        abort_unless($module === 'insurances', 404);

        $this->client->post("biz/insurances/{$record}/deactivate");

        return redirect()->route('baohiem.index')->with('success', 'Da ngung bao hiem thanh cong.');
    }

    public function approveLeaveRequest(string $module, string $record): RedirectResponse
    {
        abort_unless($module === 'leave-requests', 404);

        $result = $this->client->post("biz/leave-requests/{$record}/approve");
        $ok = (bool) ($result['ok'] ?? false);

        return redirect()->route('nghiphep.index')->with(
            $ok ? 'success' : 'error',
            $ok ? 'Da duyet don nghi phep thanh cong.' : (string) ($result['message'] ?? 'Khong the duyet don nghi phep.')
        );
    }

    public function rejectLeaveRequest(string $module, string $record): RedirectResponse
    {
        abort_unless($module === 'leave-requests', 404);

        $this->client->post("biz/leave-requests/{$record}/reject");

        return redirect()->route('nghiphep.index')->with('success', 'Da tu choi don nghi phep thanh cong.');
    }

    public function exportExcel(Request $request, string $module): StreamedResponse
    {
        $meta = $this->modules->describe($module);
        abort_if((bool) ($meta['module']['disable_export'] ?? false), 404);

        $export = $this->modules->exportRows($module, $request->only(['q']));

        return response()->streamDownload(function () use ($export) {
            echo "\xEF\xBB\xBF";
            echo '<table border="1"><tr>';
            foreach ($export['columns'] as $column) {
                echo '<th>' . e((string) $column) . '</th>';
            }
            echo '</tr>';

            foreach ($export['rows'] as $row) {
                echo '<tr>';
                foreach ($export['columns'] as $column) {
                    echo '<td>' . e((string) data_get($row, $column, '')) . '</td>';
                }
                echo '</tr>';
            }

            echo '</table>';
        }, 'du-lieu-' . Str::slug((string) ($export['meta']['module']['title'] ?? $module), '-') . '-' . now()->format('Ymd-His') . '.xls', [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    private function validateContractDates(Request $request): ?string
    {
        $start = $request->input('NgayBatDau');
        $end = $request->input('NgayKetThuc');

        if (empty($start) || !strtotime((string) $start)) {
            return 'Ngày bắt đầu không hợp lệ.';
        }

        if (!empty($end)) {
            if (!strtotime((string) $end)) {
                return 'Ngày kết thúc không hợp lệ.';
            }
            if (strtotime((string) $end) < strtotime((string) $start)) {
                return 'Ngày kết thúc phải từ ngày bắt đầu trở đi.';
            }
        }

        return null;
    }

    private function buildPayload(Request $request, array $resourceConfig, array $moduleConfig, bool $isUpdate): array
    {
        $payload = [];
        $primaryKeys = is_array($resourceConfig['primary_key'] ?? null)
            ? $resourceConfig['primary_key']
            : [(string) ($resourceConfig['primary_key'] ?? 'id')];
        $fileFields = (array) ($moduleConfig['file_fields'] ?? []);

        // For NhanVien role with auto_fill_ma_nv, force MaNV from session on create
        $forceMaNV = null;
        if (!$isUpdate && !empty($moduleConfig['auto_fill_ma_nv'])) {
            $account = (array) session('taikhoan', []);
            $role = strtolower(trim((string) ($account['VaiTro'] ?? '')));
            if ($role === 'nhanvien' && ($account['MaNV'] ?? 0) > 0) {
                $forceMaNV = (int) $account['MaNV'];
            }
        }

        foreach ($resourceConfig['columns'] as $column) {
            $field = (string) ($column['field'] ?? '');
            $isAutoIncrement = str_contains((string) ($column['extra'] ?? ''), 'auto_increment');

            if ($field === '' || ($isUpdate && in_array($field, $primaryKeys, true)) || $isAutoIncrement) {
                continue;
            }

            // Handle file upload fields
            if (in_array($field, $fileFields, true)) {
                if ($request->hasFile($field) && $request->file($field)->isValid()) {
                    $file = $request->file($field);
                    $filename = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());
                    $uploadDir = base_path('../uploads/photos');
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $file->move($uploadDir, $filename);
                    $payload[$field] = $filename;
                }
                // If no new file uploaded, skip (keep existing value)
                continue;
            }

            if (!$request->has($field)) {
                continue;
            }

            $value = $request->input($field);
            $payload[$field] = $value === '' ? null : $value;
        }

        // Enforce MaNV from session (cannot be tampered by form input)
        if ($forceMaNV !== null) {
            $payload['MaNV'] = $forceMaNV;
        }

        return $payload;
    }

    private function syncEmployeeProfileToRelatedModules(array $profileData): void
    {
        $maNV = (int) ($profileData['MaNV'] ?? 0);
        if ($maNV <= 0) {
            return;
        }

        $connection = (string) config('service_registry.services.hr.connection', config('database.default'));

        $employeeUpdates = [];
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'HoTen', ['HoTen', 'TenNhanVien']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'GioiTinh', ['GioiTinh']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'NgaySinh', ['NgaySinh']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'Email', ['Email']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'DienThoai', ['DienThoai', 'SoDienThoai', 'SDT']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'MaBac', ['MaBac']);
        $this->mapFirstAvailableField($employeeUpdates, $profileData, 'TrangThai', ['TrangThai']);

        if ($employeeUpdates !== [] && Schema::connection($connection)->hasTable('nhanvien')) {
            foreach (array_keys($employeeUpdates) as $column) {
                if (!Schema::connection($connection)->hasColumn('nhanvien', $column)) {
                    unset($employeeUpdates[$column]);
                }
            }

            if ($employeeUpdates !== []) {
                DB::connection($connection)
                    ->table('nhanvien')
                    ->where('MaNV', $maNV)
                    ->update($employeeUpdates);
            }
        }

        $maPB = isset($profileData['MaPB']) && $profileData['MaPB'] !== '' ? (int) $profileData['MaPB'] : null;
        $maCV = isset($profileData['MaCV']) && $profileData['MaCV'] !== '' ? (int) $profileData['MaCV'] : null;

        if ($maPB !== null && $maCV !== null && Schema::connection($connection)->hasTable('phancong')) {
            $latest = DB::connection($connection)
                ->table('phancong')
                ->where('MaNV', $maNV)
                ->orderByDesc('MaQT')
                ->first();

            $isChanged = !$latest
                || (int) ($latest->MaPB ?? 0) !== $maPB
                || (int) ($latest->MaCV ?? 0) !== $maCV;

            if ($isChanged) {
                DB::connection($connection)
                    ->table('phancong')
                    ->insert([
                        'MaNV' => $maNV,
                        'MaPB' => $maPB,
                        'MaCV' => $maCV,
                        'NgayBatDau' => $profileData['NgayVaoLam'] ?? now()->toDateString(),
                        'NgayKetThuc' => null,
                        'LyDoThayDoi' => 'Cap nhat tu nhap nhanh ho so',
                    ]);
            }
        }
    }

    private function mapFirstAvailableField(array &$target, array $source, string $targetKey, array $candidateKeys): void
    {
        foreach ($candidateKeys as $key) {
            if (array_key_exists($key, $source)) {
                $target[$targetKey] = $source[$key] === '' ? null : $source[$key];
                return;
            }
        }
    }

    private function resolveModuleView(string $module, string $page): string
    {
        $meta = config("laravel_resource_modules.{$module}", []);
        $legacyFolder = (string) ($meta['legacy_name'] ?? $meta['legacy_prefix'] ?? '');

        $candidates = [
            $legacyFolder !== '' ? $legacyFolder . '.' . $page : null,
            $legacyFolder !== '' ? Str::replace('-', '_', $legacyFolder) . '.' . $page : null,
            $module . '.' . $page,
            Str::replace('-', '_', $module) . '.' . $page,
            'resource_modules.' . $page,
        ];

        foreach (array_unique(array_filter($candidates)) as $candidate) {
            if (ViewFacade::exists($candidate)) {
                return $candidate;
            }
        }

        return 'resource_modules.' . $page;
    }
}