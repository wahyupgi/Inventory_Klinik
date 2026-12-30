<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { message } from 'ant-design-vue';
import type { TableProps } from 'ant-design-vue';
import dayjs from 'dayjs';
import {
    CopyOutlined,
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
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearLineErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    DocumentStatusValue,
    GoodsReceiptRecord,
    LowStockSuggestion,
    PaginatedResponse,
    TransactionItemOption,
} from '@/Types';

const props = defineProps<{
    receipts: PaginatedResponse<GoodsReceiptRecord>;
    items: TransactionItemOption[];
    lowStockItems: LowStockSuggestion[];
    filters: {
        search: string;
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

const sourceOptions = [
    { label: 'Gudang Umum', value: 'Gudang Umum' },
    { label: 'Pengadaan / Purchasing', value: 'Pengadaan / Purchasing' },
    { label: 'Apotek Rekanan', value: 'Apotek Rekanan' },
];

const filterState = reactive({
    search: props.filters.search || '',
    status: props.filters.status || 'all',
});

const drawerOpen = ref(false);
const detailDrawerOpen = ref(false);
const editing = ref<GoodsReceiptRecord | null>(null);
const selected = ref<GoodsReceiptRecord | null>(null);
const submitting = ref(false);
const deleting = ref(false);
const formErrors = ref<Record<string, string>>({});

interface LineDraft {
    item_id: number | undefined;
    input_unit_id: number | undefined;
    input_qty: number;
    expiry_date: string;
}

const form = reactive({
    receipt_date: dayjs().format('YYYY-MM-DD'),
    source_name: 'Gudang Umum',
    notes: '',
    items: [] as LineDraft[],
});

useAutoClearErrors(formErrors, {
    receipt_date: () => form.receipt_date,
});
useAutoClearLineErrors(formErrors, () => form.items);

const statusMeta: Record<DocumentStatusValue, { label: string; color: string }> = {
    draft: { label: 'Draft', color: 'default' },
    posted: { label: 'Masuk', color: 'success' },
    reversed: { label: 'Dibatalkan', color: 'error' },
    cancelled: { label: 'Batal', color: 'default' },
};

const columns = [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Tanggal', dataIndex: 'receipt_date', key: 'receipt_date', sorter: true, width: 125 },
    { title: 'No. Catatan', dataIndex: 'receipt_number', key: 'receipt_number', width: 160 },
    { title: 'Asal / Sumber', key: 'source', width: 185 },
    { title: 'Barang Diambil', key: 'summary' },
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
    const item = getItemMeta(itemId);
    line.input_unit_id = item?.base_unit_id;
    if (!item?.track_expiry) {
        line.expiry_date = '';
    }
}

function addLine(): void {
    form.items.push({
        item_id: undefined,
        input_unit_id: undefined,
        input_qty: 1,
        expiry_date: '',
    });
}

function removeLine(index: number): void {
    form.items.splice(index, 1);
}

function openCreate(prefillLow = false): void {
    editing.value = null;
    formErrors.value = {};
    form.receipt_date = dayjs().format('YYYY-MM-DD');
    form.source_name = 'Gudang Umum';
    form.notes = '';

    if (prefillLow && props.lowStockItems.length > 0) {
        form.items = props.lowStockItems.map((item) => ({
            item_id: item.id,
            input_unit_id: item.base_unit_id,
            input_qty: item.suggested_qty,
            expiry_date: '',
        }));
    } else {
        form.items = [];
        addLine();
    }

    drawerOpen.value = true;
}

function openEditFromDetail(): void {
    if (!selected.value) return;
    const record = selected.value;
    detailDrawerOpen.value = false;
    editing.value = record;
    formErrors.value = {};
    form.receipt_date = record.receipt_date || dayjs().format('YYYY-MM-DD');
    form.source_name = record.source_name || 'Gudang Umum';
    form.notes = record.notes || '';
    form.items = record.items.map((line) => ({
        item_id: line.item_id,
        input_unit_id: line.input_unit_id,
        input_qty: line.input_qty,
        expiry_date: line.expiry_date || '',
    }));
    if (form.items.length === 0) addLine();
    drawerOpen.value = true;
}

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('prefill') === 'low' && props.lowStockItems.length > 0 && can('goods_receipts.create')) {
        openCreate(true);
    }
});

function copyLowStockList(): void {
    if (props.lowStockItems.length === 0) return;
    const lines = props.lowStockItems.map(
        (item, idx) =>
            `${idx + 1}. ${item.name} - sekitar ${formatQty(item.suggested_qty)} ${item.base_unit_code} (sisa ${formatQty(item.total_stock)})`
    );
    const text = `Daftar Pengambilan Stok Klinik:\n${lines.join('\n')}`;
    if (navigator.clipboard?.writeText) {
        navigator.clipboard
            .writeText(text)
            .then(() => message.success('Daftar berhasil disalin ke clipboard.'))
            .catch(() => message.error('Gagal menyalin daftar.'));
    } else {
        message.info('Clipboard tidak tersedia di browser ini.');
    }
}

function submitForm(): void {
    formErrors.value = {};
    submitting.value = true;

    const payload = {
        receipt_date: form.receipt_date,
        source_name: form.source_name || 'Gudang Umum',
        notes: form.notes || null,
        post_now: true,
        items: form.items.map((line) => ({
            item_id: line.item_id,
            input_unit_id: line.input_unit_id,
            input_qty: line.input_qty,
            expiry_date: line.expiry_date || null,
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
        router.put(route('transactions.goods-receipts.update', editing.value.id), payload, options);
    } else {
        router.post(route('transactions.goods-receipts.store'), payload, options);
    }
}

function openDetail(record: GoodsReceiptRecord): void {
    selected.value = record;
    detailDrawerOpen.value = true;
}

function deleteSelected(): void {
    if (!selected.value) return;
    deleting.value = true;

    router.delete(route('transactions.goods-receipts.destroy', selected.value.id), {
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

function canEditRecord(record: GoodsReceiptRecord): boolean {
    if (!can('goods_receipts.create')) return false;
    return record.status === 'draft' || (record.status === 'posted' && can('goods_receipts.reverse'));
}

function canDeleteRecord(record: GoodsReceiptRecord): boolean {
    if (!can('goods_receipts.create')) return false;
    return (
        record.status === 'draft' ||
        record.status === 'reversed' ||
        record.status === 'cancelled' ||
        (record.status === 'posted' && can('goods_receipts.reverse'))
    );
}

function summarizeItems(record: GoodsReceiptRecord): string {
    if (!record.items || record.items.length === 0) return '-';
    const first = record.items.slice(0, 2).map((i) => `${i.item_name} (${formatQty(i.input_qty ?? i.base_qty)} ${i.input_unit_code || i.base_unit_code || ''})`);
    const rest = record.items.length - 2;
    return rest > 0 ? `${first.join(', ')} +${rest} lainnya` : first.join(', ');
}

function applyFilters(page = 1, sortBy = props.filters.sort_by, sortDir = props.filters.sort_dir): void {
    router.get(
        route('transactions.goods-receipts.index'),
        {
            search: filterState.search || undefined,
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
    <Head title="Ambil Stok Obat" />

    <PageHeader
        title="Ambil Stok Obat & Alkes"
        subtitle="Catat obat, BMHP, dan alat kesehatan yang diambil perawat dari gudang atau pengadaan. Stok langsung bertambah."
    >
        <template #actions>
            <ExportMenuButton
                report-type="goods_receipts"
                label="Ekspor"
                :params="{ search: filterState.search, status: filterState.status }"
            />
            <a-button v-if="can('goods_receipts.create')" type="primary" @click="openCreate(false)">
                <template #icon><PlusOutlined /></template>
                Catat Ambil Stok
            </a-button>
        </template>
    </PageHeader>

    <!-- Actionable Restock Checklist Banner -->
    <a-card
        v-if="props.lowStockItems.length > 0"
        :bordered="false"
        class="mb-4 border-l-4 border-amber-500 bg-amber-50/70 shadow-xs dark:bg-amber-950/20"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                    Ada {{ props.lowStockItems.length }} barang habis / menipis yang perlu diambil
                </div>
                <div class="mt-1 flex flex-wrap gap-1.5">
                    <a-tag v-for="item in props.lowStockItems.slice(0, 6)" :key="item.id" color="warning" class="m-0">
                        {{ item.name }} (sisa {{ formatQty(item.total_stock) }})
                    </a-tag>
                    <a-tag v-if="props.lowStockItems.length > 6" class="m-0">
                        +{{ props.lowStockItems.length - 6 }} lainnya
                    </a-tag>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
                <a-button @click="copyLowStockList">
                    <template #icon><CopyOutlined /></template>
                    Salin Daftar
                </a-button>
                <a-button v-if="can('goods_receipts.create')" type="primary" @click="openCreate(true)">
                    Masukkan ke Form
                </a-button>
            </div>
        </div>
    </a-card>

    <!-- History Table -->
    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2.5">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari no. catatan atau asal..."
                class="w-full sm:w-64"
                @press-enter="applyFilters(1)"
            >
                <template #prefix><SearchOutlined class="text-slate-400" /></template>
            </a-input>

            <a-select
                v-model:value="filterState.status"
                class="w-full sm:w-40"
                :options="[
                    { label: 'Semua Status', value: 'all' },
                    { label: 'Masuk', value: 'posted' },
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
            :data-source="props.receipts.data"
            row-key="id"
            :size="isMobile ? 'small' : 'middle'"
            :scroll="{ x: 820 }"
            :pagination="{
                current: props.receipts.current_page,
                pageSize: props.receipts.per_page,
                total: props.receipts.total,
                showSizeChanger: false,
                hideOnSinglePage: true,
            }"
            @change="handleTableChange"
        >
            <template #bodyCell="{ column, record, index }">
                <template v-if="column.key === 'no'">
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        {{ (props.receipts.current_page - 1) * props.receipts.per_page + index + 1 }}
                    </span>
                </template>
                <template v-else-if="column.key === 'receipt_date'">
                    {{ formatDate(record.receipt_date) }}
                </template>
                <template v-else-if="column.key === 'receipt_number'">
                    <span class="font-mono text-xs">{{ record.receipt_number }}</span>
                </template>
                <template v-else-if="column.key === 'source'">
                    <span class="font-medium">{{ record.source_name || 'Gudang Umum' }}</span>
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
                    title="Belum ada catatan ambil stok"
                    description="Klik 'Catat Ambil Stok' saat mengambil obat atau barang dari gudang / pengadaan."
                />
            </template>
        </a-table>
    </a-card>

    <!-- Create / Edit Stock-In Drawer -->
    <a-drawer
        v-model:open="drawerOpen"
        :title="editing ? `Ubah Catatan (${editing.receipt_number})` : 'Catat Ambil Stok'"
        :width="drawerWidth(640)"
        :destroy-on-close="false"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal Ambil"
                        :required="needsRequiredMark(isValidDateString(form.receipt_date), formErrors.receipt_date)"
                        :validate-status="formErrors.receipt_date ? 'error' : ''"
                        :help="formErrors.receipt_date"
                    >
                        <a-input v-model:value="form.receipt_date" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item label="Diambil Dari">
                        <a-auto-complete
                            v-model:value="form.source_name"
                            :options="sourceOptions"
                            placeholder="Contoh: Gudang Umum"
                        />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Catatan / No. Bon (Opsional)">
                <a-input v-model:value="form.notes" placeholder="Contoh: Pengambilan rutin minggu ini..." />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Daftar Barang yang Diambil</span>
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
                                            label: `${i.name} (stok: ${formatQty(i.available_stock)} ${i.base_unit_code ?? ''})`,
                                            value: i.id,
                                        }))
                                    "
                                    @change="(val: number) => handleLineItemChange(line, val)"
                                />
                            </a-form-item>

                            <a-row :gutter="[10, 10]">
                                <a-col :xs="10" :sm="getItemMeta(line.item_id)?.track_expiry ? 7 : 10">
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
                                <a-col :xs="14" :sm="getItemMeta(line.item_id)?.track_expiry ? 9 : 14">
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
                                <a-col v-if="getItemMeta(line.item_id)?.track_expiry" :xs="24" :sm="8">
                                    <a-form-item
                                        label="Tgl Kadaluarsa"
                                        :required="needsRequiredMark(isValidDateString(line.expiry_date), formErrors[`items.${index}.expiry_date`])"
                                        class="mb-0!"
                                        :validate-status="formErrors[`items.${index}.expiry_date`] ? 'error' : ''"
                                        :help="formErrors[`items.${index}.expiry_date`]"
                                    >
                                        <a-input v-model:value="line.expiry_date" type="date" />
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
                                = {{ formatQty(getLineBaseQty(line)) }} {{ getItemMeta(line.item_id)?.base_unit_code }} masuk ke stok klinik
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
                    {{ editing ? 'Simpan Perubahan' : 'Simpan & Tambah Stok' }}
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Detail Drawer with Edit & Delete -->
    <a-drawer v-model:open="detailDrawerOpen" title="Detail Ambil Stok" :width="drawerWidth(520)">
        <template v-if="selected">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="No. Catatan">{{ selected.receipt_number }}</a-descriptions-item>
                <a-descriptions-item label="Tanggal">{{ formatDate(selected.receipt_date) }}</a-descriptions-item>
                <a-descriptions-item label="Diambil Dari">{{ selected.source_name || 'Gudang Umum' }}</a-descriptions-item>
                <a-descriptions-item label="Petugas">{{ selected.created_by_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="statusMeta[selected.status]?.color ?? 'default'">
                        {{ statusMeta[selected.status]?.label ?? selected.status }}
                    </a-tag>
                </a-descriptions-item>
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
                    { title: 'Jumlah', key: 'qty', width: 120 },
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
                    title="Hapus catatan ini? Stok yang sebelumnya masuk akan otomatis dikurangi kembali."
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
