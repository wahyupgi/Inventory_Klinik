<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import type { TableProps } from 'ant-design-vue';
import {
    HistoryOutlined,
    InboxOutlined,
    LockOutlined,
    ReloadOutlined,
    SearchOutlined,
    StopOutlined,
    UnlockOutlined,
    WarningOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { isValidText, needsRequiredMark } from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    BatchMonitoringSummary,
    BatchMonitorRecord,
    InventoryItemOption,
    PaginatedResponse,
    StorageLocationSummary,
} from '@/Types';

const props = defineProps<{
    batches: PaginatedResponse<BatchMonitorRecord>;
    summary: BatchMonitoringSummary;
    items: InventoryItemOption[];
    locations: StorageLocationSummary[];
    filters: {
        search: string;
        item_id: number | null;
        storage_location_id: number | null;
        status: string;
        only_with_stock: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isPhone, isMobile } = useBreakpoint();

const filterState = reactive({
    search: props.filters.search || '',
    item_id: props.filters.item_id ?? undefined,
    storage_location_id: props.filters.storage_location_id ?? undefined,
    status: props.filters.status || 'all',
    only_with_stock: props.filters.only_with_stock || '1',
});

const actionModalOpen = ref(false);
const actionType = ref<'quarantine' | 'release'>('quarantine');
const targetBatch = ref<BatchMonitorRecord | null>(null);
const actionReason = ref('');
const actionError = ref('');
const submitting = ref(false);

watch(actionReason, (next, prev) => {
    if (next !== prev && actionError.value) {
        actionError.value = '';
    }
});

const statusMeta: Record<string, { label: string; color: string }> = {
    active: { label: 'Aktif', color: 'success' },
    quarantined: { label: 'Karantina', color: 'warning' },
    expired: { label: 'Kedaluwarsa', color: 'red' },
    depleted: { label: 'Habis', color: 'default' },
};

const columns = computed(() => [
    { title: 'No. Batch / Tgl Terima', dataIndex: 'batch_number', key: 'batch_number', sorter: true, width: 175 },
    { title: 'Barang', key: 'item', width: 225 },
    { title: 'Lokasi & Supplier', key: 'location', width: 195 },
    { title: 'Kedaluwarsa', dataIndex: 'expiry_date', key: 'expiry_date', sorter: true, width: 165 },
    { title: 'Qty (Sisa / Terima)', dataIndex: 'qty_remaining', key: 'qty', sorter: true, width: 155 },
    { title: 'Status', key: 'status', width: 120 },
    { title: 'Aksi', key: 'actions', width: 185, fixed: isPhone.value ? undefined : ('right' as const) },
]);

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function applyFilters(extra: Record<string, unknown> = {}): void {
    router.get(
        route('inventory.batches.index'),
        {
            search: filterState.search || undefined,
            item_id: filterState.item_id || undefined,
            storage_location_id: filterState.storage_location_id || undefined,
            status: filterState.status,
            only_with_stock: filterState.only_with_stock,
            sort_by: props.filters.sort_by,
            sort_dir: props.filters.sort_dir,
            per_page: props.filters.per_page,
            ...extra,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function resetFilters(): void {
    filterState.search = '';
    filterState.item_id = undefined;
    filterState.storage_location_id = undefined;
    filterState.status = 'all';
    filterState.only_with_stock = '1';
    applyFilters({
        page: 1,
        search: undefined,
        item_id: undefined,
        storage_location_id: undefined,
        status: 'all',
        only_with_stock: '1',
    });
}

const handleTableChange: TableProps['onChange'] = (pagination, _filters, sorter) => {
    const sortObj = Array.isArray(sorter) ? sorter[0] : sorter;
    let sortBy = props.filters.sort_by;
    let sortDir = props.filters.sort_dir;

    if (sortObj && sortObj.field) {
        sortBy = String(sortObj.field);
        sortDir = sortObj.order === 'descend' ? 'desc' : 'asc';
    }

    applyFilters({
        page: pagination.current || 1,
        per_page: pagination.pageSize || props.filters.per_page,
        sort_by: sortBy,
        sort_dir: sortDir,
    });
};

function openActionModal(batch: BatchMonitorRecord, type: 'quarantine' | 'release'): void {
    targetBatch.value = batch;
    actionType.value = type;
    actionReason.value = '';
    actionError.value = '';
    actionModalOpen.value = true;
}

function submitAction(): void {
    if (!targetBatch.value) return;
    if (actionReason.value.trim().length < 3) {
        actionError.value = 'Alasan wajib diisi minimal 3 karakter.';
        return;
    }

    submitting.value = true;
    actionError.value = '';

    const routeName =
        actionType.value === 'quarantine' ? 'inventory.batches.quarantine' : 'inventory.batches.release';

    router.post(
        route(routeName, targetBatch.value.id),
        { reason: actionReason.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => {
                actionModalOpen.value = false;
            },
            onError: (errors) => {
                actionError.value = errors.reason || errors.batch || 'Gagal memproses perubahan status batch.';
            },
            onFinish: () => {
                submitting.value = false;
            },
        }
    );
}

function goToBatchMovements(record: BatchMonitorRecord): void {
    router.visit(
        route('inventory.movements.index', {
            item_id: record.item_id,
            batch_id: record.id,
        })
    );
}

function formatQty(value: number): string {
    return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
}

function formatDate(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY');
}

function expiryBadgeColor(days: number | null): string {
    if (days === null) return 'default';
    if (days < 0) return 'red';
    if (days <= 30) return 'volcano';
    if (days <= 60) return 'warning';
    return 'green';
}
</script>

<template>
    <Head title="Batch & Karantina" />

    <PageHeader
        title="Batch & Karantina"
        subtitle="Kelola status batch obat & BMHP, pindahkan batch bermasalah ke karantina agar otomatis diblokir dari FEFO."
    />

    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-5">
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                variant="hero"
                title="Batch Aktif"
                :value="props.summary.active_batches"
                suffix="batch"
                badge="Siap FEFO"
                description="Siap digunakan dalam alokasi FEFO"
                nav-icon="stocks"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Dalam Karantina"
                :value="props.summary.quarantined_batches"
                suffix="batch"
                :tone="props.summary.quarantined_batches > 0 ? 'warning' : 'success'"
                description="Diblokir sementara dari pengeluaran"
                :icon="WarningOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Kedaluwarsa"
                :value="props.summary.expired_batches"
                suffix="batch"
                :tone="props.summary.expired_batches > 0 ? 'danger' : 'success'"
                description="Batch bersisa melewati masa edar"
                :icon="StopOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Batch Habis"
                :value="props.summary.depleted_batches"
                suffix="batch"
                tone="default"
                description="Batch dengan sisa stok 0 unit"
                :icon="InboxOutlined"
            />
        </a-col>
    </a-row>

    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari no. batch, SKU, atau nama barang..."
                class="w-full sm:w-64"
                @press-enter="applyFilters({ page: 1 })"
            >
                <template #prefix><SearchOutlined class="text-slate-400" /></template>
            </a-input>

            <a-select
                v-model:value="filterState.item_id"
                allow-clear
                show-search
                option-filter-prop="label"
                placeholder="Semua Barang"
                class="w-full sm:w-52"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option
                    v-for="item in props.items"
                    :key="item.id"
                    :value="item.id"
                    :label="`${item.sku} ${item.name}`"
                >
                    {{ item.sku }} - {{ item.name }}
                </a-select-option>
            </a-select>

            <a-select
                v-model:value="filterState.storage_location_id"
                allow-clear
                placeholder="Semua Lokasi Rak"
                class="w-full sm:w-44"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option v-for="loc in props.locations" :key="loc.id" :value="loc.id">
                    {{ loc.code }} - {{ loc.name }}
                </a-select-option>
            </a-select>

            <a-select
                v-model:value="filterState.status"
                class="w-full sm:w-36"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option value="all">Semua Status</a-select-option>
                <a-select-option value="active">Aktif</a-select-option>
                <a-select-option value="quarantined">Karantina</a-select-option>
                <a-select-option value="expired">Kedaluwarsa</a-select-option>
                <a-select-option value="depleted">Habis</a-select-option>
            </a-select>

            <a-select
                v-model:value="filterState.only_with_stock"
                class="w-full sm:w-44"
                :disabled="filterState.status === 'depleted'"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option value="1">Ada Sisa Stok (&gt; 0)</a-select-option>
                <a-select-option value="0">Semua Termasuk Habis</a-select-option>
            </a-select>

            <a-button type="primary" ghost @click="applyFilters({ page: 1 })">Cari</a-button>
            <a-button @click="resetFilters">
                <template #icon><ReloadOutlined /></template>
                Reset
            </a-button>
        </div>

        <a-table
            :columns="columns"
            :data-source="props.batches.data"
            row-key="id"
            :size="isMobile ? 'small' : 'middle'"
            :scroll="{ x: 1220 }"
            :pagination="{
                current: props.batches.current_page,
                pageSize: props.batches.per_page,
                total: props.batches.total,
                showSizeChanger: false,
                showTotal: (total: number) => `Total ${total} batch`,
            }"
            @change="handleTableChange"
        >
            <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'batch_number'">
                    <div class="font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">
                        {{ record.batch_number }}
                    </div>
                    <div class="text-[11px] text-slate-500">
                        Terima: {{ formatDate(record.received_date) }}
                    </div>
                </template>

                <template v-else-if="column.key === 'item'">
                    <div class="font-medium text-slate-900 dark:text-slate-100">
                        {{ record.item_name || '-' }}
                    </div>
                    <div class="font-mono text-[11px] text-slate-500">
                        {{ record.item_sku || '-' }}
                    </div>
                </template>

                <template v-else-if="column.key === 'location'">
                    <div class="text-xs font-medium text-slate-800 dark:text-slate-200">
                        {{ record.storage_location_code ? `${record.storage_location_code} - ${record.storage_location_name}` : '-' }}
                    </div>
                    <div class="text-[11px] text-slate-500">
                        {{ record.supplier_name || 'Tanpa supplier' }}
                    </div>
                </template>

                <template v-else-if="column.key === 'expiry_date'">
                    <template v-if="record.expiry_date">
                        <div class="text-xs font-medium">{{ formatDate(record.expiry_date) }}</div>
                        <a-tag
                            v-if="record.days_until_expiry !== null"
                            :color="expiryBadgeColor(record.days_until_expiry)"
                            class="mt-1"
                        >
                            {{
                                record.days_until_expiry < 0
                                    ? `Lewat ${Math.abs(record.days_until_expiry)} hr`
                                    : `${record.days_until_expiry} hr lagi`
                            }}
                        </a-tag>
                    </template>
                    <span v-else class="text-xs text-slate-400">Tanpa ED</span>
                </template>

                <template v-else-if="column.key === 'qty'">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">
                        {{ formatQty(record.qty_remaining) }} {{ record.base_unit_code || '' }}
                    </div>
                    <div class="text-[11px] text-slate-500">
                        Dari {{ formatQty(record.qty_received) }} {{ record.base_unit_code || '' }}
                    </div>
                </template>

                <template v-else-if="column.key === 'status'">
                    <a-tag :color="statusMeta[record.effective_status]?.color || 'default'">
                        {{ record.effective_status_label }}
                    </a-tag>
                </template>

                <template v-else-if="column.key === 'actions'">
                    <div class="flex flex-wrap items-center gap-1">
                        <a-tooltip
                            v-if="can('batches.quarantine') && record.qty_remaining > 0 && record.effective_status !== 'quarantined'"
                            title="Karantina Batch"
                        >
                            <a-button
                                type="default"
                                size="small"
                                danger
                                @click="openActionModal(record, 'quarantine')"
                            >
                                <template #icon><LockOutlined /></template>
                                Karantina
                            </a-button>
                        </a-tooltip>
                        <a-tooltip
                            v-if="can('batches.quarantine') && record.effective_status === 'quarantined'"
                            title="Lepas Karantina"
                        >
                            <a-button
                                type="primary"
                                ghost
                                size="small"
                                @click="openActionModal(record, 'release')"
                            >
                                <template #icon><UnlockOutlined /></template>
                                Lepas
                            </a-button>
                        </a-tooltip>
                        <a-tooltip v-if="can('stock_movements.view')" title="Kartu Stok Batch">
                            <a-button type="text" size="small" @click="goToBatchMovements(record)">
                                <template #icon><HistoryOutlined /></template>
                            </a-button>
                        </a-tooltip>
                    </div>
                </template>
            </template>
        </a-table>
    </a-card>

    <a-modal
        v-model:open="actionModalOpen"
        :title="actionType === 'quarantine' ? 'Karantina Batch' : 'Lepas Karantina Batch'"
        :ok-text="actionType === 'quarantine' ? 'Karantina Sekarang' : 'Lepas Karantina'"
        cancel-text="Batal"
        :ok-button-props="{ danger: actionType === 'quarantine', loading: submitting }"
        @ok="submitAction"
    >
        <template v-if="targetBatch">
            <a-alert
                :type="actionType === 'quarantine' ? 'warning' : 'info'"
                show-icon
                class="mb-4"
                :message="
                    actionType === 'quarantine'
                        ? `Batch ${targetBatch.batch_number} (${targetBatch.item_name}) akan diblokir dari pengeluaran normal.`
                        : `Batch ${targetBatch.batch_number} (${targetBatch.item_name}) akan dilepas dari status karantina. Jika sudah melewati tanggal kedaluwarsa, status otomatis menjadi Kedaluwarsa.`
                "
            />
            <a-form layout="vertical">
                <a-form-item
                    label="Alasan"
                    :required="needsRequiredMark(isValidText(actionReason, { min: 3, max: 500 }), actionError)"
                    :validate-status="actionError ? 'error' : ''"
                    :help="actionError"
                >
                    <a-textarea
                        v-model:value="actionReason"
                        :rows="3"
                        :placeholder="
                            actionType === 'quarantine'
                                ? 'Contoh: Kemasan rusak, suhu penyimpanan terganggu, atau penarikan produsen...'
                                : 'Contoh: Hasil pemeriksaan ulang memenuhi standar mutu dan layak pakai...'
                        "
                    />
                </a-form-item>
            </a-form>
        </template>
    </a-modal>
</template>
