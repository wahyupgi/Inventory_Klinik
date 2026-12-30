<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import {
    CalendarOutlined,
    CheckCircleOutlined,
    ClearOutlined,
    DatabaseOutlined,
    DeleteOutlined,
    EditOutlined,
    HistoryOutlined,
    PlusOutlined,
    SafetyCertificateOutlined,
    SaveOutlined,
    SyncOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import ActionIconButton from '@/Components/ActionIconButton.vue';
import ExportMenuButton from '@/Components/ExportMenuButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isValidCode,
    isValidNumber,
    isValidOption,
    isValidText,
    ITEM_TYPE_VALUES,
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearFormErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    PurgePreviewResult,
    SimpleCategorySettingItem,
    SimpleDepartmentSettingItem,
    SimpleUnitSettingItem,
    StorageOverview,
    StorageTableMetric,
    SystemSettingsForm,
} from '@/Types';

const props = defineProps<{
    settings: SystemSettingsForm;
    timezones: Array<{ label: string; value: string }>;
    categories: SimpleCategorySettingItem[];
    units: SimpleUnitSettingItem[];
    departments: SimpleDepartmentSettingItem[];
    storageOverview: StorageOverview;
}>();

const { can } = usePermissions();
const { isMobile, modalWidth } = useBreakpoint();

const form = useForm({
    clinic_name: props.settings.clinic_name,
    expiry_critical_days: props.settings.expiry_critical_days,
    expiry_warning_days: props.settings.expiry_warning_days,
    p3k_check_interval_days: props.settings.p3k_check_interval_days ?? 30,
});

useAutoClearFormErrors(form);

watch(
    [() => form.expiry_critical_days, () => form.expiry_warning_days],
    ([critical, warning]) => {
        if (
            form.errors.expiry_warning_days &&
            isValidNumber(critical, { min: 1, max: 365, integer: true }) &&
            isValidNumber(warning, { min: 2, max: 730, integer: true, gt: Number(critical) })
        ) {
            form.clearErrors('expiry_warning_days');
        }
    }
);

const settingsCriticalValid = computed(() =>
    isValidNumber(form.expiry_critical_days, { min: 1, max: 365, integer: true })
);

const settingsWarningValid = computed(() =>
    isValidNumber(form.expiry_warning_days, {
        min: 2,
        max: 730,
        integer: true,
        gt: settingsCriticalValid.value ? Number(form.expiry_critical_days) : undefined,
    })
);

function submitSettings(): void {
    form.put(route('settings.update'), { preserveScroll: true });
}

/* ---------- Kategori ---------- */
const catModalOpen = ref(false);
const catSaving = ref(false);
const catErrors = ref<Record<string, string>>({});
const catForm = reactive({
    code: '',
    name: '',
    item_type: 'medicine',
});

useAutoClearErrors(catErrors, {
    code: () => catForm.code,
    name: () => catForm.name,
    item_type: () => catForm.item_type,
});

function openAddCategory(): void {
    catErrors.value = {};
    catForm.code = '';
    catForm.name = '';
    catForm.item_type = 'medicine';
    catModalOpen.value = true;
}

function submitCategory(): void {
    catErrors.value = {};
    catSaving.value = true;
    router.post(
        route('master.categories.store'),
        {
            code: catForm.code || `CAT-${Date.now().toString().slice(-4)}`,
            name: catForm.name,
            item_type: catForm.item_type,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                catErrors.value = errors;
            },
            onSuccess: () => {
                catModalOpen.value = false;
            },
            onFinish: () => {
                catSaving.value = false;
            },
        }
    );
}

function deleteCategory(id: number): void {
    router.delete(route('master.categories.destroy', id), { preserveScroll: true });
}

/* ---------- Satuan ---------- */
const categoriesPage = ref(1);
const unitsPage = ref(1);
const departmentsPage = ref(1);

const categoryTableColumns = [
    { title: 'No', key: 'no', width: 50, align: 'center' as const },
    { title: 'Nama', dataIndex: 'name', key: 'name' },
    { title: 'Jenis', dataIndex: 'item_type_label', key: 'item_type_label', width: 120 },
    { title: 'Barang', dataIndex: 'items_count', key: 'items_count', width: 70 },
    { title: '', key: 'actions', width: 50 },
];

const unitTableColumns = [
    { title: 'No', key: 'no', width: 50, align: 'center' as const },
    { title: 'Kode', dataIndex: 'code', key: 'code', width: 85 },
    { title: 'Nama', dataIndex: 'name', key: 'name' },
    { title: 'Barang', dataIndex: 'items_count', key: 'items_count', width: 70 },
    { title: '', key: 'actions', width: 50 },
];

const departmentTableColumns = [
    { title: 'No', key: 'no', width: 50, align: 'center' as const },
    { title: 'Nama Bagian / Departemen', dataIndex: 'name', key: 'name' },
    { title: 'Kunjungan', dataIndex: 'visits_count', key: 'visits_count', width: 95, align: 'center' as const },
    { title: 'Aksi', key: 'actions', width: 90, align: 'center' as const },
];

const categoriesPagination = computed(() => ({
    current: categoriesPage.value,
    pageSize: 6,
    showSizeChanger: false,
    hideOnSinglePage: true,
}));

const unitsPagination = computed(() => ({
    current: unitsPage.value,
    pageSize: 6,
    showSizeChanger: false,
    hideOnSinglePage: true,
}));

const departmentsPagination = computed(() => ({
    current: departmentsPage.value,
    pageSize: 6,
    showSizeChanger: false,
    hideOnSinglePage: true,
}));

const storageTablePagination = {
    pageSize: 10,
    showSizeChanger: false,
    hideOnSinglePage: true,
};

watch(
    () => props.categories.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 6));
        if (categoriesPage.value > maxPage) categoriesPage.value = maxPage;
    }
);
watch(
    () => props.units.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 6));
        if (unitsPage.value > maxPage) unitsPage.value = maxPage;
    }
);
watch(
    () => props.departments.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 6));
        if (departmentsPage.value > maxPage) departmentsPage.value = maxPage;
    }
);

const unitModalOpen = ref(false);
const unitSaving = ref(false);
const unitErrors = ref<Record<string, string>>({});
const unitForm = reactive({
    code: '',
    name: '',
    allow_decimal: false,
});

useAutoClearErrors(unitErrors, {
    code: () => unitForm.code,
    name: () => unitForm.name,
});

function openAddUnit(): void {
    unitErrors.value = {};
    unitForm.code = '';
    unitForm.name = '';
    unitForm.allow_decimal = false;
    unitModalOpen.value = true;
}

function submitUnit(): void {
    unitErrors.value = {};
    unitSaving.value = true;
    router.post(
        route('master.units.store'),
        {
            code: unitForm.code.toUpperCase(),
            name: unitForm.name,
            allow_decimal: unitForm.allow_decimal,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                unitErrors.value = errors;
            },
            onSuccess: () => {
                unitModalOpen.value = false;
            },
            onFinish: () => {
                unitSaving.value = false;
            },
        }
    );
}

function deleteUnit(id: number): void {
    router.delete(route('master.units.destroy', id), { preserveScroll: true });
}

/* ---------- Bagian / Departemen ---------- */
const deptModalOpen = ref(false);
const editingDept = ref<SimpleDepartmentSettingItem | null>(null);
const deptSaving = ref(false);
const deptErrors = ref<Record<string, string>>({});
const deptForm = reactive({
    name: '',
});

useAutoClearErrors(deptErrors, {
    name: () => deptForm.name,
});

function openAddDepartment(): void {
    editingDept.value = null;
    deptErrors.value = {};
    deptForm.name = '';
    deptModalOpen.value = true;
}

function openEditDepartment(dept: SimpleDepartmentSettingItem): void {
    editingDept.value = dept;
    deptErrors.value = {};
    deptForm.name = dept.name;
    deptModalOpen.value = true;
}

function submitDepartment(): void {
    deptErrors.value = {};
    deptSaving.value = true;

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            deptErrors.value = errors;
        },
        onSuccess: () => {
            deptModalOpen.value = false;
            editingDept.value = null;
        },
        onFinish: () => {
            deptSaving.value = false;
        },
    };

    if (editingDept.value) {
        router.put(
            route('settings.departments.update', editingDept.value.id),
            { name: deptForm.name },
            options
        );
    } else {
        router.post(
            route('settings.departments.store'),
            { name: deptForm.name },
            options
        );
    }
}

function deleteDepartment(id: number): void {
    router.delete(route('settings.departments.destroy', id), { preserveScroll: true });
}

/* ---------- Penyimpanan & Pembersihan ---------- */
const activeTab = ref('general');
const refreshingStorage = ref(false);
const cleaningSystem = ref(false);
const purgingHistory = ref(false);
const confirmPurgeModalOpen = ref(false);

const todayStr = dayjs().format('YYYY-MM-DD');

const purgeForm = reactive({
    cutoff_date: dayjs().subtract(30, 'day').format('YYYY-MM-DD'),
    include_transactions: true,
    include_logs: true,
    backup_confirmed: false,
    current_password: '',
});

const purgeErrors = ref<Record<string, string>>({});

useAutoClearErrors(purgeErrors, {
    cutoff_date: () => purgeForm.cutoff_date,
    include_transactions: () => `${purgeForm.include_transactions}:${purgeForm.include_logs}`,
    backup_confirmed: () => purgeForm.backup_confirmed,
    current_password: () => purgeForm.current_password,
});
const previewLoading = ref(false);
const previewData = ref<PurgePreviewResult | null>(null);
let previewAbortController: AbortController | null = null;

const storageTableColumns = [
    { title: 'Data / Tabel', dataIndex: 'label', key: 'label' },
    { title: 'Kategori', key: 'category', width: 120 },
    { title: 'Jumlah Baris', key: 'row_count', width: 120, align: 'right' as const },
    { title: 'Ukuran', key: 'size_bytes', width: 110, align: 'right' as const },
];

const categoryMeta: Record<StorageTableMetric['category'], { label: string; color: string }> = {
    history: { label: 'Riwayat', color: 'blue' },
    system: { label: 'Sistem', color: 'orange' },
    master: { label: 'Data Inti', color: 'green' },
};

const previewItems = computed(() => {
    if (!previewData.value) return [];
    const c = previewData.value.counts;
    return [
        { label: 'Kunjungan Pasien', count: c.patient_visits },
        { label: 'Ambil Stok', count: c.goods_receipts },
        { label: 'Pemakaian Klinik', count: c.goods_issues },
        { label: 'Cek Rutin P3K', count: c.first_aid_kit_inspections },
        { label: 'Isi Ulang P3K', count: c.first_aid_kit_refills },
        { label: 'Mutasi Stok', count: c.stock_movements },
        { label: 'Batch Stok Habis', count: c.depleted_batches },
        { label: 'Log Aktivitas', count: c.audit_logs },
        { label: 'Riwayat Ekspor', count: c.export_jobs },
    ].filter((item) => item.count > 0);
});

const progressStatus = computed<'success' | 'active' | 'exception'>(() => {
    if (props.storageOverview.status === 'danger') return 'exception';
    if (props.storageOverview.status === 'warning') return 'active';
    return 'success';
});

const lastCleanedLabel = computed(() => {
    if (!props.storageOverview.last_cleaned_at) return 'Belum pernah';
    return dayjs(props.storageOverview.last_cleaned_at).format('DD MMM YYYY HH:mm');
});

function formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined) return '-';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function refreshStorage(): void {
    if (refreshingStorage.value) return;
    refreshingStorage.value = true;
    router.reload({
        only: ['storageOverview'],
        onFinish: () => {
            refreshingStorage.value = false;
            if (activeTab.value === 'maintenance' && can('settings.manage')) {
                void fetchPurgePreview();
            }
        },
    });
}

function runSystemCleanup(): void {
    cleaningSystem.value = true;
    router.post(
        route('settings.maintenance.cleanup-system'),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (can('settings.manage')) {
                    void fetchPurgePreview();
                }
            },
            onFinish: () => {
                cleaningSystem.value = false;
            },
        }
    );
}

function applyCutoffPreset(daysAgo: number): void {
    purgeForm.cutoff_date = daysAgo === 0 ? todayStr : dayjs().subtract(daysAgo, 'day').format('YYYY-MM-DD');
}

function isCutoffPresetActive(daysAgo: number): boolean {
    const target = daysAgo === 0 ? todayStr : dayjs().subtract(daysAgo, 'day').format('YYYY-MM-DD');
    return purgeForm.cutoff_date === target;
}

const formattedCutoffDate = computed(() => {
    if (!purgeForm.cutoff_date) return '-';
    const parsed = dayjs(purgeForm.cutoff_date);
    return parsed.isValid() ? parsed.format('DD MMM YYYY') : purgeForm.cutoff_date;
});

async function fetchPurgePreview(): Promise<void> {
    if (!can('settings.manage') || !purgeForm.cutoff_date) {
        previewData.value = null;
        return;
    }

    if (!purgeForm.include_transactions && !purgeForm.include_logs) {
        previewData.value = {
            cutoff_date: purgeForm.cutoff_date,
            include_transactions: false,
            include_logs: false,
            counts: {
                patient_visits: 0,
                goods_receipts: 0,
                goods_issues: 0,
                first_aid_kit_inspections: 0,
                first_aid_kit_refills: 0,
                stock_movements: 0,
                depleted_batches: 0,
                audit_logs: 0,
                export_jobs: 0,
            },
            total_rows: 0,
        };
        return;
    }

    if (previewAbortController) {
        previewAbortController.abort();
    }
    previewAbortController = new AbortController();

    previewLoading.value = true;
    try {
        const params = new URLSearchParams({
            cutoff_date: purgeForm.cutoff_date,
            include_transactions: purgeForm.include_transactions ? '1' : '0',
            include_logs: purgeForm.include_logs ? '1' : '0',
        });
        const response = await fetch(`${route('settings.maintenance.preview')}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: previewAbortController.signal,
        });
        if (response.ok) {
            previewData.value = (await response.json()) as PurgePreviewResult;
        }
    } catch {
        // Ignore aborted requests
    } finally {
        previewLoading.value = false;
    }
}

watch(activeTab, (tab) => {
    if (tab === 'maintenance' && can('settings.manage')) {
        void fetchPurgePreview();
    }
});

watch(
    () => [purgeForm.cutoff_date, purgeForm.include_transactions, purgeForm.include_logs],
    () => {
        if (activeTab.value === 'maintenance' && can('settings.manage')) {
            void fetchPurgePreview();
        }
    }
);

function openPurgeConfirm(): void {
    purgeErrors.value = {};
    purgeForm.current_password = '';
    if (!purgeForm.include_transactions && !purgeForm.include_logs) {
        purgeErrors.value.include_transactions = 'Pilih minimal satu jenis data untuk dibersihkan.';
        return;
    }
    if (!purgeForm.backup_confirmed) {
        purgeErrors.value.backup_confirmed = 'Harap centang konfirmasi backup terlebih dahulu.';
        return;
    }
    confirmPurgeModalOpen.value = true;
}

function submitPurgeHistory(): void {
    if (!purgeForm.current_password.trim()) {
        purgeErrors.value = {
            current_password: 'Password akun saat ini wajib diisi untuk konfirmasi pembersihan.',
        };
        return;
    }

    purgingHistory.value = true;
    purgeErrors.value = {};

    router.post(
        route('settings.maintenance.purge-history'),
        {
            cutoff_date: purgeForm.cutoff_date,
            include_transactions: purgeForm.include_transactions,
            include_logs: purgeForm.include_logs,
            backup_confirmed: purgeForm.backup_confirmed,
            current_password: purgeForm.current_password,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                purgeErrors.value = errors;
                if (errors.current_password) {
                    purgeForm.current_password = '';
                    confirmPurgeModalOpen.value = true;
                } else {
                    confirmPurgeModalOpen.value = false;
                }
            },
            onSuccess: () => {
                confirmPurgeModalOpen.value = false;
                purgeForm.current_password = '';
                purgeForm.backup_confirmed = false;
                void fetchPurgePreview();
            },
            onFinish: () => {
                purgingHistory.value = false;
            },
        }
    );
}
</script>

<template>
    <Head title="Pengaturan" />

    <PageHeader
        title="Pengaturan Klinik"
        subtitle="Atur nama klinik, pengingat kadaluarsa, jadwal cek Kotak P3K, serta data referensi (kategori, satuan, dan bagian/departemen)."
    />

    <a-card :bordered="false" class="shadow-xs">
        <a-tabs v-model:active-key="activeTab">
            <!-- Tab 1: Klinik & Peringatan -->
            <a-tab-pane key="general" tab="Klinik & Peringatan">
                <a-form :model="form" layout="vertical" class="max-w-2xl" @finish="submitSettings">
                    <a-form-item
                        label="Nama Klinik"
                        :required="needsRequiredMark(isValidText(form.clinic_name, { max: 150 }), form.errors.clinic_name)"
                        :validate-status="form.errors.clinic_name ? 'error' : ''"
                        :help="form.errors.clinic_name"
                    >
                        <a-input v-model:value="form.clinic_name" :disabled="!can('settings.manage')" />
                    </a-form-item>

                    <a-row :gutter="16">
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Peringatan Kritis (Hari)"
                                :required="needsRequiredMark(settingsCriticalValid, form.errors.expiry_critical_days)"
                                extra="Merah / sangat dekat"
                                :validate-status="form.errors.expiry_critical_days ? 'error' : ''"
                                :help="form.errors.expiry_critical_days"
                            >
                                <a-input-number
                                    v-model:value="form.expiry_critical_days"
                                    :min="1"
                                    :max="365"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Peringatan Utama (Hari)"
                                :required="needsRequiredMark(settingsWarningValid, form.errors.expiry_warning_days)"
                                extra="Kuning / mulai siapkan"
                                :validate-status="form.errors.expiry_warning_days ? 'error' : ''"
                                :help="form.errors.expiry_warning_days"
                            >
                                <a-input-number
                                    v-model:value="form.expiry_warning_days"
                                    :min="2"
                                    :max="730"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Interval Cek P3K (Hari)"
                                :required="needsRequiredMark(isValidNumber(form.p3k_check_interval_days, { min: 1, max: 365, integer: true }), form.errors.p3k_check_interval_days)"
                                extra="Default jadwal cek rutin"
                                :validate-status="form.errors.p3k_check_interval_days ? 'error' : ''"
                                :help="form.errors.p3k_check_interval_days"
                            >
                                <a-input-number
                                    v-model:value="form.p3k_check_interval_days"
                                    :min="1"
                                    :max="365"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                    </a-row>

                    <a-button
                        v-if="can('settings.manage')"
                        type="primary"
                        html-type="submit"
                        :loading="form.processing"
                    >
                        <template #icon><SaveOutlined /></template>
                        Simpan Pengaturan
                    </a-button>
                </a-form>
            </a-tab-pane>

            <!-- Tab 2: Data Referensi (Kategori, Satuan & Bagian/Departemen) -->
            <a-tab-pane key="refs" tab="Data Referensi">
                <a-row :gutter="[16, 16]">
                    <a-col :xs="24" :lg="12">
                        <div class="mb-3 flex items-center justify-between">
                            <div class="text-sm font-semibold">Kategori Barang</div>
                            <a-button v-if="can('categories.manage')" size="small" type="primary" @click="openAddCategory">
                                <template #icon><PlusOutlined /></template>
                                Tambah
                            </a-button>
                        </div>
                        <a-table
                            :data-source="props.categories"
                            :pagination="categoriesPagination"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                            :columns="categoryTableColumns"
                            @change="(p: { current?: number }) => { categoriesPage = p.current || 1; }"
                        >
                            <template #bodyCell="{ column, record, index }">
                                <template v-if="column.key === 'no'">
                                    <span class="text-xs text-slate-500 dark:text-slate-400">
                                        {{ (categoriesPage - 1) * 6 + index + 1 }}
                                    </span>
                                </template>
                                <template v-else-if="column.key === 'actions'">
                                    <a-popconfirm
                                        v-if="can('categories.manage') && record.items_count === 0"
                                        title="Hapus kategori ini?"
                                        ok-text="Hapus"
                                        cancel-text="Batal"
                                        ok-type="danger"
                                        @confirm="deleteCategory(record.id)"
                                    >
                                        <ActionIconButton tone="danger" title="Hapus Kategori">
                                            <DeleteOutlined />
                                        </ActionIconButton>
                                    </a-popconfirm>
                                </template>
                            </template>
                        </a-table>
                    </a-col>

                    <a-col :xs="24" :lg="12">
                        <div class="mb-3 flex items-center justify-between">
                            <div class="text-sm font-semibold">Satuan Barang</div>
                            <a-button v-if="can('units.manage')" size="small" type="primary" @click="openAddUnit">
                                <template #icon><PlusOutlined /></template>
                                Tambah
                            </a-button>
                        </div>
                        <a-table
                            :data-source="props.units"
                            :pagination="unitsPagination"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                            :columns="unitTableColumns"
                            @change="(p: { current?: number }) => { unitsPage = p.current || 1; }"
                        >
                            <template #bodyCell="{ column, record, index }">
                                <template v-if="column.key === 'no'">
                                    <span class="text-xs text-slate-500 dark:text-slate-400">
                                        {{ (unitsPage - 1) * 6 + index + 1 }}
                                    </span>
                                </template>
                                <template v-else-if="column.key === 'actions'">
                                    <a-popconfirm
                                        v-if="can('units.manage') && record.items_count === 0"
                                        title="Hapus satuan ini?"
                                        ok-text="Hapus"
                                        cancel-text="Batal"
                                        ok-type="danger"
                                        @confirm="deleteUnit(record.id)"
                                    >
                                        <ActionIconButton tone="danger" title="Hapus Satuan">
                                            <DeleteOutlined />
                                        </ActionIconButton>
                                    </a-popconfirm>
                                </template>
                            </template>
                        </a-table>
                    </a-col>
                </a-row>

                <!-- Bagian / Departemen -->
                <div class="mt-6 border-t border-slate-200 pt-5 dark:border-slate-700">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                Bagian / Departemen
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                Digunakan sebagai pilihan pada form Kunjungan Pasien.
                            </div>
                        </div>
                        <a-button
                            v-if="can('settings.manage')"
                            size="small"
                            type="primary"
                            @click="openAddDepartment"
                        >
                            <template #icon><PlusOutlined /></template>
                            Tambah
                        </a-button>
                    </div>

                    <a-table
                        :data-source="props.departments"
                        :pagination="departmentsPagination"
                        row-key="id"
                        size="small"
                        :scroll="{ x: 420 }"
                        :columns="departmentTableColumns"
                        @change="(p: { current?: number }) => { departmentsPage = p.current || 1; }"
                    >
                        <template #bodyCell="{ column, record, index }">
                            <template v-if="column.key === 'no'">
                                <span class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ (departmentsPage - 1) * 6 + index + 1 }}
                                </span>
                            </template>
                            <template v-else-if="column.key === 'visits_count'">
                                <a-tag :color="record.visits_count > 0 ? 'blue' : 'default'" class="m-0">
                                    {{ record.visits_count }}
                                </a-tag>
                            </template>
                            <template v-else-if="column.key === 'actions'">
                                <div v-if="can('settings.manage')" class="flex items-center justify-center gap-1.5">
                                    <ActionIconButton
                                        tone="edit"
                                        title="Edit Bagian / Departemen"
                                        @click="openEditDepartment(record)"
                                    >
                                        <EditOutlined />
                                    </ActionIconButton>
                                    <a-popconfirm
                                        :title="
                                            record.visits_count > 0
                                                ? `Hapus '${record.name}' dari daftar pilihan? Riwayat ${record.visits_count} kunjungan yang sudah tercatat tetap aman.`
                                                : `Hapus bagian/departemen '${record.name}'?`
                                        "
                                        ok-text="Hapus"
                                        cancel-text="Batal"
                                        ok-type="danger"
                                        @confirm="deleteDepartment(record.id)"
                                    >
                                        <ActionIconButton tone="danger" title="Hapus Bagian / Departemen">
                                            <DeleteOutlined />
                                        </ActionIconButton>
                                    </a-popconfirm>
                                </div>
                            </template>
                        </template>
                    </a-table>
                </div>
            </a-tab-pane>

            <!-- Tab 3: Penyimpanan & Pembersihan -->
            <a-tab-pane key="maintenance" tab="Penyimpanan & Pembersihan">
                <div class="flex flex-col gap-5">
                    <!-- Section 1: Kapasitas Database -->
                    <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <DatabaseOutlined class="text-blue-600 dark:text-blue-400" />
                                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Kapasitas Database
                                </span>
                                <a-tag color="blue" class="m-0">{{ props.storageOverview.driver_label }}</a-tag>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                <span>Terakhir dibersihkan: <strong class="text-slate-700 dark:text-slate-200">{{ lastCleanedLabel }}</strong></span>
                                <a-button size="small" :loading="refreshingStorage" @click="refreshStorage">
                                    <template #icon><SyncOutlined :spin="refreshingStorage" /></template>
                                    Segarkan
                                </a-button>
                            </div>
                        </div>

                        <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-xs">
                            <span class="font-medium text-slate-700 dark:text-slate-200">
                                {{ formatBytes(props.storageOverview.total_bytes) }} / {{ formatBytes(props.storageOverview.quota_bytes) }}
                            </span>
                            <span class="text-slate-500 dark:text-slate-400">
                                {{ props.storageOverview.usage_percent }}% terpakai
                            </span>
                        </div>
                        <a-progress
                            :percent="props.storageOverview.usage_percent"
                            :status="progressStatus"
                            :show-info="false"
                            class="mb-4"
                        />

                        <a-table
                            :columns="storageTableColumns"
                            :data-source="props.storageOverview.tables"
                            :pagination="storageTablePagination"
                            row-key="key"
                            :size="isMobile ? 'small' : 'middle'"
                            :scroll="{ x: 480 }"
                        >
                            <template #bodyCell="{ column, record }">
                                <template v-if="column.key === 'label'">
                                    <div class="font-medium text-slate-800 dark:text-slate-100">{{ record.label }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ record.table }}</div>
                                </template>
                                <template v-else-if="column.key === 'category'">
                                    <a-tag :color="categoryMeta[record.category as StorageTableMetric['category']].color" class="m-0">
                                        {{ categoryMeta[record.category as StorageTableMetric['category']].label }}
                                    </a-tag>
                                </template>
                                <template v-else-if="column.key === 'row_count'">
                                    <span class="font-semibold">{{ Number(record.row_count).toLocaleString('id-ID') }}</span>
                                </template>
                                <template v-else-if="column.key === 'size_bytes'">
                                    <span class="text-xs text-slate-600 dark:text-slate-300">
                                        {{ formatBytes(record.size_bytes) }}
                                    </span>
                                </template>
                            </template>
                        </a-table>
                    </div>

                    <!-- Section 2: Pembersihan Cepat -->
                    <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                        <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Pembersihan Cepat (Cache & Sesi Kadaluarsa)
                                </div>
                                <div class="text-xs text-slate-500 dark:text-slate-400">
                                    Aman dilakukan kapan saja. Tidak menghapus riwayat transaksi, barang, maupun stok aktif.
                                </div>
                            </div>
                            <a-button
                                v-if="can('settings.manage')"
                                :loading="cleaningSystem"
                                @click="runSystemCleanup"
                            >
                                <template #icon><ClearOutlined /></template>
                                Bersihkan Cache & Sesi
                            </a-button>
                        </div>

                        <a-row :gutter="[12, 12]">
                            <a-col :xs="24" :sm="8">
                                <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
                                    <div class="text-xs text-slate-500 dark:text-slate-400">Sesi Login Kadaluarsa</div>
                                    <div class="mt-0.5 text-lg font-semibold text-slate-900 dark:text-slate-100">
                                        {{ props.storageOverview.quick_clean.expired_sessions.toLocaleString('id-ID') }}
                                    </div>
                                </div>
                            </a-col>
                            <a-col :xs="24" :sm="8">
                                <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
                                    <div class="text-xs text-slate-500 dark:text-slate-400">Cache Kadaluarsa</div>
                                    <div class="mt-0.5 text-lg font-semibold text-slate-900 dark:text-slate-100">
                                        {{ props.storageOverview.quick_clean.expired_cache.toLocaleString('id-ID') }}
                                    </div>
                                </div>
                            </a-col>
                            <a-col :xs="24" :sm="8">
                                <div class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
                                    <div class="text-xs text-slate-500 dark:text-slate-400">Log Ekspor (&gt; 7 Hari)</div>
                                    <div class="mt-0.5 text-lg font-semibold text-slate-900 dark:text-slate-100">
                                        {{ props.storageOverview.quick_clean.old_export_jobs.toLocaleString('id-ID') }}
                                    </div>
                                </div>
                            </a-col>
                        </a-row>
                    </div>

                    <!-- Section 3: Arsip & Bersihkan Riwayat Lama -->
                    <div
                        v-if="can('settings.manage')"
                        class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900/40"
                    >
                        <!-- Header -->
                        <div class="flex flex-col gap-3 border-b border-slate-200/80 bg-slate-50/80 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-slate-700/80 dark:bg-slate-800/40">
                            <div class="flex items-start gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-base text-amber-600 dark:bg-amber-950/60 dark:text-amber-400">
                                    <HistoryOutlined />
                                </div>
                                <div>
                                    <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                        Arsip &amp; Bersihkan Riwayat Lama
                                    </div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">
                                        Hapus riwayat transaksi dan log lama untuk menjaga ukuran database tetap ringan.
                                    </div>
                                </div>
                            </div>
                            <a-tag color="green" class="m-0 w-fit shrink-0">
                                <template #icon><SafetyCertificateOutlined /></template>
                                Stok &amp; Master Aman
                            </a-tag>
                        </div>

                        <div class="space-y-5 p-4 sm:p-5">
                            <!-- Protection Callout -->
                            <div class="flex items-start gap-3 rounded-xl border border-sky-200/80 bg-sky-50/60 px-4 py-3 dark:border-sky-900/60 dark:bg-sky-950/25">
                                <SafetyCertificateOutlined class="mt-0.5 shrink-0 text-base text-sky-600 dark:text-sky-400" />
                                <div class="min-w-0 flex-1 text-xs leading-relaxed text-sky-900/90 dark:text-sky-100/90">
                                    <div class="font-semibold text-sky-950 dark:text-sky-100">
                                        Stok aktif dan master data selalu terlindungi
                                    </div>
                                    <p class="mt-0.5 mb-2 text-sky-800/90 dark:text-sky-200/80">
                                        Fitur ini hanya menghapus riwayat transaksi dan log lama hingga tanggal batas yang dipilih. Data inti berikut
                                        <strong>TIDAK</strong> ikut dihapus atau berubah:
                                    </p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <span
                                            v-for="item in ['Master Barang', 'Kategori & Satuan', 'Akun', 'Stok Aktif', 'Batch Tersisa', 'Daftar & Isi Kotak P3K']"
                                            :key="item"
                                            class="inline-flex items-center gap-1 rounded-md border border-sky-200/80 bg-white/80 px-2 py-0.5 text-[11px] font-medium text-sky-800 dark:border-sky-800/60 dark:bg-slate-900/60 dark:text-sky-200"
                                        >
                                            <CheckCircleOutlined class="text-[10px] text-emerald-600 dark:text-emerald-400" />
                                            {{ item }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Step 1: Backup -->
                            <div class="rounded-xl border border-slate-200/90 bg-slate-50/40 p-4 dark:border-slate-700/80 dark:bg-slate-800/25">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white dark:bg-blue-500">
                                            1
                                        </span>
                                        <div>
                                            <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                Backup Laporan
                                            </div>
                                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                                Unduh arsip laporan (PDF / Excel / CSV) sebelum membersihkan riwayat.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    <ExportMenuButton
                                        report-type="patient_visits"
                                        label="Kunjungan Pasien"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="goods_receipts"
                                        label="Ambil Stok"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="goods_issues"
                                        label="Pemakaian Obat"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="movements"
                                        label="Mutasi Stok"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="stocks"
                                        label="Stok Obat & Alkes"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="clinic_supplies_stock"
                                        label="Stok Barang Klinik"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="clinic_supplies_history"
                                        label="Riwayat Barang Klinik"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                    <ExportMenuButton
                                        report-type="first_aid_kits"
                                        label="Kotak P3K"
                                        block
                                        button-class="!flex !items-center !justify-start !text-left !rounded-lg !h-9"
                                    />
                                </div>
                            </div>

                            <!-- Step 2: Cutoff & Purge -->
                            <div class="rounded-xl border border-slate-200/90 bg-slate-50/40 p-4 dark:border-slate-700/80 dark:bg-slate-800/25">
                                <div class="mb-4 flex items-center gap-2.5">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-bold text-white dark:bg-slate-200 dark:text-slate-900">
                                        2
                                    </span>
                                    <div>
                                        <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            Pilih Batas Tanggal &amp; Bersihkan
                                        </div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400">
                                            Tentukan batas tanggal dan jenis riwayat yang ingin dipangkas.
                                        </div>
                                    </div>
                                </div>

                                <!-- Cutoff Date + Quick Presets -->
                                <div class="mb-4 rounded-xl border border-slate-200 bg-white p-3.5 dark:border-slate-700 dark:bg-slate-900/60">
                                    <div class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-600 dark:text-slate-300">
                                        <CalendarOutlined class="text-slate-400" />
                                        <span>Hapus riwayat hingga tanggal (inklusif)</span>
                                    </div>
                                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                                        <a-input
                                            v-model:value="purgeForm.cutoff_date"
                                            type="date"
                                            :max="todayStr"
                                            class="w-full sm:w-44"
                                        />
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <a-button
                                                size="small"
                                                :type="isCutoffPresetActive(30) ? 'primary' : 'default'"
                                                :ghost="isCutoffPresetActive(30)"
                                                @click="applyCutoffPreset(30)"
                                            >
                                                &gt; 30 Hari (Disarankan)
                                            </a-button>
                                            <a-button
                                                size="small"
                                                :type="isCutoffPresetActive(90) ? 'primary' : 'default'"
                                                :ghost="isCutoffPresetActive(90)"
                                                @click="applyCutoffPreset(90)"
                                            >
                                                &gt; 90 Hari
                                            </a-button>
                                            <a-button
                                                size="small"
                                                :type="isCutoffPresetActive(0) ? 'primary' : 'default'"
                                                :ghost="isCutoffPresetActive(0)"
                                                @click="applyCutoffPreset(0)"
                                            >
                                                s/d Hari Ini
                                            </a-button>
                                        </div>
                                    </div>
                                    <div v-if="purgeErrors.cutoff_date" class="mt-2 text-xs text-rose-600">
                                        {{ purgeErrors.cutoff_date }}
                                    </div>
                                </div>

                                <!-- Scope Selection Cards -->
                                <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <label
                                        class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors"
                                        :class="
                                            purgeForm.include_transactions
                                                ? 'border-blue-300 bg-blue-50/50 dark:border-blue-700/80 dark:bg-blue-950/25'
                                                : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900/60 dark:hover:border-slate-600'
                                        "
                                    >
                                        <a-checkbox v-model:checked="purgeForm.include_transactions" class="mt-0.5" />
                                        <div class="min-w-0 flex-1">
                                            <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                Riwayat Transaksi &amp; Mutasi
                                            </div>
                                            <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                Kunjungan pasien, ambil stok, pemakaian klinik, cek/isi P3K, mutasi, &amp; batch habis.
                                            </div>
                                        </div>
                                    </label>

                                    <label
                                        class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors"
                                        :class="
                                            purgeForm.include_logs
                                                ? 'border-blue-300 bg-blue-50/50 dark:border-blue-700/80 dark:bg-blue-950/25'
                                                : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900/60 dark:hover:border-slate-600'
                                        "
                                    >
                                        <a-checkbox v-model:checked="purgeForm.include_logs" class="mt-0.5" />
                                        <div class="min-w-0 flex-1">
                                            <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                Log Aktivitas &amp; Ekspor
                                            </div>
                                            <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                Catatan audit aktivitas pengguna dan riwayat unduh laporan ekspor.
                                            </div>
                                        </div>
                                    </label>
                                </div>
                                <div v-if="purgeErrors.include_transactions" class="-mt-2 mb-3 text-xs text-rose-600">
                                    {{ purgeErrors.include_transactions }}
                                </div>

                                <!-- Live Preview -->
                                <div class="mb-4 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900/60">
                                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2 text-xs">
                                            <span class="font-semibold text-slate-700 dark:text-slate-200">
                                                Pratinjau Data yang Akan Dihapus
                                            </span>
                                            <span class="rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                s/d {{ formattedCutoffDate }}
                                            </span>
                                        </div>
                                        <a-tag
                                            :color="(previewData?.total_rows ?? 0) > 0 ? 'orange' : 'default'"
                                            class="m-0 tabular-nums"
                                        >
                                            <a-spin v-if="previewLoading" size="small" />
                                            <template v-else>{{ (previewData?.total_rows ?? 0).toLocaleString('id-ID') }} baris</template>
                                        </a-tag>
                                    </div>

                                    <div v-if="previewItems.length > 0" class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                                        <div
                                            v-for="item in previewItems"
                                            :key="item.label"
                                            class="flex items-center justify-between gap-2 rounded-lg border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-700/70 dark:bg-slate-800/50"
                                        >
                                            <span class="truncate text-xs text-slate-600 dark:text-slate-300">
                                                {{ item.label }}
                                            </span>
                                            <span class="shrink-0 text-xs font-bold tabular-nums text-amber-700 dark:text-amber-300">
                                                {{ item.count.toLocaleString('id-ID') }}
                                            </span>
                                        </div>
                                    </div>
                                    <div
                                        v-else-if="!previewLoading"
                                        class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-xs text-slate-500 dark:bg-slate-800/40 dark:text-slate-400"
                                    >
                                        <CheckCircleOutlined class="text-emerald-500" />
                                        <span>Tidak ada baris riwayat lama pada rentang tanggal ini.</span>
                                    </div>
                                </div>

                                <!-- Confirmation & Action Footer -->
                                <div
                                    class="flex flex-col gap-3 rounded-xl border p-3.5 sm:flex-row sm:items-center sm:justify-between"
                                    :class="
                                        (previewData?.total_rows ?? 0) > 0
                                            ? 'border-rose-200/80 bg-rose-50/50 dark:border-rose-900/50 dark:bg-rose-950/15'
                                            : 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900/60'
                                    "
                                >
                                    <div>
                                        <a-checkbox v-model:checked="purgeForm.backup_confirmed">
                                            <span class="text-xs font-medium text-slate-700 sm:text-sm dark:text-slate-200">
                                                Saya sudah mengunduh backup laporan (PDF/Excel) yang diperlukan
                                            </span>
                                        </a-checkbox>
                                        <div v-if="purgeErrors.backup_confirmed" class="mt-1 text-xs text-rose-600">
                                            {{ purgeErrors.backup_confirmed }}
                                        </div>
                                    </div>

                                    <a-button
                                        danger
                                        type="primary"
                                        class="w-full shrink-0 sm:w-auto"
                                        :disabled="!purgeForm.backup_confirmed || (previewData?.total_rows ?? 0) === 0"
                                        :loading="purgingHistory"
                                        @click="openPurgeConfirm"
                                    >
                                        <template #icon><DeleteOutlined /></template>
                                        Bersihkan Riwayat
                                    </a-button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </a-tab-pane>
        </a-tabs>
    </a-card>

    <!-- Confirm Purge Modal -->
    <a-modal
        v-model:open="confirmPurgeModalOpen"
        title="Konfirmasi Pembersihan Riwayat"
        :width="modalWidth(460)"
        centered
        ok-text="Ya, Bersihkan Permanen"
        cancel-text="Batal"
        :ok-button-props="{ danger: true, disabled: !purgeForm.current_password.trim() }"
        :confirm-loading="purgingHistory"
        @ok="submitPurgeHistory"
    >
        <div class="space-y-3 text-sm text-slate-600 dark:text-slate-300">
            <p class="m-0">
                Anda akan menghapus sebanyak
                <strong class="text-rose-600 dark:text-rose-400">
                    {{ (previewData?.total_rows ?? 0).toLocaleString('id-ID') }} baris
                </strong>
                riwayat lama hingga tanggal <strong>{{ purgeForm.cutoff_date }}</strong>.
            </p>
            <div v-if="previewItems.length > 0" class="flex flex-wrap gap-1.5">
                <a-tag v-for="item in previewItems" :key="item.label" color="error" class="m-0 text-xs">
                    {{ item.label }}: {{ item.count.toLocaleString('id-ID') }}
                </a-tag>
            </div>
            <p class="m-0 text-xs text-slate-500 dark:text-slate-400">
                Master barang, Stok aktif, batch yang masih bersisa, dan isi Kotak P3K akan tetap utuh dan tidak berubah.
            </p>
            <a-form layout="vertical" class="mt-2">
                <a-form-item
                    label="Konfirmasi Password Akun"
                    :required="needsRequiredMark(isValidText(purgeForm.current_password, { min: 1 }), purgeErrors.current_password)"
                    :validate-status="purgeErrors.current_password ? 'error' : ''"
                    :help="purgeErrors.current_password"
                    class="mb-0"
                >
                    <a-input-password
                        v-model:value="purgeForm.current_password"
                        autocomplete="current-password"
                        placeholder="Masukkan password akun Anda saat ini"
                        @press-enter="submitPurgeHistory"
                    />
                </a-form-item>
            </a-form>
        </div>
    </a-modal>

    <!-- Add Category Modal -->
    <a-modal
        v-model:open="catModalOpen"
        title="Tambah Kategori"
        :width="modalWidth(480)"
        centered
        ok-text="Simpan"
        cancel-text="Batal"
        :confirm-loading="catSaving"
        @ok="submitCategory"
    >
        <a-form layout="vertical" class="mt-3">
            <a-form-item
                label="Nama Kategori"
                :required="needsRequiredMark(isValidText(catForm.name, { max: 150 }), catErrors.name)"
                :validate-status="catErrors.name ? 'error' : ''"
                :help="catErrors.name"
            >
                <a-input v-model:value="catForm.name" placeholder="Contoh: Obat Luka / Antiseptik" />
            </a-form-item>
            <a-form-item
                label="Jenis Barang"
                :required="needsRequiredMark(isValidOption(catForm.item_type, ITEM_TYPE_VALUES), catErrors.item_type)"
            >
                <a-select
                    v-model:value="catForm.item_type"
                    :options="[
                        { label: 'Obat-obatan', value: 'medicine' },
                        { label: 'BMHP (Habis Pakai)', value: 'bmhp' },
                        { label: 'Alat Kesehatan', value: 'equipment' },
                        { label: 'Barang Klinik', value: 'clinic_supply' },
                    ]"
                />
            </a-form-item>
        </a-form>
    </a-modal>

    <!-- Add Unit Modal -->
    <a-modal
        v-model:open="unitModalOpen"
        title="Tambah Satuan"
        :width="modalWidth(480)"
        centered
        ok-text="Simpan"
        cancel-text="Batal"
        :confirm-loading="unitSaving"
        @ok="submitUnit"
    >
        <a-form layout="vertical" class="mt-3">
            <a-form-item
                label="Kode Singkat"
                :required="needsRequiredMark(isValidCode(unitForm.code, 30), unitErrors.code)"
                :validate-status="unitErrors.code ? 'error' : ''"
                :help="unitErrors.code"
            >
                <a-input v-model:value="unitForm.code" placeholder="Contoh: ROLL" />
            </a-form-item>
            <a-form-item
                label="Nama Satuan"
                :required="needsRequiredMark(isValidText(unitForm.name, { max: 100 }), unitErrors.name)"
                :validate-status="unitErrors.name ? 'error' : ''"
                :help="unitErrors.name"
            >
                <a-input v-model:value="unitForm.name" placeholder="Contoh: Roll" />
            </a-form-item>
            <a-form-item label="Izinkan Angka Desimal">
                <a-switch v-model:checked="unitForm.allow_decimal" />
            </a-form-item>
        </a-form>
    </a-modal>

    <!-- Add / Edit Department Modal -->
    <a-modal
        v-model:open="deptModalOpen"
        :title="editingDept ? 'Edit Bagian / Departemen' : 'Tambah Bagian / Departemen'"
        :width="modalWidth(460)"
        centered
        ok-text="Simpan"
        cancel-text="Batal"
        :confirm-loading="deptSaving"
        @ok="submitDepartment"
    >
        <a-form layout="vertical" class="mt-3" @submit.prevent="submitDepartment">
            <a-form-item
                label="Nama Bagian / Departemen"
                :required="needsRequiredMark(isValidText(deptForm.name, { max: 120 }), deptErrors.name)"
                :validate-status="deptErrors.name ? 'error' : ''"
                :help="deptErrors.name"
            >
                <a-input
                    v-model:value="deptForm.name"
                    placeholder="Contoh: Produksi Line 1"
                    @press-enter="submitDepartment"
                />
            </a-form-item>
            <a-alert
                v-if="editingDept && editingDept.visits_count > 0"
                type="info"
                show-icon
                :message="`${editingDept.visits_count} riwayat kunjungan pasien yang memakai nama '${editingDept.name}' akan otomatis ikut diperbarui.`"
            />
        </a-form>
    </a-modal>
</template>
