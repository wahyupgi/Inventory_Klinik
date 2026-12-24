<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import type { ChartData, ChartOptions } from 'chart.js';
import {
    AlertOutlined,
    ArrowDownOutlined,
    ArrowUpOutlined,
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
    lastUpdatedAt: string;
    recentVisits: DashboardRecentVisit[];
    lowStockItems: LowStockSuggestion[];
    firstAidKits: DashboardFirstAidKitSummary[];
    warningDays: number;
}>();

const { isDark } = useTheme();
const { isPhone } = useBreakpoint();

const selectedRange = ref<string>(props.range || '14d');
const autoRefresh = ref<boolean>(true);
const isRefreshing = ref<boolean>(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

watch(
    () => props.range,
    (next) => {
        selectedRange.value = next || '14d';
    }
);

const lastUpdatedLabel = computed(() => {
    if (!props.lastUpdatedAt) return '-';
    return dayjs(props.lastUpdatedAt).format('HH:mm:ss');
});

function refreshLive(): void {
    if (isRefreshing.value) return;
    isRefreshing.value = true;
    router.reload({
        only: [
            'metrics',
            'charts',
            'lowStockItems',
            'firstAidKits',
            'recentVisits',
            'range',
            'lastUpdatedAt',
        ],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function handleRangeChange(nextRange: string | number): void {
    selectedRange.value = String(nextRange);
    isRefreshing.value = true;
    router.get(
        route('dashboard'),
        { range: selectedRange.value },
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
        if (!autoRefresh.value || document.hidden) return;
        refreshLive();
    }, 15000);
}

function stopPolling(): void {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function handleVisibilityChange(): void {
    if (!document.hidden && autoRefresh.value) {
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

watch(autoRefresh, (enabled) => {
    if (enabled) {
        startPolling();
    } else {
        stopPolling();
    }
});

/* ---------- Shared Chart Styling ---------- */
const textColor = computed(() => (isDark.value ? '#cbd5e1' : '#475569'));
const gridColor = computed(() => (isDark.value ? 'rgba(148, 163, 184, 0.14)' : 'rgba(148, 163, 184, 0.22)'));
const tooltipBg = computed(() => (isDark.value ? '#0f172a' : '#1e293b'));

const hasVisitTrendData = computed(() => props.charts.visitTrend.total.some((v) => v > 0));
const hasStockFlowData = computed(
    () => props.charts.stockFlow.stock_in.some((v) => v > 0) || props.charts.stockFlow.stock_out.some((v) => v > 0)
);
const hasTopMedicinesData = computed(() => props.charts.topMedicines.length > 0);
const hasDepartmentData = computed(() => props.charts.visitsByDepartment.counts.length > 0);
const hasStockHealthData = computed(
    () => props.charts.stockHealth.safe + props.charts.stockHealth.low + props.charts.stockHealth.out > 0
);

/* ---------- Chart 1: Tren Kunjungan Karyawan Sakit ---------- */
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
            ticks: { color: textColor.value, font: { size: 10 }, maxRotation: 0, autoSkip: true },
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
            ticks: { color: textColor.value, font: { size: 10 }, maxRotation: 0, autoSkip: true },
        },
        y: {
            beginAtZero: true,
            grid: { color: gridColor.value },
            ticks: { color: textColor.value, font: { size: 10 } },
        },
    },
}));

/* ---------- Chart 3: Top 5 Obat Paling Sering Dipakai ---------- */
const topMedicinesData = computed<ChartData>(() => ({
    labels: props.charts.topMedicines.map((item) =>
        item.name.length > 22 ? `${item.name.slice(0, 22)}…` : item.name
    ),
    datasets: [
        {
            label: 'Jumlah Dipakai',
            data: props.charts.topMedicines.map((item) => item.qty),
            backgroundColor: ['#2563eb', '#3b82f6', '#60a5fa', '#0ea5e9', '#38bdf8'],
            borderRadius: 6,
            maxBarThickness: 22,
        },
    ],
}));

const topMedicinesOptions = computed<ChartOptions>(() => ({
    indexAxis: 'y',
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: tooltipBg.value,
            padding: 10,
            cornerRadius: 8,
            callbacks: {
                label: (ctx) => {
                    const item = props.charts.topMedicines[ctx.dataIndex];
                    return ` ${formatQty(item?.qty ?? 0)} ${item?.unit ?? ''}`;
                },
            },
        },
    },
    scales: {
        x: {
            beginAtZero: true,
            grid: { color: gridColor.value },
            ticks: { color: textColor.value, font: { size: 10 } },
        },
        y: {
            grid: { display: false },
            ticks: { color: textColor.value, font: { size: 11 } },
        },
    },
}));

/* ---------- Chart 4: Kunjungan per Bagian ---------- */
const departmentData = computed<ChartData>(() => ({
    labels: props.charts.visitsByDepartment.labels,
    datasets: [
        {
            data: props.charts.visitsByDepartment.counts,
            backgroundColor: ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6', '#f43f5e', '#64748b'],
            borderWidth: 2,
            borderColor: isDark.value ? '#0f172a' : '#ffffff',
            hoverOffset: 6,
        },
    ],
}));

const departmentOptions = computed<ChartOptions>(() => ({
    cutout: '62%',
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
}));

/* ---------- Chart 5: Kesehatan Stok Klinik ---------- */
const stockHealthData = computed<ChartData>(() => ({
    labels: ['Aman', 'Menipis', 'Habis'],
    datasets: [
        {
            data: [
                props.charts.stockHealth.safe,
                props.charts.stockHealth.low,
                props.charts.stockHealth.out,
            ],
            backgroundColor: ['#10b981', '#f59e0b', '#f43f5e'],
            borderWidth: 2,
            borderColor: isDark.value ? '#0f172a' : '#ffffff',
            hoverOffset: 6,
        },
    ],
}));

const stockHealthOptions = computed<ChartOptions>(() => ({
    cutout: '66%',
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
}));

const rangeLabel = computed(() => {
    if (selectedRange.value === '7d') return '7 Hari Terakhir';
    if (selectedRange.value === '30d') return '30 Hari Terakhir';
    return '14 Hari Terakhir';
});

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
        return { label: `Kurang ${kit.shortage_count} item`, color: 'warning' };
    }
    if (kit.is_overdue) {
        return { label: 'Waktunya Cek', color: 'orange' };
    }
    return { label: 'Lengkap', color: 'success' };
}

function go(routeName: string, params: Record<string, string> = {}): void {
    router.visit(route(routeName, params));
}
</script>

<template>
    <Head title="Dashboard" />

    <PageHeader
        title="Dashboard Klinik Pabrik"
        subtitle="Pantau kunjungan karyawan sakit, pergerakan obat, dan kondisi Kotak P3K secara realtime."
    >
        <template #actions>
            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap">
                <a-button type="primary" class="w-full sm:w-auto" @click="go('patient-visits.index')">
                    <template #icon><HeartOutlined /></template>
                    Catat Pasien Sakit
                </a-button>
                <a-button class="w-full sm:w-auto" @click="go('transactions.goods-receipts.index')">
                    <template #icon><ArrowDownOutlined /></template>
                    Ambil Stok
                </a-button>
                <a-button class="w-full sm:w-auto" @click="go('transactions.goods-issues.index')">
                    <template #icon><ArrowUpOutlined /></template>
                    Catat Pemakaian
                </a-button>
                <a-button class="w-full sm:w-auto" @click="go('first-aid-kits.index')">
                    <template #icon><SafetyCertificateOutlined /></template>
                    Cek / Isi P3K
                </a-button>
            </div>
        </template>
    </PageHeader>

    <!-- Real-Time Control Bar -->
    <a-card :bordered="false" class="mb-4 shadow-xs" :body-style="{ padding: '10px 16px' }">
        <div class="flex flex-col gap-2.5 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center justify-between gap-2.5 text-xs md:justify-start">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                        <span class="relative flex h-2 w-2">
                            <span
                                v-if="autoRefresh"
                                class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                            />
                            <span
                                class="relative inline-flex h-2 w-2 rounded-full"
                                :class="autoRefresh ? 'bg-emerald-500' : 'bg-slate-400'"
                            />
                        </span>
                        {{ autoRefresh ? 'Live' : 'Dijeda' }}
                    </span>
                    <span class="truncate text-slate-500 dark:text-slate-400">
                        Diperbarui <strong class="font-medium text-slate-700 dark:text-slate-200">{{ lastUpdatedLabel }}</strong>
                    </span>
                </div>

                <a-button size="small" class="shrink-0 md:hidden" :loading="isRefreshing" @click="refreshLive">
                    <template #icon><SyncOutlined :spin="isRefreshing" /></template>
                    Segarkan
                </a-button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 sm:gap-3 md:justify-end">
                <div class="min-w-0 flex-1 sm:flex-none">
                    <a-segmented
                        :value="selectedRange"
                        size="small"
                        :block="isPhone"
                        :options="[
                            { label: '7 Hari', value: '7d' },
                            { label: '14 Hari', value: '14d' },
                            { label: '30 Hari', value: '30d' },
                        ]"
                        @change="handleRangeChange"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                    <span>Auto-refresh</span>
                    <a-switch v-model:checked="autoRefresh" size="small" />
                </div>

                <a-button size="small" class="hidden shrink-0 md:inline-flex" :loading="isRefreshing" @click="refreshLive">
                    <template #icon><SyncOutlined :spin="isRefreshing" /></template>
                    Segarkan
                </a-button>
            </div>
        </div>
    </a-card>

    <!-- 4 Actionable KPI Cards -->
    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-4">
        <a-col :xs="12" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('patient-visits.index')">
                <StatCard
                    title="Pasien Hari Ini"
                    :value="props.metrics.visits_today"
                    :description="`${props.metrics.visits_this_month} kunjungan bulan ini`"
                    tone="primary"
                    :icon="HeartOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('inventory.stocks.index', { tab: 'low' })">
                <StatCard
                    title="Stok Habis / Menipis"
                    :value="props.metrics.low_stock_items"
                    description="Perlu diambil ke gudang / pengadaan"
                    :tone="props.metrics.low_stock_items > 0 ? 'warning' : 'success'"
                    :icon="AlertOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('inventory.stocks.index', { tab: 'expiry' })">
                <StatCard
                    :title="`Kadaluarsa / ≤ ${props.warningDays} Hari`"
                    :value="props.metrics.expired_batches + props.metrics.near_expiry_batches"
                    :description="`${props.metrics.expired_batches} sudah kadaluarsa, ${props.metrics.near_expiry_batches} segera`"
                    :tone="props.metrics.expired_batches > 0 ? 'danger' : props.metrics.near_expiry_batches > 0 ? 'warning' : 'success'"
                    :icon="ClockCircleOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="12" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('first-aid-kits.index')">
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

    <!-- Primary Charts Row -->
    <a-row :gutter="[16, 16]" class="mb-4">
        <a-col :xs="24" :lg="12">
            <a-card title="Tren Kunjungan Karyawan Sakit" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-tag color="blue" class="m-0">{{ rangeLabel }}</a-tag>
                </template>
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
            </a-card>
        </a-col>

        <a-col :xs="24" :lg="12">
            <a-card title="Arus Obat Masuk vs Keluar" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-tag color="cyan" class="m-0">{{ rangeLabel }}</a-tag>
                </template>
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
            </a-card>
        </a-col>
    </a-row>

    <!-- Secondary Analytics Row -->
    <a-row :gutter="[16, 16]" class="mb-4">
        <a-col :xs="24" :lg="9">
            <a-card title="Top 5 Obat Paling Sering Dipakai" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <span class="text-xs text-slate-400">{{ rangeLabel }}</span>
                </template>
                <ChartCanvas
                    v-if="hasTopMedicinesData"
                    type="bar"
                    :data="topMedicinesData"
                    :options="topMedicinesOptions"
                    :height="isPhone ? 200 : 230"
                />
                <EmptyState
                    v-else
                    title="Belum ada pemakaian obat"
                    description="Obat dengan pemakaian terbanyak akan ditampilkan di sini."
                />
            </a-card>
        </a-col>

        <a-col :xs="24" :md="12" :lg="8">
            <a-card title="Kunjungan per Bagian / Departemen" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <span class="text-xs text-slate-400">{{ rangeLabel }}</span>
                </template>
                <ChartCanvas
                    v-if="hasDepartmentData"
                    type="doughnut"
                    :data="departmentData"
                    :options="departmentOptions"
                    :height="isPhone ? 200 : 230"
                />
                <EmptyState
                    v-else
                    title="Belum ada data bagian"
                    description="Distribusi kunjungan per area pabrik akan muncul otomatis."
                />
            </a-card>
        </a-col>

        <a-col :xs="24" :md="12" :lg="7">
            <a-card title="Kesehatan Stok Klinik" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-tag class="m-0">{{ props.metrics.active_items }} barang</a-tag>
                </template>
                <ChartCanvas
                    v-if="hasStockHealthData"
                    type="doughnut"
                    :data="stockHealthData"
                    :options="stockHealthOptions"
                    :height="isPhone ? 200 : 230"
                />
                <EmptyState
                    v-else
                    title="Belum ada data barang"
                    description="Tambahkan obat atau barang di menu Stok & Barang."
                />
            </a-card>
        </a-col>
    </a-row>

    <!-- Bottom Live Operational Lists -->
    <a-row :gutter="[16, 16]">
        <a-col :xs="24" :md="12" :lg="8">
            <a-card title="Kunjungan Pasien Terbaru" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button type="link" size="small" @click="go('patient-visits.index')">
                        Lihat Semua <RightOutlined />
                    </a-button>
                </template>

                <div v-if="props.recentVisits.length > 0" class="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    <div
                        v-for="visit in props.recentVisits"
                        :key="visit.id"
                        class="cursor-pointer rounded-md py-2.5 transition first:pt-0 last:pb-0 hover:bg-slate-50 dark:hover:bg-slate-800/60"
                        @click="go('patient-visits.index', { search: visit.visit_number })"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ visit.employee_name }}
                            </span>
                            <span class="shrink-0 text-[11px] text-slate-400">
                                {{ formatDate(visit.visit_date) }}
                            </span>
                        </div>
                        <div class="mt-0.5 truncate text-xs text-slate-600 dark:text-slate-300">
                            {{ visit.complaint }}
                        </div>
                        <div class="mt-0.5 truncate text-[11px] text-blue-600 dark:text-blue-400">
                            {{ visit.medicines_summary }}
                        </div>
                    </div>
                </div>

                <EmptyState
                    v-else
                    title="Belum ada kunjungan"
                    description="Catat karyawan sakit dari tombol di atas."
                />
            </a-card>
        </a-col>

        <a-col :xs="24" :md="12" :lg="8">
            <a-card title="Perlu Diambil ke Gudang" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button
                        v-if="props.lowStockItems.length > 0"
                        type="link"
                        size="small"
                        @click="go('transactions.goods-receipts.index', { prefill: 'low' })"
                    >
                        Ambil Stok <RightOutlined />
                    </a-button>
                </template>

                <div v-if="props.lowStockItems.length > 0" class="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    <div
                        v-for="item in props.lowStockItems.slice(0, 6)"
                        :key="item.id"
                        class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                    >
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ item.name }}
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                Sisa: {{ formatQty(item.total_stock) }} {{ item.base_unit_code }}
                                &bull; Min: {{ formatQty(item.min_stock) }} {{ item.base_unit_code }}
                            </div>
                        </div>
                        <a-tag :color="item.total_stock <= 0 ? 'error' : 'warning'" class="m-0 shrink-0">
                            {{ item.total_stock <= 0 ? 'Habis' : 'Menipis' }}
                        </a-tag>
                    </div>
                </div>

                <EmptyState
                    v-else
                    title="Semua stok aman"
                    description="Tidak ada obat atau barang di bawah stok minimum."
                />
            </a-card>
        </a-col>

        <a-col :xs="24" :md="24" :lg="8">
            <a-card title="Status Kotak P3K Pabrik" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button type="link" size="small" @click="go('first-aid-kits.index')">
                        Kelola P3K <RightOutlined />
                    </a-button>
                </template>

                <div v-if="props.firstAidKits.length > 0" class="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    <div
                        v-for="kit in props.firstAidKits.slice(0, 6)"
                        :key="kit.id"
                        class="flex cursor-pointer items-center justify-between gap-3 rounded-md py-2.5 transition first:pt-0 last:pb-0 hover:bg-slate-50 dark:hover:bg-slate-800/60"
                        @click="go('first-aid-kits.index', { search: kit.code })"
                    >
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ kit.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ kit.location }} &bull; {{ formatDate(kit.last_checked_at) }}
                            </div>
                        </div>
                        <a-tag :color="kitStatusMeta(kit).color" class="m-0 shrink-0">
                            {{ kitStatusMeta(kit).label }}
                        </a-tag>
                    </div>
                </div>

                <EmptyState
                    v-else
                    title="Belum ada Kotak P3K"
                    description="Tambahkan kotak P3K per area pabrik untuk pemantauan rutin."
                />
            </a-card>
        </a-col>
    </a-row>
</template>
