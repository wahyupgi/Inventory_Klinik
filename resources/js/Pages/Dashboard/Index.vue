<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import {
    AlertOutlined,
    ArrowDownOutlined,
    ArrowUpOutlined,
    ClockCircleOutlined,
    HeartOutlined,
    InboxOutlined,
    RightOutlined,
    SafetyCertificateOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import type {
    DashboardFirstAidKitSummary,
    DashboardMetrics,
    LowStockSuggestion,
} from '@/Types';

const props = defineProps<{
    metrics: DashboardMetrics;
    lowStockItems: LowStockSuggestion[];
    firstAidKits: DashboardFirstAidKitSummary[];
    warningDays: number;
}>();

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
        subtitle="Pantau stok obat habis, jadwal kadaluarsa, dan kondisi Kotak P3K pabrik dari satu layar."
    >
        <template #actions>
            <a-button type="primary" @click="go('patient-visits.index')">
                <template #icon><HeartOutlined /></template>
                Catat Pasien Sakit
            </a-button>
            <a-button @click="go('transactions.goods-receipts.index')">
                <template #icon><ArrowDownOutlined /></template>
                Ambil Stok
            </a-button>
            <a-button @click="go('transactions.goods-issues.index')">
                <template #icon><ArrowUpOutlined /></template>
                Catat Pemakaian
            </a-button>
            <a-button @click="go('first-aid-kits.index')">
                <template #icon><SafetyCertificateOutlined /></template>
                Cek / Isi P3K
            </a-button>
        </template>
    </PageHeader>

    <!-- 4 Actionable KPI Cards -->
    <a-row :gutter="[16, 16]" class="mb-5">
        <a-col :xs="24" :sm="12" :xl="6">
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
        <a-col :xs="24" :sm="12" :xl="6">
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
        <a-col :xs="24" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('first-aid-kits.index')">
                <StatCard
                    title="Kotak P3K Perlu Dicek / Isi"
                    :value="props.metrics.p3k_needs_attention"
                    :description="`Dari ${props.metrics.p3k_total} kotak P3K aktif di pabrik`"
                    :tone="props.metrics.p3k_needs_attention > 0 ? 'warning' : 'success'"
                    :icon="SafetyCertificateOutlined"
                />
            </div>
        </a-col>
        <a-col :xs="24" :sm="12" :xl="6">
            <div class="h-full cursor-pointer transition hover:-translate-y-0.5" @click="go('inventory.stocks.index')">
                <StatCard
                    title="Obat & Alkes Aktif"
                    :value="props.metrics.active_items"
                    :description="`Total saldo ${formatQty(props.metrics.total_stock_units)} unit`"
                    tone="primary"
                    :icon="InboxOutlined"
                />
            </div>
        </a-col>
    </a-row>

    <!-- 2 Practical Action Cards -->
    <a-row :gutter="[16, 16]">
        <a-col :xs="24" :lg="12">
            <a-card title="Perlu Diambil ke Gudang / Pengadaan" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button
                        v-if="props.lowStockItems.length > 0"
                        type="link"
                        size="small"
                        @click="go('transactions.goods-receipts.index', { prefill: 'low' })"
                    >
                        Ambil Stok Sekarang <RightOutlined />
                    </a-button>
                </template>

                <div v-if="props.lowStockItems.length > 0" class="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    <div
                        v-for="item in props.lowStockItems"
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
                    description="Tidak ada obat atau barang yang habis maupun di bawah stok minimum."
                />
            </a-card>
        </a-col>

        <a-col :xs="24" :lg="12">
            <a-card title="Status Kotak P3K Pabrik" :bordered="false" class="h-full shadow-xs">
                <template #extra>
                    <a-button type="link" size="small" @click="go('first-aid-kits.index')">
                        Kelola Kotak P3K <RightOutlined />
                    </a-button>
                </template>

                <div v-if="props.firstAidKits.length > 0" class="flex flex-col divide-y divide-slate-100 dark:divide-slate-800">
                    <div
                        v-for="kit in props.firstAidKits"
                        :key="kit.id"
                        class="flex cursor-pointer items-center justify-between gap-3 rounded-md py-2.5 transition first:pt-0 last:pb-0 hover:bg-slate-50 dark:hover:bg-slate-800/60"
                        @click="go('first-aid-kits.index', { search: kit.code })"
                    >
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ kit.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ kit.location }} &bull; Cek terakhir: {{ formatDate(kit.last_checked_at) }}
                            </div>
                        </div>
                        <a-tag :color="kitStatusMeta(kit).color" class="m-0 shrink-0">
                            {{ kitStatusMeta(kit).label }}
                        </a-tag>
                    </div>
                </div>

                <EmptyState
                    v-else
                    title="Belum ada Kotak P3K terdaftar"
                    description="Tambahkan daftar kotak P3K per area pabrik untuk mulai mencatat pengecekan dan isi ulang."
                />
            </a-card>
        </a-col>
    </a-row>
</template>
