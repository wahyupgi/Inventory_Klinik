<script setup lang="ts">
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import {
    ArrowDownOutlined,
    ArrowUpOutlined,
    HistoryOutlined,
    InboxOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import type {
    InventoryItemOption,
    PaginatedResponse,
    StockMovementRecord,
    StockMovementSummary,
} from '@/Types';

const props = defineProps<{
    movements: PaginatedResponse<StockMovementRecord>;
    summary: StockMovementSummary;
    items: InventoryItemOption[];
    movementTypes: Array<{ value: string; label: string }>;
    selectedBatch: {
        id: number;
        batch_number: string;
        item_sku: string | null;
        item_name: string | null;
    } | null;
    filters: {
        search: string;
        item_id: number | null;
        batch_id: number | null;
        movement_type: string;
        date_from: string;
        date_to: string;
        per_page: number;
    };
}>();

const filterState = reactive({
    search: props.filters.search || '',
    item_id: props.filters.item_id ?? undefined,
    batch_id: props.filters.batch_id ?? undefined,
    movement_type: props.filters.movement_type || '',
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
});

const movementColorMap: Record<string, string> = {
    receipt: 'success',
    issue: 'red',
    opname_adj: 'purple',
    return_in: 'cyan',
    return_out: 'orange',
    reversal: 'warning',
};

const columns = [
    { title: 'Waktu Mutasi', key: 'moved_at', width: 155 },
    { title: 'Jenis Mutasi', key: 'movement_type', width: 160 },
    { title: 'No. Referensi', key: 'reference', width: 165 },
    { title: 'Barang & Batch', key: 'item', width: 235 },
    { title: 'Saldo Sebelum', key: 'qty_before', width: 125, align: 'right' as const },
    { title: 'Perubahan', key: 'qty_change', width: 130, align: 'right' as const },
    { title: 'Saldo Sesudah', key: 'qty_after', width: 125, align: 'right' as const },
    { title: 'Petugas & Catatan', key: 'notes', width: 220 },
];

watch(
    () => props.filters,
    (next) => {
        filterState.search = next.search || '';
        filterState.item_id = next.item_id ?? undefined;
        filterState.batch_id = next.batch_id ?? undefined;
        filterState.movement_type = next.movement_type || '';
        filterState.date_from = next.date_from || '';
        filterState.date_to = next.date_to || '';
    },
    { deep: true }
);

function applyFilters(extra: Record<string, unknown> = {}): void {
    router.get(
        route('inventory.movements.index'),
        {
            search: filterState.search || undefined,
            item_id: filterState.item_id || undefined,
            batch_id: filterState.batch_id || undefined,
            movement_type: filterState.movement_type || undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            per_page: props.filters.per_page,
            ...extra,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function clearBatchFilter(): void {
    filterState.batch_id = undefined;
    applyFilters({ page: 1, batch_id: undefined });
}

function resetFilters(): void {
    filterState.search = '';
    filterState.item_id = undefined;
    filterState.batch_id = undefined;
    filterState.movement_type = '';
    filterState.date_from = '';
    filterState.date_to = '';
    applyFilters({
        page: 1,
        search: undefined,
        item_id: undefined,
        batch_id: undefined,
        movement_type: undefined,
        date_from: undefined,
        date_to: undefined,
    });
}

function handlePageChange(pagination: { current?: number; pageSize?: number }): void {
    applyFilters({
        page: pagination.current || 1,
        per_page: pagination.pageSize || props.filters.per_page,
    });
}

function formatQty(value: number): string {
    return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
}

function formatDateTime(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY HH:mm');
}
</script>

<template>
    <Head title="Kartu Stok & Mutasi" />

    <PageHeader
        title="Kartu Stok & Mutasi"
        subtitle="Buku besar (ledger) mutasi stok append-only yang merekam setiap pergerakan masuk, keluar, penyesuaian, dan reversal."
    />

    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-5">
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                variant="hero"
                title="Total Mutasi"
                :value="props.summary.total_movements"
                suffix="catatan"
                badge="Sesuai filter"
                description="Jumlah pergerakan stok tercatat"
                :icon="HistoryOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Total Masuk"
                :value="props.summary.total_in"
                suffix="unit"
                tone="success"
                description="Akumulasi mutasi penambahan stok"
                :icon="ArrowDownOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Total Keluar"
                :value="props.summary.total_out"
                suffix="unit"
                tone="default"
                description="Akumulasi mutasi pengurangan stok"
                :icon="ArrowUpOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Perubahan Bersih"
                :value="props.summary.net_change"
                suffix="unit"
                :tone="props.summary.net_change < 0 ? 'warning' : 'primary'"
                description="Selisih stok masuk dikurangi keluar"
                :icon="InboxOutlined"
            />
        </a-col>
    </a-row>

    <a-alert
        v-if="props.selectedBatch"
        type="info"
        show-icon
        class="mb-4"
        :message="`Menampilkan mutasi khusus batch ${props.selectedBatch.batch_number} (${props.selectedBatch.item_sku} - ${props.selectedBatch.item_name}).`"
    >
        <template #action>
            <a-button size="small" @click="clearBatchFilter">
                Tampilkan Semua Batch
            </a-button>
        </template>
    </a-alert>

    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari no. referensi, barang, batch, catatan..."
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
                @change="applyFilters({ page: 1, batch_id: undefined })"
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
                v-model:value="filterState.movement_type"
                placeholder="Semua Jenis"
                class="w-full sm:w-44"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option value="">Semua Jenis</a-select-option>
                <a-select-option v-for="t in props.movementTypes" :key="t.value" :value="t.value">
                    {{ t.label }}
                </a-select-option>
            </a-select>

            <a-date-picker
                v-model:value="filterState.date_from"
                value-format="YYYY-MM-DD"
                placeholder="Dari tanggal"
                class="w-full sm:w-36"
                @change="applyFilters({ page: 1 })"
            />

            <a-date-picker
                v-model:value="filterState.date_to"
                value-format="YYYY-MM-DD"
                placeholder="Sampai tanggal"
                class="w-full sm:w-36"
                @change="applyFilters({ page: 1 })"
            />

            <a-button type="primary" ghost @click="applyFilters({ page: 1 })">Cari</a-button>
            <a-button @click="resetFilters">
                <template #icon><ReloadOutlined /></template>
                Reset
            </a-button>
        </div>

        <a-table
            :columns="columns"
            :data-source="props.movements.data"
            row-key="id"
            :scroll="{ x: 1315 }"
            :pagination="{
                current: props.movements.current_page,
                pageSize: props.movements.per_page,
                total: props.movements.total,
                showSizeChanger: false,
                showTotal: (total: number) => `Total ${total} mutasi`,
            }"
            @change="handlePageChange"
        >
            <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'moved_at'">
                    <span class="text-xs text-slate-600 dark:text-slate-300">
                        {{ formatDateTime(record.moved_at) }}
                    </span>
                </template>

                <template v-else-if="column.key === 'movement_type'">
                    <a-tag :color="movementColorMap[record.movement_type] || 'default'">
                        {{ record.movement_type_label }}
                    </a-tag>
                </template>

                <template v-else-if="column.key === 'reference'">
                    <div class="font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">
                        {{ record.reference_number }}
                    </div>
                    <div class="text-[11px] text-slate-500 uppercase">
                        {{ record.reference_type.replace('_', ' ') }}
                    </div>
                </template>

                <template v-else-if="column.key === 'item'">
                    <div class="font-medium text-slate-900 dark:text-slate-100">
                        {{ record.item_name || '-' }}
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500">
                        <span class="font-mono">{{ record.item_sku || '-' }}</span>
                        <span v-if="record.batch_number">• Batch {{ record.batch_number }}</span>
                    </div>
                </template>

                <template v-else-if="column.key === 'qty_before'">
                    <span class="font-mono text-xs text-slate-600 dark:text-slate-300">
                        {{ formatQty(record.qty_before) }}
                    </span>
                </template>

                <template v-else-if="column.key === 'qty_change'">
                    <span
                        class="font-mono text-xs font-semibold"
                        :class="
                            record.qty_change > 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-rose-600 dark:text-rose-400'
                        "
                    >
                        {{ record.qty_change > 0 ? `+${formatQty(record.qty_change)}` : formatQty(record.qty_change) }}
                        {{ record.base_unit_code || '' }}
                    </span>
                </template>

                <template v-else-if="column.key === 'qty_after'">
                    <span class="font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">
                        {{ formatQty(record.qty_after) }}
                    </span>
                </template>

                <template v-else-if="column.key === 'notes'">
                    <div class="text-xs font-medium text-slate-800 dark:text-slate-200">
                        {{ record.creator_name }}
                    </div>
                    <div class="text-[11px] text-slate-500">
                        {{ record.notes || '-' }}
                    </div>
                </template>
            </template>
        </a-table>
    </a-card>
</template>
