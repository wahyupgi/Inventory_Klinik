<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\DepartmentRequest;
use App\Http\Requests\Settings\PurgeHistoryRequest;
use App\Http\Requests\Settings\UpdateSystemSettingsRequest;
use App\Models\Department;
use App\Models\ItemCategory;
use App\Models\PatientVisit;
use App\Models\SystemSetting;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Maintenance\DatabaseMaintenanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly DatabaseMaintenanceService $maintenanceService,
    ) {}

    public function edit(): Response
    {
        Gate::authorize('viewAny', SystemSetting::class);

        $settings = [
            'clinic_name' => (string) SystemSetting::getValue('clinic_name', 'Klinik Pabrik'),
            'clinic_timezone' => (string) SystemSetting::getValue('clinic_timezone', 'Asia/Jakarta'),
            'expiry_critical_days' => (int) SystemSetting::getValue('expiry_critical_days', 30),
            'expiry_warning_days' => (int) SystemSetting::getValue('expiry_warning_days', 60),
            'expiry_notice_days' => (int) SystemSetting::getValue('expiry_notice_days', 90),
            'dead_stock_days' => (int) SystemSetting::getValue('dead_stock_days', 90),
            'unit_cost_optional' => (bool) SystemSetting::getValue('unit_cost_optional', true),
            'currency' => (string) SystemSetting::getValue('currency', 'IDR'),
            'prefix_goods_receipt' => (string) SystemSetting::getValue('prefix_goods_receipt', 'GR'),
            'prefix_goods_issue' => (string) SystemSetting::getValue('prefix_goods_issue', 'GI'),
            'prefix_stock_opname' => (string) SystemSetting::getValue('prefix_stock_opname', 'SO'),
            'prefix_purchase_request' => (string) SystemSetting::getValue('prefix_purchase_request', 'PR'),
            'p3k_check_interval_days' => (int) SystemSetting::getValue('p3k_check_interval_days', 30),
        ];

        $timezones = [
            ['label' => 'Asia/Jakarta (WIB)', 'value' => 'Asia/Jakarta'],
            ['label' => 'Asia/Makassar (WITA)', 'value' => 'Asia/Makassar'],
            ['label' => 'Asia/Jayapura (WIT)', 'value' => 'Asia/Jayapura'],
            ['label' => 'UTC', 'value' => 'UTC'],
        ];

        $categories = ItemCategory::query()
            ->withCount('items')
            ->orderBy('item_type')
            ->orderBy('name')
            ->get()
            ->map(fn (ItemCategory $cat) => [
                'id' => $cat->id,
                'code' => $cat->code,
                'name' => $cat->name,
                'item_type' => $cat->item_type->value,
                'item_type_label' => $cat->item_type->label(),
                'description' => $cat->description,
                'is_active' => $cat->is_active,
                'items_count' => (int) $cat->items_count,
            ])
            ->all();

        $units = Unit::query()
            ->withCount('items')
            ->orderBy('name')
            ->get()
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'allow_decimal' => $unit->allow_decimal,
                'is_active' => $unit->is_active,
                'items_count' => (int) $unit->items_count,
            ])
            ->all();

        $visitCountsByDept = DB::table('patient_visits')
            ->selectRaw('department, COUNT(*) as cnt')
            ->whereNotNull('department')
            ->where('department', '!=', '')
            ->groupBy('department')
            ->pluck('cnt', 'department');

        $departments = Department::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Department $dept) => [
                'id' => $dept->id,
                'name' => $dept->name,
                'is_active' => $dept->is_active,
                'visits_count' => (int) ($visitCountsByDept->get($dept->name) ?? 0),
            ])
            ->all();

        return Inertia::render('Settings/Index', [
            'settings' => $settings,
            'timezones' => $timezones,
            'categories' => $categories,
            'units' => $units,
            'departments' => $departments,
            'storageOverview' => $this->maintenanceService->getStorageOverview(),
        ]);
    }

    public function update(UpdateSystemSettingsRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $meta = [
            'clinic_name' => ['group' => 'clinic', 'type' => 'string'],
            'clinic_timezone' => ['group' => 'clinic', 'type' => 'string'],
            'expiry_critical_days' => ['group' => 'inventory', 'type' => 'int'],
            'expiry_warning_days' => ['group' => 'inventory', 'type' => 'int'],
            'expiry_notice_days' => ['group' => 'inventory', 'type' => 'int'],
            'dead_stock_days' => ['group' => 'inventory', 'type' => 'int'],
            'unit_cost_optional' => ['group' => 'inventory', 'type' => 'bool'],
            'currency' => ['group' => 'inventory', 'type' => 'string'],
            'prefix_goods_receipt' => ['group' => 'numbering', 'type' => 'string'],
            'prefix_goods_issue' => ['group' => 'numbering', 'type' => 'string'],
            'prefix_stock_opname' => ['group' => 'numbering', 'type' => 'string'],
            'prefix_purchase_request' => ['group' => 'numbering', 'type' => 'string'],
            'p3k_check_interval_days' => ['group' => 'p3k', 'type' => 'int'],
        ];

        if (! array_key_exists('expiry_notice_days', $validated) && array_key_exists('expiry_warning_days', $validated)) {
            $currentNotice = (int) SystemSetting::getValue('expiry_notice_days', 90);
            $newWarning = (int) $validated['expiry_warning_days'];
            if ($currentNotice <= $newWarning) {
                $validated['expiry_notice_days'] = min(1095, $newWarning + 30);
            }
        }

        DB::transaction(function () use ($validated, $meta, $actor): void {
            $oldValues = [];
            $newValues = [];

            foreach ($validated as $key => $value) {
                $oldValues[$key] = SystemSetting::getValue($key);
                $stringValue = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;

                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'group' => $meta[$key]['group'] ?? 'general',
                        'value' => $stringValue,
                        'type' => $meta[$key]['type'] ?? 'string',
                    ]
                );

                $newValues[$key] = $value;
            }

            $this->auditLogger->log(
                event: 'settings.updated',
                oldValues: $oldValues,
                newValues: $newValues,
                actor: $actor,
            );
        });

        return back()->with('success', 'Pengaturan sistem berhasil disimpan.');
    }

    public function previewPurge(Request $request): JsonResponse
    {
        Gate::authorize('update', SystemSetting::class);

        $validated = $request->validate([
            'cutoff_date' => ['required', 'date', 'before_or_equal:today'],
            'include_transactions' => ['nullable', 'boolean'],
            'include_logs' => ['nullable', 'boolean'],
        ]);

        $preview = $this->maintenanceService->previewPurge(
            cutoffDate: (string) $validated['cutoff_date'],
            includeTransactions: $request->boolean('include_transactions'),
            includeLogs: $request->boolean('include_logs'),
        );

        return response()->json($preview);
    }

    public function cleanupSystem(Request $request): RedirectResponse
    {
        Gate::authorize('update', SystemSetting::class);

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->maintenanceService->cleanupSystem($actor);

        $total = $result['total_deleted'];
        $msg = $total > 0
            ? "Pembersihan selesai: {$total} data cache, sesi kadaluarsa, dan riwayat ekspor lama berhasil dihapus."
            : 'Tidak ada cache atau sesi kadaluarsa yang perlu dibersihkan saat ini.';

        return back()->with('success', $msg);
    }

    public function purgeHistory(PurgeHistoryRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $result = $this->maintenanceService->purgeHistory(
            cutoffDate: (string) $validated['cutoff_date'],
            includeTransactions: $request->boolean('include_transactions'),
            includeLogs: $request->boolean('include_logs'),
            actor: $actor,
        );

        $total = $result['total_deleted'];
        $msg = $total > 0
            ? "Berhasil membersihkan {$total} baris riwayat lama (s/d {$result['cutoff_date']}). Saldo stok aktif dan master data tetap aman."
            : "Tidak ada riwayat lama hingga tanggal {$result['cutoff_date']} yang perlu dihapus. Saldo stok aktif tetap aman.";

        return back()->with('success', $msg);
    }

    public function storeDepartment(DepartmentRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $name = (string) $request->validated('name');

        $department = Department::query()->create([
            'name' => $name,
            'is_active' => true,
        ]);

        $this->auditLogger->log(
            event: 'department.created',
            auditable: $department,
            newValues: ['name' => $department->name],
            actor: $actor,
        );

        return back()->with('success', "Bagian/departemen \"{$department->name}\" berhasil ditambahkan.");
    }

    public function updateDepartment(DepartmentRequest $request, Department $department): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $oldName = $department->name;
        $newName = (string) $request->validated('name');

        DB::transaction(function () use ($department, $oldName, $newName, $actor): void {
            $department->update(['name' => $newName]);

            if ($oldName !== $newName) {
                PatientVisit::query()
                    ->where('department', $oldName)
                    ->update(['department' => $newName]);
            }

            $this->auditLogger->log(
                event: 'department.updated',
                auditable: $department,
                oldValues: ['name' => $oldName],
                newValues: ['name' => $newName],
                actor: $actor,
            );
        });

        return back()->with('success', "Bagian/departemen berhasil diubah menjadi \"{$newName}\".");
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        Gate::authorize('update', SystemSetting::class);

        /** @var User $actor */
        $actor = $request->user();
        $name = $department->name;

        DB::transaction(function () use ($department, $name, $actor): void {
            $this->auditLogger->log(
                event: 'department.deleted',
                auditable: $department,
                oldValues: ['name' => $name],
                actor: $actor,
            );

            $department->delete();
        });

        return back()->with('success', "Bagian/departemen \"{$name}\" berhasil dihapus.");
    }
}
