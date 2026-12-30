<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import type { TableProps } from 'ant-design-vue';
import dayjs from 'dayjs';
import {
    CalendarOutlined,
    CheckOutlined,
    ClockCircleOutlined,
    DeleteOutlined,
    EditOutlined,
    EyeOutlined,
    MedicineBoxOutlined,
    PlusOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ExportMenuButton from '@/Components/ExportMenuButton.vue';
import ActionIconButton from '@/Components/ActionIconButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isValidDateString,
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearLineErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { PaginatedResponse, PatientVisitRecord, TransactionUnitOption } from '@/Types';

interface AvailableMedicineOption {
    id: number;
    name: string;
    base_unit_id: number;
    base_unit_code: string;
    available_stock: number;
    units: TransactionUnitOption[];
}

const props = defineProps<{
    visits: PaginatedResponse<PatientVisitRecord>;
    summary: {
        today_count: number;
        month_count: number;
        with_medicine_count: number;
    };
    departments: string[];
    departmentOptions?: string[];
    availableItems: AvailableMedicineOption[];
    filters: {
        search: string;
        department: string;
        date_from: string;
        date_to: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isMobile, drawerWidth } = useBreakpoint();

const formDepartmentOptions = computed(() => {
    const source = props.departmentOptions ?? props.departments;
    return source.map((d) => ({ label: d, value: d }));
});

function filterDepartmentOption(input: string, option?: { value?: string }): boolean {
    const target = String(option?.value ?? '').toLowerCase();
    return target.includes(input.trim().toLowerCase());
}

const filterState = reactive({
    search: props.filters.search || '',
    department: props.filters.department || undefined as string | undefined,
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
});

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

const drawerOpen = ref(false);
const detailDrawerOpen = ref(false);
const editing = ref<PatientVisitRecord | null>(null);
const selected = ref<PatientVisitRecord | null>(null);
const submitting = ref(false);
const deleting = ref(false);
const checkingOutId = ref<number | null>(null);
const formErrors = ref<Record<string, string>>({});

watch(
    () => props.visits.data,
    (rows) => {
        if (!selected.value) return;
        const refreshed = rows.find((row) => row.id === selected.value?.id);
        if (refreshed) {
            selected.value = refreshed;
        }
    }
);

interface MedicineLineDraft {
    item_id: number | undefined;
    input_unit_id: number | undefined;
    qty: number;
    dosage_notes: string;
}

const form = reactive({
    visit_date: dayjs().format('YYYY-MM-DD'),
    check_in_time: '',
    check_out_time: '',
    employee_name: '',
    employee_id_number: '',
    department: '',
    complaint: '',
    treatment_notes: '',
    items: [] as MedicineLineDraft[],
});

useAutoClearErrors(formErrors, {
    visit_date: () => form.visit_date,
    check_in_time: () => form.check_in_time,
    check_out_time: () => form.check_out_time,
    employee_name: () => form.employee_name,
    complaint: () => form.complaint,
});
useAutoClearLineErrors(formErrors, () => form.items);

const columns = [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Tanggal', dataIndex: 'visit_date', key: 'visit_date', width: 120 },
    { title: 'Jam Masuk / Keluar', key: 'visit_time', width: 160 },
    { title: 'Karyawan', key: 'employee', width: 200 },
    { title: 'Keluhan', key: 'complaint' },
    { title: 'Obat Diberikan', key: 'medicines', width: 240 },
    { title: 'Petugas', dataIndex: 'handler_name', key: 'handler_name', width: 140 },
    { title: 'Aksi', key: 'actions', width: 104, align: 'center' as const, fixed: 'right' as const },
];

function formatQty(value: number | null | undefined): string {
    if (value === null || value === undefined) return '0';
    return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatDate(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY');
}

function formatDuration(checkIn: string | null | undefined, checkOut: string | null | undefined): string | null {
    if (!checkIn || !checkOut) return null;
    if (!/^\d{2}:\d{2}$/.test(checkIn) || !/^\d{2}:\d{2}$/.test(checkOut)) return null;

    const [inH, inM] = checkIn.split(':').map(Number);
    const [outH, outM] = checkOut.split(':').map(Number);
    let diff = outH * 60 + outM - (inH * 60 + inM);
    if (diff < 0) {
        diff += 24 * 60;
    }

    if (diff === 0) return '< 1 mnt';
    if (diff < 60) return `${diff} mnt`;

    const hours = Math.floor(diff / 60);
    const mins = diff % 60;
    return mins === 0 ? `${hours} jam` : `${hours} jam ${mins} mnt`;
}

function setCurrentTime(field: 'check_in_time' | 'check_out_time'): void {
    form[field] = dayjs().format('HH:mm');
}

function quickCheckOut(record: PatientVisitRecord): void {
    checkingOutId.value = record.id;
    router.patch(
        route('patient-visits.check-out', record.id),
        { check_out_time: dayjs().format('HH:mm') },
        {
            preserveScroll: true,
            onFinish: () => {
                checkingOutId.value = null;
            },
        }
    );
}

function getItemMeta(itemId: number | undefined): AvailableMedicineOption | undefined {
    if (!itemId) return undefined;
    return props.availableItems.find((i) => i.id === itemId);
}

function getSelectedUnit(line: MedicineLineDraft): TransactionUnitOption | undefined {
    const item = getItemMeta(line.item_id);
    if (!item) return undefined;
    return (
        item.units.find((u) => u.id === line.input_unit_id) ??
        item.units.find((u) => u.id === item.base_unit_id)
    );
}

function getLineBaseQty(line: MedicineLineDraft): number {
    const factor = getSelectedUnit(line)?.conversion_factor ?? 1;
    return (Number(line.qty) || 0) * factor;
}

function handleMedicineItemChange(line: MedicineLineDraft, itemId: number): void {
    line.item_id = itemId;
    const item = getItemMeta(itemId);
    line.input_unit_id = item?.base_unit_id;
}

function getUnitOptions(line: MedicineLineDraft): Array<{ label: string; value: number }> {
    const item = getItemMeta(line.item_id);
    if (!item) return [];
    return item.units.map((u) => ({
        label:
            u.conversion_factor === 1
                ? `${u.name} (${u.code})`
                : `${u.name} (${u.code}) • ${formatQty(u.conversion_factor)} ${item.base_unit_code}`,
        value: u.id,
    }));
}

function addMedicineLine(): void {
    form.items.push({ item_id: undefined, input_unit_id: undefined, qty: 1, dosage_notes: '' });
}

function removeMedicineLine(index: number): void {
    form.items.splice(index, 1);
}

function openCreate(): void {
    editing.value = null;
    formErrors.value = {};
    form.visit_date = dayjs().format('YYYY-MM-DD');
    form.check_in_time = dayjs().format('HH:mm');
    form.check_out_time = '';
    form.employee_name = '';
    form.employee_id_number = '';
    form.department = '';
    form.complaint = '';
    form.treatment_notes = '';
    form.items = [];
    drawerOpen.value = true;
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('action') === 'create' && can('patient_visits.manage')) {
        openCreate();
        params.delete('action');
        const nextQuery = params.toString();
        const nextUrl = nextQuery ? `${window.location.pathname}?${nextQuery}` : window.location.pathname;
        window.history.replaceState({}, '', nextUrl);
    }
});

function openDetail(record: PatientVisitRecord): void {
    selected.value = record;
    detailDrawerOpen.value = true;
}

function openEditFromDetail(): void {
    if (!selected.value) return;
    const record = selected.value;
    detailDrawerOpen.value = false;
    editing.value = record;
    formErrors.value = {};
    form.visit_date = record.visit_date || dayjs().format('YYYY-MM-DD');
    form.check_in_time = record.check_in_time || '';
    form.check_out_time = record.check_out_time || '';
    form.employee_name = record.employee_name;
    form.employee_id_number = record.employee_id_number || '';
    form.department = record.department || '';
    form.complaint = record.complaint;
    form.treatment_notes = record.treatment_notes || '';
    form.items = record.items.map((line) => ({
        item_id: line.item_id,
        input_unit_id: line.input_unit_id ?? getItemMeta(line.item_id)?.base_unit_id,
        qty: line.input_qty ?? line.qty,
        dosage_notes: line.dosage_notes || '',
    }));
    drawerOpen.value = true;
}

function submitForm(): void {
    formErrors.value = {};
    submitting.value = true;

    const payload = {
        visit_date: form.visit_date,
        check_in_time: form.check_in_time || null,
        check_out_time: form.check_out_time || null,
        employee_name: form.employee_name,
        employee_id_number: form.employee_id_number || null,
        department: form.department || null,
        complaint: form.complaint,
        treatment_notes: form.treatment_notes || null,
        items: form.items
            .filter((line) => line.item_id !== undefined && line.qty > 0)
            .map((line) => ({
                item_id: line.item_id,
                input_unit_id: line.input_unit_id,
                qty: line.qty,
                dosage_notes: line.dosage_notes || null,
            })),
    };

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            formErrors.value = errors;
        },
        onSuccess: () => {
            drawerOpen.value = false;
            editing.value = null;
        },
        onFinish: () => {
            submitting.value = false;
        },
    };

    if (editing.value) {
        router.put(route('patient-visits.update', editing.value.id), payload, options);
    } else {
        router.post(route('patient-visits.store'), payload, options);
    }
}

function deleteSelected(): void {
    if (!selected.value) return;
    deleting.value = true;
    router.delete(route('patient-visits.destroy', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            detailDrawerOpen.value = false;
            selected.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}

function applyFilters(page = 1): void {
    router.get(
        route('patient-visits.index'),
        {
            search: filterState.search || undefined,
            department: filterState.department || undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            page,
            per_page: props.filters.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function resetFilters(): void {
    filterState.search = '';
    filterState.department = undefined;
    filterState.date_from = '';
    filterState.date_to = '';
    applyFilters(1);
}

const handleTableChange: TableProps['onChange'] = (pagination) => {
    applyFilters(pagination.current || 1);
};
</script>

<template>
    <Head title="Kunjungan Pasien" />

    <PageHeader
        title="Kunjungan Pasien (Karyawan Sakit)"
        subtitle="Catat keluhan karyawan yang datang ke klinik dan obat yang diberikan. Stok klinik otomatis berkurang."
    >
        <template #actions>
            <ExportMenuButton
                report-type="patient_visits"
                label="Ekspor"
                :params="{
                    search: filterState.search,
                    department: filterState.department,
                    date_from: filterState.date_from,
                    date_to: filterState.date_to,
                }"
            />
            <a-button v-if="can('patient_visits.manage')" type="primary" @click="openCreate">
                <template #icon><PlusOutlined /></template>
                Catat Kunjungan
            </a-button>
        </template>
    </PageHeader>

    <!-- Summary Row -->
    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-5">
        <a-col :xs="24" :sm="12" :md="8">
            <StatCard
                variant="hero"
                title="Kunjungan Hari Ini"
                :value="props.summary.today_count"
                suffix="pasien"
                badge="Hari ini"
                description="Karyawan berobat pada hari berjalan"
                nav-icon="visits"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :md="8">
            <StatCard
                title="Kunjungan Bulan Ini"
                :value="props.summary.month_count"
                suffix="pasien"
                tone="primary"
                description="Akumulasi kunjungan bulan berjalan"
                :icon="CalendarOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="24" :md="8">
            <StatCard
                title="Diberi Obat"
                :value="props.summary.with_medicine_count"
                suffix="pasien"
                tone="success"
                description="Kunjungan dengan pemberian obat klinik"
                :icon="MedicineBoxOutlined"
            />
        </a-col>
    </a-row>

    <!-- Table Card -->
    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2.5">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari nama karyawan, NIK, atau keluhan..."
                class="w-full sm:w-64"
                @press-enter="applyFilters(1)"
            >
                <template #prefix><SearchOutlined class="text-slate-400" /></template>
            </a-input>

            <a-select
                v-model:value="filterState.department"
                allow-clear
                placeholder="Semua Bagian"
                class="w-full sm:w-44"
                :options="props.departments.map((d) => ({ label: d, value: d }))"
                @change="applyFilters(1)"
            />

            <div class="grid w-full grid-cols-2 items-center gap-2 sm:flex sm:w-auto">
                <a-input
                    v-model:value="filterState.date_from"
                    type="date"
                    class="w-full sm:w-36"
                    @change="applyFilters(1)"
                />
                <span class="hidden text-xs text-slate-400 sm:inline">s/d</span>
                <a-input
                    v-model:value="filterState.date_to"
                    type="date"
                    class="w-full sm:w-36"
                    @change="applyFilters(1)"
                />
            </div>

            <div class="flex w-full items-center gap-2 sm:w-auto">
                <a-button type="primary" ghost @click="applyFilters(1)">Cari</a-button>
                <a-button @click="resetFilters">
                    <template #icon><ReloadOutlined /></template>
                </a-button>
            </div>
        </div>

        <a-table
            :columns="columns"
            :data-source="props.visits.data"
            row-key="id"
            :size="isMobile ? 'small' : 'middle'"
            :scroll="{ x: 1020 }"
            :pagination="{
                current: props.visits.current_page,
                pageSize: props.visits.per_page,
                total: props.visits.total,
                showSizeChanger: false,
                hideOnSinglePage: true,
            }"
            @change="handleTableChange"
        >
            <template #bodyCell="{ column, record, index }">
                <template v-if="column.key === 'no'">
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        {{ (props.visits.current_page - 1) * props.visits.per_page + index + 1 }}
                    </span>
                </template>
                <template v-else-if="column.key === 'visit_date'">
                    {{ formatDate(record.visit_date) }}
                </template>
                <template v-else-if="column.key === 'visit_time'">
                    <div v-if="record.check_in_time && record.check_out_time">
                        <div class="font-mono text-xs font-medium text-slate-800 dark:text-slate-200">
                            {{ record.check_in_time }} – {{ record.check_out_time }}
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ formatDuration(record.check_in_time, record.check_out_time) }}
                        </div>
                    </div>
                    <div v-else-if="record.check_in_time">
                        <div class="font-mono text-xs font-medium text-slate-800 dark:text-slate-200">
                            {{ record.check_in_time }} – ...
                        </div>
                        <a-tag color="warning" class="mt-1 m-0 text-[11px]">Di Klinik</a-tag>
                    </div>
                    <div v-else-if="record.check_out_time">
                        <div class="font-mono text-xs text-slate-700 dark:text-slate-300">
                            - – {{ record.check_out_time }}
                        </div>
                    </div>
                    <span v-else class="text-xs text-slate-400">-</span>
                </template>
                <template v-else-if="column.key === 'employee'">
                    <div class="font-medium text-slate-900 dark:text-slate-100">{{ record.employee_name }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">
                        {{ [record.employee_id_number, record.department].filter(Boolean).join(' • ') || '-' }}
                    </div>
                </template>
                <template v-else-if="column.key === 'complaint'">
                    <div class="text-sm text-slate-700 dark:text-slate-300">{{ record.complaint }}</div>
                </template>
                <template v-else-if="column.key === 'medicines'">
                    <div v-if="record.items && record.items.length > 0" class="flex flex-wrap gap-1">
                        <a-tag v-for="m in record.items" :key="m.id" color="blue" class="m-0 text-xs">
                            {{ m.item_name }} ({{ formatQty(m.input_qty ?? m.qty) }} {{ m.input_unit_code || m.base_unit_code }})
                        </a-tag>
                    </div>
                    <span v-else class="text-xs text-slate-400">Tanpa obat</span>
                </template>
                <template v-else-if="column.key === 'actions'">
                    <div class="flex items-center justify-center gap-1.5">
                        <a-popconfirm
                            v-if="can('patient_visits.manage') && record.check_in_time && !record.check_out_time"
                            title="Catat jam keluar pasien sekarang?"
                            ok-text="Ya, Catat"
                            cancel-text="Batal"
                            @confirm="quickCheckOut(record)"
                        >
                            <ActionIconButton
                                tone="success"
                                title="Catat Jam Keluar Sekarang"
                                :disabled="checkingOutId === record.id"
                            >
                                <CheckOutlined />
                            </ActionIconButton>
                        </a-popconfirm>
                        <ActionIconButton tone="info" title="Lihat Detail" @click="openDetail(record)">
                            <EyeOutlined />
                        </ActionIconButton>
                    </div>
                </template>
            </template>
            <template #emptyText>
                <EmptyState
                    compact
                    title="Belum ada kunjungan pasien"
                    description="Klik 'Catat Kunjungan' ketika ada karyawan sakit yang datang ke klinik."
                />
            </template>
        </a-table>
    </a-card>

    <!-- Create / Edit Drawer -->
    <a-drawer
        v-model:open="drawerOpen"
        :title="editing ? `Ubah Kunjungan (${editing.visit_number})` : 'Catat Kunjungan Karyawan Sakit'"
        :width="drawerWidth(620)"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="8">
                    <a-form-item
                        label="Tanggal"
                        :required="needsRequiredMark(isValidDateString(form.visit_date), formErrors.visit_date)"
                        :validate-status="formErrors.visit_date ? 'error' : ''"
                        :help="formErrors.visit_date"
                    >
                        <a-input v-model:value="form.visit_date" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="12" :sm="8">
                    <a-form-item
                        label="Jam Masuk"
                        :validate-status="formErrors.check_in_time ? 'error' : ''"
                        :help="formErrors.check_in_time"
                    >
                        <a-input v-model:value="form.check_in_time" type="time" />
                        <template #extra>
                            <button
                                type="button"
                                class="cursor-pointer border-0 bg-transparent p-0 text-[11px] font-medium text-blue-600 hover:underline dark:text-blue-400"
                                @click="setCurrentTime('check_in_time')"
                            >
                                Sekarang
                            </button>
                        </template>
                    </a-form-item>
                </a-col>
                <a-col :xs="12" :sm="8">
                    <a-form-item
                        label="Jam Keluar"
                        :validate-status="formErrors.check_out_time ? 'error' : ''"
                        :help="formErrors.check_out_time"
                    >
                        <a-input v-model:value="form.check_out_time" type="time" />
                        <template #extra>
                            <div class="flex flex-wrap items-center justify-between gap-x-2 text-[11px] leading-snug text-slate-400">
                                <span>Kosongkan bila masih di klinik</span>
                                <button
                                    type="button"
                                    class="cursor-pointer border-0 bg-transparent p-0 text-[11px] font-medium text-blue-600 hover:underline dark:text-blue-400"
                                    @click="setCurrentTime('check_out_time')"
                                >
                                    Sekarang
                                </button>
                            </div>
                        </template>
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item
                label="Nama Karyawan"
                :required="needsRequiredMark(isValidText(form.employee_name, { max: 150 }), formErrors.employee_name)"
                :validate-status="formErrors.employee_name ? 'error' : ''"
                :help="formErrors.employee_name"
            >
                <a-input v-model:value="form.employee_name" placeholder="Nama lengkap karyawan" />
            </a-form-item>

            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item label="NIK (Opsional)">
                        <a-input v-model:value="form.employee_id_number" placeholder="Contoh: EMP-0012" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item label="Bagian / Departemen (Opsional)">
                        <a-auto-complete
                            v-model:value="form.department"
                            allow-clear
                            :options="formDepartmentOptions"
                            :filter-option="filterDepartmentOption"
                            placeholder="Contoh: Produksi Line 1"
                        />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item
                label="Keluhan"
                :required="needsRequiredMark(isValidText(form.complaint, { max: 2000 }), formErrors.complaint)"
                :validate-status="formErrors.complaint ? 'error' : ''"
                :help="formErrors.complaint"
            >
                <a-textarea
                    v-model:value="form.complaint"
                    :rows="2"
                    placeholder="Contoh: Pusing, demam sejak pagi, nyeri lambung..."
                />
            </a-form-item>

            <a-form-item label="Tindakan / Catatan (Opsional)">
                <a-textarea
                    v-model:value="form.treatment_notes"
                    :rows="2"
                    placeholder="Contoh: Tensi 120/80, istirahat 1 jam di ruang observasi..."
                />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <div>
                    <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                        Obat / BMHP Diberikan (Opsional)
                    </span>
                    <div class="text-xs text-slate-500">
                        Stok klinik akan otomatis berkurang bila obat ditambahkan.
                    </div>
                </div>
                <a-button size="small" type="dashed" @click="addMedicineLine">
                    <template #icon><PlusOutlined /></template>
                    Tambah Obat
                </a-button>
            </div>

            <div v-if="form.items.length > 0" class="flex flex-col gap-2.5">
                <div
                    v-for="(line, idx) in form.items"
                    :key="idx"
                    class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-select
                                :value="line.item_id"
                                show-search
                                option-filter-prop="label"
                                placeholder="Pilih obat atau barang..."
                                class="mb-2 w-full"
                                :options="
                                    props.availableItems.map((i) => ({
                                        label: `${i.name} (tersedia: ${formatQty(i.available_stock)} ${i.base_unit_code})`,
                                        value: i.id,
                                    }))
                                "
                                @change="(val: number) => handleMedicineItemChange(line, val)"
                            />
                            <a-row :gutter="8">
                                <a-col :xs="9" :sm="6">
                                    <a-input-number
                                        v-model:value="line.qty"
                                        :min="getSelectedUnit(line)?.allow_decimal ? 0.01 : 1"
                                        :step="getSelectedUnit(line)?.allow_decimal ? 0.1 : 1"
                                        class="w-full"
                                    />
                                </a-col>
                                <a-col :xs="15" :sm="9">
                                    <a-select
                                        v-model:value="line.input_unit_id"
                                        :disabled="!line.item_id"
                                        placeholder="Satuan"
                                        class="w-full"
                                        :options="getUnitOptions(line)"
                                    />
                                </a-col>
                                <a-col :xs="24" :sm="9" class="mt-2 sm:mt-0">
                                    <a-input
                                        v-model:value="line.dosage_notes"
                                        placeholder="Aturan pakai (opsional)"
                                    />
                                </a-col>
                            </a-row>
                            <div
                                v-if="
                                    line.item_id &&
                                    getSelectedUnit(line) &&
                                    getSelectedUnit(line)!.conversion_factor !== 1
                                "
                                class="mt-1.5 text-xs text-blue-600 dark:text-blue-400"
                            >
                                = {{ formatQty(getLineBaseQty(line)) }} {{ getItemMeta(line.item_id)?.base_unit_code }} dari stok klinik
                            </div>
                            <div
                                v-if="
                                    !editing &&
                                    line.item_id &&
                                    getItemMeta(line.item_id) &&
                                    getLineBaseQty(line) > (getItemMeta(line.item_id)?.available_stock ?? 0)
                                "
                                class="mt-1 text-xs text-rose-600"
                            >
                                Stok klinik tidak cukup (butuh {{ formatQty(getLineBaseQty(line)) }}, tersedia
                                {{ formatQty(getItemMeta(line.item_id)?.available_stock ?? 0) }}
                                {{ getItemMeta(line.item_id)?.base_unit_code }}).
                            </div>
                        </div>

                        <ActionIconButton
                            tone="danger"
                            title="Hapus Obat"
                            @click="removeMedicineLine(idx)"
                        >
                            <DeleteOutlined />
                        </ActionIconButton>
                    </div>
                </div>
            </div>
            <div v-else class="rounded-lg border border-dashed border-slate-200 px-3 py-4 text-center text-xs text-slate-400 dark:border-slate-700">
                Belum ada obat ditambahkan (boleh dikosongkan bila hanya pemeriksaan / istirahat).
            </div>
        </a-form>

        <template #footer>
            <div class="flex justify-end gap-2">
                <a-button @click="drawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="submitting" @click="submitForm">
                    {{ editing ? 'Simpan Perubahan' : 'Simpan Kunjungan' }}
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Detail Drawer with Edit & Delete -->
    <a-drawer v-model:open="detailDrawerOpen" title="Detail Kunjungan Pasien" :width="drawerWidth(520)">
        <template v-if="selected">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="No. Kunjungan">
                    <span class="font-mono text-xs">{{ selected.visit_number }}</span>
                </a-descriptions-item>
                <a-descriptions-item label="Tanggal">{{ formatDate(selected.visit_date) }}</a-descriptions-item>
                <a-descriptions-item label="Jam Masuk">
                    <span class="font-mono text-xs">{{ selected.check_in_time || '-' }}</span>
                </a-descriptions-item>
                <a-descriptions-item label="Jam Keluar">
                    <div v-if="selected.check_out_time" class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs">{{ selected.check_out_time }}</span>
                        <span
                            v-if="selected.check_in_time"
                            class="text-xs text-slate-500 dark:text-slate-400"
                        >
                            ({{ formatDuration(selected.check_in_time, selected.check_out_time) }})
                        </span>
                    </div>
                    <a-tag v-else-if="selected.check_in_time" color="warning" class="m-0">
                        Masih di Klinik
                    </a-tag>
                    <span v-else>-</span>
                </a-descriptions-item>
                <a-descriptions-item label="Nama Karyawan">{{ selected.employee_name }}</a-descriptions-item>
                <a-descriptions-item label="NIK">{{ selected.employee_id_number || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Bagian / Departemen">{{ selected.department || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Keluhan">{{ selected.complaint }}</a-descriptions-item>
                <a-descriptions-item label="Tindakan / Catatan">{{ selected.treatment_notes || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Petugas">{{ selected.handler_name }}</a-descriptions-item>
                <a-descriptions-item v-if="selected.goods_issue_number" label="Ref. Stok Keluar">
                    <span class="font-mono text-xs">{{ selected.goods_issue_number }}</span>
                </a-descriptions-item>
            </a-descriptions>

            <div class="mb-2 text-sm font-semibold">Obat / BMHP Diberikan</div>
            <a-table
                :data-source="selected.items"
                :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                row-key="id"
                size="small"
                :scroll="{ x: 420 }"
                :columns="[
                    { title: 'Nama Obat / Barang', dataIndex: 'item_name', key: 'item_name' },
                    { title: 'Jumlah', key: 'qty', width: 110 },
                    { title: 'Aturan Pakai', dataIndex: 'dosage_notes', key: 'dosage_notes', width: 140 },
                ]"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'qty'">
                        <div>{{ formatQty(record.input_qty ?? record.qty) }} {{ record.input_unit_code || record.base_unit_code }}</div>
                        <div v-if="record.conversion_factor > 1" class="text-[11px] text-slate-400">
                            (= {{ formatQty(record.qty) }} {{ record.base_unit_code }})
                        </div>
                    </template>
                    <template v-else-if="column.key === 'dosage_notes'">
                        {{ record.dosage_notes || '-' }}
                    </template>
                </template>
                <template #emptyText>
                    <EmptyState
                        compact
                        title="Tanpa pemberian obat"
                        description="Tidak ada obat yang diberikan pada kunjungan ini."
                    />
                </template>
            </a-table>
        </template>

        <template v-if="selected" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <a-popconfirm
                    v-if="can('patient_visits.manage')"
                    title="Hapus catatan kunjungan ini? Jika ada obat yang diberikan, stok klinik akan otomatis dikembalikan."
                    ok-text="Ya, Hapus"
                    cancel-text="Batal"
                    ok-type="danger"
                    @confirm="deleteSelected"
                >
                    <a-button type="primary" danger :loading="deleting">
                        <template #icon><DeleteOutlined /></template>
                        Hapus
                    </a-button>
                </a-popconfirm>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="detailDrawerOpen = false">Tutup</a-button>
                    <a-button
                        v-if="can('patient_visits.manage') && selected.check_in_time && !selected.check_out_time"
                        :loading="checkingOutId === selected.id"
                        @click="quickCheckOut(selected)"
                    >
                        <template #icon><ClockCircleOutlined /></template>
                        Catat Keluar
                    </a-button>
                    <a-button
                        v-if="can('patient_visits.manage')"
                        type="primary"
                        @click="openEditFromDetail"
                    >
                        <template #icon><EditOutlined /></template>
                        Edit
                    </a-button>
                </div>
            </div>
        </template>
    </a-drawer>
</template>
