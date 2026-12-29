<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs, { type Dayjs } from 'dayjs';
import type { ChartData, ChartOptions } from 'chart.js';
import {
    AlertOutlined,
    ClockCircleOutlined,
    HeartOutlined,
    RightOutlined,
    SafetyCertificateOutlined,
    SyncOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ChartCanvas from '@/Components/ChartCanvas.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { usePermissions } from '@/Composables/usePermissions';
import { useTheme } from '@/Composables/useTheme';
import type {
    DashboardCharts,
    DashboardFirstAidKitSummary,
    DashboardMetrics,
    DashboardRecentVisit,
    LowStockSuggestion,
} from '@/Types';

const props = defineProps<{
    metrics: DashboardMetrics;
    charts: DashboardCharts;
    range: string;
    year: number;
    month: number;
    kpiPeriod: string;
    isCurrentPeriod: boolean;
    periodLabel: string;
    lastUpdatedAt: string;
    recentVisits: DashboardRecentVisit[];
    lowStockItems: LowStockSuggestion[];
    lowStockClinicSupplies: LowStockSuggestion[];
    firstAidKits: DashboardFirstAidKitSummary[];
    warningDays: number;
}>();

const { isDark } = useTheme();
const { isPhone } = useBreakpoint();
const { can } = usePermissions();

/* ---------- Permissions ---------- */
const canViewVisits = computed(() => can('patient_visits.view'));
const canViewStocks = computed(() => can('stocks.view'));
const canCreateReceipt = computed(() => can('goods_receipts.create'));
const canViewClinicSupplies = computed(
    () => can('stocks.view') || can('goods_receipts.view') || can('goods_issues.view')
);
const canViewP3k = computed(() => can('first_aid_kits.view'));

/* ---------- Controls & Polling ---------- */
const selectedRange = ref<string>(props.range || 'month');
const activityView = ref<'visits' | 'stock'>('visits');
const usageView = ref<'medicines' | 'departments'>('medicines');
const isRefreshing = ref<boolean>(false);
const isUpdatingPeriod = ref<boolean>(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

function resolveDefaultActionTab(): string {
    if ((props.metrics.low_stock_items ?? 0) > 0) return 'stocks';
    if ((props.metrics.clinic_supply_low_stock_items ?? 0) > 0) return 'supplies';
    if ((props.metrics.p3k_needs_attention ?? 0) > 0) return 'p3k';
    return 'stocks';
}

const activeActionTab = ref<string>(resolveDefaultActionTab());

watch(
    () => props.range,
    (nextRange) => {
        selectedRange.value = String(nextRange || 'month');
    }
);

const periodPickerValue = computed<Dayjs>(() => {
    const raw = props.kpiPeriod || `${props.year}-${String(props.month).padStart(2, '0')}`;
    const parsed = dayjs(`${raw}-01`, 'YYYY-MM-DD');
    return parsed.isValid() ? parsed : dayjs();
});

const lastUpdatedLabel = computed(() => {
    const parsed = dayjs(props.lastUpdatedAt);
    return parsed.isValid() ? `Diperbarui ${parsed.format('HH:mm')}` : 'Segarkan data';
});

function isDisabledPeriod(current: Dayjs): boolean {
    const year = current.year();
    return year < 2020 || year > dayjs().year() + 1;
}

function handlePeriodChange(value: Dayjs | string | null): void {
    if (!value) return;
    const parsed = dayjs.isDayjs(value) ? value : dayjs(value);
    if (!parsed.isValid()) return;

    const nextYear = parsed.year();
    const nextMonth = selectedRange.value === 'year' ? props.month : parsed.month() + 1;
    const nextPeriod = `${nextYear}-${String(nextMonth).padStart(2, '0')}`;

    if (nextPeriod === props.kpiPeriod) return;

    isUpdatingPeriod.value = true;
    router.patch(
        route('profile.preferences'),
        { kpi_period: nextPeriod },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isUpdatingPeriod.value = false;
            },
        }
    );
}

function refreshLive(): void {
    if (isRefreshing.value) return;
    isRefreshing.value = true;
    router.reload({
        only: [
            'metrics',
            'charts',
            'lowStockItems',
            'lowStockClinicSupplies',
            'firstAidKits',
            'recentVisits',
            'range',
            'year',
            'month',
            'kpiPeriod',
            'isCurrentPeriod',
            'periodLabel',
            'lastUpdatedAt',
        ],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function handleRangeChange(nextRange: string | number): void {
    const target = String(nextRange);
    selectedRange.value = target;
    isRefreshing.value = true;

    router.get(
        route('dashboard'),
        { range: target },
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onFinish: () => {
                isRefreshing.value = false;
            },
        }
    );
}

function startPolling(): void {
    stopPolling();
    pollTimer = setInterval(() => {
        if (document.hidden) return;
        refreshLive();
    }, 60000);
}

function stopPolling(): void {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function handleVisibilityChange(): void {
    if (!document.hidden) {
        refreshLive();
    }
}

onMounted(() => {
    startPolling();
    document.addEventListener('visibilitychange', handleVisibilityChange);
});

onUnmounted(() => {
    stopPolling();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

/* ---------- KPI Computed Descriptions ---------- */
const rangeLabel = computed(() => props.periodLabel || dayjs().format('MMMM YYYY'));
const clinicSupplyLowCount = computed(() => props.metrics.clinic_supply_low_stock_items ?? 0);
const clinicSupplyTotalCount = computed(() => props.metrics.clinic_supply_total_items ?? 0);
const expiryTotalCount = computed(
    () => props.metrics.expired_batches + props.metrics.near_expiry_batches
);

const visitsKpiDescription = computed(() => {
    if (props.isCurrentPeriod) {
        return `${props.metrics.visits_with_medicine_in_period} diberi obat • Hari ini: ${props.metrics.visits_today}`;
    }
    const withoutMed = Math.max(
        0,
        props.metrics.visits_in_period - props.metrics.visits_with_medicine_in_period
    );
    return `${props.metrics.visits_with_medicine_in_period} diberi obat • ${withoutMed} tanpa obat`;
});

const stockKpiDescription = computed(() => {
    if (clinicSupplyLowCount.value > 0) {
        return `Obat & alkes menipis • +${clinicSupplyLowCount.value} barang klinik`;
    }
    return 'Obat & alkes di bawah stok minimum';
});

/* ---------- Shared Chart Styling ---------- */
const textColor = computed(() => (isDark.value ? '#cbd5e1' : '#475569'));
const gridColor = computed(() =>
    isDark.value ? 'rgba(148, 163, 184, 0.14)' : 'rgba(148, 163, 184, 0.22)'
);
const tooltipBg = computed(() => (isDark.value ? '#0f172a' : '#1e293b'));

const hasVisitTrendData = computed(() => props.charts.visitTrend.total.some((v) => v > 0));
const hasStockFlowData = computed(
    () =>
        props.charts.stockFlow.stock_in.some((v) => v > 0) ||
        props.charts.stockFlow.stock_out.some((v) => v > 0)
);

/* ---------- Chart 1: Tren Kunjungan ---------- */
const visitTrendData = computed<ChartData>(() => ({
    labels: props.charts.visitTrend.labels,
    datasets: [
        {
            label: 'Total Kunjungan',
            data: props.charts.visitTrend.total,
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37, 99, 235, 0.14)',
            borderWidth: 2.5,
            fill: true,
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: '#2563eb',
        },
        {
            label: 'Diberi Obat',
            data: props.charts.visitTrend.with_medicine,
            borderColor: '#10b981',
            backgroundColor: 'rgba(16, 185, 129, 0.10)',
            borderWidth: 2,
            borderDash: [4, 3],
            fill: true,
            tension: 0.35,
            pointRadius: 2.5,
            pointHoverRadius: 5,
            pointBackgroundColor: '#10b981',
        },
    ],
}));

const visitTrendOptions = computed<ChartOptions>(() => ({
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: {
            position: 'bottom',
            labels: { color: textColor.value, usePointStyle: true, boxWidth: 8, font: { size: 11 } },
        },
        tooltip: {
            backgroundColor: tooltipBg.value,
            padding: 10,
            cornerRadius: 8,
        },
    },
    scales: {
        x: {
            grid: { display: false },
            ticks: {
                color: textColor.value,
                font: { size: 10 },
                maxRotation: 0,
                autoSkip: isPhone.value || selectedRange.value !== 'year',
            },
        },
        y: {
            beginAtZero: true,
            grid: { color: gridColor.value },
            ticks: { color: textColor.value, font: { size: 10 }, precision: 0 },
        },
    },
}));

/* ---------- Chart 2: Arus Obat Masuk vs Keluar ---------- */
const stockFlowData = computed<ChartData>(() => ({
    labels: props.charts.stockFlow.labels,
    datasets: [
        {
            label: 'Stok Masuk',
            data: props.charts.stockFlow.stock_in,
            backgroundColor: '#10b981',
            borderRadius: 6,
            maxBarThickness: 18,
        },
        {
            label: 'Obat Keluar',
            data: props.charts.stockFlow.stock_out,
            backgroundColor: '#f43f5e',
            borderRadius: 6,
            maxBarThickness: 18,
        },
    ],
}));

const stockFlowOptions = computed<ChartOptions>(() => ({
    interaction: { mode: 'index', intersect: false },
    plugins: {
        legend: {
            position: 'bottom',
            labels: { color: textColor.value, usePointStyle: true, boxWidth: 8, font: { size: 11 } },
        },
        tooltip: {
            backgroundColor: tooltipBg.value,
            padding: 10,
            cornerRadius: 8,
        },
    },
    scales: {
        x: {
            grid: { display: false },
            ticks: {
                color: textColor.value,
                font: { size: 10 },
                maxRotation: 0,
                autoSkip: isPhone.value || selectedRange.value !== 'year',
            },
        },
        y: {
            beginAtZero: true,
            grid: { color: gridColor.value },
            ticks: { color: textColor.value, font: { size: 10 } },
        },
    },
}));

/* ---------- Ranked Usage Summary Rows ---------- */
const medicineBarColors = ['#2563eb', '#3b82f6', '#0ea5e9', '#14b8a6', '#6366f1'];
const departmentBarColors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#f43f5e', '#64748b'];

const topMedicineRows = computed(() => {
    const items = props.charts.topMedicines;
    const maxQty = Math.max(...items.map((item) => item.qty), 0);
    return items.map((item, idx) => ({
        ...item,
        percent: maxQty > 0 ? Math.max(6, Math.round((item.qty / maxQty) * 100)) : 0,
        color: medicineBarColors[idx % medicineBarColors.length],
    }));
});

const departmentRows = computed(() => {
    const { labels, counts } = props.charts.visitsByDepartment;
    const total = counts.reduce((sum, c) => sum + c, 0);
    return labels.map((label, idx) => {
        const count = counts[idx] ?? 0;
        const percent = total > 0 ? Math.round((count / total) * 100) : 0;
        return {
            label,
            count,
            percent,
            barWidth: total > 0 ? Math.max(6, percent) : 0,
            color: departmentBarColors[idx % departmentBarColors.length],
        };
    });
});

/* ---------- Helpers ---------- */
function formatQty(value: number | null | undefined): string {
    if (value === null || value === undefined) return '0';
    return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatDate(value: string | null): string {
    if (!value) return 'Belum pernah dicek';
    return dayjs(value).format('DD MMM YYYY');
}

function kitStatusMeta(kit: DashboardFirstAidKitSummary): { label: string; color: string } {
    if (kit.last_condition === 'damaged') {
        return { label: 'Kotak Rusak', color: 'error' };
    }
    if (kit.needs_refill || kit.shortage_count > 0) {
        return {
            label: kit.shortage_count > 0 ? `Kurang ${kit.shortage_count} item` : 'Perlu Isi Ulang',
            color: 'warning',
        };
    }
    if (kit.is_overdue) {
        return { label: 'Waktunya Cek', color: 'orange' };
    }
    return { label: 'Lengkap', color: 'success' };
}

const topMedicineColumns = [
    { title: 'Nama Obat', key: 'name' },
    { title: 'Dipakai', key: 'qty', width: 110, align: 'right' as const },
];

const departmentColumns = [
    { title: 'Bagian / Departemen', key: 'label' },
    { title: 'Kunjungan', key: 'count', width: 115, align: 'right' as const },
];

const recentVisitColumns = [
    { title: 'No', key: 'no', width: 48, align: 'center' as const },
    { title: 'Karyawan', key: 'employee', width: 170 },
    { title: 'Keluhan & Obat', key: 'complaint' },
    { title: 'Tanggal', key: 'visit_date', width: 105 },
];

const lowStockTableColumns = [
    { title: 'Nama Barang', key: 'name' },
    { title: 'Sisa / Min', key: 'stock', width: 135 },
    { title: 'Status', key: 'status', width: 95, align: 'center' as const },
];

const p3kTableColumns = [
    { title: 'Kotak P3K', key: 'name' },
    { title: 'Cek Terakhir', key: 'last_checked_at', width: 120 },
    { title: 'Status', key: 'status', width: 125, align: 'center' as const },
];

function recentVisitCustomRow(record: DashboardRecentVisit) {
    return {
        class: canViewVisits.value ? 'cursor-pointer' : '',
        onClick: () => goIf(canViewVisits.value, 'patient-visits.index', { search: record.visit_number }),
    };
}

function p3kCustomRow(record: DashboardFirstAidKitSummary) {
    return {
        class: canViewP3k.value ? 'cursor-pointer' : '',
        onClick: () => goIf(canViewP3k.value, 'first-aid-kits.index', { search: record.code }),
    };
}

function go(routeName: string, params: Record<string, string> = {}): void {
    router.visit(route(routeName, params));
}

function goIf(allowed: boolean, routeName: string, params: Record<string, string> = {}): void {
    if (!allowed) return;
    go(routeName, params);
}
</script>

<template>
    <Head title="Dashboard" />

    <PageHeader
        title="Dashboard Klinik"
        subtitle="Ringkasan kunjungan karyawan sakit, stok klinik, dan status Kotak P3K."
    >
        <template #actions>
            <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                <a-date-picker
                    :value="periodPickerValue"
                    :picker="selectedRange === 'year' ? 'year' : 'month'"
                    :format="selectedRange === 'year' ? 'YYYY' : 'MMM YYYY'"
                    size="small"
                    :allow-clear="false"
                    :input-read-only="true"
                    :disabled="isUpdatingPeriod"
                    :disabled-date="isDisabledPeriod"
                    class="w-full sm:w-32"
                    @change="handlePeriodChange"
                />

                <a-segmented
                    :value="selectedRange"
                    size="small"
                    :block="isPhone"
                    :options="[
                        { label: 'Minggu', value: 'week' },
                        { label: 'Bulan', value: 'month' },
                        { label: 'Tahun', value: 'year' },
                    ]"
                    @change="handleRangeChange"
                />

                <a-tooltip :title="lastUpdatedLabel">
                    <a-button
                        size="small"
                        class="shrink-0"
                        :loading="isRefreshing"
                        :aria-label="lastUpdatedLabel"
                        @click="refreshLive"
                    >
                        <template #icon><SyncOutlined :spin="isRefreshing" /></template>
                        <span v-if="!isPhone">Segarkan</span>
                    </a-button>
                </a-tooltip>
            </div>
        </template>
    </PageHeader>

    <!-- Row 1: 4 Actionable KPI Cards -->
    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-4">
        <a-col :xs="12" :sm="12" :xl="6">
            <div
                class="h-full transition"
                :class="canViewVisits ? 'cursor-pointer hover:-translate-y-0.5' : ''"
                @click="goIf(canViewVisits, 'patient-visits.index')"
            >
                <StatCard
                    :title="`Kunjungan (${rangeLabel})`"
                    :value="props.metrics.visits_in_period"
                    :description="visitsKpiDescription"
                    tone="primary"
                    :icon="HeartOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div
                class="h-full transition"
                :class="canViewStocks ? 'cursor-pointer hover:-translate-y-0.5' : ''"
                @click="goIf(canViewStocks, 'inventory.stocks.index', { tab: 'low' })"
            >
                <StatCard
                    title="Perlu Ambil Stok"
                    :value="props.metrics.low_stock_items"
                    :description="stockKpiDescription"
                    :tone="props.metrics.low_stock_items > 0 || clinicSupplyLowCount > 0 ? 'warning' : 'success'"
                    :icon="AlertOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div
                class="h-full transition"
                :class="canViewStocks ? 'cursor-pointer hover:-translate-y-0.5' : ''"
                @click="goIf(canViewStocks, 'inventory.stocks.index', { tab: 'expiry' })"
            >
                <StatCard
                    :title="`Kadaluarsa / ≤ ${props.warningDays} Hari`"
                    :value="expiryTotalCount"
                    :description="`${props.metrics.expired_batches} sudah lewat • ${props.metrics.near_expiry_batches} segera`"
                    :tone="
                        props.metrics.expired_batches > 0
                            ? 'danger'
                            : props.metrics.near_expiry_batches > 0
                              ? 'warning'
                              : 'success'
                    "
                    :icon="ClockCircleOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div
                class="h-full transition"
                :class="canViewP3k ? 'cursor-pointer hover:-translate-y-0.5' : ''"
                @click="goIf(canViewP3k, 'first-aid-kits.index')"
            >
                <StatCard
                    title="Kotak P3K Perlu Perhatian"
                    :value="props.metrics.p3k_needs_attention"
                    :description="`Dari ${props.metrics.p3k_total} kotak P3K aktif di pabrik`"
                    :tone="props.metrics.p3k_needs_attention > 0 ? 'warning' : 'success'"
                    :icon="SafetyCertificateOutlined"
                />
            </div>
        </a-col>
    </a-row>

    <!-- Row 2: 2 Focused Analytics Cards -->
    <a-row :gutter="[16, 16]" class="mb-4">
        <a-col :xs="24" :lg="15">
            <a-card :bordered="false" class="h-full shadow-xs">
                <template #title>
                    <div class="flex flex-wrap items-center gap-2">
                        <span>Aktivitas Klinik</span>
                        <a-tag color="blue" class="m-0 font-normal">{{ rangeLabel }}</a-tag>
                    </div>
                </template>
                <template #extra>
                    <a-segmented
                        v-model:value="activityView"
                        size="small"
                        :options="[
                            { label: 'Tren Kunjungan', value: 'visits' },
                            { label: 'Arus Obat', value: 'stock' },
                        ]"
                    />
                </template>

                <template v-if="activityView === 'visits'">
                    <ChartCanvas
                        v-if="hasVisitTrendData"
                        type="line"
                        :data="visitTrendData"
                        :options="visitTrendOptions"
                        :height="isPhone ? 210 : 250"
                    />
                    <EmptyState
                        v-else
                        title="Belum ada kunjungan pada periode ini"
                        description="Grafik tren pasien akan otomatis muncul begitu kunjungan karyawan dicatat."
                    />
                </template>

                <template v-else>
                    <ChartCanvas
                        v-if="hasStockFlowData"
                        type="bar"
                        :data="stockFlowData"
                        :options="stockFlowOptions"
                        :height="isPhone ? 210 : 250"
                    />
                    <EmptyState
                        v-else
                        title="Belum ada pergerakan stok pada periode ini"
                        description="Catat ambil stok atau pemakaian klinik untuk melihat perbandingan arus barang."
                    />
                </template>
            </a-card>
        </a-col>

        <a-col :xs="24" :lg="9">
            <a-card title="Ringkasan Pemakaian" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-segmented
                        v-model:value="usageView"
                        size="small"
                        :options="[
                            { label: 'Top Obat', value: 'medicines' },
                            { label: 'Per Bagian', value: 'departments' },
                        ]"
                    />
                </template>

                <template v-if="usageView === 'medicines'">
                    <a-table
                        :columns="topMedicineColumns"
                        :data-source="topMedicineRows"
                        :pagination="false"
                        row-key="name"
                        size="small"
                        :scroll="{ x: 300 }"
                    >
                        <template #bodyCell="{ column, record }">
                            <template v-if="column.key === 'name'">
                                <div class="truncate text-xs font-medium text-slate-800 dark:text-slate-100">
                                    {{ record.name }}
                                </div>
                                <div
                                    class="mt-1 h-1.5 w-full overflow-hidden rounded-full"
                                    :class="isDark ? 'bg-slate-800' : 'bg-slate-100'"
                                >
                                    <div
                                        class="h-full rounded-full transition-all duration-300"
                                        :style="{ width: `${record.percent}%`, backgroundColor: record.color }"
                                    />
                                </div>
                            </template>
                            <template v-else-if="column.key === 'qty'">
                                <span class="text-xs font-semibold text-slate-700 tabular-nums dark:text-slate-200">
                                    {{ formatQty(record.qty) }}
                                </span>
                                <span class="ml-1 text-[11px] text-slate-400">{{ record.unit }}</span>
                            </template>
                        </template>
                        <template #emptyText>
                            <EmptyState
                                compact
                                title="Belum ada pemakaian obat"
                                description="Obat yang paling sering dipakai pada periode ini akan tampil di sini."
                            />
                        </template>
                    </a-table>
                </template>

                <template v-else>
                    <a-table
                        :columns="departmentColumns"
                        :data-source="departmentRows"
                        :pagination="false"
                        row-key="label"
                        size="small"
                        :scroll="{ x: 280 }"
                    >
                        <template #bodyCell="{ column, record }">
                            <template v-if="column.key === 'label'">
                                <div class="truncate text-xs font-medium text-slate-800 dark:text-slate-100">
                                    {{ record.label }}
                                </div>
                                <div
                                    class="mt-1 h-1.5 w-full overflow-hidden rounded-full"
                                    :class="isDark ? 'bg-slate-800' : 'bg-slate-100'"
                                >
                                    <div
                                        class="h-full rounded-full transition-all duration-300"
                                        :style="{ width: `${record.barWidth}%`, backgroundColor: record.color }"
                                    />
                                </div>
                            </template>
                            <template v-else-if="column.key === 'count'">
                                <span class="text-xs font-semibold text-slate-700 tabular-nums dark:text-slate-200">
                                    {{ record.count }}
                                </span>
                                <span class="ml-1 text-[11px] text-slate-400">({{ record.percent }}%)</span>
                            </template>
                        </template>
                        <template #emptyText>
                            <EmptyState
                                compact
                                title="Belum ada data bagian"
                                description="Distribusi kunjungan per departemen akan muncul otomatis."
                            />
                        </template>
                    </a-table>
                </template>
            </a-card>
        </a-col>
    </a-row>

    <!-- Row 3: 2 Operational Lists -->
    <a-row :gutter="[16, 16]">
        <a-col :xs="24" :lg="12">
            <a-card title="Kunjungan Pasien Terbaru" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button
                        v-if="canViewVisits"
                        type="link"
                        size="small"
                        @click="go('patient-visits.index')"
                    >
                        Lihat Semua <RightOutlined />
                    </a-button>
                </template>

                <a-table
                    :columns="recentVisitColumns"
                    :data-source="props.recentVisits"
                    :pagination="false"
                    row-key="id"
                    size="small"
                    :scroll="{ x: 460 }"
                    :custom-row="recentVisitCustomRow"
                >
                    <template #bodyCell="{ column, record, index }">
                        <template v-if="column.key === 'no'">
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ index + 1 }}
                            </span>
                        </template>
                        <template v-else-if="column.key === 'employee'">
                            <div class="truncate text-xs font-medium text-slate-900 dark:text-slate-100">
                                {{ record.employee_name }}
                            </div>
                            <a-tag v-if="record.department" class="mt-0.5 m-0 text-[10px]">
                                {{ record.department }}
                            </a-tag>
                        </template>
                        <template v-else-if="column.key === 'complaint'">
                            <div class="truncate text-xs text-slate-600 dark:text-slate-300">
                                {{ record.complaint }}
                            </div>
                            <div class="truncate text-[11px] text-blue-600 dark:text-blue-400">
                                {{ record.medicines_summary }}
                            </div>
                        </template>
                        <template v-else-if="column.key === 'visit_date'">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ formatDate(record.visit_date) }}
                            </span>
                        </template>
                    </template>
                    <template #emptyText>
                        <EmptyState
                            compact
                            title="Belum ada kunjungan"
                            description="Catat karyawan sakit melalui menu Kunjungan Pasien."
                        />
                    </template>
                </a-table>
            </a-card>
        </a-col>

        <a-col :xs="24" :lg="12">
            <a-card title="Perlu Tindak Lanjut" :bordered="false" class="h-full shadow-xs">
                <a-tabs v-model:active-key="activeActionTab" size="small" class="-mt-2">
                    <!-- Tab 1: Obat & Alkes -->
                    <a-tab-pane key="stocks">
                        <template #tab>
                            <span class="inline-flex items-center gap-1.5">
                                Obat & Alkes
                                <a-badge
                                    :count="props.metrics.low_stock_items"
                                    :overflow-count="99"
                                    :number-style="{ backgroundColor: '#f59e0b' }"
                                />
                            </span>
                        </template>

                        <a-table
                            :columns="lowStockTableColumns"
                            :data-source="props.lowStockItems.slice(0, 6)"
                            :pagination="false"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                        >
                            <template #bodyCell="{ column, record }">
                                <template v-if="column.key === 'name'">
                                    <div class="truncate text-xs font-medium text-slate-900 dark:text-slate-100">
                                        {{ record.name }}
                                    </div>
                                </template>
                                <template v-else-if="column.key === 'stock'">
                                    <span class="text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                        {{ formatQty(record.total_stock) }}
                                    </span>
                                    <span class="text-[11px] text-slate-400">
                                        / {{ formatQty(record.min_stock) }} {{ record.base_unit_code }}
                                    </span>
                                </template>
                                <template v-else-if="column.key === 'status'">
                                    <a-tag :color="record.total_stock <= 0 ? 'error' : 'warning'" class="m-0">
                                        {{ record.total_stock <= 0 ? 'Habis' : 'Menipis' }}
                                    </a-tag>
                                </template>
                            </template>
                            <template #emptyText>
                                <EmptyState
                                    compact
                                    title="Semua stok aman"
                                    :description="`${props.metrics.active_items} barang aktif dalam kondisi aman.`"
                                />
                            </template>
                        </a-table>

                        <div
                            v-if="props.lowStockItems.length > 0 && (canCreateReceipt || canViewStocks)"
                            class="mt-3 flex justify-end border-t border-slate-100 pt-2.5 dark:border-slate-800"
                        >
                            <a-button
                                v-if="canCreateReceipt"
                                type="link"
                                size="small"
                                class="px-0!"
                                @click="go('transactions.goods-receipts.index', { prefill: 'low' })"
                            >
                                Ambil Stok <RightOutlined />
                            </a-button>
                            <a-button
                                v-else-if="canViewStocks"
                                type="link"
                                size="small"
                                class="px-0!"
                                @click="go('inventory.stocks.index', { tab: 'low' })"
                            >
                                Lihat Daftar Stok <RightOutlined />
                            </a-button>
                        </div>
                    </a-tab-pane>

                    <!-- Tab 2: Barang Klinik -->
                    <a-tab-pane key="supplies">
                        <template #tab>
                            <span class="inline-flex items-center gap-1.5">
                                Barang Klinik
                                <a-badge
                                    :count="clinicSupplyLowCount"
                                    :overflow-count="99"
                                    :number-style="{ backgroundColor: '#f59e0b' }"
                                />
                            </span>
                        </template>

                        <a-table
                            :columns="lowStockTableColumns"
                            :data-source="props.lowStockClinicSupplies.slice(0, 6)"
                            :pagination="false"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                        >
                            <template #bodyCell="{ column, record }">
                                <template v-if="column.key === 'name'">
                                    <div class="truncate text-xs font-medium text-slate-900 dark:text-slate-100">
                                        {{ record.name }}
                                    </div>
                                </template>
                                <template v-else-if="column.key === 'stock'">
                                    <span class="text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                        {{ formatQty(record.total_stock) }}
                                    </span>
                                    <span class="text-[11px] text-slate-400">
                                        / {{ formatQty(record.min_stock) }} {{ record.base_unit_code }}
                                    </span>
                                </template>
                                <template v-else-if="column.key === 'status'">
                                    <a-tag :color="record.total_stock <= 0 ? 'error' : 'warning'" class="m-0">
                                        {{ record.total_stock <= 0 ? 'Habis' : 'Menipis' }}
                                    </a-tag>
                                </template>
                            </template>
                            <template #emptyText>
                                <EmptyState
                                    compact
                                    title="Semua barang klinik aman"
                                    :description="`${clinicSupplyTotalCount} barang klinik dalam kondisi aman.`"
                                />
                            </template>
                        </a-table>

                        <div
                            v-if="canViewClinicSupplies"
                            class="mt-3 flex justify-end border-t border-slate-100 pt-2.5 dark:border-slate-800"
                        >
                            <a-button
                                type="link"
                                size="small"
                                class="px-0!"
                                @click="
                                    go(
                                        'master.clinic-supplies.index',
                                        clinicSupplyLowCount > 0
                                            ? { tab: 'stocks', stock_status: 'needs_restock' }
                                            : { tab: 'stocks' }
                                    )
                                "
                            >
                                Kelola Barang Klinik <RightOutlined />
                            </a-button>
                        </div>
                    </a-tab-pane>

                    <!-- Tab 3: Kotak P3K -->
                    <a-tab-pane key="p3k">
                        <template #tab>
                            <span class="inline-flex items-center gap-1.5">
                                Kotak P3K
                                <a-badge
                                    :count="props.metrics.p3k_needs_attention"
                                    :overflow-count="99"
                                    :number-style="{ backgroundColor: '#f59e0b' }"
                                />
                            </span>
                        </template>

                        <a-table
                            :columns="p3kTableColumns"
                            :data-source="props.firstAidKits.slice(0, 6)"
                            :pagination="false"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                            :custom-row="p3kCustomRow"
                        >
                            <template #bodyCell="{ column, record }">
                                <template v-if="column.key === 'name'">
                                    <div class="truncate text-xs font-medium text-slate-900 dark:text-slate-100">
                                        {{ record.name }}
                                    </div>
                                    <div class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ record.location }}
                                    </div>
                                </template>
                                <template v-else-if="column.key === 'last_checked_at'">
                                    <span class="text-xs text-slate-600 dark:text-slate-300">
                                        {{ formatDate(record.last_checked_at) }}
                                    </span>
                                </template>
                                <template v-else-if="column.key === 'status'">
                                    <a-tag :color="kitStatusMeta(record).color" class="m-0">
                                        {{ kitStatusMeta(record).label }}
                                    </a-tag>
                                </template>
                            </template>
                            <template #emptyText>
                                <EmptyState
                                    compact
                                    title="Belum ada Kotak P3K"
                                    description="Tambahkan kotak P3K per area pabrik untuk pemantauan rutin."
                                />
                            </template>
                        </a-table>

                        <div
                            v-if="canViewP3k"
                            class="mt-3 flex justify-end border-t border-slate-100 pt-2.5 dark:border-slate-800"
                        >
                            <a-button
                                type="link"
                                size="small"
                                class="px-0!"
                                @click="go('first-aid-kits.index')"
                            >
                                Kelola P3K <RightOutlined />
                            </a-button>
                        </div>
                    </a-tab-pane>
                </a-tabs>
            </a-card>
        </a-col>
    </a-row>
</template>
