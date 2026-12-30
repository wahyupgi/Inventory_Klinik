<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import {
    ClockCircleOutlined,
    ExclamationCircleOutlined,
    LockOutlined,
    ReloadOutlined,
    SearchOutlined,
    StopOutlined,
    WarningOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { isValidText, needsRequiredMark } from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    ExpiryMonitoringSummary,
    ExpiryMonitorRecord,
    ExpiryThresholds,
    PaginatedResponse,
    StorageLocationSummary,
} from '@/Types';

const props = defineProps<{
    batches: PaginatedResponse<ExpiryMonitorRecord>;
    summary: ExpiryMonitoringSummary;
    thresholds: ExpiryThresholds;
    locations: StorageLocationSummary[];
    filters: {
        search: string;
        bucket: string;
        status: string;
        storage_location_id: number | null;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isPhone, isMobile } = useBreakpoint();

const filterState = reactive({
    search: props.filters.search || '',
    bucket: props.filters.bucket || 'all_alerts',
    status: props.filters.status || 'all',
    storage_location_id: props.filters.storage_location_id ?? undefined,
});

const quarantineModalOpen = ref(false);
const targetBatch = ref<ExpiryMonitorRecord | null>(null);
const quarantineReason = ref('');
const quarantineError = ref('');
const submitting = ref(false);

watch(quarantineReason, (next, prev) => {
    if (next !== prev && quarantineError.value) {
        quarantineError.value = '';
    }
});

const alertMeta: Record<string, { label: string; color: string }> = {
    expired: { label: 'Kedaluwarsa', color: 'red' },
    critical: { label: 'Kritis', color: 'volcano' },
    warning: { label: 'Peringatan', color: 'warning' },
    notice: { label: 'Pemantauan Awal', color: 'blue' },
    safe: { label: 'Aman', color: 'success' },
};

const statusMeta: Record<string, { label: string; color: string }> = {
    active: { label: 'Aktif', color: 'success' },
    quarantined: { label: 'Karantina', color: 'warning' },
    expired: { label: 'Kedaluwarsa', color: 'red' },
    depleted: { label: 'Habis', color: 'default' },
};

const columns = computed(() => [
    { title: 'Tingkat Peringatan', key: 'alert', width: 175 },
    { title: 'Tanggal Expired', key: 'expiry_date', width: 140 },
    { title: 'Barang', key: 'item', width: 230 },
    { title: 'No. Batch & Lokasi', key: 'batch', width: 185 },
    { title: 'Sisa Stok & Nilai Berisiko', key: 'stock', width: 180 },
    { title: 'Status Batch', key: 'status', width: 120 },
    { title: 'Aksi', key: 'actions', width: 165, fixed: isPhone.value ? undefined : ('right' as const) },
]);

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function applyFilters(extra: Record<string, unknown> = {}): void {
    router.get(
        route('inventory.expiry.index'),
        {
            search: filterState.search || undefined,
            bucket: filterState.bucket,
            status: filterState.status,
            storage_location_id: filterState.storage_location_id || undefined,
            per_page: props.filters.per_page,
            ...extra,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function selectBucket(bucket: string): void {
    filterState.bucket = bucket;
    applyFilters({ page: 1, bucket });
}

function resetFilters(): void {
    filterState.search = '';
    filterState.bucket = 'all_alerts';
    filterState.status = 'all';
    filterState.storage_location_id = undefined;
    applyFilters({
        page: 1,
        search: undefined,
        bucket: 'all_alerts',
        status: 'all',
        storage_location_id: undefined,
    });
}

function handlePageChange(pagination: { current?: number; pageSize?: number }): void {
    applyFilters({
        page: pagination.current || 1,
        per_page: pagination.pageSize || props.filters.per_page,
    });
}

function openQuarantineModal(batch: ExpiryMonitorRecord): void {
    targetBatch.value = batch;
    quarantineReason.value = '';
    quarantineError.value = '';
    quarantineModalOpen.value = true;
}

function submitQuarantine(): void {
    if (!targetBatch.value) return;
    if (quarantineReason.value.trim().length < 3) {
        quarantineError.value = 'Alasan wajib diisi minimal 3 karakter.';
        return;
    }

    submitting.value = true;
    quarantineError.value = '';

    router.post(
        route('inventory.batches.quarantine', targetBatch.value.id),
        { reason: quarantineReason.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => {
                quarantineModalOpen.value = false;
            },
            onError: (errors) => {
                quarantineError.value = errors.reason || errors.batch || 'Gagal mengkarantina batch.';
            },
            onFinish: () => {
                submitting.value = false;
            },
        }
    );
}

function goToGoodsIssues(): void {
    router.visit(route('transactions.goods-issues.index'));
}

function formatQty(value: number): string {
    return Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
}

function formatCurrency(value: number | null): string {
    if (value === null || value === undefined || value <= 0) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

function formatDate(value: string | null): string {
    if (!value) return '-';
    return dayjs(value).format('DD MMM YYYY');
}
</script>

<template>
    <Head title="Peringatan Kedaluwarsa" />

    <PageHeader
        title="Peringatan Kedaluwarsa (FEFO)"
        :subtitle="`Ambang aktif: Kritis ≤ ${props.thresholds.critical_days} hr • Peringatan ≤ ${props.thresholds.warning_days} hr • Awal ≤ ${props.thresholds.notice_days} hr.`"
    />

    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-5">
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Sudah Kedaluwarsa"
                :value="props.summary.expired"
                suffix="batch"
                :tone="props.summary.expired > 0 ? 'danger' : 'success'"
                description="Diblokir otomatis dari pengeluaran"
                :icon="StopOutlined"
                clickable
                :active="filterState.bucket === 'expired'"
                @click="selectBucket('expired')"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Prioritas Kritis"
                :value="props.summary.critical"
                suffix="batch"
                :tone="props.summary.critical > 0 ? 'danger' : 'success'"
                :description="`≤ ${props.thresholds.critical_days} hari · prioritas utama tindakan`"
                :icon="ExclamationCircleOutlined"
                clickable
                :active="filterState.bucket === 'critical'"
                @click="selectBucket('critical')"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Mendekati Batas"
                :value="props.summary.warning"
                suffix="batch"
                :tone="props.summary.warning > 0 ? 'warning' : 'success'"
                :description="`≤ ${props.thresholds.warning_days} hari · segera gunakan sesuai FEFO`"
                :icon="WarningOutlined"
                clickable
                :active="filterState.bucket === 'warning'"
                @click="selectBucket('warning')"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <StatCard
                title="Pemantauan Awal"
                :value="props.summary.notice"
                suffix="batch"
                tone="primary"
                :description="`≤ ${props.thresholds.notice_days} hari · pemantauan dini mendekati ED`"
                :icon="ClockCircleOutlined"
                clickable
                :active="filterState.bucket === 'notice'"
                @click="selectBucket('notice')"
            />
        </a-col>
    </a-row>

    <a-alert
        v-if="props.summary.total_value_at_risk > 0"
        type="warning"
        show-icon
        class="mb-4"
        :message="`Total estimasi nilai stok dalam rentang peringatan / kedaluwarsa: ${formatCurrency(props.summary.total_value_at_risk)}`"
    />

    <a-card :bordered="false" class="shadow-xs">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a-input
                v-model:value="filterState.search"
                allow-clear
                placeholder="Cari SKU, nama barang, atau no. batch..."
                class="w-full sm:w-64"
                @press-enter="applyFilters({ page: 1 })"
            >
                <template #prefix><SearchOutlined class="text-slate-400" /></template>
            </a-input>

            <a-select
                v-model:value="filterState.bucket"
                class="w-full sm:w-52"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option value="all_alerts">Semua Peringatan</a-select-option>
                <a-select-option value="expired">Sudah Kedaluwarsa</a-select-option>
                <a-select-option value="critical">Kritis (≤ {{ props.thresholds.critical_days }} hr)</a-select-option>
                <a-select-option value="warning">Peringatan (≤ {{ props.thresholds.warning_days }} hr)</a-select-option>
                <a-select-option value="notice">Pemantauan Awal (≤ {{ props.thresholds.notice_days }} hr)</a-select-option>
                <a-select-option value="safe">Aman (&gt; {{ props.thresholds.notice_days }} hr)</a-select-option>
                <a-select-option value="all">Semua Batch Ber-ED</a-select-option>
            </a-select>

            <a-select
                v-model:value="filterState.status"
                class="w-full sm:w-40"
                @change="applyFilters({ page: 1 })"
            >
                <a-select-option value="all">Semua Status</a-select-option>
                <a-select-option value="active">Aktif</a-select-option>
                <a-select-option value="quarantined">Karantina</a-select-option>
                <a-select-option value="expired">Kedaluwarsa</a-select-option>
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
            :scroll="{ x: 1190 }"
            :pagination="{
                current: props.batches.current_page,
                pageSize: props.batches.per_page,
                total: props.batches.total,
                showSizeChanger: false,
                showTotal: (total: number) => `Total ${total} batch`,
            }"
            @change="handlePageChange"
        >
            <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'alert'">
                    <a-tag :color="alertMeta[record.alert_level]?.color || 'default'">
                        {{ alertMeta[record.alert_level]?.label || record.alert_level }}
                    </a-tag>
                    <div class="mt-1 text-[11px] font-medium text-slate-500">
                        {{
                            record.days_until_expiry < 0
                                ? `Lewat ${Math.abs(record.days_until_expiry)} hari`
                                : record.days_until_expiry === 0
                                    ? 'Kedaluwarsa hari ini'
                                    : `${record.days_until_expiry} hari lagi`
                        }}
                    </div>
                </template>

                <template v-else-if="column.key === 'expiry_date'">
                    <span class="font-medium text-slate-900 dark:text-slate-100">
                        {{ formatDate(record.expiry_date) }}
                    </span>
                </template>

                <template v-else-if="column.key === 'item'">
                    <div class="font-medium text-slate-900 dark:text-slate-100">
                        {{ record.item_name || '-' }}
                    </div>
                    <div class="font-mono text-[11px] text-slate-500">
                        {{ record.item_sku || '-' }}
                    </div>
                </template>

                <template v-else-if="column.key === 'batch'">
                    <div class="font-mono text-xs font-semibold text-slate-900 dark:text-slate-100">
                        {{ record.batch_number }}
                    </div>
                    <div class="text-[11px] text-slate-500">
                        {{ record.storage_location_code || 'Tanpa rak' }}
                    </div>
                </template>

                <template v-else-if="column.key === 'stock'">
                    <div class="font-semibold text-slate-900 dark:text-slate-100">
                        {{ formatQty(record.qty_remaining) }} {{ record.base_unit_code || '' }}
                    </div>
                    <div v-if="record.value_at_risk" class="text-[11px] text-slate-500">
                        {{ formatCurrency(record.value_at_risk) }}
                    </div>
                </template>

                <template v-else-if="column.key === 'status'">
                    <a-tag :color="statusMeta[record.status]?.color || 'default'">
                        {{ record.status_label }}
                    </a-tag>
                </template>

                <template v-else-if="column.key === 'actions'">
                    <div class="flex flex-wrap items-center gap-1">
                        <a-button
                            v-if="can('batches.quarantine') && record.status === 'active'"
                            size="small"
                            danger
                            @click="openQuarantineModal(record)"
                        >
                            <template #icon><LockOutlined /></template>
                            Karantina
                        </a-button>
                        <a-button
                            v-if="can('goods_issues.dispose_expired') && record.alert_level === 'expired'"
                            type="link"
                            size="small"
                            @click="goToGoodsIssues"
                        >
                            Musnahkan
                        </a-button>
                    </div>
                </template>
            </template>
        </a-table>
    </a-card>

    <a-modal
        v-model:open="quarantineModalOpen"
        title="Karantina Batch"
        ok-text="Karantina Sekarang"
        cancel-text="Batal"
        :ok-button-props="{ danger: true, loading: submitting }"
        @ok="submitQuarantine"
    >
        <template v-if="targetBatch">
            <a-alert
                type="warning"
                show-icon
                class="mb-4"
                :message="`Batch ${targetBatch.batch_number} (${targetBatch.item_name}) akan dipindahkan ke status karantina.`"
            />
            <a-form layout="vertical">
                <a-form-item
                    label="Alasan Karantina"
                    :required="needsRequiredMark(isValidText(quarantineReason, { min: 3, max: 500 }), quarantineError)"
                    :validate-status="quarantineError ? 'error' : ''"
                    :help="quarantineError"
                >
                    <a-textarea
                        v-model:value="quarantineReason"
                        :rows="3"
                        placeholder="Contoh: Mendekati kedaluwarsa dan dipisahkan untuk pemeriksaan atau pemusnahan."
                    />
                </a-form-item>
            </a-form>
        </template>
    </a-modal>
</template>
