<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import type { TableProps } from 'ant-design-vue';
import dayjs from 'dayjs';
import {
    DeleteOutlined,
    EditOutlined,
    EyeOutlined,
    PlusOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ExportMenuButton from '@/Components/ExportMenuButton.vue';
import ActionIconButton from '@/Components/ActionIconButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isValidDateString,
    isValidOption,
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearLineErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    DocumentStatusValue,
    GoodsIssueRecord,
    PaginatedResponse,
    TransactionItemOption,
} from '@/Types';

const props = defineProps<{
    issues: PaginatedResponse<GoodsIssueRecord>;
    items: TransactionItemOption[];
    issueTypes: Array<{ value: string; label: string; allows_expired: boolean }>;
    filters: {
        search: string;
        issue_type: string;
        status: string;
        date_from: string;
        date_to: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isMobile, drawerWidth } = useBreakpoint();

const nurseIssueTypes = [
    { label: 'Pemakaian Klinik', value: 'clinic_use' },
    { label: 'Barang Rusak', value: 'damaged' },
    { label: 'Buang Kadaluarsa', value: 'expired_disposal' },
];

const filterState = reactive({
    search: props.filters.search || '',
    issue_type: props.filters.issue_type || '',
    status: props.filters.status || 'all',
});

const drawerOpen = ref(false);
const detailDrawerOpen = ref(false);
const editing = ref<GoodsIssueRecord | null>(null);
const selected = ref<GoodsIssueRecord | null>(null);
const submitting = ref(false);
const deleting = ref(false);
const formErrors = ref<Record<string, string>>({});

interface LineDraft {
    item_id: number | undefined;
    input_unit_id: number | undefined;
    input_qty: number;
}

const form = reactive({
    issue_date: dayjs().format('YYYY-MM-DD'),
    issue_type: 'clinic_use',
    recipient_unit: '',
    notes: '',
    items: [] as LineDraft[],
});

useAutoClearErrors(formErrors, {
    issue_date: () => form.issue_date,
    issue_type: () => form.issue_type,
});
useAutoClearLineErrors(formErrors, () => form.items);

const statusMeta: Record<DocumentStatusValue, { label: string; color: string }> = {
    draft: { label: 'Draft', color: 'default' },
    posted: { label: 'Tercatat', color: 'success' },
    reversed: { label: 'Dibatalkan', color: 'error' },
    cancelled: { label: 'Batal', color: 'default' },
};

const issueTypeColor: Record<string, string> = {
    clinic_use: 'blue',
    p3k_refill: 'green',
    damaged: 'orange',
    expired_disposal: 'red',
    unit_distribution: 'cyan',
    return_supplier: 'purple',
};

const columns = [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Tanggal', dataIndex: 'issue_date', key: 'issue_date', sorter: true, width: 125 },
    { title: 'No. Catatan', dataIndex: 'issue_number', key: 'issue_number', width: 160 },
    { title: 'Keperluan', key: 'issue_type', width: 175 },
    { title: 'Barang Keluar', key: 'summary' },
    { title: 'Petugas', dataIndex: 'created_by_name', key: 'creator', width: 145 },
    { title: 'Status', key: 'status', width: 110 },
    { title: 'Aksi', key: 'actions', width: 76, align: 'center' as const, fixed: 'right' as const },
];

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function formatQty(value: number | null | undefined): string {
    if (value === null || value === undefined) return '0';
    return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatDate(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY');
}

function getItemMeta(itemId: number | undefined): TransactionItemOption | undefined {
    if (!itemId) return undefined;
    return props.items.find((i) => i.id === itemId);
}

function getSelectedUnit(line: LineDraft) {
    const item = getItemMeta(line.item_id);
    if (!item) return undefined;
    return item.units.find((u) => u.id === line.input_unit_id) ?? item.units.find((u) => u.id === item.base_unit_id);
}

function getLineBaseQty(line: LineDraft): number {
    const factor = getSelectedUnit(line)?.conversion_factor ?? 1;
    return (Number(line.input_qty) || 0) * factor;
}

function getUnitOptions(line: LineDraft): Array<{ label: string; value: number }> {
    const item = getItemMeta(line.item_id);
    if (!item) return [];
    return item.units.map((u) => ({
        label:
            u.conversion_factor === 1
                ? `${u.code}`
                : `${u.code} (${formatQty(u.conversion_factor)} ${item.base_unit_code ?? ''})`,
        value: u.id,
    }));
}

function handleLineItemChange(line: LineDraft, itemId: number): void {
    line.item_id = itemId;
    line.input_unit_id = getItemMeta(itemId)?.base_unit_id;
}

function addLine(): void {
    form.items.push({
        item_id: undefined,
        input_unit_id: undefined,
        input_qty: 1,
    });
}

function removeLine(index: number): void {
    form.items.splice(index, 1);
}

function openCreate(): void {
    editing.value = null;
    formErrors.value = {};
    form.issue_date = dayjs().format('YYYY-MM-DD');
    form.issue_type = 'clinic_use';
    form.recipient_unit = '';
    form.notes = '';
    form.items = [];
    addLine();
    drawerOpen.value = true;
}

function openEditFromDetail(): void {
    if (!selected.value) return;
    const record = selected.value;
    detailDrawerOpen.value = false;
    editing.value = record;
    formErrors.value = {};
    form.issue_date = record.issue_date || dayjs().format('YYYY-MM-DD');
    form.issue_type = record.issue_type;
    form.recipient_unit = record.recipient_unit || '';
    form.notes = record.notes || '';
    form.items = record.items.map((line) => ({
        item_id: line.item_id,
        input_unit_id: line.input_unit_id,
        input_qty: line.input_qty,
    }));
    if (form.items.length === 0) addLine();
    drawerOpen.value = true;
}

function submitForm(): void {
    formErrors.value = {};
    submitting.value = true;

    const payload = {
        issue_date: form.issue_date,
        issue_type: form.issue_type,
        recipient_unit: form.recipient_unit || null,
        notes: form.notes || null,
        post_now: true,
        items: form.items.map((line) => ({
            item_id: line.item_id,
            input_unit_id: line.input_unit_id,
            input_qty: line.input_qty,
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
        router.put(route('transactions.goods-issues.update', editing.value.id), payload, options);
    } else {
        router.post(route('transactions.goods-issues.store'), payload, options);
    }
}

function openDetail(record: GoodsIssueRecord): void {
    selected.value = record;
    detailDrawerOpen.value = true;
}

function deleteSelected(): void {
    if (!selected.value) return;
    deleting.value = true;

    router.delete(route('transactions.goods-issues.destroy', selected.value.id), {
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

function canEditRecord(record: GoodsIssueRecord): boolean {
    if (!can('goods_issues.create') || record.issue_type === 'p3k_refill') return false;
    return record.status === 'draft' || (record.status === 'posted' && can('goods_issues.reverse'));
}

function canDeleteRecord(record: GoodsIssueRecord): boolean {
    if (!can('goods_issues.create')) return false;
    return (
        record.status === 'draft' ||
        record.status === 'reversed' ||
        record.status === 'cancelled' ||
        (record.status === 'posted' && can('goods_issues.reverse'))
    );
}

function summarizeItems(record: GoodsIssueRecord): string {
    if (!record.items || record.items.length === 0) return '-';
    const first = record.items.slice(0, 2).map((i) => `${i.item_name} (${formatQty(i.input_qty ?? i.base_qty)} ${i.input_unit_code || i.base_unit_code || ''})`);
    const rest = record.items.length - 2;
    return rest > 0 ? `${first.join(', ')} +${rest} lainnya` : first.join(', ');
}

function applyFilters(page = 1, sortBy = props.filters.sort_by, sortDir = props.filters.sort_dir): void {
    router.get(
        route('transactions.goods-issues.index'),
        {
            search: filterState.search || undefined,
            issue_type: filterState.issue_type || undefined,
            status: filterState.status !== 'all' ? filterState.status : undefined,
            page,
            sort_by: sortBy,
            sort_dir: sortDir,
            per_page: props.filters.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function resetFilters(): void {
    filterState.search = '';
    filterState.issue_type = '';
    filterState.status = 'all';
    applyFilters(1);
}

const handleTableChange: TableProps['onChange'] = (pagination, _filters, sorter) => {
    const s = Array.isArray(sorter) ? sorter[0] : sorter;
    const sortBy = s?.field ? String(s.field) : props.filters.sort_by;
    const sortDir = s?.order === 'descend' ? 'desc' : s?.order === 'ascend' ? 'asc' : props.filters.sort_dir;
    applyFilters(pagination.current || 1, sortBy, sortDir);
};
</script>

<template>
    <Head title="Pemakaian Obat" />

    <PageHeader
        title="Pemakaian Obat & Alkes"
        subtitle="Catat obat, BMHP, dan alat kesehatan yang dipakai di klinik, rusak, atau kadaluarsa. Sistem otomatis mengambil stok dengan kadaluarsa terdekat."
    >
        <template #actions>
            <ExportMenuButton
                report-type="goods_issues"
                label="Ekspor"
                :params="{
                    search: filterState.search,
                    issue_type: filterState.issue_type,
                    status: filterState.status,
                }"
            />
            <a-button v-if="can('goods_issues.create')" type="primary" @click="openCreate">
                <template #icon><PlusOutlined /></template>
                Catat Pemakaian
            </a-button>
        </template>
    </PageHeader>

    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2.5">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari no. catatan atau tujuan..."
                class="w-full sm:w-64"
                @press-enter="applyFilters(1)"
            >
                <template #prefix><SearchOutlined class="text-slate-400" /></template>
            </a-input>

            <a-select
                v-model:value="filterState.issue_type"
                allow-clear
                placeholder="Semua Keperluan"
                class="w-full sm:w-48"
                :options="[
                    { label: 'Pemakaian Klinik', value: 'clinic_use' },
                    { label: 'Isi Ulang Kotak P3K', value: 'p3k_refill' },
                    { label: 'Barang Rusak', value: 'damaged' },
                    { label: 'Buang Kadaluarsa', value: 'expired_disposal' },
                ]"
                @change="applyFilters(1)"
            />

            <a-select
                v-model:value="filterState.status"
                class="w-full sm:w-40"
                :options="[
                    { label: 'Semua Status', value: 'all' },
                    { label: 'Tercatat', value: 'posted' },
                    { label: 'Dibatalkan', value: 'reversed' },
                ]"
                @change="applyFilters(1)"
            />

            <div class="flex w-full items-center gap-2 sm:w-auto">
                <a-button type="primary" ghost @click="applyFilters(1)">Cari</a-button>
                <a-button @click="resetFilters">
                    <template #icon><ReloadOutlined /></template>
                </a-button>
            </div>
        </div>

        <a-table
            :columns="columns"
            :data-source="props.issues.data"
            row-key="id"
            :size="isMobile ? 'small' : 'middle'"
            :scroll="{ x: 820 }"
            :pagination="{
                current: props.issues.current_page,
                pageSize: props.issues.per_page,
                total: props.issues.total,
                showSizeChanger: false,
                hideOnSinglePage: true,
            }"
            @change="handleTableChange"
        >
            <template #bodyCell="{ column, record, index }">
                <template v-if="column.key === 'no'">
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        {{ (props.issues.current_page - 1) * props.issues.per_page + index + 1 }}
                    </span>
                </template>
                <template v-else-if="column.key === 'issue_date'">
                    {{ formatDate(record.issue_date) }}
                </template>
                <template v-else-if="column.key === 'issue_number'">
                    <span class="font-mono text-xs">{{ record.issue_number }}</span>
                </template>
                <template v-else-if="column.key === 'issue_type'">
                    <a-tag :color="issueTypeColor[record.issue_type] ?? 'default'" class="m-0">
                        {{ record.issue_type_label }}
                    </a-tag>
                    <div v-if="record.recipient_unit" class="mt-0.5 text-[11px] text-slate-500">
                        {{ record.recipient_unit }}
                    </div>
                </template>
                <template v-else-if="column.key === 'summary'">
                    <span class="text-xs text-slate-600 dark:text-slate-300">{{ summarizeItems(record) }}</span>
                </template>
                <template v-else-if="column.key === 'status'">
                    <a-tag :color="statusMeta[record.status as DocumentStatusValue]?.color ?? 'default'">
                        {{ statusMeta[record.status as DocumentStatusValue]?.label ?? record.status }}
                    </a-tag>
                </template>
                <template v-else-if="column.key === 'actions'">
                    <ActionIconButton tone="info" title="Lihat Detail" @click="openDetail(record)">
                        <EyeOutlined />
                    </ActionIconButton>
                </template>
            </template>
            <template #emptyText>
                <EmptyState
                    compact
                    title="Belum ada catatan pemakaian"
                    description="Klik 'Catat Pemakaian' untuk mengurangi stok saat obat/barang digunakan di klinik."
                />
            </template>
        </a-table>
    </a-card>

    <!-- Create / Edit Stock-Out Drawer -->
    <a-drawer
        v-model:open="drawerOpen"
        :title="editing ? `Ubah Catatan (${editing.issue_number})` : 'Catat Pemakaian Klinik'"
        :width="drawerWidth(580)"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal"
                        :required="needsRequiredMark(isValidDateString(form.issue_date), formErrors.issue_date)"
                        :validate-status="formErrors.issue_date ? 'error' : ''"
                        :help="formErrors.issue_date"
                    >
                        <a-input v-model:value="form.issue_date" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item
                        label="Keperluan"
                        :required="needsRequiredMark(isValidOption(form.issue_type, ['clinic_use', 'damaged', 'expired_disposal'] as const), formErrors.issue_type)"
                        :validate-status="formErrors.issue_type ? 'error' : ''"
                        :help="formErrors.issue_type"
                    >
                        <a-select v-model:value="form.issue_type" :options="nurseIssueTypes" />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-alert
                v-if="form.issue_type === 'expired_disposal'"
                type="warning"
                show-icon
                class="mb-3"
                message="Mode Buang Kadaluarsa hanya mengurangi stok yang sudah melewati tanggal kadaluarsa."
            />

            <a-form-item label="Keterangan / Tujuan (Opsional)">
                <a-input
                    v-model:value="form.recipient_unit"
                    placeholder="Contoh: Pelayanan pasien shift pagi"
                />
            </a-form-item>

            <a-form-item label="Catatan Tambahan (Opsional)">
                <a-textarea v-model:value="form.notes" :rows="2" placeholder="Catatan singkat jika diperlukan..." />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Daftar Barang</span>
                <a-button size="small" type="dashed" @click="addLine">
                    <template #icon><PlusOutlined /></template>
                    Tambah Baris
                </a-button>
            </div>

            <a-alert v-if="formErrors.items" type="error" show-icon class="mb-3" :message="formErrors.items" />

            <div class="flex flex-col gap-3">
                <div
                    v-for="(line, index) in form.items"
                    :key="index"
                    class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-form-item
                                label="Barang"
                                class="mb-2!"
                                :validate-status="formErrors[`items.${index}.item_id`] ? 'error' : ''"
                                :help="formErrors[`items.${index}.item_id`]"
                            >
                                <a-select
                                    :value="line.item_id"
                                    show-search
                                    option-filter-prop="label"
                                    placeholder="Pilih obat atau barang..."
                                    :options="
                                        props.items.map((i) => ({
                                            label:
                                                form.issue_type === 'expired_disposal'
                                                    ? `${i.name} (exp: ${formatQty(i.expired_stock ?? 0)} ${i.base_unit_code ?? ''})`
                                                    : `${i.name} (tersedia: ${formatQty(i.available_stock)} ${i.base_unit_code ?? ''})`,
                                            value: i.id,
                                        }))
                                    "
                                    @change="(val: number) => handleLineItemChange(line, val)"
                                />
                            </a-form-item>

                            <a-row :gutter="10">
                                <a-col :span="10">
                                    <a-form-item
                                        label="Jumlah"
                                        class="mb-0!"
                                        :validate-status="formErrors[`items.${index}.input_qty`] ? 'error' : ''"
                                        :help="formErrors[`items.${index}.input_qty`]"
                                    >
                                        <a-input-number
                                            v-model:value="line.input_qty"
                                            :min="getSelectedUnit(line)?.allow_decimal ? 0.01 : 1"
                                            :step="getSelectedUnit(line)?.allow_decimal ? 0.1 : 1"
                                            class="w-full"
                                        />
                                    </a-form-item>
                                </a-col>
                                <a-col :span="14">
                                    <a-form-item
                                        label="Satuan"
                                        class="mb-0!"
                                        :validate-status="formErrors[`items.${index}.input_unit_id`] ? 'error' : ''"
                                        :help="formErrors[`items.${index}.input_unit_id`]"
                                    >
                                        <a-select
                                            v-model:value="line.input_unit_id"
                                            :disabled="!line.item_id"
                                            placeholder="Pilih satuan"
                                            class="w-full"
                                            :options="getUnitOptions(line)"
                                        />
                                    </a-form-item>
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
                                = {{ formatQty(getLineBaseQty(line)) }} {{ getItemMeta(line.item_id)?.base_unit_code }} keluar dari stok klinik
                            </div>
                        </div>

                        <ActionIconButton
                            v-if="form.items.length > 1"
                            tone="danger"
                            title="Hapus Baris"
                            class="mt-7"
                            @click="removeLine(index)"
                        >
                            <DeleteOutlined />
                        </ActionIconButton>
                    </div>
                </div>
            </div>
        </a-form>

        <template #footer>
            <div class="flex justify-end gap-2">
                <a-button @click="drawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="submitting" @click="submitForm">
                    {{ editing ? 'Simpan Perubahan' : 'Simpan & Kurangi Stok' }}
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Detail Drawer with Edit & Delete -->
    <a-drawer v-model:open="detailDrawerOpen" title="Detail Pemakaian" :width="drawerWidth(500)">
        <template v-if="selected">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="No. Catatan">{{ selected.issue_number }}</a-descriptions-item>
                <a-descriptions-item label="Tanggal">{{ formatDate(selected.issue_date) }}</a-descriptions-item>
                <a-descriptions-item label="Keperluan">
                    <a-tag :color="issueTypeColor[selected.issue_type] ?? 'default'">
                        {{ selected.issue_type_label }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Tujuan / Keterangan">{{ selected.recipient_unit || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Petugas">{{ selected.created_by_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Catatan">{{ selected.notes || '-' }}</a-descriptions-item>
                <a-descriptions-item v-if="selected.reversal_reason" label="Alasan Pembatalan">
                    {{ selected.reversal_reason }}
                </a-descriptions-item>
            </a-descriptions>

            <div class="mb-2 text-sm font-semibold">Daftar Barang</div>
            <a-table
                :data-source="selected.items"
                :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                row-key="id"
                size="small"
                :scroll="{ x: 420 }"
                :columns="[
                    { title: 'Barang', dataIndex: 'item_name', key: 'item_name' },
                    { title: 'Jumlah', key: 'qty', width: 130 },
                    { title: 'Tgl Exp', key: 'exp', width: 125 },
                ]"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'qty'">
                        <div>{{ formatQty(record.input_qty ?? record.base_qty) }} {{ record.input_unit_code || record.base_unit_code }}</div>
                        <div v-if="record.conversion_factor > 1" class="text-[11px] text-slate-400">
                            (= {{ formatQty(record.base_qty) }} {{ record.base_unit_code }})
                        </div>
                    </template>
                    <template v-else-if="column.key === 'exp'">
                        {{ record.expiry_date ? formatDate(record.expiry_date) : '-' }}
                    </template>
                </template>
            </a-table>
        </template>

        <template v-if="selected" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <a-popconfirm
                    v-if="canDeleteRecord(selected)"
                    :title="
                        selected.issue_type === 'p3k_refill'
                            ? 'Hapus catatan isi ulang P3K ini? Stok klinik akan dikembalikan dan jumlah di kotak P3K disesuaikan.'
                            : 'Hapus catatan ini? Stok yang sebelumnya berkurang akan otomatis dikembalikan.'
                    "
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
                        v-if="canEditRecord(selected)"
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
