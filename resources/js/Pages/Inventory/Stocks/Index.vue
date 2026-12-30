<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { message } from 'ant-design-vue';
import type { TableProps } from 'ant-design-vue';
import dayjs from 'dayjs';
import {
    ArrowDownOutlined,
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
    isPositiveId,
    isValidNumber,
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    CategoryRef,
    ExpiryThresholds,
    LowStockSuggestion,
    PaginatedResponse,
    SimpleExpiryAlertRow,
    SimpleMovementRow,
    StockMonitoringSummary,
    StockOverviewRecord,
    UnitRef,
} from '@/Types';

const props = defineProps<{
    stocks: PaginatedResponse<StockOverviewRecord>;
    summary: StockMonitoringSummary;
    categories: CategoryRef[];
    units: UnitRef[];
    lowStockSuggestions: LowStockSuggestion[];
    expiryAlerts: SimpleExpiryAlertRow[];
    expiryThresholds: ExpiryThresholds;
    recentMovements: SimpleMovementRow[];
    tab: string;
    filters: {
        search: string;
        item_type: string;
        category_id: number | null;
        stock_status: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isPhone, isMobile, drawerWidth, modalWidth } = useBreakpoint();

const activeTab = ref(props.tab || 'all');
const lowStockPage = ref(1);
const expiryPage = ref(1);
const movementPage = ref(1);

watch(
    () => props.lowStockSuggestions.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 10));
        if (lowStockPage.value > maxPage) lowStockPage.value = maxPage;
    }
);
watch(
    () => props.expiryAlerts.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 10));
        if (expiryPage.value > maxPage) expiryPage.value = maxPage;
    }
);
watch(
    () => props.recentMovements.length,
    (len) => {
        const maxPage = Math.max(1, Math.ceil(len / 10));
        if (movementPage.value > maxPage) movementPage.value = maxPage;
    }
);
const filterState = reactive({
    search: props.filters.search || '',
    category_id: props.filters.category_id ?? undefined,
    stock_status: props.filters.stock_status || 'all',
});

const itemModalOpen = ref(false);
const detailDrawerOpen = ref(false);
const selectedItem = ref<StockOverviewRecord | null>(null);
const editingItem = ref<StockOverviewRecord | null>(null);
const savingItem = ref(false);
const deletingItem = ref(false);
const forceDeleteModalOpen = ref(false);
const forceDeleteTarget = ref<StockOverviewRecord | null>(null);
const itemErrors = ref<Record<string, string>>({});

const itemForm = reactive({
    name: '',
    category_id: undefined as number | undefined,
    base_unit_id: undefined as number | undefined,
    min_stock: 5,
    track_expiry: true,
    description: '',
    unit_conversions: [] as Array<{ from_unit_id: number | undefined; conversion_factor: number }>,
});

useAutoClearErrors(itemErrors, {
    name: () => itemForm.name,
    category_id: () => itemForm.category_id,
    base_unit_id: () => itemForm.base_unit_id,
    min_stock: () => itemForm.min_stock,
});

const selectedBaseUnitCode = computed(
    () => props.units.find((u) => u.id === itemForm.base_unit_id)?.code ?? 'satuan dasar'
);

watch(
    () => itemForm.category_id,
    (next) => {
        if (!itemModalOpen.value || editingItem.value || !next) {
            return;
        }
        const category = props.categories.find((c) => c.id === next);
        if (!category) {
            return;
        }
        itemForm.track_expiry = !(category.item_type === 'equipment' || category.item_type === 'clinic_supply');
    }
);

watch(
    () => itemForm.base_unit_id,
    (next) => {
        if (next) {
            itemForm.unit_conversions = itemForm.unit_conversions.filter(
                (row) => row.from_unit_id !== next
            );
        }
    }
);

function addConversionRow(): void {
    itemForm.unit_conversions.push({
        from_unit_id: undefined,
        conversion_factor: 10,
    });
}

function removeConversionRow(index: number): void {
    itemForm.unit_conversions.splice(index, 1);
}

function getAvailableConversionUnits(currentIndex: number): Array<{ label: string; value: number }> {
    const usedIds = new Set<number>();
    if (itemForm.base_unit_id) {
        usedIds.add(itemForm.base_unit_id);
    }
    itemForm.unit_conversions.forEach((row, idx) => {
        if (idx !== currentIndex && row.from_unit_id !== undefined) {
            usedIds.add(row.from_unit_id);
        }
    });

    return props.units
        .filter((u) => !usedIds.has(u.id))
        .map((u) => ({ label: `${u.name} (${u.code})`, value: u.id }));
}

watch(
    () => props.tab,
    (next) => {
        activeTab.value = next || 'all';
    }
);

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

function formatDateTime(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY HH:mm');
}

const stockColumns = computed(() => [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Nama Obat / Alkes', dataIndex: 'name', key: 'name', sorter: true },
    { title: 'Kategori', dataIndex: 'category_name', key: 'category_name', width: 150 },
    { title: 'Stok Tersedia', dataIndex: 'total_stock', key: 'total_stock', sorter: true, width: 145 },
    { title: 'Stok Min', dataIndex: 'min_stock', key: 'min_stock', width: 100 },
    { title: 'Kadaluarsa Terdekat', key: 'nearest_expiry', width: 170 },
    { title: 'Status', key: 'stock_status', width: 115 },
    { title: 'Aksi', key: 'actions', width: 76, align: 'center' as const, fixed: 'right' as const },
]);

const lowStockColumns = [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Nama Obat / Alkes', dataIndex: 'name', key: 'name' },
    { title: 'Sisa Stok', key: 'total_stock', width: 130 },
    { title: 'Stok Minimum', key: 'min_stock', width: 130 },
    { title: 'Saran Ambil', key: 'suggested_qty', width: 140 },
    { title: 'Status', key: 'status', width: 110 },
];

const expiryColumns = computed(() => [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Nama Obat / Alkes', dataIndex: 'item_name', key: 'item_name' },
    { title: 'Tanggal Kadaluarsa', key: 'expiry_date', width: 165 },
    { title: 'Sisa Hari', key: 'days', width: 140 },
    { title: 'Jumlah', key: 'qty', width: 130 },
    { title: 'Aksi', key: 'actions', width: 160, fixed: isPhone.value ? undefined : ('right' as const) },
]);

const movementColumns = [
    { title: 'No', key: 'no', width: 56, align: 'center' as const },
    { title: 'Waktu', key: 'moved_at', width: 155 },
    { title: 'Nama Barang', dataIndex: 'item_name', key: 'item_name' },
    { title: 'Jenis', key: 'type', width: 165 },
    { title: 'Perubahan', key: 'qty_change', width: 120 },
    { title: 'Sisa Akhir', key: 'qty_after', width: 120 },
    { title: 'Catatan / Petugas', key: 'notes', width: 220 },
];

const statusMeta: Record<string, { label: string; color: string }> = {
    out_of_stock: { label: 'Habis', color: 'error' },
    low: { label: 'Menipis', color: 'warning' },
    overstock: { label: 'Berlebih', color: 'processing' },
    normal: { label: 'Aman', color: 'success' },
};

const alertMeta: Record<string, { label: string; color: string }> = {
    expired: { label: 'Kadaluarsa', color: 'error' },
    critical: { label: 'Kritis', color: 'volcano' },
    warning: { label: 'Segera', color: 'warning' },
    notice: { label: 'Pantau', color: 'blue' },
};

const expiredCount = computed(
    () => props.expiryAlerts.filter((row) => row.alert_level === 'expired').length
);

const exportMeta = computed(() => {
    switch (activeTab.value) {
        case 'low':
            return {
                reportType: 'low_stock',
                label: 'Ekspor Daftar Ambil',
                params: {},
            };
        case 'expiry':
            return {
                reportType: 'expiry',
                label: 'Ekspor Kadaluarsa',
                params: {},
            };
        case 'history':
            return {
                reportType: 'movements',
                label: 'Ekspor Mutasi',
                params: {
                    search: filterState.search,
                },
            };
        default:
            return {
                reportType: 'stocks',
                label: 'Ekspor Stok',
                params: {
                    search: filterState.search,
                    category_id: filterState.category_id,
                    stock_status: filterState.stock_status,
                },
            };
    }
});

function applyFilters(page = 1, sortBy = props.filters.sort_by, sortDir = props.filters.sort_dir): void {
    router.get(
        route('inventory.stocks.index'),
        {
            tab: activeTab.value,
            search: filterState.search || undefined,
            category_id: filterState.category_id || undefined,
            stock_status: filterState.stock_status !== 'all' ? filterState.stock_status : undefined,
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
    filterState.category_id = undefined;
    filterState.stock_status = 'all';
    applyFilters(1);
}

const handleTableChange: TableProps['onChange'] = (pagination, _filters, sorter) => {
    const s = Array.isArray(sorter) ? sorter[0] : sorter;
    const sortBy = s?.field ? String(s.field) : props.filters.sort_by;
    const sortDir = s?.order === 'descend' ? 'desc' : s?.order === 'ascend' ? 'asc' : props.filters.sort_dir;
    applyFilters(pagination.current || 1, sortBy, sortDir);
};

function handleTabChange(nextTab: string | number): void {
    activeTab.value = String(nextTab);
    applyFilters(1);
}

function openCreateItem(): void {
    editingItem.value = null;
    itemErrors.value = {};
    itemForm.name = '';
    itemForm.category_id = props.categories[0]?.id;
    itemForm.base_unit_id = props.units[0]?.id;
    itemForm.min_stock = 5;
    itemForm.track_expiry = true;
    itemForm.description = '';
    itemForm.unit_conversions = [];
    itemModalOpen.value = true;
}

function openDetailItem(record: StockOverviewRecord): void {
    selectedItem.value = record;
    detailDrawerOpen.value = true;
}

function openEditFromDetail(): void {
    if (!selectedItem.value) return;
    const target = selectedItem.value;
    detailDrawerOpen.value = false;
    openEditItem(target);
}

function openEditItem(record: StockOverviewRecord): void {
    editingItem.value = record;
    itemErrors.value = {};
    itemForm.name = record.name;
    itemForm.category_id = record.category_id ?? props.categories[0]?.id;
    itemForm.base_unit_id = record.base_unit_id ?? props.units[0]?.id;
    itemForm.min_stock = record.min_stock;
    itemForm.track_expiry = record.track_expiry;
    itemForm.description = record.description ?? '';
    itemForm.unit_conversions = (record.unit_conversions ?? []).map((c) => ({
        from_unit_id: c.from_unit_id ?? undefined,
        conversion_factor: c.conversion_factor,
    }));
    itemModalOpen.value = true;
}

function submitItem(): void {
    itemErrors.value = {};
    savingItem.value = true;
    const category = props.categories.find((c) => c.id === itemForm.category_id);

    const payload = {
        name: itemForm.name,
        category_id: itemForm.category_id,
        base_unit_id: itemForm.base_unit_id,
        item_type: category?.item_type ?? 'medicine',
        min_stock: itemForm.min_stock,
        track_expiry: itemForm.track_expiry,
        description: itemForm.description || null,
        unit_conversions: itemForm.unit_conversions
            .filter((row) => row.from_unit_id !== undefined && row.conversion_factor > 0)
            .map((row) => ({
                from_unit_id: row.from_unit_id,
                conversion_factor: row.conversion_factor,
            })),
    };

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            itemErrors.value = errors;
        },
        onSuccess: () => {
            itemModalOpen.value = false;
        },
        onFinish: () => {
            savingItem.value = false;
        },
    };

    if (editingItem.value) {
        router.put(route('master.items.update', editingItem.value.id), payload, options);
    } else {
        router.post(route('master.items.store'), payload, options);
    }
}

function deleteItem(record: StockOverviewRecord): void {
    deletingItem.value = true;
    router.delete(route('master.items.destroy', record.id), {
        preserveScroll: true,
        onSuccess: () => {
            detailDrawerOpen.value = false;
            selectedItem.value = null;
        },
        onFinish: () => {
            deletingItem.value = false;
        },
    });
}

function openForceDeleteItem(record: StockOverviewRecord): void {
    forceDeleteTarget.value = record;
    forceDeleteModalOpen.value = true;
}

function confirmForceDeleteItem(): void {
    if (!forceDeleteTarget.value) return;
    deletingItem.value = true;
    router.delete(route('master.items.force-destroy', forceDeleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            forceDeleteModalOpen.value = false;
            forceDeleteTarget.value = null;
            detailDrawerOpen.value = false;
            selectedItem.value = null;
        },
        onFinish: () => {
            deletingItem.value = false;
        },
    });
}

function copyLowStockList(): void {
    if (props.lowStockSuggestions.length === 0) return;
    const lines = props.lowStockSuggestions.map(
        (item, idx) =>
            `${idx + 1}. ${item.name} - ambil sekitar ${formatQty(item.suggested_qty)} ${item.base_unit_code} (sisa ${formatQty(item.total_stock)})`
    );
    const text = `Daftar Obat/Barang Klinik yang Perlu Diambil:\n${lines.join('\n')}`;
    if (navigator.clipboard?.writeText) {
        navigator.clipboard
            .writeText(text)
            .then(() => message.success('Daftar berhasil disalin ke clipboard.'))
            .catch(() => message.error('Gagal menyalin daftar.'));
    } else {
        message.info('Clipboard tidak tersedia di browser ini.');
    }
}

function goRestockPrefill(): void {
    router.visit(route('transactions.goods-receipts.index', { prefill: 'low' }));
}

function disposeExpiredBatch(row: SimpleExpiryAlertRow): void {
    router.post(
        route('transactions.goods-issues.store'),
        {
            issue_date: dayjs().format('YYYY-MM-DD'),
            issue_type: 'expired_disposal',
            notes: `Buang kadaluarsa (${formatDate(row.expiry_date)})`,
            post_now: true,
            items: [
                {
                    item_id: row.item_id,
                    batch_id: row.id,
                    input_unit_id: row.base_unit_id,
                    input_qty: row.qty_remaining,
                },
            ],
        },
        { preserveScroll: true }
    );
}
</script>

<template>
    <Head title="Stok Obat & Alkes" />

    <PageHeader
        title="Stok Obat & Alkes"
        subtitle="Pantau stok obat, BMHP & alat kesehatan, daftar yang perlu diambil, jadwal kadaluarsa, dan riwayat mutasi."
    >
        <template #actions>
            <ExportMenuButton
                :report-type="exportMeta.reportType"
                :label="exportMeta.label"
                :params="exportMeta.params"
            />
            <a-button v-if="can('items.create')" type="primary" @click="openCreateItem">
                <template #icon><PlusOutlined /></template>
                Tambah Obat / Alkes
            </a-button>
        </template>
    </PageHeader>

    <a-card :bordered="false" class="shadow-xs">
        <a-tabs v-model:active-key="activeTab" @change="handleTabChange">
            <!-- Tab 1: Daftar Stok -->
            <a-tab-pane key="all" tab="Daftar Stok">
                <div class="mb-4 flex flex-wrap items-center gap-2.5">
                    <a-input
                        v-model:value="filterState.search"
                        allow-clear
                        placeholder="Cari nama obat atau barang..."
                        class="w-full sm:w-64"
                        @press-enter="applyFilters(1)"
                    >
                        <template #prefix><SearchOutlined class="text-slate-400" /></template>
                    </a-input>

                    <a-select
                        v-model:value="filterState.category_id"
                        allow-clear
                        placeholder="Semua Kategori"
                        class="w-full sm:w-44"
                        :options="props.categories.map((c) => ({ label: c.name, value: c.id }))"
                        @change="applyFilters(1)"
                    />

                    <a-select
                        v-model:value="filterState.stock_status"
                        class="w-full sm:w-44"
                        :options="[
                            { label: 'Semua Status', value: 'all' },
                            { label: 'Stok Aman', value: 'available' },
                            { label: 'Habis / Menipis', value: 'needs_restock' },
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
                    :columns="stockColumns"
                    :data-source="props.stocks.data"
                    row-key="id"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 860 }"
                    :pagination="{
                        current: props.stocks.current_page,
                        pageSize: props.stocks.per_page,
                        total: props.stocks.total,
                        showSizeChanger: false,
                        showTotal: (t: number) => `${t} barang`,
                    }"
                    @change="handleTableChange"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (props.stocks.current_page - 1) * props.stocks.per_page + index + 1 }}
                            </span>
                        </template>

                        <template v-else-if="column.key === 'name'">
                            <div class="font-medium text-slate-900 dark:text-slate-100">{{ record.name }}</div>
                            <div v-if="record.description" class="truncate text-xs text-slate-500">
                                {{ record.description }}
                            </div>
                        </template>

                        <template v-else-if="column.key === 'total_stock'">
                            <span
                                class="font-semibold"
                                :class="
                                    record.stock_status === 'out_of_stock'
                                        ? 'text-rose-600'
                                        : record.stock_status === 'low'
                                          ? 'text-amber-600'
                                          : 'text-slate-900 dark:text-slate-100'
                                "
                            >
                                {{ formatQty(record.total_stock) }}
                            </span>
                            <span class="ml-1 text-xs text-slate-500">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'min_stock'">
                            <span>{{ formatQty(record.min_stock) }}</span>
                            <span class="ml-1 text-xs text-slate-400">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'nearest_expiry'">
                            <template v-if="record.expired_batches_count > 0">
                                <a-tag color="error" class="m-0">Ada yg Kadaluarsa</a-tag>
                            </template>
                            <template v-else-if="record.nearest_expiry_date">
                                <span
                                    :class="
                                        record.nearest_expiry_days !== null &&
                                        record.nearest_expiry_days <= props.expiryThresholds.warning_days
                                            ? 'font-medium text-amber-600'
                                            : 'text-slate-600 dark:text-slate-300'
                                    "
                                >
                                    {{ formatDate(record.nearest_expiry_date) }}
                                </span>
                            </template>
                            <span v-else class="text-xs text-slate-400">-</span>
                        </template>

                        <template v-else-if="column.key === 'stock_status'">
                            <a-tag :color="statusMeta[record.stock_status]?.color ?? 'default'">
                                {{ statusMeta[record.stock_status]?.label ?? record.stock_status }}
                            </a-tag>
                        </template>

                        <template v-else-if="column.key === 'actions'">
                            <ActionIconButton tone="info" title="Lihat Detail" @click="openDetailItem(record)">
                                <EyeOutlined />
                            </ActionIconButton>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Belum ada data obat atau alkes"
                            description="Tambahkan obat / alkes baru atau sesuaikan filter pencarian."
                        />
                    </template>
                </a-table>
            </a-tab-pane>

            <!-- Tab 2: Perlu Diambil -->
            <a-tab-pane key="low">
                <template #tab>
                    <span>
                        Perlu Diambil
                        <a-badge
                            v-if="props.lowStockSuggestions.length > 0"
                            :count="props.lowStockSuggestions.length"
                            class="ml-1"
                        />
                    </span>
                </template>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm text-slate-600 dark:text-slate-300">
                        Daftar obat dan barang yang habis atau di bawah stok minimum untuk diambil ke gudang / pengadaan.
                    </div>
                    <div v-if="props.lowStockSuggestions.length > 0" class="flex w-full flex-wrap gap-2 sm:w-auto">
                        <a-button @click="copyLowStockList">
                            <template #icon><CopyOutlined /></template>
                            Salin Daftar
                        </a-button>
                        <a-button type="primary" @click="goRestockPrefill">
                            <template #icon><ArrowDownOutlined /></template>
                            Ambil Stok Sekarang
                        </a-button>
                    </div>
                </div>

                <a-table
                    :columns="lowStockColumns"
                    :data-source="props.lowStockSuggestions"
                    :pagination="{ current: lowStockPage, pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                    row-key="id"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 640 }"
                    @change="(p: { current?: number }) => { lowStockPage = p.current || 1; }"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (lowStockPage - 1) * 10 + index + 1 }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'total_stock'">
                            <span class="font-semibold" :class="record.total_stock <= 0 ? 'text-rose-600' : 'text-amber-600'">
                                {{ formatQty(record.total_stock) }} {{ record.base_unit_code }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'min_stock'">
                            {{ formatQty(record.min_stock) }} {{ record.base_unit_code }}
                        </template>
                        <template v-else-if="column.key === 'suggested_qty'">
                            <span class="font-medium text-blue-600">
                                +{{ formatQty(record.suggested_qty) }} {{ record.base_unit_code }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'status'">
                            <a-tag :color="record.total_stock <= 0 ? 'error' : 'warning'">
                                {{ record.total_stock <= 0 ? 'Habis' : 'Menipis' }}
                            </a-tag>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Semua stok aman"
                            description="Tidak ada barang yang perlu diambil ke gudang saat ini."
                        />
                    </template>
                </a-table>
            </a-tab-pane>

            <!-- Tab 3: Kadaluarsa -->
            <a-tab-pane key="expiry">
                <template #tab>
                    <span>
                        Kadaluarsa
                        <a-badge v-if="expiredCount > 0" :count="expiredCount" class="ml-1" />
                    </span>
                </template>

                <a-alert
                    type="info"
                    show-icon
                    class="mb-4"
                    :message="`Menampilkan barang yang sudah kadaluarsa atau akan kadaluarsa dalam ${props.expiryThresholds.warning_days} hari ke depan.`"
                />

                <a-table
                    :columns="expiryColumns"
                    :data-source="props.expiryAlerts"
                    :pagination="{ current: expiryPage, pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                    row-key="id"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 750 }"
                    @change="(p: { current?: number }) => { expiryPage = p.current || 1; }"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (expiryPage - 1) * 10 + index + 1 }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'expiry_date'">
                            {{ formatDate(record.expiry_date) }}
                        </template>
                        <template v-else-if="column.key === 'days'">
                            <a-tag :color="alertMeta[record.alert_level]?.color ?? 'default'">
                                <template v-if="record.days_until_expiry < 0">
                                    Lewat {{ Math.abs(record.days_until_expiry) }} hari
                                </template>
                                <template v-else-if="record.days_until_expiry === 0">
                                    Hari ini
                                </template>
                                <template v-else>
                                    {{ record.days_until_expiry }} hari lagi
                                </template>
                            </a-tag>
                        </template>
                        <template v-else-if="column.key === 'qty'">
                            <span class="font-medium">{{ formatQty(record.qty_remaining) }}</span>
                            <span class="ml-1 text-xs text-slate-500">{{ record.base_unit_code }}</span>
                        </template>
                        <template v-else-if="column.key === 'actions'">
                            <a-popconfirm
                                v-if="record.alert_level === 'expired' && can('goods_issues.dispose_expired')"
                                title="Buang stok kadaluarsa ini dan kurangi dari saldo klinik?"
                                ok-text="Ya, Buang"
                                cancel-text="Batal"
                                ok-type="danger"
                                @confirm="disposeExpiredBatch(record)"
                            >
                                <button
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-rose-200/80 bg-rose-50/90 px-2.5 py-1 text-xs font-medium text-rose-600 transition-all duration-150 hover:border-rose-600 hover:bg-rose-600 hover:text-white active:scale-95 dark:border-rose-800/60 dark:bg-rose-950/60 dark:text-rose-400 dark:hover:bg-rose-500 dark:hover:text-white"
                                >
                                    <DeleteOutlined />
                                    <span>Buang</span>
                                </button>
                            </a-popconfirm>
                            <span v-else class="text-xs text-slate-400">Prioritaskan pakai</span>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Tidak ada peringatan kadaluarsa"
                            description="Semua stok masih memiliki masa simpan yang aman."
                        />
                    </template>
                </a-table>
            </a-tab-pane>

            <!-- Tab 4: Riwayat Mutasi -->
            <a-tab-pane key="history" tab="Riwayat Mutasi">
                <a-table
                    :columns="movementColumns"
                    :data-source="props.recentMovements"
                    :pagination="{ current: movementPage, pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                    row-key="id"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 870 }"
                    @change="(p: { current?: number }) => { movementPage = p.current || 1; }"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (movementPage - 1) * 10 + index + 1 }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'moved_at'">
                            <span class="text-xs text-slate-500">{{ formatDateTime(record.moved_at) }}</span>
                        </template>
                        <template v-else-if="column.key === 'type'">
                            <a-tag :color="record.qty_change > 0 ? 'success' : 'volcano'">
                                {{ record.movement_type_label }}
                            </a-tag>
                        </template>
                        <template v-else-if="column.key === 'qty_change'">
                            <span
                                class="font-semibold"
                                :class="record.qty_change > 0 ? 'text-emerald-600' : 'text-rose-600'"
                            >
                                {{ record.qty_change > 0 ? '+' : '' }}{{ formatQty(record.qty_change) }}
                            </span>
                            <span class="ml-1 text-xs text-slate-400">{{ record.base_unit_code }}</span>
                        </template>
                        <template v-else-if="column.key === 'qty_after'">
                            {{ formatQty(record.qty_after) }} {{ record.base_unit_code }}
                        </template>
                        <template v-else-if="column.key === 'notes'">
                            <div class="text-xs text-slate-700 dark:text-slate-300">
                                {{ record.notes || record.reference_number }}
                            </div>
                            <div class="text-[11px] text-slate-400">{{ record.creator_name }}</div>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Belum ada riwayat mutasi"
                            description="Semua catatan ambil stok, pemakaian klinik, dan isi ulang P3K akan muncul di sini."
                        />
                    </template>
                </a-table>
            </a-tab-pane>
        </a-tabs>
    </a-card>

    <!-- Detail Barang Drawer with Edit & Delete -->
    <a-drawer v-model:open="detailDrawerOpen" title="Detail Barang" :width="drawerWidth(480)">
        <template v-if="selectedItem">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="Nama Barang">{{ selectedItem.name }}</a-descriptions-item>
                <a-descriptions-item label="Kategori">{{ selectedItem.category_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Stok Tersedia">
                    <span class="font-semibold">{{ formatQty(selectedItem.total_stock) }}</span>
                    {{ selectedItem.base_unit_code }}
                </a-descriptions-item>
                <a-descriptions-item label="Stok Minimum">
                    {{ formatQty(selectedItem.min_stock) }} {{ selectedItem.base_unit_code }}
                </a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="statusMeta[selectedItem.stock_status]?.color ?? 'default'">
                        {{ statusMeta[selectedItem.stock_status]?.label ?? selectedItem.stock_status }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Lacak Kadaluarsa">
                    {{ selectedItem.track_expiry ? 'Ya' : 'Tidak' }}
                </a-descriptions-item>
                <a-descriptions-item label="Konversi Satuan">
                    <div
                        v-if="selectedItem.unit_conversions && selectedItem.unit_conversions.length > 0"
                        class="flex flex-wrap gap-1.5"
                    >
                        <a-tag
                            v-for="(c, idx) in selectedItem.unit_conversions"
                            :key="c.id ?? idx"
                            color="blue"
                            class="m-0 text-xs"
                        >
                            1 {{ c.from_unit_code }} = {{ formatQty(c.conversion_factor) }} {{ selectedItem.base_unit_code }}
                        </a-tag>
                    </div>
                    <span v-else class="text-xs text-slate-400">Hanya {{ selectedItem.base_unit_code || '-' }}</span>
                </a-descriptions-item>
                <a-descriptions-item label="Catatan">{{ selectedItem.description || '-' }}</a-descriptions-item>
            </a-descriptions>

            <div class="mb-2 text-sm font-semibold">Rincian Tanggal Kadaluarsa</div>
            <div v-if="selectedItem.batches && selectedItem.batches.length > 0" class="flex flex-wrap gap-2">
                <a-tag
                    v-for="b in selectedItem.batches"
                    :key="b.id"
                    :color="
                        b.status === 'expired' || (b.days_until_expiry !== null && b.days_until_expiry < 0)
                            ? 'error'
                            : b.days_until_expiry !== null && b.days_until_expiry <= props.expiryThresholds.warning_days
                              ? 'warning'
                              : 'blue'
                    "
                    class="m-0 py-0.5 text-xs"
                >
                    Exp: {{ b.expiry_date ? formatDate(b.expiry_date) : 'Tanpa Exp' }}
                    &bull; {{ formatQty(b.qty_remaining) }} {{ selectedItem.base_unit_code }}
                </a-tag>
            </div>
            <div v-else class="text-xs text-slate-500">
                Belum ada stok fisik tercatat untuk barang ini.
            </div>
        </template>

        <template v-if="selectedItem" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <template v-if="!selectedItem.has_history && can('items.deactivate')">
                    <a-popconfirm
                        title="Hapus barang ini secara permanen?"
                        ok-text="Ya, Hapus"
                        cancel-text="Batal"
                        ok-type="danger"
                        @confirm="deleteItem(selectedItem)"
                    >
                        <a-button type="primary" danger :loading="deletingItem">
                            <template #icon><DeleteOutlined /></template>
                            Hapus
                        </a-button>
                    </a-popconfirm>
                </template>
                <a-button
                    v-else-if="selectedItem.has_history && can('items.force_delete')"
                    type="primary"
                    danger
                    @click="openForceDeleteItem(selectedItem)"
                >
                    <template #icon><DeleteOutlined /></template>
                    Hapus
                </a-button>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="detailDrawerOpen = false">Tutup</a-button>
                    <a-button
                        v-if="can('items.update')"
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

    <!-- Force Delete Confirmation Modal -->
    <a-modal
        v-model:open="forceDeleteModalOpen"
        title="Hapus Barang Permanen?"
        :width="modalWidth(500)"
        :confirm-loading="deletingItem"
        ok-text="Ya, Hapus"
        ok-type="danger"
        cancel-text="Batal"
        @ok="confirmForceDeleteItem"
    >
        <a-alert
            type="error"
            show-icon
            class="mt-3 mb-3"
            message="Tindakan ini tidak dapat dibatalkan!"
            :description="`Menghapus &quot;${forceDeleteTarget?.name ?? ''}&quot; akan ikut menghapus seluruh data terkait secara permanen: daftar isi &amp; cek rutin Kotak P3K, Stok &amp; batch, mutasi stok, serta baris obat ini pada transaksi lama.`"
        />
        <p class="m-0 text-xs text-slate-600 dark:text-slate-300">
            Data yang sudah dihapus tidak dapat dikembalikan. Pastikan Anda benar-benar ingin menghapus barang ini.
        </p>
    </a-modal>

    <!-- Simple Add/Edit Item Modal -->
    <a-modal
        v-model:open="itemModalOpen"
        :title="editingItem ? 'Ubah Data Barang' : 'Tambah Obat / Barang Baru'"
        :width="modalWidth(560)"
        :confirm-loading="savingItem"
        ok-text="Simpan"
        cancel-text="Batal"
        @ok="submitItem"
    >
        <a-form layout="vertical" class="mt-3">
            <a-form-item
                label="Nama Obat / Barang"
                :required="needsRequiredMark(isValidText(itemForm.name, { max: 200 }), itemErrors.name)"
                :validate-status="itemErrors.name ? 'error' : ''"
                :help="itemErrors.name"
            >
                <a-input v-model:value="itemForm.name" placeholder="Contoh: Paracetamol 500mg" />
            </a-form-item>

            <a-row :gutter="12">
                <a-col :xs="24" :sm="12">
                    <a-form-item
                        label="Kategori"
                        :required="needsRequiredMark(isPositiveId(itemForm.category_id), itemErrors.category_id)"
                        :validate-status="itemErrors.category_id ? 'error' : ''"
                        :help="itemErrors.category_id"
                    >
                        <a-select
                            v-model:value="itemForm.category_id"
                            placeholder="Pilih kategori"
                            :options="props.categories.map((c) => ({ label: c.name, value: c.id }))"
                        />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="12">
                    <a-form-item
                        label="Satuan Dasar (Terkecil)"
                        :required="needsRequiredMark(isPositiveId(itemForm.base_unit_id), itemErrors.base_unit_id)"
                        extra="Satuan terkecil untuk stok & pemakaian"
                        :validate-status="itemErrors.base_unit_id ? 'error' : ''"
                        :help="itemErrors.base_unit_id"
                    >
                        <a-select
                            v-model:value="itemForm.base_unit_id"
                            show-search
                            option-filter-prop="label"
                            placeholder="Pilih satuan"
                            :options="props.units.map((u) => ({ label: `${u.name} (${u.code})`, value: u.id }))"
                        />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-row :gutter="12">
                <a-col :xs="24" :sm="12">
                    <a-form-item
                        label="Batas Stok Minimum"
                        :required="needsRequiredMark(isValidNumber(itemForm.min_stock, { min: 0 }), itemErrors.min_stock)"
                        :validate-status="itemErrors.min_stock ? 'error' : ''"
                        :help="itemErrors.min_stock"
                        extra="Peringatan muncul jika stok <= angka ini"
                    >
                        <a-input-number v-model:value="itemForm.min_stock" :min="0" class="w-full" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="12">
                    <a-form-item label="Lacak Tanggal Kadaluarsa">
                        <div class="pt-1">
                            <a-switch v-model:checked="itemForm.track_expiry" />
                            <span class="ml-2 text-xs text-slate-500">
                                {{ itemForm.track_expiry ? 'Ya (wajib isi tgl exp)' : 'Tidak (misal alkes / barang klinik)' }}
                            </span>
                        </div>
                    </a-form-item>
                </a-col>
            </a-row>

            <div class="mb-4 rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40">
                <div class="mb-2 flex items-start justify-between gap-2">
                    <div>
                        <div class="text-sm font-medium text-slate-800 dark:text-slate-100">
                            Konversi Satuan / Kemasan Lain (Opsional)
                        </div>
                        <div class="text-xs text-slate-500">
                            Contoh: 1 STRIP = 10 TAB, 1 BOX = 100 TAB
                        </div>
                    </div>
                    <a-button size="small" type="dashed" @click="addConversionRow">
                        <template #icon><PlusOutlined /></template>
                        Tambah Satuan
                    </a-button>
                </div>

                <div v-if="itemForm.unit_conversions.length > 0" class="flex flex-col gap-2">
                    <div
                        v-for="(row, idx) in itemForm.unit_conversions"
                        :key="idx"
                        class="flex flex-wrap items-center gap-2 rounded-md border border-slate-200/80 bg-white px-2.5 py-2 dark:border-slate-700 dark:bg-slate-900/60"
                    >
                        <span class="text-xs font-semibold text-slate-500">1</span>
                        <a-select
                            v-model:value="row.from_unit_id"
                            show-search
                            option-filter-prop="label"
                            placeholder="Pilih satuan..."
                            class="min-w-[140px] flex-1"
                            size="small"
                            :options="getAvailableConversionUnits(idx)"
                        />
                        <span class="text-xs font-semibold text-slate-500">=</span>
                        <a-input-number
                            v-model:value="row.conversion_factor"
                            :min="0.01"
                            size="small"
                            class="w-24"
                        />
                        <span class="min-w-[42px] text-xs font-medium text-slate-600 dark:text-slate-300">
                            {{ selectedBaseUnitCode }}
                        </span>
                        <ActionIconButton
                            tone="danger"
                            title="Hapus Konversi"
                            @click="removeConversionRow(idx)"
                        >
                            <DeleteOutlined />
                        </ActionIconButton>
                    </div>
                    <div
                        v-if="
                            Object.keys(itemErrors).some((k) => k.startsWith('unit_conversions'))
                        "
                        class="text-xs text-rose-600"
                    >
                        {{
                            itemErrors[
                                Object.keys(itemErrors).find((k) => k.startsWith('unit_conversions'))!
                            ]
                        }}
                    </div>
                </div>
                <div v-else class="text-xs text-slate-400">
                    Belum ada satuan kemasan lain. Perawat tetap bisa memakai satuan dasar ({{ selectedBaseUnitCode }}).
                </div>
            </div>

            <a-form-item label="Catatan (Opsional)">
                <a-textarea v-model:value="itemForm.description" :rows="2" placeholder="Keterangan singkat barang..." />
            </a-form-item>
        </a-form>
    </a-modal>
</template>
