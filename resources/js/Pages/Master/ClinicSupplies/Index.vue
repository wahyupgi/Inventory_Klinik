<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { message, type TableProps } from 'ant-design-vue';
import dayjs from 'dayjs';
import {
    ArrowDownOutlined,
    ArrowUpOutlined,
    CopyOutlined,
    DeleteOutlined,
    EditOutlined,
    EyeOutlined,
    InboxOutlined,
    PlusOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import ClinicNavIcon from '@/Components/ClinicNavIcon.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ExportMenuButton from '@/Components/ExportMenuButton.vue';
import ActionIconButton from '@/Components/ActionIconButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isPositiveId,
    isValidDateString,
    isValidNumber,
    isValidOption,
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearLineErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    CategoryRef,
    ClinicSupplyHistoryRow,
    ClinicSupplyStockRecord,
    ClinicSupplySummary,
    DocumentStatusValue,
    GoodsIssueRecord,
    GoodsReceiptRecord,
    LowStockSuggestion,
    PaginatedResponse,
    TransactionItemOption,
    UnitRef,
} from '@/Types';

const props = defineProps<{
    supplyStocks: PaginatedResponse<ClinicSupplyStockRecord>;
    history: PaginatedResponse<ClinicSupplyHistoryRow>;
    supplyItems: TransactionItemOption[];
    lowStockItems: LowStockSuggestion[];
    categories: CategoryRef[];
    units: UnitRef[];
    summary: ClinicSupplySummary;
    tab: string;
    filters: {
        search: string;
        stock_status: string;
        direction: string;
        item_id: number | null;
        date_from?: string;
        date_to?: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isPhone, isMobile, drawerWidth, modalWidth } = useBreakpoint();

const activeTab = ref<string>(props.tab || 'stocks');

const filterState = reactive({
    search: props.filters.search || '',
    stock_status: props.filters.stock_status || 'all',
    direction: props.filters.direction || 'all',
    item_id: props.filters.item_id ?? undefined,
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
});

watch(
    () => props.tab,
    (next) => {
        activeTab.value = next || 'stocks';
    }
);

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

watch(
    () => props.filters.direction,
    (next) => {
        filterState.direction = next || 'all';
    }
);

watch(
    () => props.filters.item_id,
    (next) => {
        filterState.item_id = next ?? undefined;
    }
);

watch(
    () => props.filters.date_from,
    (next) => {
        filterState.date_from = next || '';
    }
);

watch(
    () => props.filters.date_to,
    (next) => {
        filterState.date_to = next || '';
    }
);

const sourceOptions = [
    { label: 'Gudang Umum', value: 'Gudang Umum' },
    { label: 'Pengadaan / Purchasing', value: 'Pengadaan / Purchasing' },
    { label: 'Belanja Operasional', value: 'Belanja Operasional' },
];

const supplyIssueTypes = [
    { label: 'Pemakaian Klinik', value: 'clinic_use' },
    { label: 'Distribusi Unit', value: 'unit_distribution' },
    { label: 'Barang Rusak', value: 'damaged' },
];

const receiptStatusMeta: Record<DocumentStatusValue, { label: string; color: string }> = {
    draft: { label: 'Draft', color: 'default' },
    posted: { label: 'Masuk', color: 'success' },
    reversed: { label: 'Dibatalkan', color: 'error' },
    cancelled: { label: 'Batal', color: 'default' },
};

const issueStatusMeta: Record<DocumentStatusValue, { label: string; color: string }> = {
    draft: { label: 'Draft', color: 'default' },
    posted: { label: 'Tercatat', color: 'success' },
    reversed: { label: 'Dibatalkan', color: 'error' },
    cancelled: { label: 'Batal', color: 'default' },
};

const issueTypeColor: Record<string, string> = {
    clinic_use: 'blue',
    unit_distribution: 'cyan',
    damaged: 'orange',
    p3k_refill: 'green',
    expired_disposal: 'red',
    return_supplier: 'purple',
};

const stockStatusMeta: Record<string, { label: string; color: string }> = {
    out_of_stock: { label: 'Habis', color: 'error' },
    low: { label: 'Menipis', color: 'warning' },
    overstock: { label: 'Berlebih', color: 'processing' },
    normal: { label: 'Aman', color: 'success' },
};

const exportMeta = computed(() => {
    if (activeTab.value === 'history') {
        return {
            reportType: 'clinic_supplies_history',
            label: 'Ekspor Riwayat',
            params: {
                search: filterState.search,
                direction: filterState.direction,
                item_id: filterState.item_id,
                date_from: filterState.date_from || undefined,
                date_to: filterState.date_to || undefined,
            },
        };
    }

    return {
        reportType: 'clinic_supplies_stock',
        label: 'Ekspor Stok',
        params: {
            search: filterState.search,
            stock_status: filterState.stock_status,
        },
    };
});

const canRecordIn = computed(() => can('goods_receipts.create') && can('goods_receipts.post'));
const canRecordOut = computed(() => can('goods_issues.create') && can('goods_issues.post'));

const stockColumns = computed(() => [
    { title: 'No', key: 'no', width: 54, align: 'center' as const },
    { title: 'Nama Barang', dataIndex: 'name', key: 'name' },
    { title: 'Masuk', key: 'month_in', width: 115, align: 'center' as const },
    { title: 'Keluar', key: 'month_out', width: 115, align: 'center' as const },
    { title: 'Sisa Stok', key: 'total_stock', width: 150 },
    { title: 'Status', key: 'stock_status', width: 105 },
    {
        title: 'Aksi',
        key: 'actions',
        width: 76,
        align: 'center' as const,
        fixed: 'right' as const,
    },
]);

const historyColumns = computed(() => [
    { title: 'No', key: 'no', width: 54, align: 'center' as const },
    { title: 'Tanggal', key: 'date', width: 120 },
    { title: 'Nama Barang', key: 'item_name' },
    { title: 'Jenis', key: 'direction', width: 100 },
    { title: 'Jumlah', key: 'qty', width: 130 },
    { title: 'Sisa Stok', key: 'qty_after', width: 125 },
    { title: 'Keterangan', key: 'label', width: 200 },
    {
        title: 'Aksi',
        key: 'actions',
        width: 72,
        align: 'center' as const,
        fixed: isPhone.value ? undefined : ('right' as const),
    },
]);

function formatQty(value: number | null | undefined): string {
    if (value === null || value === undefined) return '0';
    return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatDate(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY');
}

function applyFilters(page = 1): void {
    router.get(
        route('master.clinic-supplies.index'),
        {
            tab: activeTab.value,
            search: filterState.search || undefined,
            stock_status:
                activeTab.value === 'stocks' && filterState.stock_status !== 'all'
                    ? filterState.stock_status
                    : undefined,
            direction:
                activeTab.value === 'history' && filterState.direction !== 'all'
                    ? filterState.direction
                    : undefined,
            item_id: activeTab.value === 'history' ? filterState.item_id : undefined,
            date_from: activeTab.value === 'history' && filterState.date_from ? filterState.date_from : undefined,
            date_to: activeTab.value === 'history' && filterState.date_to ? filterState.date_to : undefined,
            page,
            per_page: props.filters.per_page,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function handleTabChange(nextTab: string | number): void {
    activeTab.value = String(nextTab);
    filterState.search = '';
    filterState.stock_status = 'all';
    filterState.direction = 'all';
    filterState.item_id = undefined;
    filterState.date_from = '';
    filterState.date_to = '';
    applyFilters(1);
}

const handleStockTableChange: TableProps['onChange'] = (pagination) => {
    applyFilters(pagination.current || 1);
};

const handleHistoryTableChange: TableProps['onChange'] = (pagination) => {
    applyFilters(pagination.current || 1);
};

interface ReceiptLineDraft {
    item_id: number | undefined;
    input_unit_id: number | undefined;
    input_qty: number;
    expiry_date: string;
}

interface IssueLineDraft {
    item_id: number | undefined;
    input_unit_id: number | undefined;
    input_qty: number;
}

function getItemMeta(itemId: number | undefined): TransactionItemOption | undefined {
    if (!itemId) return undefined;
    return props.supplyItems.find((i) => i.id === itemId);
}

function getSelectedUnit(line: { item_id: number | undefined; input_unit_id: number | undefined }) {
    const item = getItemMeta(line.item_id);
    if (!item) return undefined;
    return item.units.find((u) => u.id === line.input_unit_id) ?? item.units.find((u) => u.id === item.base_unit_id);
}

function getLineBaseQty(line: { item_id: number | undefined; input_unit_id: number | undefined; input_qty: number }): number {
    const factor = getSelectedUnit(line)?.conversion_factor ?? 1;
    return (Number(line.input_qty) || 0) * factor;
}

function getUnitOptions(line: { item_id: number | undefined }): Array<{ label: string; value: number }> {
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

/* ---------- Barang Masuk (Receipts) ---------- */
const receiptDrawerOpen = ref(false);
const receiptDetailOpen = ref(false);
const editingReceipt = ref<GoodsReceiptRecord | null>(null);
const selectedReceipt = ref<GoodsReceiptRecord | null>(null);
const submittingReceipt = ref(false);
const deletingReceipt = ref(false);
const receiptErrors = ref<Record<string, string>>({});

const receiptForm = reactive({
    receipt_date: dayjs().format('YYYY-MM-DD'),
    source_name: 'Gudang Umum',
    notes: '',
    items: [] as ReceiptLineDraft[],
});

useAutoClearErrors(receiptErrors, {
    receipt_date: () => receiptForm.receipt_date,
});
useAutoClearLineErrors(receiptErrors, () => receiptForm.items);

function addReceiptLine(): void {
    receiptForm.items.push({
        item_id: undefined,
        input_unit_id: undefined,
        input_qty: 1,
        expiry_date: '',
    });
}

function removeReceiptLine(index: number): void {
    receiptForm.items.splice(index, 1);
}

function handleReceiptItemChange(line: ReceiptLineDraft, itemId: number): void {
    line.item_id = itemId;
    const item = getItemMeta(itemId);
    line.input_unit_id = item?.base_unit_id;
    if (!item?.track_expiry) {
        line.expiry_date = '';
    }
}

function openCreateReceipt(prefillItem?: ClinicSupplyStockRecord): void {
    editingReceipt.value = null;
    receiptErrors.value = {};
    receiptForm.receipt_date = dayjs().format('YYYY-MM-DD');
    receiptForm.source_name = 'Gudang Umum';
    receiptForm.notes = '';
    receiptForm.items = [];

    if (prefillItem) {
        receiptForm.items.push({
            item_id: prefillItem.id,
            input_unit_id: prefillItem.base_unit_id,
            input_qty: 1,
            expiry_date: '',
        });
    } else {
        addReceiptLine();
    }

    receiptDrawerOpen.value = true;
}

function openCreateReceiptPrefillLow(): void {
    editingReceipt.value = null;
    receiptErrors.value = {};
    receiptForm.receipt_date = dayjs().format('YYYY-MM-DD');
    receiptForm.source_name = 'Gudang Umum';
    receiptForm.notes = '';
    receiptForm.items = props.lowStockItems.map((item) => ({
        item_id: item.id,
        input_unit_id: item.base_unit_id,
        input_qty: item.suggested_qty,
        expiry_date: '',
    }));
    if (receiptForm.items.length === 0) {
        addReceiptLine();
    }
    receiptDrawerOpen.value = true;
}

function copyLowStockList(): void {
    if (props.lowStockItems.length === 0) return;
    const lines = props.lowStockItems.map(
        (item, idx) =>
            `${idx + 1}. ${item.name} - sekitar ${formatQty(item.suggested_qty)} ${item.base_unit_code} (sisa ${formatQty(item.total_stock)})`
    );
    const text = `Daftar Pengambilan Barang Klinik:\n${lines.join('\n')}`;
    if (navigator.clipboard?.writeText) {
        navigator.clipboard
            .writeText(text)
            .then(() => message.success('Daftar berhasil disalin ke clipboard.'))
            .catch(() => message.error('Gagal menyalin daftar.'));
    } else {
        message.info('Clipboard tidak tersedia di browser ini.');
    }
}

function openEditReceiptFromDetail(): void {
    if (!selectedReceipt.value) return;
    const record = selectedReceipt.value;
    receiptDetailOpen.value = false;
    editingReceipt.value = record;
    receiptErrors.value = {};
    receiptForm.receipt_date = record.receipt_date || dayjs().format('YYYY-MM-DD');
    receiptForm.source_name = record.source_name || 'Gudang Umum';
    receiptForm.notes = record.notes || '';
    receiptForm.items = record.items.map((line) => ({
        item_id: line.item_id,
        input_unit_id: line.input_unit_id,
        input_qty: line.input_qty,
        expiry_date: line.expiry_date || '',
    }));
    if (receiptForm.items.length === 0) addReceiptLine();
    receiptDrawerOpen.value = true;
}

function submitReceiptForm(): void {
    receiptErrors.value = {};
    submittingReceipt.value = true;

    const payload = {
        receipt_date: receiptForm.receipt_date,
        source_name: receiptForm.source_name || 'Gudang Umum',
        notes: receiptForm.notes || null,
        items: receiptForm.items.map((line) => ({
            item_id: line.item_id,
            input_unit_id: line.input_unit_id,
            input_qty: line.input_qty,
            expiry_date: line.expiry_date || null,
        })),
    };

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            receiptErrors.value = errors;
        },
        onSuccess: () => {
            receiptDrawerOpen.value = false;
            editingReceipt.value = null;
        },
        onFinish: () => {
            submittingReceipt.value = false;
        },
    };

    if (editingReceipt.value) {
        router.put(route('master.clinic-supplies.receipts.update', editingReceipt.value.id), payload, options);
    } else {
        router.post(route('master.clinic-supplies.receipts.store'), payload, options);
    }
}

function deleteSelectedReceipt(): void {
    if (!selectedReceipt.value) return;
    deletingReceipt.value = true;

    router.delete(route('master.clinic-supplies.receipts.destroy', selectedReceipt.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            receiptDetailOpen.value = false;
            selectedReceipt.value = null;
        },
        onFinish: () => {
            deletingReceipt.value = false;
        },
    });
}

function canEditReceipt(record: GoodsReceiptRecord): boolean {
    if (!can('goods_receipts.create') || record.is_pure_clinic_supply === false) return false;
    return record.status === 'draft' || (record.status === 'posted' && can('goods_receipts.reverse'));
}

function canDeleteReceipt(record: GoodsReceiptRecord): boolean {
    if (!can('goods_receipts.create') || record.is_pure_clinic_supply === false) return false;
    return (
        record.status === 'draft' ||
        record.status === 'reversed' ||
        record.status === 'cancelled' ||
        (record.status === 'posted' && can('goods_receipts.reverse'))
    );
}

/* ---------- Barang Keluar (Issues) ---------- */
const issueDrawerOpen = ref(false);
const issueDetailOpen = ref(false);
const editingIssue = ref<GoodsIssueRecord | null>(null);
const selectedIssue = ref<GoodsIssueRecord | null>(null);
const submittingIssue = ref(false);
const deletingIssue = ref(false);
const issueErrors = ref<Record<string, string>>({});

const issueForm = reactive({
    issue_date: dayjs().format('YYYY-MM-DD'),
    issue_type: 'clinic_use',
    recipient_unit: '',
    notes: '',
    items: [] as IssueLineDraft[],
});

useAutoClearErrors(issueErrors, {
    issue_date: () => issueForm.issue_date,
    issue_type: () => issueForm.issue_type,
});
useAutoClearLineErrors(issueErrors, () => issueForm.items);

function addIssueLine(): void {
    issueForm.items.push({
        item_id: undefined,
        input_unit_id: undefined,
        input_qty: 1,
    });
}

function removeIssueLine(index: number): void {
    issueForm.items.splice(index, 1);
}

function handleIssueItemChange(line: IssueLineDraft, itemId: number): void {
    line.item_id = itemId;
    line.input_unit_id = getItemMeta(itemId)?.base_unit_id;
}

function openCreateIssue(prefillItem?: ClinicSupplyStockRecord): void {
    editingIssue.value = null;
    issueErrors.value = {};
    issueForm.issue_date = dayjs().format('YYYY-MM-DD');
    issueForm.issue_type = 'clinic_use';
    issueForm.recipient_unit = '';
    issueForm.notes = '';
    issueForm.items = [];

    if (prefillItem) {
        issueForm.items.push({
            item_id: prefillItem.id,
            input_unit_id: prefillItem.base_unit_id,
            input_qty: 1,
        });
    } else {
        addIssueLine();
    }

    issueDrawerOpen.value = true;
}

function openEditIssueFromDetail(): void {
    if (!selectedIssue.value) return;
    const record = selectedIssue.value;
    issueDetailOpen.value = false;
    editingIssue.value = record;
    issueErrors.value = {};
    issueForm.issue_date = record.issue_date || dayjs().format('YYYY-MM-DD');
    issueForm.issue_type = supplyIssueTypes.some((t) => t.value === record.issue_type)
        ? record.issue_type
        : 'clinic_use';
    issueForm.recipient_unit = record.recipient_unit || '';
    issueForm.notes = record.notes || '';
    issueForm.items = record.items.map((line) => ({
        item_id: line.item_id,
        input_unit_id: line.input_unit_id,
        input_qty: line.input_qty,
    }));
    if (issueForm.items.length === 0) addIssueLine();
    issueDrawerOpen.value = true;
}

function submitIssueForm(): void {
    issueErrors.value = {};
    submittingIssue.value = true;

    const payload = {
        issue_date: issueForm.issue_date,
        issue_type: issueForm.issue_type,
        recipient_unit: issueForm.recipient_unit || null,
        notes: issueForm.notes || null,
        items: issueForm.items.map((line) => ({
            item_id: line.item_id,
            input_unit_id: line.input_unit_id,
            input_qty: line.input_qty,
        })),
    };

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            issueErrors.value = errors;
        },
        onSuccess: () => {
            issueDrawerOpen.value = false;
            editingIssue.value = null;
        },
        onFinish: () => {
            submittingIssue.value = false;
        },
    };

    if (editingIssue.value) {
        router.put(route('master.clinic-supplies.issues.update', editingIssue.value.id), payload, options);
    } else {
        router.post(route('master.clinic-supplies.issues.store'), payload, options);
    }
}

function deleteSelectedIssue(): void {
    if (!selectedIssue.value) return;
    deletingIssue.value = true;

    router.delete(route('master.clinic-supplies.issues.destroy', selectedIssue.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            issueDetailOpen.value = false;
            selectedIssue.value = null;
        },
        onFinish: () => {
            deletingIssue.value = false;
        },
    });
}

function canEditIssue(record: GoodsIssueRecord): boolean {
    if (!can('goods_issues.create') || record.is_pure_clinic_supply === false) return false;
    return record.status === 'draft' || (record.status === 'posted' && can('goods_issues.reverse'));
}

function canDeleteIssue(record: GoodsIssueRecord): boolean {
    if (!can('goods_issues.create') || record.is_pure_clinic_supply === false) return false;
    return (
        record.status === 'draft' ||
        record.status === 'reversed' ||
        record.status === 'cancelled' ||
        (record.status === 'posted' && can('goods_issues.reverse'))
    );
}

function openHistoryDetail(row: ClinicSupplyHistoryRow): void {
    if (row.direction === 'in') {
        selectedReceipt.value = row.document as GoodsReceiptRecord;
        receiptDetailOpen.value = true;
    } else {
        selectedIssue.value = row.document as GoodsIssueRecord;
        issueDetailOpen.value = true;
    }
}

/* ---------- Daftar Barang Klinik (Master Item CRUD) ---------- */
const itemModalOpen = ref(false);
const itemDetailOpen = ref(false);
const editingItem = ref<ClinicSupplyStockRecord | null>(null);
const selectedItem = ref<ClinicSupplyStockRecord | null>(null);
const savingItem = ref(false);
const deletingItem = ref(false);
const forceDeleteModalOpen = ref(false);
const forceDeleteTarget = ref<ClinicSupplyStockRecord | null>(null);
const itemErrors = ref<Record<string, string>>({});

const itemGeneralErrors = computed<string[]>(() => {
    const visibleFields = new Set(['name', 'base_unit_id', 'min_stock']);
    if (props.categories.length > 1) {
        visibleFields.add('category_id');
    }

    return Object.entries(itemErrors.value)
        .filter(([key, msg]) => Boolean(msg) && !visibleFields.has(key))
        .map(([, msg]) => msg);
});

const itemForm = reactive({
    name: '',
    category_id: undefined as number | undefined,
    base_unit_id: undefined as number | undefined,
    min_stock: 5,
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

function openCreateItem(): void {
    editingItem.value = null;
    itemErrors.value = {};
    itemForm.name = '';
    itemForm.category_id = props.categories[0]?.id;
    const pcsUnit = props.units.find((u) => u.code.toUpperCase() === 'PCS');
    itemForm.base_unit_id = pcsUnit?.id ?? props.units[0]?.id;
    itemForm.min_stock = 5;
    itemForm.description = '';
    itemForm.unit_conversions = [];
    itemModalOpen.value = true;
}

function openItemDetail(record: ClinicSupplyStockRecord): void {
    selectedItem.value = record;
    itemDetailOpen.value = true;
}

function openEditItemFromDetail(): void {
    if (!selectedItem.value) return;
    const record = selectedItem.value;
    itemDetailOpen.value = false;
    editingItem.value = record;
    itemErrors.value = {};
    itemForm.name = record.name;
    itemForm.category_id = record.category_id ?? props.categories[0]?.id;
    itemForm.base_unit_id = record.base_unit_id ?? props.units[0]?.id;
    itemForm.min_stock = record.min_stock;
    itemForm.description = record.description ?? '';
    itemForm.unit_conversions = (record.unit_conversions ?? []).map((c) => ({
        from_unit_id: c.from_unit_id ?? undefined,
        conversion_factor: c.conversion_factor,
    }));
    itemModalOpen.value = true;
}

function quickReceiptFromItemDetail(): void {
    if (!selectedItem.value) return;
    const target = selectedItem.value;
    itemDetailOpen.value = false;
    openCreateReceipt(target);
}

function quickIssueFromItemDetail(): void {
    if (!selectedItem.value) return;
    const target = selectedItem.value;
    itemDetailOpen.value = false;
    openCreateIssue(target);
}

function submitItem(): void {
    itemErrors.value = {};
    savingItem.value = true;

    const payload = {
        name: itemForm.name,
        category_id: itemForm.category_id ?? props.categories[0]?.id,
        base_unit_id: itemForm.base_unit_id,
        item_type: 'clinic_supply',
        min_stock: itemForm.min_stock,
        track_expiry: false,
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
            editingItem.value = null;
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

function deleteItem(record: ClinicSupplyStockRecord): void {
    deletingItem.value = true;
    router.delete(route('master.items.destroy', record.id), {
        preserveScroll: true,
        onSuccess: () => {
            itemDetailOpen.value = false;
            selectedItem.value = null;
        },
        onFinish: () => {
            deletingItem.value = false;
        },
    });
}

function openForceDeleteItem(record: ClinicSupplyStockRecord): void {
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
            itemDetailOpen.value = false;
            selectedItem.value = null;
        },
        onFinish: () => {
            deletingItem.value = false;
        },
    });
}
</script>

<template>
    <Head title="Barang Klinik" />

    <PageHeader
        title="Barang Klinik"
        subtitle="Pantau stok perlengkapan klinik serta pencatatan barang masuk dan keluar."
    >
        <template #actions>
            <ExportMenuButton
                :report-type="exportMeta.reportType"
                :label="exportMeta.label"
                :params="exportMeta.params"
            />
        </template>
    </PageHeader>

    <!-- Summary Strip -->
    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-4">
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                variant="hero"
                title="Jenis Barang Klinik"
                :value="props.summary.total_items"
                suffix="item"
                :badge="
                    props.summary.low_stock_items > 0
                        ? `${props.summary.low_stock_items} menipis`
                        : 'Stok aman'
                "
                :description="
                    props.summary.low_stock_items > 0
                        ? `${props.summary.low_stock_items} item habis atau menipis`
                        : 'Seluruh item di atas batas minimum'
                "
                nav-icon="clinic-supplies"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Total Stok Tersedia"
                :value="formatQty(props.summary.total_stock_units)"
                suffix="unit"
                tone="primary"
                description="Akumulasi saldo seluruh barang klinik"
                :icon="InboxOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Barang Masuk"
                :value="formatQty(props.summary.month_in)"
                suffix="unit"
                tone="success"
                description="Total penerimaan barang tercatat"
                :icon="ArrowDownOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Barang Keluar"
                :value="formatQty(props.summary.month_out)"
                suffix="unit"
                tone="default"
                description="Total pemakaian barang tercatat"
                :icon="ArrowUpOutlined"
            />
        </a-col>
    </a-row>

    <!-- Actionable Restock Checklist Banner -->
    <a-card
        v-if="props.lowStockItems.length > 0"
        :bordered="false"
        class="mb-4 border-l-4 border-amber-500 bg-amber-50/70 shadow-xs dark:bg-amber-950/20"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                    Ada {{ props.lowStockItems.length }} barang klinik habis / menipis yang perlu diambil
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
                <a-button v-if="canRecordIn" type="primary" @click="openCreateReceiptPrefillLow">
                    Masukkan ke Form Masuk
                </a-button>
            </div>
        </div>
    </a-card>

    <a-card :bordered="false" class="shadow-xs">
        <a-tabs v-model:active-key="activeTab" @change="handleTabChange">
            <!-- Tab 1: Stok Barang Klinik -->
            <a-tab-pane key="stocks">
                <template #tab>
                    <span>
                        Stok Barang
                        <span v-if="props.summary.total_items > 0" class="ml-1 text-xs text-slate-400">
                            ({{ props.summary.total_items }})
                        </span>
                    </span>
                </template>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-2.5">
                    <div class="flex flex-1 flex-wrap items-center gap-2.5">
                        <a-input
                            v-model:value="filterState.search"
                            allow-clear
                            placeholder="Cari kode atau nama barang klinik..."
                            class="w-full sm:w-64"
                            @press-enter="applyFilters(1)"
                            @change="() => { if (!filterState.search) applyFilters(1); }"
                        >
                            <template #prefix><SearchOutlined class="text-slate-400" /></template>
                        </a-input>

                        <a-select
                            v-model:value="filterState.stock_status"
                            class="w-full sm:w-44"
                            :options="[
                                { label: 'Semua Status', value: 'all' },
                                { label: 'Stok Tersedia', value: 'available' },
                                { label: 'Habis / Menipis', value: 'needs_restock' },
                            ]"
                            @change="applyFilters(1)"
                        />

                        <a-button type="primary" ghost class="w-full sm:w-auto" @click="applyFilters(1)">Cari</a-button>
                    </div>

                    <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        <a-button v-if="canRecordIn" @click="openCreateReceipt()">
                            <template #icon><ClinicNavIcon name="restock" size="sm" /></template>
                            Masuk
                        </a-button>
                        <a-button
                            v-if="canRecordOut"
                            :disabled="props.supplyItems.length === 0"
                            @click="openCreateIssue()"
                        >
                            <template #icon><ClinicNavIcon name="usage" size="sm" /></template>
                            Keluar
                        </a-button>
                        <a-button v-if="can('items.create')" type="primary" @click="openCreateItem">
                            <template #icon><PlusOutlined /></template>
                            Tambah Barang
                        </a-button>
                    </div>
                </div>

                <a-table
                    :columns="stockColumns"
                    :data-source="props.supplyStocks.data"
                    row-key="id"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 860 }"
                    :pagination="{
                        current: props.supplyStocks.current_page,
                        pageSize: props.supplyStocks.per_page,
                        total: props.supplyStocks.total,
                        showSizeChanger: false,
                        hideOnSinglePage: true,
                        showTotal: (t: number) => `${t} barang`,
                    }"
                    @change="handleStockTableChange"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (props.supplyStocks.current_page - 1) * props.supplyStocks.per_page + index + 1 }}
                            </span>
                        </template>

                        <template v-else-if="column.key === 'name'">
                            <div class="font-medium text-slate-900 dark:text-slate-100">{{ record.name }}</div>
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-400">
                                <span class="font-mono">{{ record.sku }}</span>
                                <span v-if="record.description" class="truncate">• {{ record.description }}</span>
                            </div>
                        </template>

                        <template v-else-if="column.key === 'month_in'">
                            <span
                                class="font-medium tabular-nums"
                                :class="
                                    record.month_in > 0
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : 'text-slate-400'
                                "
                            >
                                {{ formatQty(record.month_in) }}
                            </span>
                            <span class="ml-1 text-[11px] text-slate-400">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'month_out'">
                            <span
                                class="font-medium tabular-nums"
                                :class="
                                    record.month_out > 0
                                        ? 'text-rose-600 dark:text-rose-400'
                                        : 'text-slate-400'
                                "
                            >
                                {{ formatQty(record.month_out) }}
                            </span>
                            <span class="ml-1 text-[11px] text-slate-400">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'total_stock'">
                            <div class="leading-tight">
                                <span
                                    class="text-sm font-semibold tabular-nums"
                                    :class="
                                        record.stock_status === 'out_of_stock'
                                            ? 'text-rose-600 dark:text-rose-400'
                                            : record.stock_status === 'low'
                                              ? 'text-amber-600 dark:text-amber-400'
                                              : 'text-slate-900 dark:text-slate-100'
                                    "
                                >
                                    {{ formatQty(record.total_stock) }}
                                </span>
                                <span class="ml-1 text-xs text-slate-500">{{ record.base_unit_code }}</span>
                            </div>
                            <div class="text-[11px] text-slate-400">
                                Min: {{ formatQty(record.min_stock) }} {{ record.base_unit_code }}
                            </div>
                        </template>

                        <template v-else-if="column.key === 'stock_status'">
                            <a-tag :color="stockStatusMeta[record.stock_status]?.color ?? 'default'">
                                {{ stockStatusMeta[record.stock_status]?.label ?? record.stock_status }}
                            </a-tag>
                        </template>

                        <template v-else-if="column.key === 'actions'">
                            <ActionIconButton tone="info" title="Lihat Detail" @click="openItemDetail(record)">
                                <EyeOutlined />
                            </ActionIconButton>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Belum ada barang klinik"
                            description="Tambahkan barang penunjang klinik seperti Salonpas, Freshcare, tisu, sabun cuci tangan, sprei bed, atau kantong sampah medis."
                        >
                            <template #action>
                                <a-button v-if="can('items.create')" type="primary" @click="openCreateItem">
                                    <template #icon><PlusOutlined /></template>
                                    Tambah Barang Klinik
                                </a-button>
                            </template>
                        </EmptyState>
                    </template>
                </a-table>
            </a-tab-pane>

            <!-- Tab 2: Riwayat Masuk & Keluar (Unified Book) -->
            <a-tab-pane key="history" tab="Riwayat Masuk & Keluar">
                <div class="mb-4 flex flex-wrap items-center gap-2.5">
                        <a-segmented
                            v-model:value="filterState.direction"
                            :options="[
                                { label: 'Semua', value: 'all' },
                                { label: 'Masuk', value: 'in' },
                                { label: 'Keluar', value: 'out' },
                            ]"
                            @change="applyFilters(1)"
                        />

                        <a-input
                            v-model:value="filterState.search"
                            allow-clear
                            placeholder="Cari barang atau keterangan..."
                            class="w-full sm:w-64"
                            @press-enter="applyFilters(1)"
                            @change="() => { if (!filterState.search) applyFilters(1); }"
                        >
                            <template #prefix><SearchOutlined class="text-slate-400" /></template>
                        </a-input>

                        <a-input
                            v-model:value="filterState.date_from"
                            type="date"
                            aria-label="Dari tanggal"
                            class="w-[calc(50%-0.3125rem)] sm:w-38"
                            @change="applyFilters(1)"
                        />

                        <a-input
                            v-model:value="filterState.date_to"
                            type="date"
                            aria-label="Sampai tanggal"
                            class="w-[calc(50%-0.3125rem)] sm:w-38"
                            @change="applyFilters(1)"
                        />

                        <a-button type="primary" ghost class="w-full sm:w-auto" @click="applyFilters(1)">Cari</a-button>
                </div>

                <a-table
                    :columns="historyColumns"
                    :data-source="props.history.data"
                    row-key="uid"
                    :size="isMobile ? 'small' : 'middle'"
                    :scroll="{ x: 860 }"
                    :pagination="{
                        current: props.history.current_page,
                        pageSize: props.history.per_page,
                        total: props.history.total,
                        showSizeChanger: false,
                        hideOnSinglePage: true,
                        showTotal: (t: number) => `${t} catatan`,
                    }"
                    @change="handleHistoryTableChange"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ (props.history.current_page - 1) * props.history.per_page + index + 1 }}
                            </span>
                        </template>

                        <template v-else-if="column.key === 'date'">
                            {{ formatDate(record.date) }}
                        </template>

                        <template v-else-if="column.key === 'item_name'">
                            <div class="font-medium text-slate-900 dark:text-slate-100">{{ record.item_name }}</div>
                            <div v-if="record.conversion_factor > 1" class="text-[11px] text-slate-400">
                                Input: {{ formatQty(record.input_qty) }} {{ record.input_unit_code }}
                            </div>
                        </template>

                        <template v-else-if="column.key === 'direction'">
                            <a-tag :color="record.direction === 'in' ? 'success' : 'error'" class="m-0">
                                {{ record.direction === 'in' ? 'Masuk' : 'Keluar' }}
                            </a-tag>
                        </template>

                        <template v-else-if="column.key === 'qty'">
                            <span
                                class="font-semibold tabular-nums"
                                :class="
                                    record.direction === 'in'
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : 'text-rose-600 dark:text-rose-400'
                                "
                            >
                                {{ formatQty(record.base_qty) }}
                            </span>
                            <span class="ml-1 text-xs text-slate-500">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'qty_after'">
                            <span class="font-medium tabular-nums text-slate-800 dark:text-slate-200">
                                {{ formatQty(record.qty_after) }}
                            </span>
                            <span class="ml-1 text-xs text-slate-400">{{ record.base_unit_code }}</span>
                        </template>

                        <template v-else-if="column.key === 'label'">
                            <div class="text-xs font-medium text-slate-700 dark:text-slate-200">
                                {{ record.label || '-' }}
                            </div>
                            <div v-if="record.notes" class="truncate text-[11px] text-slate-400">
                                {{ record.notes }}
                            </div>
                        </template>

                        <template v-else-if="column.key === 'actions'">
                            <ActionIconButton tone="info" title="Lihat Detail" @click="openHistoryDetail(record)">
                                <EyeOutlined />
                            </ActionIconButton>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Belum ada riwayat masuk atau keluar"
                            description="Catat barang masuk atau barang keluar agar pergerakan stok barang klinik tercatat di sini."
                        >
                            <template #action>
                                <div class="flex flex-wrap justify-center gap-2">
                                    <a-button v-if="canRecordIn && props.supplyItems.length > 0" type="primary" @click="openCreateReceipt()">
                                        <template #icon><ClinicNavIcon name="restock" size="sm" /></template>
                                        Catat Masuk
                                    </a-button>
                                    <a-button v-if="canRecordOut && props.supplyItems.length > 0" @click="openCreateIssue()">
                                        <template #icon><ClinicNavIcon name="usage" size="sm" /></template>
                                        Catat Keluar
                                    </a-button>
                                    <a-button v-if="props.supplyItems.length === 0 && can('items.create')" type="primary" @click="openCreateItem">
                                        <template #icon><PlusOutlined /></template>
                                        Tambah Barang Klinik
                                    </a-button>
                                </div>
                            </template>
                        </EmptyState>
                    </template>
                </a-table>
            </a-tab-pane>
        </a-tabs>
    </a-card>

    <!-- Drawer: Catat / Edit Barang Masuk -->
    <a-drawer
        v-model:open="receiptDrawerOpen"
        :title="editingReceipt ? `Ubah Barang Masuk (${editingReceipt.receipt_number})` : 'Catat Barang Masuk'"
        :width="drawerWidth(600)"
        :destroy-on-close="false"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal Masuk"
                        :required="needsRequiredMark(isValidDateString(receiptForm.receipt_date), receiptErrors.receipt_date)"
                        :validate-status="receiptErrors.receipt_date ? 'error' : ''"
                        :help="receiptErrors.receipt_date"
                    >
                        <a-input v-model:value="receiptForm.receipt_date" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item label="Asal / Sumber (Opsional)">
                        <a-auto-complete
                            v-model:value="receiptForm.source_name"
                            :options="sourceOptions"
                            placeholder="Contoh: Gudang Umum"
                        />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Catatan (Opsional)">
                <a-input v-model:value="receiptForm.notes" placeholder="Contoh: Pengambilan rutin minggu ini..." />
            </a-form-item>

            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Daftar Barang Masuk</span>
                <div class="flex items-center gap-2">
                    <a-button v-if="can('items.create')" size="small" type="link" @click="openCreateItem">
                        <template #icon><PlusOutlined /></template>
                        Tambah barang baru
                    </a-button>
                    <a-button size="small" type="dashed" @click="addReceiptLine">
                        <template #icon><PlusOutlined /></template>
                        Tambah Baris
                    </a-button>
                </div>
            </div>

            <a-alert
                v-if="receiptErrors.stock || receiptErrors.items"
                type="error"
                show-icon
                class="mb-3"
                :message="receiptErrors.stock || receiptErrors.items"
            />

            <div class="flex flex-col gap-3">
                <div
                    v-for="(line, index) in receiptForm.items"
                    :key="index"
                    class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-form-item
                                label="Barang Klinik"
                                class="mb-2!"
                                :validate-status="receiptErrors[`items.${index}.item_id`] ? 'error' : ''"
                                :help="receiptErrors[`items.${index}.item_id`]"
                            >
                                <a-select
                                    :value="line.item_id"
                                    show-search
                                    option-filter-prop="label"
                                    placeholder="Pilih barang klinik..."
                                    :options="
                                        props.supplyItems.map((i) => ({
                                            label: `${i.name} (sisa: ${formatQty(i.available_stock)} ${i.base_unit_code ?? ''})`,
                                            value: i.id,
                                        }))
                                    "
                                    @change="(val: number) => handleReceiptItemChange(line, val)"
                                />
                            </a-form-item>

                            <a-row :gutter="[10, 10]">
                                <a-col :xs="10" :sm="getItemMeta(line.item_id)?.track_expiry ? 7 : 10">
                                    <a-form-item
                                        label="Jumlah"
                                        class="mb-0!"
                                        :validate-status="receiptErrors[`items.${index}.input_qty`] ? 'error' : ''"
                                        :help="receiptErrors[`items.${index}.input_qty`]"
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
                                        :validate-status="receiptErrors[`items.${index}.input_unit_id`] ? 'error' : ''"
                                        :help="receiptErrors[`items.${index}.input_unit_id`]"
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
                                        class="mb-0!"
                                        :validate-status="receiptErrors[`items.${index}.expiry_date`] ? 'error' : ''"
                                        :help="receiptErrors[`items.${index}.expiry_date`]"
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
                                = {{ formatQty(getLineBaseQty(line)) }} {{ getItemMeta(line.item_id)?.base_unit_code }} masuk ke stok barang klinik
                            </div>
                        </div>

                        <ActionIconButton
                            v-if="receiptForm.items.length > 1"
                            tone="danger"
                            title="Hapus Baris"
                            class="mt-7"
                            @click="removeReceiptLine(index)"
                        >
                            <DeleteOutlined />
                        </ActionIconButton>
                    </div>
                </div>
            </div>
        </a-form>

        <template #footer>
            <div class="flex justify-end gap-2">
                <a-button @click="receiptDrawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="submittingReceipt" @click="submitReceiptForm">
                    {{ editingReceipt ? 'Simpan Perubahan' : 'Simpan & Tambah Stok' }}
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer: Detail Barang Masuk -->
    <a-drawer v-model:open="receiptDetailOpen" title="Detail Barang Masuk" :width="drawerWidth(520)">
        <template v-if="selectedReceipt">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="No. Catatan">{{ selectedReceipt.receipt_number }}</a-descriptions-item>
                <a-descriptions-item label="Tanggal">{{ formatDate(selectedReceipt.receipt_date) }}</a-descriptions-item>
                <a-descriptions-item label="Asal / Sumber">{{ selectedReceipt.source_name || 'Gudang Umum' }}</a-descriptions-item>
                <a-descriptions-item label="Petugas">{{ selectedReceipt.created_by_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="receiptStatusMeta[selectedReceipt.status]?.color ?? 'default'">
                        {{ receiptStatusMeta[selectedReceipt.status]?.label ?? selectedReceipt.status }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Catatan">{{ selectedReceipt.notes || '-' }}</a-descriptions-item>
                <a-descriptions-item v-if="selectedReceipt.reversal_reason" label="Alasan Pembatalan">
                    {{ selectedReceipt.reversal_reason }}
                </a-descriptions-item>
            </a-descriptions>

            <div class="mb-2 text-sm font-semibold">Daftar Barang</div>
            <a-table
                :data-source="selectedReceipt.items"
                :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                row-key="id"
                size="small"
                :scroll="{ x: 360 }"
                :columns="[
                    { title: 'Barang', dataIndex: 'item_name', key: 'item_name' },
                    { title: 'Jumlah', key: 'qty', width: 140 },
                ]"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'qty'">
                        <div>{{ formatQty(record.input_qty ?? record.base_qty) }} {{ record.input_unit_code || record.base_unit_code }}</div>
                        <div v-if="record.conversion_factor > 1" class="text-[11px] text-slate-400">
                            (= {{ formatQty(record.base_qty) }} {{ record.base_unit_code }})
                        </div>
                    </template>
                </template>
            </a-table>
        </template>

        <template v-if="selectedReceipt" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <a-popconfirm
                    v-if="canDeleteReceipt(selectedReceipt)"
                    title="Hapus catatan ini? Stok yang sebelumnya masuk akan otomatis dikurangi kembali."
                    ok-text="Ya, Hapus"
                    cancel-text="Batal"
                    ok-type="danger"
                    @confirm="deleteSelectedReceipt"
                >
                    <a-button type="primary" danger :loading="deletingReceipt">
                        <template #icon><DeleteOutlined /></template>
                        Hapus
                    </a-button>
                </a-popconfirm>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="receiptDetailOpen = false">Tutup</a-button>
                    <a-button
                        v-if="canEditReceipt(selectedReceipt)"
                        type="primary"
                        @click="openEditReceiptFromDetail"
                    >
                        <template #icon><EditOutlined /></template>
                        Edit
                    </a-button>
                </div>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer: Catat / Edit Barang Keluar -->
    <a-drawer
        v-model:open="issueDrawerOpen"
        :title="editingIssue ? `Ubah Barang Keluar (${editingIssue.issue_number})` : 'Catat Barang Keluar'"
        :width="drawerWidth(580)"
        :destroy-on-close="false"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal Keluar"
                        :required="needsRequiredMark(isValidDateString(issueForm.issue_date), issueErrors.issue_date)"
                        :validate-status="issueErrors.issue_date ? 'error' : ''"
                        :help="issueErrors.issue_date"
                    >
                        <a-input v-model:value="issueForm.issue_date" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item
                        label="Keperluan"
                        :required="needsRequiredMark(isValidOption(issueForm.issue_type, ['clinic_use', 'unit_distribution', 'damaged'] as const), issueErrors.issue_type)"
                        :validate-status="issueErrors.issue_type ? 'error' : ''"
                        :help="issueErrors.issue_type"
                    >
                        <a-select v-model:value="issueForm.issue_type" :options="supplyIssueTypes" />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Keterangan / Tujuan (Opsional)">
                <a-input
                    v-model:value="issueForm.recipient_unit"
                    placeholder="Contoh: Ruang tindakan / Diminta karyawan"
                />
            </a-form-item>

            <a-form-item label="Catatan Tambahan (Opsional)">
                <a-textarea v-model:value="issueForm.notes" :rows="2" placeholder="Catatan singkat jika diperlukan..." />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">Daftar Barang Keluar</span>
                <a-button size="small" type="dashed" @click="addIssueLine">
                    <template #icon><PlusOutlined /></template>
                    Tambah Baris
                </a-button>
            </div>

            <a-alert
                v-if="issueErrors.stock || issueErrors.items"
                type="error"
                show-icon
                class="mb-3"
                :message="issueErrors.stock || issueErrors.items"
            />

            <div class="flex flex-col gap-3">
                <div
                    v-for="(line, index) in issueForm.items"
                    :key="index"
                    class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-form-item
                                label="Barang Klinik"
                                class="mb-2!"
                                :validate-status="issueErrors[`items.${index}.item_id`] ? 'error' : ''"
                                :help="issueErrors[`items.${index}.item_id`]"
                            >
                                <a-select
                                    :value="line.item_id"
                                    show-search
                                    option-filter-prop="label"
                                    placeholder="Pilih barang klinik..."
                                    :options="
                                        props.supplyItems.map((i) => ({
                                            label: `${i.name} (tersedia: ${formatQty(i.available_stock)} ${i.base_unit_code ?? ''})`,
                                            value: i.id,
                                        }))
                                    "
                                    @change="(val: number) => handleIssueItemChange(line, val)"
                                />
                            </a-form-item>

                            <a-row :gutter="10">
                                <a-col :span="10">
                                    <a-form-item
                                        label="Jumlah"
                                        class="mb-0!"
                                        :validate-status="issueErrors[`items.${index}.input_qty`] ? 'error' : ''"
                                        :help="issueErrors[`items.${index}.input_qty`]"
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
                                        :validate-status="issueErrors[`items.${index}.input_unit_id`] ? 'error' : ''"
                                        :help="issueErrors[`items.${index}.input_unit_id`]"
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
                                = {{ formatQty(getLineBaseQty(line)) }} {{ getItemMeta(line.item_id)?.base_unit_code }} keluar dari stok barang klinik
                            </div>
                        </div>

                        <ActionIconButton
                            v-if="issueForm.items.length > 1"
                            tone="danger"
                            title="Hapus Baris"
                            class="mt-7"
                            @click="removeIssueLine(index)"
                        >
                            <DeleteOutlined />
                        </ActionIconButton>
                    </div>
                </div>
            </div>
        </a-form>

        <template #footer>
            <div class="flex justify-end gap-2">
                <a-button @click="issueDrawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="submittingIssue" @click="submitIssueForm">
                    {{ editingIssue ? 'Simpan Perubahan' : 'Simpan & Kurangi Stok' }}
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer: Detail Barang Keluar -->
    <a-drawer v-model:open="issueDetailOpen" title="Detail Barang Keluar" :width="drawerWidth(500)">
        <template v-if="selectedIssue">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="No. Catatan">{{ selectedIssue.issue_number }}</a-descriptions-item>
                <a-descriptions-item label="Tanggal">{{ formatDate(selectedIssue.issue_date) }}</a-descriptions-item>
                <a-descriptions-item label="Keperluan">
                    <a-tag :color="issueTypeColor[selectedIssue.issue_type] ?? 'default'">
                        {{ selectedIssue.issue_type_label }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Tujuan / Keterangan">{{ selectedIssue.recipient_unit || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Petugas">{{ selectedIssue.created_by_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="issueStatusMeta[selectedIssue.status]?.color ?? 'default'">
                        {{ issueStatusMeta[selectedIssue.status]?.label ?? selectedIssue.status }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Catatan">{{ selectedIssue.notes || '-' }}</a-descriptions-item>
                <a-descriptions-item v-if="selectedIssue.reversal_reason" label="Alasan Pembatalan">
                    {{ selectedIssue.reversal_reason }}
                </a-descriptions-item>
            </a-descriptions>

            <div class="mb-2 text-sm font-semibold">Daftar Barang</div>
            <a-table
                :data-source="selectedIssue.items"
                :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                row-key="id"
                size="small"
                :scroll="{ x: 360 }"
                :columns="[
                    { title: 'Barang', dataIndex: 'item_name', key: 'item_name' },
                    { title: 'Jumlah', key: 'qty', width: 140 },
                ]"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'qty'">
                        <div>{{ formatQty(record.input_qty ?? record.base_qty) }} {{ record.input_unit_code || record.base_unit_code }}</div>
                        <div v-if="record.conversion_factor > 1" class="text-[11px] text-slate-400">
                            (= {{ formatQty(record.base_qty) }} {{ record.base_unit_code }})
                        </div>
                    </template>
                </template>
            </a-table>
        </template>

        <template v-if="selectedIssue" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <a-popconfirm
                    v-if="canDeleteIssue(selectedIssue)"
                    title="Hapus catatan ini? Stok yang sebelumnya berkurang akan otomatis dikembalikan."
                    ok-text="Ya, Hapus"
                    cancel-text="Batal"
                    ok-type="danger"
                    @confirm="deleteSelectedIssue"
                >
                    <a-button type="primary" danger :loading="deletingIssue">
                        <template #icon><DeleteOutlined /></template>
                        Hapus
                    </a-button>
                </a-popconfirm>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="issueDetailOpen = false">Tutup</a-button>
                    <a-button
                        v-if="canEditIssue(selectedIssue)"
                        type="primary"
                        @click="openEditIssueFromDetail"
                    >
                        <template #icon><EditOutlined /></template>
                        Edit
                    </a-button>
                </div>
            </div>
        </template>
    </a-drawer>

    <!-- Modal: Tambah / Edit Barang Klinik -->
    <a-modal
        v-model:open="itemModalOpen"
        :title="editingItem ? 'Ubah Data Barang Klinik' : 'Tambah Barang Klinik Baru'"
        :confirm-loading="savingItem"
        :width="modalWidth(520)"
        ok-text="Simpan"
        cancel-text="Batal"
        @ok="submitItem"
    >
        <a-form layout="vertical" class="mt-3">
            <a-alert
                v-if="itemGeneralErrors.length > 0"
                type="error"
                show-icon
                class="mb-3"
                :message="itemGeneralErrors[0]"
            />

            <a-form-item
                label="Nama Barang Klinik"
                :required="needsRequiredMark(isValidText(itemForm.name, { max: 200 }), itemErrors.name)"
                :validate-status="itemErrors.name ? 'error' : ''"
                :help="itemErrors.name"
            >
                <a-input v-model:value="itemForm.name" placeholder="Contoh: Salonpas, Freshcare, Tisu Wajah" />
            </a-form-item>

            <a-form-item
                v-if="props.categories.length > 1"
                label="Kategori"
                :required="needsRequiredMark(isPositiveId(itemForm.category_id), itemErrors.category_id)"
                :validate-status="itemErrors.category_id ? 'error' : ''"
                :help="itemErrors.category_id"
            >
                <a-select
                    v-model:value="itemForm.category_id"
                    :options="props.categories.map((c) => ({ label: c.name, value: c.id }))"
                />
            </a-form-item>

            <a-row :gutter="12">
                <a-col :xs="24" :sm="12">
                    <a-form-item
                        label="Satuan Dasar"
                        :required="needsRequiredMark(isPositiveId(itemForm.base_unit_id), itemErrors.base_unit_id)"
                        :validate-status="itemErrors.base_unit_id ? 'error' : ''"
                        :help="itemErrors.base_unit_id"
                    >
                        <a-select
                            v-model:value="itemForm.base_unit_id"
                            show-search
                            option-filter-prop="label"
                            :disabled="Boolean(editingItem?.has_history)"
                            :options="props.units.map((u) => ({ label: `${u.name} (${u.code})`, value: u.id }))"
                        />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="12">
                    <a-form-item
                        label="Stok Minimum"
                        :required="needsRequiredMark(isValidNumber(itemForm.min_stock, { min: 0 }), itemErrors.min_stock)"
                        :validate-status="itemErrors.min_stock ? 'error' : ''"
                        :help="itemErrors.min_stock"
                    >
                        <a-input-number v-model:value="itemForm.min_stock" :min="0" class="w-full" />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Keterangan (Opsional)">
                <a-textarea v-model:value="itemForm.description" :rows="2" placeholder="Catatan penggunaan atau spesifikasi singkat..." />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Konversi Satuan (Opsional)
                </span>
                <a-button size="small" type="dashed" @click="addConversionRow">
                    <template #icon><PlusOutlined /></template>
                    Tambah Satuan
                </a-button>
            </div>
            <p class="mb-2 text-xs text-slate-500">
                Contoh: <strong>1 PACK = 8 {{ selectedBaseUnitCode }}</strong>
            </p>

            <div
                v-for="(row, idx) in itemForm.unit_conversions"
                :key="idx"
                class="mb-2 flex flex-wrap items-center gap-2"
            >
                <span class="text-xs text-slate-500">1</span>
                <a-select
                    v-model:value="row.from_unit_id"
                    placeholder="Satuan besar"
                    class="min-w-[140px] flex-1"
                    :options="getAvailableConversionUnits(idx)"
                />
                <span class="text-xs text-slate-500">=</span>
                <a-input-number v-model:value="row.conversion_factor" :min="0.01" class="w-24" />
                <span class="text-xs text-slate-500">{{ selectedBaseUnitCode }}</span>
                <a-button type="text" danger @click="removeConversionRow(idx)">
                    <template #icon><DeleteOutlined /></template>
                </a-button>
            </div>
        </a-form>
    </a-modal>

    <!-- Drawer: Detail Barang Klinik -->
    <a-drawer v-model:open="itemDetailOpen" title="Detail Barang Klinik" :width="drawerWidth(480)">
        <template v-if="selectedItem">
            <a-descriptions :column="1" bordered size="small" class="mb-4">
                <a-descriptions-item label="Kode / SKU">{{ selectedItem.sku }}</a-descriptions-item>
                <a-descriptions-item label="Nama Barang">{{ selectedItem.name }}</a-descriptions-item>
                <a-descriptions-item label="Barang Masuk">
                    <span class="font-medium text-emerald-600 dark:text-emerald-400">
                        {{ formatQty(selectedItem.month_in) }} {{ selectedItem.base_unit_code }}
                    </span>
                </a-descriptions-item>
                <a-descriptions-item label="Barang Keluar">
                    <span class="font-medium text-rose-600 dark:text-rose-400">
                        {{ formatQty(selectedItem.month_out) }} {{ selectedItem.base_unit_code }}
                    </span>
                </a-descriptions-item>
                <a-descriptions-item label="Sisa Stok">
                    <span class="font-semibold">
                        {{ formatQty(selectedItem.total_stock) }} {{ selectedItem.base_unit_code }}
                    </span>
                </a-descriptions-item>
                <a-descriptions-item label="Stok Minimum">
                    {{ formatQty(selectedItem.min_stock) }} {{ selectedItem.base_unit_code }}
                </a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="stockStatusMeta[selectedItem.stock_status]?.color ?? 'default'">
                        {{ stockStatusMeta[selectedItem.stock_status]?.label ?? selectedItem.stock_status }}
                    </a-tag>
                </a-descriptions-item>
                <a-descriptions-item label="Keterangan">
                    {{ selectedItem.description || '-' }}
                </a-descriptions-item>
            </a-descriptions>

            <template v-if="selectedItem.unit_conversions && selectedItem.unit_conversions.length > 0">
                <div class="mb-2 text-sm font-semibold">Konversi Satuan</div>
                <a-list size="small" bordered :data-source="selectedItem.unit_conversions">
                    <template #renderItem="{ item: conv }">
                        <a-list-item>
                            1 <strong>{{ conv.from_unit_code }}</strong> =
                            <strong>{{ formatQty(conv.conversion_factor) }}</strong>
                            {{ selectedItem.base_unit_code }}
                        </a-list-item>
                    </template>
                </a-list>
            </template>

            <div class="mt-5 flex flex-wrap gap-2">
                <a-button v-if="canRecordIn" type="primary" @click="quickReceiptFromItemDetail">
                    <template #icon><ClinicNavIcon name="restock" size="sm" /></template>
                    Catat Masuk
                </a-button>
                <a-button
                    v-if="canRecordOut"
                    :disabled="selectedItem.total_stock <= 0"
                    @click="quickIssueFromItemDetail"
                >
                    <template #icon><ClinicNavIcon name="usage" size="sm" /></template>
                    Catat Keluar
                </a-button>
            </div>
        </template>

        <template v-if="selectedItem" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <template v-if="!selectedItem.has_history && can('items.deactivate')">
                    <a-popconfirm
                        title="Hapus barang klinik ini secara permanen?"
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
                    :loading="deletingItem"
                    @click="openForceDeleteItem(selectedItem)"
                >
                    <template #icon><DeleteOutlined /></template>
                    Hapus
                </a-button>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="itemDetailOpen = false">Tutup</a-button>
                    <a-button v-if="can('items.update')" type="primary" @click="openEditItemFromDetail">
                        <template #icon><EditOutlined /></template>
                        Edit
                    </a-button>
                </div>
            </div>
        </template>
    </a-drawer>

    <!-- Force Delete Modal -->
    <a-modal
        v-model:open="forceDeleteModalOpen"
        title="Hapus Barang beserta Riwayat?"
        ok-text="Ya, Hapus Permanen"
        cancel-text="Batal"
        :ok-button-props="{ danger: true, loading: deletingItem }"
        :width="modalWidth(460)"
        @ok="confirmForceDeleteItem"
    >
        <p v-if="forceDeleteTarget" class="mb-0 text-sm text-slate-600 dark:text-slate-300">
            Barang <strong>{{ forceDeleteTarget.name }}</strong> sudah memiliki riwayat transaksi. Menghapus permanen akan ikut menghapus seluruh Stok dan riwayat terkait. Lanjutkan?
        </p>
    </a-modal>
</template>
