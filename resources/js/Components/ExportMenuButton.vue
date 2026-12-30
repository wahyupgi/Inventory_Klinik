<script setup lang="ts">
import { computed, ref } from 'vue';
import dayjs from 'dayjs';
import {
    CalendarOutlined,
    DownloadOutlined,
    FileExcelOutlined,
    FilePdfOutlined,
    FileTextOutlined,
} from '@ant-design/icons-vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { usePermissions } from '@/Composables/usePermissions';

const props = withDefaults(
    defineProps<{
        reportType: string;
        params?: Record<string, string | number | boolean | null | undefined>;
        label?: string;
        size?: 'small' | 'middle' | 'large';
        allowPeriodFilter?: boolean;
        block?: boolean;
        buttonClass?: string;
    }>(),
    {
        params: () => ({}),
        label: 'Ekspor',
        size: 'middle',
        allowPeriodFilter: true,
        block: false,
        buttonClass: '',
    }
);

const { can } = usePermissions();
const { modalWidth } = useBreakpoint();

const REPORT_LABELS: Record<string, string> = {
    patient_visits: 'Kunjungan Pasien',
    goods_receipts: 'Ambil Stok',
    goods_issues: 'Pemakaian Klinik',
    movements: 'Mutasi Stok',
    stocks: 'Daftar Stok Klinik',
    low_stock: 'Daftar Ambil Stok',
    expiry: 'Peringatan Kadaluarsa',
    first_aid_kits: 'Kotak P3K',
    clinic_supplies_in: 'Barang Klinik Masuk',
    clinic_supplies_out: 'Barang Klinik Keluar',
    clinic_supplies_stock: 'Stok Barang Klinik',
    clinic_supplies_history: 'Riwayat Barang Klinik',
};

const MONTH_OPTIONS = [
    { label: 'Januari', value: 1 },
    { label: 'Februari', value: 2 },
    { label: 'Maret', value: 3 },
    { label: 'April', value: 4 },
    { label: 'Mei', value: 5 },
    { label: 'Juni', value: 6 },
    { label: 'Juli', value: 7 },
    { label: 'Agustus', value: 8 },
    { label: 'September', value: 9 },
    { label: 'Oktober', value: 10 },
    { label: 'November', value: 11 },
    { label: 'Desember', value: 12 },
];

const currentYear = dayjs().year();
const yearOptions = Array.from({ length: 8 }, (_, idx) => {
    const year = currentYear - 5 + idx;
    return { label: String(year), value: year };
});

const modalOpen = ref(false);
const periodMode = ref<'month' | 'all'>('month');
const selectedMonth = ref<number>(dayjs().month() + 1);
const selectedYear = ref<number>(currentYear);

const modalTitle = computed(() => {
    const name = REPORT_LABELS[props.reportType] ?? 'Laporan';
    return `Ekspor Laporan — ${name}`;
});

const hasCustomDateFilter = computed(() => {
    const from = props.params?.date_from;
    const to = props.params?.date_to;
    return Boolean((from && String(from).trim() !== '') || (to && String(to).trim() !== ''));
});

const selectedPeriodDate = computed(() =>
    dayjs(`${selectedYear.value}-${String(selectedMonth.value).padStart(2, '0')}-01`)
);

const selectedPeriodLabel = computed(() => selectedPeriodDate.value.format('MMMM YYYY'));

const selectedPeriodRange = computed(() => {
    const start = selectedPeriodDate.value.startOf('month').format('DD MMM YYYY');
    const end = selectedPeriodDate.value.endOf('month').format('DD MMM YYYY');
    return `${start} – ${end}`;
});

const periodHint = computed(() => {
    switch (props.reportType) {
        case 'stocks':
        case 'clinic_supplies_stock':
            return 'Menampilkan rekap stok awal, masuk, keluar, dan stok akhir pada bulan tersebut.';
        case 'first_aid_kits':
            return 'Menampilkan kondisi isi kotak saat ini serta riwayat cek & isi ulang pada bulan tersebut.';
        case 'expiry':
            return 'Menampilkan obat/barang yang memiliki tanggal kadaluarsa pada bulan tersebut.';
        case 'low_stock':
            return 'Daftar ambil stok mengacu pada posisi stok saat ini dengan label periode bulan tersebut.';
        default:
            return 'Hanya data pada rentang tanggal bulan tersebut yang akan diekspor.';
    }
});

const allPeriodHint = computed(() => {
    if (hasCustomDateFilter.value) {
        return 'Ekspor akan mengikuti filter tanggal yang sedang aktif di halaman ini.';
    }
    return 'Ekspor akan mencakup seluruh data yang tersedia (sesuai filter pencarian/status aktif).';
});

function openModal(): void {
    const now = dayjs();
    selectedMonth.value = now.month() + 1;
    selectedYear.value = now.year();
    periodMode.value = hasCustomDateFilter.value ? 'all' : 'month';
    modalOpen.value = true;
}

function applyPreset(offsetMonths: number): void {
    const target = dayjs().add(offsetMonths, 'month');
    selectedMonth.value = target.month() + 1;
    selectedYear.value = target.year();
}

function isPresetActive(offsetMonths: number): boolean {
    const target = dayjs().add(offsetMonths, 'month');
    return selectedMonth.value === target.month() + 1 && selectedYear.value === target.year();
}

function triggerDownload(format: 'pdf' | 'xlsx' | 'csv'): void {
    const query: Record<string, string | number | boolean> = {
        type: props.reportType,
        format,
    };

    const useMonthFilter = props.allowPeriodFilter && periodMode.value === 'month';

    Object.entries(props.params ?? {}).forEach(([key, value]) => {
        if (value === undefined || value === null || value === '' || value === 'all') {
            return;
        }
        if (useMonthFilter && (key === 'date_from' || key === 'date_to')) {
            return;
        }
        query[key] = value;
    });

    if (useMonthFilter) {
        query.month = `${selectedYear.value}-${String(selectedMonth.value).padStart(2, '0')}`;
    }

    modalOpen.value = false;
    const url = route('exports.download', query);
    window.location.assign(url);
}
</script>

<template>
    <template v-if="can('reports.export')">
        <a-button :size="size" :block="block" :class="buttonClass" @click="openModal">
            <template #icon><DownloadOutlined /></template>
            {{ label }}
        </a-button>

        <a-modal
            v-model:open="modalOpen"
            :title="modalTitle"
            :width="modalWidth(440)"
            :footer="null"
            centered
            destroy-on-close
        >
            <div class="space-y-4 pt-1">
                <!-- Periode Laporan -->
                <div v-if="allowPeriodFilter" class="space-y-3">
                    <div class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <CalendarOutlined />
                        <span>Periode Laporan</span>
                    </div>

                    <a-segmented
                        v-model:value="periodMode"
                        block
                        :options="[
                            { label: 'Per Bulan', value: 'month' },
                            { label: 'Semua Periode', value: 'all' },
                        ]"
                    />

                    <div v-if="periodMode === 'month'" class="space-y-2.5">
                        <div class="grid grid-cols-3 gap-2">
                            <div class="col-span-2">
                                <label class="mb-1 block text-xs text-slate-500 dark:text-slate-400">Bulan</label>
                                <a-select
                                    v-model:value="selectedMonth"
                                    :options="MONTH_OPTIONS"
                                    class="w-full"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-slate-500 dark:text-slate-400">Tahun</label>
                                <a-select
                                    v-model:value="selectedYear"
                                    :options="yearOptions"
                                    class="w-full"
                                />
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <a-button
                                size="small"
                                :type="isPresetActive(-1) ? 'primary' : 'default'"
                                :ghost="isPresetActive(-1)"
                                @click="applyPreset(-1)"
                            >
                                Bulan Lalu
                            </a-button>
                            <a-button
                                size="small"
                                :type="isPresetActive(0) ? 'primary' : 'default'"
                                :ghost="isPresetActive(0)"
                                @click="applyPreset(0)"
                            >
                                Bulan Ini
                            </a-button>
                            <a-button
                                v-if="reportType === 'expiry'"
                                size="small"
                                :type="isPresetActive(1) ? 'primary' : 'default'"
                                :ghost="isPresetActive(1)"
                                @click="applyPreset(1)"
                            >
                                Bulan Depan
                            </a-button>
                        </div>

                        <div class="rounded-lg border border-blue-200 bg-blue-50/70 px-3 py-2 text-xs dark:border-blue-900/60 dark:bg-blue-950/30">
                            <div class="font-semibold text-blue-900 dark:text-blue-200">
                                Periode terpilih: {{ selectedPeriodLabel }}
                                <span class="font-normal text-blue-700 dark:text-blue-300">({{ selectedPeriodRange }})</span>
                            </div>
                            <div class="mt-0.5 text-blue-700/90 dark:text-blue-300/90">
                                {{ periodHint }}
                            </div>
                        </div>
                    </div>

                    <div
                        v-else
                        class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-300"
                    >
                        {{ allPeriodHint }}
                    </div>
                </div>

                <!-- Format Ekspor -->
                <div class="space-y-2">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        Pilih Format Ekspor
                    </div>

                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-left transition hover:border-rose-300 hover:bg-rose-50/60 dark:border-slate-700 dark:bg-slate-900/70 dark:hover:border-rose-700/70 dark:hover:bg-rose-950/30"
                        @click="triggerDownload('pdf')"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-rose-100 text-lg text-rose-600 dark:bg-rose-950/60 dark:text-rose-400">
                            <FilePdfOutlined />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">
                                PDF (Siap Cetak)
                            </span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">
                                Dokumen A4 dengan kop klinik &amp; kolom tanda tangan
                            </span>
                        </span>
                        <DownloadOutlined class="shrink-0 text-slate-400" />
                    </button>

                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-left transition hover:border-emerald-300 hover:bg-emerald-50/60 dark:border-slate-700 dark:bg-slate-900/70 dark:hover:border-emerald-700/70 dark:hover:bg-emerald-950/30"
                        @click="triggerDownload('xlsx')"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-lg text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400">
                            <FileExcelOutlined />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">
                                Excel (.xlsx)
                            </span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">
                                Tabel rapi dengan auto-filter &amp; warna status
                            </span>
                        </span>
                        <DownloadOutlined class="shrink-0 text-slate-400" />
                    </button>

                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-left transition hover:border-blue-300 hover:bg-blue-50/60 dark:border-slate-700 dark:bg-slate-900/70 dark:hover:border-blue-700/70 dark:hover:bg-blue-950/30"
                        @click="triggerDownload('csv')"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-lg text-blue-600 dark:bg-blue-950/60 dark:text-blue-400">
                            <FileTextOutlined />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">
                                CSV (.csv)
                            </span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">
                                Data mentah ringan untuk olah lanjutan
                            </span>
                        </span>
                        <DownloadOutlined class="shrink-0 text-slate-400" />
                    </button>
                </div>
            </div>
        </a-modal>
    </template>
</template>
