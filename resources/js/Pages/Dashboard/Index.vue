<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs, { type Dayjs } from 'dayjs';
import type { ChartData, ChartOptions } from 'chart.js';
import { RightOutlined, SyncOutlined } from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import ClinicNavIcon from '@/Components/ClinicNavIcon.vue';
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

/* ---------- KPI Clinical Focus Cards ---------- */
type MonitorTone = 'success' | 'warning' | 'danger';
type MonitorIcon = 'stocks' | 'expiry' | 'p3k';

interface DashboardMonitorItem {
    key: string;
    label: string;
    value: number;
    unit: string;
    statusLabel: string;
    description: string;
    tone: MonitorTone;
    icon: MonitorIcon;
    clickable: boolean;
    onClick: () => void;
}

const rangeLabel = computed(() => props.periodLabel || dayjs().format('MMMM YYYY'));
const clinicSupplyLowCount = computed(() => props.metrics.clinic_supply_low_stock_items ?? 0);
const clinicSupplyTotalCount = computed(() => props.metrics.clinic_supply_total_items ?? 0);
const expiryTotalCount = computed(
    () => props.metrics.expired_batches + props.metrics.near_expiry_batches
);

const heroVisitsDescription = computed(
    () => `${props.metrics.visits_with_medicine_in_period} diberi obat`
);

const heroVisitsBadge = computed(() => {
    if (props.isCurrentPeriod) {
        return `Hari ini ${props.metrics.visits_today}`;
    }
    const withoutMedicine = Math.max(
        0,
        props.metrics.visits_in_period - props.metrics.visits_with_medicine_in_period
    );
    return `${withoutMedicine} tanpa obat`;
});

const visitSparkline = computed(() => {
    const values = props.charts.visitTrend.total ?? [];
    if (values.length < 2 || !values.some((v) => v > 0)) {
        return null;
    }

    const paddingX = 3;
    const widthSpan = 82;
    const bottomY = 25;
    const heightSpan = 21;
    const max = Math.max(...values, 1);

    const points = values.map((v, i) => ({
        x: Number((paddingX + (i / (values.length - 1)) * widthSpan).toFixed(2)),
        y: Number((bottomY - (v / max) * heightSpan).toFixed(2)),
    }));

    const linePath = points
        .map((pt, idx) => `${idx === 0 ? 'M' : 'L'}${pt.x},${pt.y}`)
        .join(' ');
    const first = points[0];
    const last = points[points.length - 1];
    const areaPath = `${linePath} L${last.x},${bottomY} L${first.x},${bottomY} Z`;

    return {
        linePath,
        areaPath,
        lastPoint: last,
    };
});

const monitorKpis = computed<DashboardMonitorItem[]>(() => {
    const hasLowStock = props.metrics.low_stock_items > 0 || clinicSupplyLowCount.value > 0;
    let lowStockDescription = 'Semua obat & alkes di atas batas minimum';
    if (props.metrics.low_stock_items > 0 && clinicSupplyLowCount.value > 0) {
        lowStockDescription = `Obat & alkes menipis · +${clinicSupplyLowCount.value} barang klinik`;
    } else if (props.metrics.low_stock_items === 0 && clinicSupplyLowCount.value > 0) {
        lowStockDescription = `Obat & alkes aman · +${clinicSupplyLowCount.value} barang klinik menipis`;
    } else if (props.metrics.low_stock_items > 0) {
        lowStockDescription = 'Obat & alkes di bawah batas minimum';
    }

    let expiryTone: MonitorTone = 'success';
    let expiryStatusLabel = 'Aman';
    let expiryDescription = `Tidak ada batch kedaluwarsa dalam ${props.warningDays} hari`;
    if (props.metrics.expired_batches > 0) {
        expiryTone = 'danger';
        expiryStatusLabel = 'Ada kedaluwarsa';
        expiryDescription = `${props.metrics.expired_batches} lewat batas · ${props.metrics.near_expiry_batches} dalam ≤ ${props.warningDays} hari`;
    } else if (props.metrics.near_expiry_batches > 0) {
        expiryTone = 'warning';
        expiryStatusLabel = `≤ ${props.warningDays} hari`;
        expiryDescription = `${props.metrics.near_expiry_batches} batch mendekati batas ≤ ${props.warningDays} hari`;
    }

    const hasP3kAttention = props.metrics.p3k_needs_attention > 0;

    return [
        {
            key: 'low-stock',
            label: 'Stok Menipis',
            value: props.metrics.low_stock_items,
            unit: 'item',
            statusLabel: hasLowStock ? 'Perlu restok' : 'Aman',
            description: lowStockDescription,
            tone: hasLowStock ? 'warning' : 'success',
            icon: 'stocks',
            clickable: canViewStocks.value,
            onClick: () => goIf(canViewStocks.value, 'inventory.stocks.index', { tab: 'low' }),
        },
        {
            key: 'expiry',
            label: 'Pantauan Kedaluwarsa',
            value: expiryTotalCount.value,
            unit: 'batch',
            statusLabel: expiryStatusLabel,
            description: expiryDescription,
            tone: expiryTone,
            icon: 'expiry',
            clickable: canViewStocks.value,
            onClick: () => goIf(canViewStocks.value, 'inventory.stocks.index', { tab: 'expiry' }),
        },
        {
            key: 'p3k',
            label: 'Kotak P3K',
            value: props.metrics.p3k_needs_attention,
            unit: 'kotak',
            statusLabel: hasP3kAttention ? 'Perlu cek' : 'Lengkap',
            description: hasP3kAttention
                ? `Perlu perhatian dari ${props.metrics.p3k_total} kotak aktif`
                : `${props.metrics.p3k_total} kotak aktif siap pakai`,
            tone: hasP3kAttention ? 'warning' : 'success',
            icon: 'p3k',
            clickable: canViewP3k.value,
            onClick: () => goIf(canViewP3k.value, 'first-aid-kits.index'),
        },
    ];
});

const monitorCardClasses: Record<MonitorTone, string> = {
    success:
        'border-slate-200/85 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-[#111827] dark:hover:border-slate-700',
    warning:
        'border-amber-200/90 bg-amber-50/40 hover:border-amber-300 dark:border-amber-800/60 dark:bg-amber-950/20 dark:hover:border-amber-700/80',
    danger:
        'border-rose-200/90 bg-rose-50/45 hover:border-rose-300 dark:border-rose-800/60 dark:bg-rose-950/25 dark:hover:border-rose-700/80',
};

const monitorBarClasses: Record<MonitorTone, string> = {
    success: 'bg-emerald-500/45 dark:bg-emerald-400/40',
    warning: 'bg-amber-500',
    danger: 'bg-rose-500',
};

const monitorIconClasses: Record<MonitorTone, string> = {
    success: 'text-slate-500 dark:text-slate-400',
    warning: 'text-amber-600 dark:text-amber-400',
    danger: 'text-rose-600 dark:text-rose-400',
};

const monitorPillClasses: Record<MonitorTone, string> = {
    success:
        'border-emerald-200/80 bg-emerald-50/70 text-emerald-700 dark:border-emerald-900/70 dark:bg-emerald-950/40 dark:text-emerald-300',
    warning:
        'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800/70 dark:bg-amber-950/50 dark:text-amber-300',
    danger:
        'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800/70 dark:bg-rose-950/50 dark:text-rose-300',
};

const monitorDotClasses: Record<MonitorTone, string> = {
    success: 'bg-emerald-500',
    warning: 'bg-amber-500',
    danger: 'bg-rose-500',
};

const monitorValueClasses: Record<MonitorTone, string> = {
    success: 'text-slate-700 dark:text-slate-200',
    warning: 'text-amber-700 dark:text-amber-300',
    danger: 'text-rose-600 dark:text-rose-400',
};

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

    <!-- Row 1: Editorial Highlight & Operational Monitor Cards -->
    <section
        aria-label="Ringkasan indikator utama klinik"
        class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4"
    >
        <!-- Hero Card: Kunjungan Klinik -->
        <component
            :is="canViewVisits ? 'button' : 'div'"
            :type="canViewVisits ? 'button' : undefined"
            class="group relative flex h-full w-full flex-col justify-between overflow-hidden rounded-xl border border-[#1a437e]/60 bg-gradient-to-br from-[#0f2952] via-[#143970] to-[#0d2448] px-4 py-3.5 text-left text-white shadow-xs transition-all duration-150 sm:px-5 sm:py-4 dark:border-[#1e4682]/60 dark:from-[#0f2240] dark:via-[#142f59] dark:to-[#0c1b33]"
            :class="
                canViewVisits
                    ? 'cursor-pointer hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400/60'
                    : ''
            "
            @click="canViewVisits ? goIf(canViewVisits, 'patient-visits.index') : undefined"
        >
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(56,189,248,0.22),transparent_60%)]"
            />
            <svg
                aria-hidden="true"
                width="16"
                height="16"
                viewBox="0 0 16 16"
                fill="none"
                class="pointer-events-none absolute top-3.5 right-3.5 text-sky-200 opacity-15"
            >
                <path d="M8 0v16M0 8h16" stroke="currentColor" stroke-width="1" />
            </svg>

            <div class="relative z-10 flex items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-1.5">
                    <ClinicNavIcon name="visits" size="sm" class="text-sky-300" />
                    <span class="truncate text-xs tracking-[0.01em] text-sky-100/90">
                        Kunjungan Klinik
                    </span>
                </div>
                <span
                    class="shrink-0 rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[10.5px] text-sky-100"
                >
                    {{ rangeLabel }}
                </span>
            </div>

            <div class="relative z-10 mt-3 flex items-end justify-between gap-2">
                <div class="flex items-baseline gap-1.5">
                    <span
                        class="text-[30px] leading-none font-bold tracking-tight tabular-nums text-white sm:text-[32px]"
                    >
                        {{ formatQty(props.metrics.visits_in_period) }}
                    </span>
                    <span class="text-xs text-sky-200/75">pasien</span>
                </div>

                <svg
                    v-if="visitSparkline"
                    viewBox="0 0 88 28"
                    class="h-7 w-[88px] shrink-0 overflow-visible"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient id="visit-sparkline-fill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.34" />
                            <stop offset="100%" stop-color="#38bdf8" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <path :d="visitSparkline.areaPath" fill="url(#visit-sparkline-fill)" />
                    <path
                        :d="visitSparkline.linePath"
                        fill="none"
                        stroke="#38bdf8"
                        stroke-width="1.75"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                    <circle
                        :cx="visitSparkline.lastPoint.x"
                        :cy="visitSparkline.lastPoint.y"
                        r="2.2"
                        fill="#7dd3fc"
                    />
                </svg>
            </div>

            <div
                class="relative z-10 mt-3.5 flex items-center justify-between gap-2 border-t border-white/12 pt-2.5 text-[11px] text-sky-100/80"
            >
                <span class="truncate">{{ heroVisitsDescription }} · {{ heroVisitsBadge }}</span>
                <svg
                    v-if="canViewVisits"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                    class="h-3.5 w-3.5 shrink-0 text-sky-200/70 transition-all duration-150 group-hover:translate-x-0.5 group-hover:text-white"
                >
                    <path d="M3.5 8h9" />
                    <path d="M8.5 4l4 4-4 4" />
                </svg>
            </div>
        </component>

        <!-- Operational Monitor Cards -->
        <component
            :is="item.clickable ? 'button' : 'div'"
            v-for="item in monitorKpis"
            :key="item.key"
            :type="item.clickable ? 'button' : undefined"
            class="group relative flex h-full w-full flex-col justify-between overflow-hidden rounded-xl border px-4 py-3.5 text-left shadow-xs transition-all duration-150 sm:px-5 sm:py-4"
            :class="[
                monitorCardClasses[item.tone],
                item.clickable
                    ? 'cursor-pointer hover:-translate-y-0.5 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/40'
                    : '',
            ]"
            @click="item.clickable ? item.onClick() : undefined"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-3 left-0 w-[3px] rounded-r-full"
                :class="monitorBarClasses[item.tone]"
            />

            <div class="flex items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-1.5">
                    <ClinicNavIcon
                        v-if="item.icon === 'stocks' || item.icon === 'p3k'"
                        :name="item.icon"
                        size="sm"
                        :class="monitorIconClasses[item.tone]"
                    />
                    <span
                        v-else
                        class="anticon clinic-nav-icon clinic-nav-icon--sm"
                        :class="monitorIconClasses[item.tone]"
                        aria-hidden="true"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.75"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="8.5" fill="currentColor" fill-opacity="0.18" />
                            <path d="M12 7.5V12L15 13.8" />
                        </svg>
                    </span>
                    <span class="truncate text-xs text-slate-600 dark:text-slate-300">
                        {{ item.label }}
                    </span>
                </div>

                <span
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-0.5 text-[10.5px]"
                    :class="monitorPillClasses[item.tone]"
                >
                    <span
                        aria-hidden="true"
                        class="h-1.5 w-1.5 rounded-full"
                        :class="monitorDotClasses[item.tone]"
                    />
                    {{ item.statusLabel }}
                </span>
            </div>

            <div class="mt-3 flex items-baseline gap-1.5">
                <span
                    class="text-[30px] leading-none font-bold tracking-tight tabular-nums sm:text-[32px]"
                    :class="monitorValueClasses[item.tone]"
                >
                    {{ formatQty(item.value) }}
                </span>
                <span class="text-xs text-slate-400 dark:text-slate-500">
                    {{ item.unit }}
                </span>
            </div>

            <div
                class="mt-3.5 flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-[11px] text-slate-500 dark:border-slate-800/80 dark:text-slate-400"
            >
                <span class="truncate">{{ item.description }}</span>
                <svg
                    v-if="item.clickable"
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                    class="h-3.5 w-3.5 shrink-0 text-slate-400 opacity-50 transition-all duration-150 group-hover:translate-x-0.5 group-hover:text-blue-600 group-hover:opacity-100 dark:text-slate-500 dark:group-hover:text-sky-400"
                >
                    <path d="M3.5 8h9" />
                    <path d="M8.5 4l4 4-4 4" />
                </svg>
            </div>
        </component>
    </section>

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
