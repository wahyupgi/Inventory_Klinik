<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import dayjs from 'dayjs';
import {
    CheckCircleOutlined,
    ClockCircleOutlined,
    DeleteOutlined,
    EditOutlined,
    EyeOutlined,
    InboxOutlined,
    PlusOutlined,
    SearchOutlined,
    WarningOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import ExportMenuButton from '@/Components/ExportMenuButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isValidDateString,
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
    useAutoClearLineErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { FirstAidAvailableItem, FirstAidKitRecord } from '@/Types';

const props = defineProps<{
    kits: FirstAidKitRecord[];
    summary: {
        total_kits: number;
        needs_check: number;
        needs_refill: number;
    };
    availableItems: FirstAidAvailableItem[];
    defaultCheckInterval: number;
    filters: {
        search: string;
        status: string;
        show_inactive: boolean;
    };
}>();

const { can } = usePermissions();
const { isPhone, drawerWidth, modalWidth } = useBreakpoint();

const filterState = reactive({
    search: props.filters.search || '',
    status: props.filters.status || 'all',
    show_inactive: Boolean(props.filters.show_inactive),
});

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
    if (!value) return 'Belum pernah';
    return dayjs(value).format('DD MMM YYYY');
}

function applyFilters(): void {
    router.get(
        route('first-aid-kits.index'),
        {
            search: filterState.search || undefined,
            status: filterState.status !== 'all' ? filterState.status : undefined,
            show_inactive: filterState.show_inactive ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function kitBadge(kit: FirstAidKitRecord): { label: string; color: string } {
    if (!kit.is_active) return { label: 'Nonaktif', color: 'default' };
    if (kit.last_condition === 'damaged') return { label: 'Kotak Rusak', color: 'error' };
    if (kit.needs_refill || kit.shortage_count > 0) {
        return {
            label: kit.shortage_count > 0 ? `Perlu Isi Ulang (${kit.shortage_count})` : 'Perlu Isi Ulang',
            color: 'warning',
        };
    }
    if (kit.is_overdue) return { label: 'Waktunya Cek', color: 'orange' };
    return { label: 'Lengkap & Aman', color: 'success' };
}

function kitProgress(kit: FirstAidKitRecord): number {
    if (kit.items.length === 0) return 100;
    const totalStd = kit.items.reduce((sum, i) => sum + i.standard_qty, 0);
    if (totalStd <= 0) return 100;
    const totalCur = kit.items.reduce((sum, i) => sum + Math.min(i.current_qty, i.standard_qty), 0);
    return Math.round((totalCur / totalStd) * 100);
}

function getAvailableItemMeta(itemId: number | undefined): FirstAidAvailableItem | undefined {
    if (!itemId) return undefined;
    return props.availableItems.find((i) => i.id === itemId);
}

/* ---------- 1. Add / Edit Kotak P3K ---------- */
const kitDrawerOpen = ref(false);
const editingKit = ref<FirstAidKitRecord | null>(null);
const savingKit = ref(false);
const kitErrors = ref<Record<string, string>>({});

interface KitItemDraft {
    item_id: number | undefined;
    standard_qty: number;
    current_qty: number;
}

const kitForm = reactive({
    name: '',
    location: '',
    pic_name: '',
    kit_type: 'A',
    check_interval_days: props.defaultCheckInterval || 30,
    notes: '',
    items: [] as KitItemDraft[],
});

useAutoClearErrors(kitErrors, {
    name: () => kitForm.name,
    location: () => kitForm.location,
});
useAutoClearLineErrors(kitErrors, () => kitForm.items);

function addKitItemLine(): void {
    kitForm.items.push({ item_id: undefined, standard_qty: 1, current_qty: 0 });
}

function openCreateKit(): void {
    editingKit.value = null;
    kitErrors.value = {};
    kitForm.name = '';
    kitForm.location = '';
    kitForm.pic_name = '';
    kitForm.kit_type = 'A';
    kitForm.check_interval_days = props.defaultCheckInterval || 30;
    kitForm.notes = '';
    kitForm.items = [];
    addKitItemLine();
    kitDrawerOpen.value = true;
}

function openEditKit(kit: FirstAidKitRecord): void {
    editingKit.value = kit;
    kitErrors.value = {};
    kitForm.name = kit.name;
    kitForm.location = kit.location;
    kitForm.pic_name = kit.pic_name || '';
    kitForm.kit_type = kit.kit_type || 'A';
    kitForm.check_interval_days = kit.check_interval_days || 30;
    kitForm.notes = kit.notes || '';
    kitForm.items = kit.items.map((i) => ({
        item_id: i.item_id,
        standard_qty: i.standard_qty,
        current_qty: i.current_qty,
    }));
    kitDrawerOpen.value = true;
}

function submitKit(): void {
    kitErrors.value = {};
    savingKit.value = true;

    const payload = {
        name: kitForm.name,
        location: kitForm.location,
        pic_name: kitForm.pic_name || null,
        kit_type: kitForm.kit_type,
        check_interval_days: kitForm.check_interval_days,
        notes: kitForm.notes || null,
        items: kitForm.items
            .filter((i) => i.item_id !== undefined)
            .map((i) => ({
                item_id: i.item_id,
                standard_qty: i.standard_qty,
                current_qty: i.current_qty,
            })),
    };

    const options = {
        preserveScroll: true,
        onError: (errors: Record<string, string>) => {
            kitErrors.value = errors;
        },
        onSuccess: () => {
            kitDrawerOpen.value = false;
        },
        onFinish: () => {
            savingKit.value = false;
        },
    };

    if (editingKit.value) {
        router.put(route('first-aid-kits.update', editingKit.value.id), payload, options);
    } else {
        router.post(route('first-aid-kits.store'), payload, options);
    }
}

/* ---------- 2. Cek Rutin (Inspection) ---------- */
const inspectDrawerOpen = ref(false);
const inspectingKit = ref<FirstAidKitRecord | null>(null);
const savingInspection = ref(false);
const inspectErrors = ref<Record<string, string>>({});

interface InspectLineDraft {
    item_id: number;
    item_name: string;
    base_unit_code: string;
    standard_qty: number;
    actual_qty: number;
    expired_or_damaged_qty: number;
    notes: string;
}

const inspectForm = reactive({
    inspected_at: dayjs().format('YYYY-MM-DD'),
    seal_intact: true,
    box_condition: 'good',
    notes: '',
    items: [] as InspectLineDraft[],
});

useAutoClearErrors(inspectErrors, {
    inspected_at: () => inspectForm.inspected_at,
});
useAutoClearLineErrors(inspectErrors, () => inspectForm.items);

function openInspect(kit: FirstAidKitRecord): void {
    inspectingKit.value = kit;
    inspectErrors.value = {};
    inspectForm.inspected_at = dayjs().format('YYYY-MM-DD');
    inspectForm.seal_intact = true;
    inspectForm.box_condition = 'good';
    inspectForm.notes = '';
    inspectForm.items = kit.items.map((i) => ({
        item_id: i.item_id,
        item_name: i.item_name,
        base_unit_code: i.base_unit_code,
        standard_qty: i.standard_qty,
        actual_qty: i.current_qty,
        expired_or_damaged_qty: 0,
        notes: '',
    }));
    inspectDrawerOpen.value = true;
}

function submitInspection(continueToRefill = false): void {
    if (!inspectingKit.value) return;
    const targetKitId = inspectingKit.value.id;
    inspectErrors.value = {};
    savingInspection.value = true;

    router.post(
        route('first-aid-kits.inspect', targetKitId),
        {
            inspected_at: inspectForm.inspected_at,
            seal_intact: inspectForm.seal_intact,
            box_condition: inspectForm.box_condition,
            notes: inspectForm.notes || null,
            items: inspectForm.items.map((line) => ({
                item_id: line.item_id,
                standard_qty: line.standard_qty,
                actual_qty: line.actual_qty,
                expired_or_damaged_qty: line.expired_or_damaged_qty,
                notes: line.notes || null,
            })),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                inspectErrors.value = errors;
            },
            onSuccess: () => {
                inspectDrawerOpen.value = false;
                if (continueToRefill) {
                    const updatedKit = props.kits.find((k) => k.id === targetKitId);
                    if (updatedKit) {
                        openRefill(updatedKit);
                    }
                }
            },
            onFinish: () => {
                savingInspection.value = false;
            },
        }
    );
}

/* ---------- 3. Isi Ulang (Refill) ---------- */
const refillDrawerOpen = ref(false);
const refillingKit = ref<FirstAidKitRecord | null>(null);
const savingRefill = ref(false);
const refillErrors = ref<Record<string, string>>({});

interface RefillLineDraft {
    item_id: number | undefined;
    qty: number;
    shortage_hint: number;
}

const refillForm = reactive({
    refilled_at: dayjs().format('YYYY-MM-DD'),
    notes: '',
    items: [] as RefillLineDraft[],
});

useAutoClearErrors(refillErrors, {
    refilled_at: () => refillForm.refilled_at,
});
useAutoClearLineErrors(refillErrors, () => refillForm.items);

function addRefillLine(): void {
    refillForm.items.push({ item_id: undefined, qty: 1, shortage_hint: 0 });
}

function openRefill(kit: FirstAidKitRecord): void {
    refillingKit.value = kit;
    refillErrors.value = {};
    refillForm.refilled_at = dayjs().format('YYYY-MM-DD');
    refillForm.notes = '';

    const shortages = kit.items.filter((i) => i.shortage_qty > 0);
    if (shortages.length > 0) {
        refillForm.items = shortages.map((i) => ({
            item_id: i.item_id,
            qty: i.shortage_qty,
            shortage_hint: i.shortage_qty,
        }));
    } else if (kit.items.length > 0) {
        refillForm.items = kit.items.slice(0, 1).map((i) => ({
            item_id: i.item_id,
            qty: 1,
            shortage_hint: 0,
        }));
    } else {
        refillForm.items = [];
        addRefillLine();
    }

    refillDrawerOpen.value = true;
}

function submitRefill(): void {
    if (!refillingKit.value) return;
    refillErrors.value = {};
    savingRefill.value = true;

    router.post(
        route('first-aid-kits.refill', refillingKit.value.id),
        {
            refilled_at: refillForm.refilled_at,
            notes: refillForm.notes || null,
            items: refillForm.items
                .filter((line) => line.item_id !== undefined && line.qty > 0)
                .map((line) => ({
                    item_id: line.item_id,
                    qty: line.qty,
                })),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                refillErrors.value = errors;
            },
            onSuccess: () => {
                refillDrawerOpen.value = false;
            },
            onFinish: () => {
                savingRefill.value = false;
            },
        }
    );
}

/* ---------- 4. Detail & Riwayat ---------- */
const detailDrawerOpen = ref(false);
const detailKit = ref<FirstAidKitRecord | null>(null);
const forceDeleteKitModalOpen = ref(false);
const forceDeleteKitTarget = ref<FirstAidKitRecord | null>(null);
const deletingKit = ref(false);

function openDetail(kit: FirstAidKitRecord): void {
    detailKit.value = kit;
    detailDrawerOpen.value = true;
}

function openEditFromDetail(): void {
    if (!detailKit.value) return;
    const target = detailKit.value;
    detailDrawerOpen.value = false;
    openEditKit(target);
}

function deleteKitDirect(kit: FirstAidKitRecord): void {
    deletingKit.value = true;
    router.delete(route('first-aid-kits.destroy', kit.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (detailKit.value?.id === kit.id) {
                detailDrawerOpen.value = false;
                detailKit.value = null;
            }
        },
        onFinish: () => {
            deletingKit.value = false;
        },
    });
}

function deleteFromDetail(): void {
    if (!detailKit.value) return;
    deleteKitDirect(detailKit.value);
}

function openForceDeleteKit(kit: FirstAidKitRecord): void {
    forceDeleteKitTarget.value = kit;
    forceDeleteKitModalOpen.value = true;
}

function confirmForceDeleteKit(): void {
    if (!forceDeleteKitTarget.value) return;
    deletingKit.value = true;
    const targetId = forceDeleteKitTarget.value.id;
    router.delete(route('first-aid-kits.force-destroy', targetId), {
        preserveScroll: true,
        onSuccess: () => {
            forceDeleteKitModalOpen.value = false;
            forceDeleteKitTarget.value = null;
            if (detailKit.value?.id === targetId) {
                detailDrawerOpen.value = false;
                detailKit.value = null;
            }
        },
        onFinish: () => {
            deletingKit.value = false;
        },
    });
}
</script>

<template>
    <Head title="Kotak P3K Pabrik" />

    <PageHeader
        title="Kotak P3K Pabrik"
        subtitle="Kelola isi kotak P3K per area pabrik, catat pengecekan rutin, dan isi ulang yang otomatis memotong stok klinik."
    >
        <template #actions>
            <ExportMenuButton
                report-type="first_aid_kits"
                label="Ekspor P3K"
                :params="{
                    search: filterState.search,
                    status: filterState.status,
                    show_inactive: filterState.show_inactive ? 1 : undefined,
                }"
            />
            <a-button v-if="can('first_aid_kits.manage')" type="primary" @click="openCreateKit">
                <template #icon><PlusOutlined /></template>
                Tambah Kotak P3K
            </a-button>
        </template>
    </PageHeader>

    <!-- Summary Row -->
    <a-row :gutter="[{ xs: 12, sm: 16 }, { xs: 12, sm: 16 }]" class="mb-5">
        <a-col :xs="24" :sm="12" :md="8">
            <StatCard
                variant="hero"
                title="Kotak P3K Aktif"
                :value="props.summary.total_kits"
                suffix="kotak"
                badge="Aktif"
                description="Tersebar di seluruh area pabrik"
                nav-icon="p3k"
            />
        </a-col>
        <a-col :xs="24" :sm="12" :md="8">
            <StatCard
                title="Jadwal Cek Rutin"
                :value="props.summary.needs_check"
                suffix="kotak"
                :tone="props.summary.needs_check > 0 ? 'warning' : 'success'"
                description="Melewati jadwal inspeksi berkala"
                :icon="ClockCircleOutlined"
            />
        </a-col>
        <a-col :xs="24" :sm="24" :md="8">
            <StatCard
                title="Perlu Isi Ulang"
                :value="props.summary.needs_refill"
                suffix="kotak"
                :tone="props.summary.needs_refill > 0 ? 'danger' : 'success'"
                description="Isi kurang dari standar atau kondisi rusak"
                :icon="WarningOutlined"
            />
        </a-col>
    </a-row>

    <!-- Filter Bar -->
    <a-card :bordered="false" class="mb-4 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex w-full flex-wrap items-center gap-2.5 sm:w-auto">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari nama, kode, lokasi, atau PIC..."
                    class="w-full sm:w-72"
                    @press-enter="applyFilters"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

                <div class="w-full overflow-x-auto pb-0.5 sm:w-auto sm:pb-0">
                    <a-segmented
                        v-model:value="filterState.status"
                        :options="[
                            { label: 'Semua', value: 'all' },
                            { label: 'Perlu Cek', value: 'needs_check' },
                            { label: 'Perlu Isi Ulang', value: 'needs_refill' },
                            { label: 'Lengkap', value: 'good' },
                        ]"
                        @change="applyFilters"
                    />
                </div>
            </div>

            <a-checkbox v-model:checked="filterState.show_inactive" @change="applyFilters">
                Tampilkan Nonaktif
            </a-checkbox>
        </div>
    </a-card>

    <!-- Kit Card Grid -->
    <a-row v-if="props.kits.length > 0" :gutter="[16, 16]">
        <a-col v-for="kit in props.kits" :key="kit.id" :xs="24" :md="12" :xl="8">
            <a-card :bordered="false" class="flex h-full flex-col shadow-xs">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-mono text-slate-400">{{ kit.code }} &bull; Tipe {{ kit.kit_type }}</div>
                        <div class="truncate text-base font-semibold text-slate-900 dark:text-slate-100">
                            {{ kit.name }}
                        </div>
                        <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ kit.location }}
                        </div>
                    </div>
                    <a-tag :color="kitBadge(kit).color" class="m-0 shrink-0">
                        {{ kitBadge(kit).label }}
                    </a-tag>
                </div>

                <div class="mt-3 space-y-1.5 text-xs text-slate-600 dark:text-slate-300">
                    <div class="flex justify-between">
                        <span class="text-slate-400">PIC Area:</span>
                        <span>{{ kit.pic_name || '-' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Cek Terakhir:</span>
                        <span>{{ formatDate(kit.last_checked_at) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Jadwal Cek:</span>
                        <span>Setiap {{ kit.check_interval_days }} hari</span>
                    </div>
                </div>

                <div class="mt-3">
                    <div class="mb-1 flex justify-between text-xs">
                        <span class="text-slate-500">Kelengkapan Isi ({{ kit.items.length }} jenis)</span>
                        <span class="font-medium">{{ kitProgress(kit) }}%</span>
                    </div>
                    <a-progress
                        :percent="kitProgress(kit)"
                        :show-info="false"
                        size="small"
                        :status="kit.last_condition === 'damaged' ? 'exception' : kitProgress(kit) < 100 ? 'active' : 'success'"
                    />
                </div>

                <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <a-button
                        v-if="kit.is_active && can('first_aid_kits.inspect')"
                        size="small"
                        type="primary"
                        ghost
                        @click="openInspect(kit)"
                    >
                        <template #icon><CheckCircleOutlined /></template>
                        Cek Rutin
                    </a-button>
                    <a-button
                        v-if="kit.is_active && can('first_aid_kits.refill')"
                        size="small"
                        type="primary"
                        @click="openRefill(kit)"
                    >
                        <template #icon><InboxOutlined /></template>
                        Isi Ulang
                    </a-button>
                    <a-button size="small" @click="openDetail(kit)">
                        <template #icon><EyeOutlined /></template>
                        Detail
                    </a-button>
                </div>
            </a-card>
        </a-col>
    </a-row>

    <a-card v-else :bordered="false" class="shadow-xs">
        <EmptyState
            title="Belum ada kotak P3K yang sesuai"
            description="Tambahkan kotak P3K untuk setiap area produksi, gudang, atau kantor agar pengecekan rutin lebih teratur."
        />
    </a-card>

    <!-- Drawer 1: Tambah / Edit Kotak P3K -->
    <a-drawer
        v-model:open="kitDrawerOpen"
        :title="editingKit ? `Ubah Kotak P3K (${editingKit.code})` : 'Tambah Kotak P3K Baru'"
        :width="drawerWidth(600)"
    >
        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="16">
                    <a-form-item
                        label="Nama Kotak P3K"
                        :required="needsRequiredMark(isValidText(kitForm.name, { max: 150 }), kitErrors.name)"
                        :validate-status="kitErrors.name ? 'error' : ''"
                        :help="kitErrors.name"
                    >
                        <a-input v-model:value="kitForm.name" placeholder="Contoh: P3K Gedung Produksi A" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="8">
                    <a-form-item label="Tipe Kotak">
                        <a-select
                            v-model:value="kitForm.kit_type"
                            :options="[
                                { label: 'Tipe A', value: 'A' },
                                { label: 'Tipe B', value: 'B' },
                                { label: 'Tipe C', value: 'C' },
                                { label: 'Khusus', value: 'Khusus' },
                            ]"
                        />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item
                label="Lokasi Area Pabrik"
                :required="needsRequiredMark(isValidText(kitForm.location, { max: 150 }), kitErrors.location)"
                :validate-status="kitErrors.location ? 'error' : ''"
                :help="kitErrors.location"
            >
                <a-input v-model:value="kitForm.location" placeholder="Contoh: Lantai 1 dekat Line 2" />
            </a-form-item>

            <a-row :gutter="12">
                <a-col :xs="24" :sm="14">
                    <a-form-item label="PIC Area (Opsional)">
                        <a-input v-model:value="kitForm.pic_name" placeholder="Nama penanggung jawab area" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="10">
                    <a-form-item label="Interval Cek (Hari)">
                        <a-input-number v-model:value="kitForm.check_interval_days" :min="1" :max="365" class="w-full" />
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Catatan (Opsional)">
                <a-textarea v-model:value="kitForm.notes" :rows="2" />
            </a-form-item>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold">Daftar Isi Standar Kotak</span>
                <a-button size="small" type="dashed" @click="addKitItemLine">
                    <template #icon><PlusOutlined /></template>
                    Tambah Item
                </a-button>
            </div>

            <a-alert v-if="kitErrors.items" type="error" show-icon class="mb-3" :message="kitErrors.items" />

            <div v-if="kitForm.items.length > 0" class="flex flex-col gap-2.5">
                <div
                    v-for="(line, idx) in kitForm.items"
                    :key="idx"
                    class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-select
                                v-model:value="line.item_id"
                                show-search
                                option-filter-prop="label"
                                placeholder="Pilih obat / P3K..."
                                class="mb-2 w-full"
                                :options="
                                    props.availableItems.map((i) => ({
                                        label: `${i.name} (${i.base_unit_code})`,
                                        value: i.id,
                                    }))
                                "
                            />
                            <a-row :gutter="10">
                                <a-col :span="12">
                                    <div class="mb-1 text-xs text-slate-500">Jumlah Standar</div>
                                    <a-input-number v-model:value="line.standard_qty" :min="1" class="w-full" />
                                </a-col>
                                <a-col :span="12">
                                    <div class="mb-1 text-xs text-slate-500">Isi Awal Saat Ini</div>
                                    <a-input-number v-model:value="line.current_qty" :min="0" class="w-full" />
                                </a-col>
                            </a-row>
                        </div>
                        <a-button
                            v-if="kitForm.items.length > 0"
                            type="text"
                            danger
                            @click="kitForm.items.splice(idx, 1)"
                        >
                            <template #icon><DeleteOutlined /></template>
                        </a-button>
                    </div>
                </div>
            </div>
            <div v-else class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">
                Belum ada item di daftar isi standar. Klik <strong>Tambah Item</strong> jika ingin menambahkan obat/alat.
            </div>
        </a-form>

        <template #footer>
            <div class="flex justify-end gap-2">
                <a-button @click="kitDrawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="savingKit" @click="submitKit">Simpan</a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer 2: Cek Rutin (Inspeksi) -->
    <a-drawer
        v-model:open="inspectDrawerOpen"
        :title="inspectingKit ? `Cek Rutin: ${inspectingKit.name}` : 'Cek Rutin Kotak P3K'"
        :width="drawerWidth(620)"
    >
        <a-form v-if="inspectingKit" layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal Cek"
                        :required="needsRequiredMark(isValidDateString(inspectForm.inspected_at), inspectErrors.inspected_at)"
                        :validate-status="inspectErrors.inspected_at ? 'error' : ''"
                        :help="inspectErrors.inspected_at"
                    >
                        <a-input v-model:value="inspectForm.inspected_at" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item label="Segel / Kondisi Fisik Kotak">
                        <div class="flex items-center gap-3 pt-1">
                            <a-switch v-model:checked="inspectForm.seal_intact" />
                            <span class="text-sm">
                                {{ inspectForm.seal_intact ? 'Kotak utuh & bersih' : 'Segel terbuka / kotak rusak' }}
                            </span>
                        </div>
                    </a-form-item>
                </a-col>
            </a-row>

            <a-form-item label="Catatan Pengecekan (Opsional)">
                <a-textarea v-model:value="inspectForm.notes" :rows="2" placeholder="Contoh: Plester terpakai beberapa lembar..." />
            </a-form-item>

            <div class="mb-2 text-sm font-semibold">Cek Jumlah Isi di Dalam Kotak</div>

            <div v-if="inspectForm.items.length > 0" class="flex flex-col gap-2.5">
                <div
                    v-for="line in inspectForm.items"
                    :key="line.item_id"
                    class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                >
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ line.item_name }}</span>
                        <a-tag :color="line.actual_qty < line.standard_qty ? 'warning' : 'success'" class="m-0">
                            <template v-if="line.actual_qty < line.standard_qty">
                                Kurang {{ formatQty(line.standard_qty - line.actual_qty) }} {{ line.base_unit_code }}
                            </template>
                            <template v-else>Cukup</template>
                        </a-tag>
                    </div>
                    <a-row :gutter="[10, 8]">
                        <a-col :xs="24" :sm="8">
                            <div class="mb-1 text-xs text-slate-500">Standar</div>
                            <div class="flex h-8 items-center text-sm font-medium">
                                {{ formatQty(line.standard_qty) }} {{ line.base_unit_code }}
                            </div>
                        </a-col>
                        <a-col :xs="12" :sm="8">
                            <div class="mb-1 text-xs text-slate-500">Sisa Aktual</div>
                            <a-input-number v-model:value="line.actual_qty" :min="0" class="w-full" />
                        </a-col>
                        <a-col :xs="12" :sm="8">
                            <div class="mb-1 text-xs text-slate-500">Rusak / Exp</div>
                            <a-input-number v-model:value="line.expired_or_damaged_qty" :min="0" class="w-full" />
                        </a-col>
                    </a-row>
                </div>
            </div>
            <EmptyState
                v-else
                title="Belum ada daftar isi standar"
                description="Ubah kotak P3K terlebih dahulu untuk menambahkan isi standar."
            />
        </a-form>

        <template #footer>
            <div class="flex flex-wrap justify-end gap-2">
                <a-button @click="inspectDrawerOpen = false">Batal</a-button>
                <a-button :loading="savingInspection" @click="submitInspection(false)">
                    Simpan Hasil Cek
                </a-button>
                <a-button
                    v-if="can('first_aid_kits.refill')"
                    type="primary"
                    :loading="savingInspection"
                    @click="submitInspection(true)"
                >
                    Simpan & Lanjut Isi Ulang
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer 3: Isi Ulang Kotak P3K -->
    <a-drawer
        v-model:open="refillDrawerOpen"
        :title="refillingKit ? `Isi Ulang: ${refillingKit.name}` : 'Isi Ulang Kotak P3K'"
        :width="drawerWidth(600)"
    >
        <a-alert
            type="info"
            show-icon
            class="mb-4"
            message="Isi ulang akan otomatis mengurangi stok gudang klinik sesuai jumlah yang dimasukkan."
        />

        <a-form layout="vertical">
            <a-row :gutter="12">
                <a-col :xs="24" :sm="10">
                    <a-form-item
                        label="Tanggal Isi Ulang"
                        :required="needsRequiredMark(isValidDateString(refillForm.refilled_at), refillErrors.refilled_at)"
                        :validate-status="refillErrors.refilled_at ? 'error' : ''"
                        :help="refillErrors.refilled_at"
                    >
                        <a-input v-model:value="refillForm.refilled_at" type="date" />
                    </a-form-item>
                </a-col>
                <a-col :xs="24" :sm="14">
                    <a-form-item label="Catatan (Opsional)">
                        <a-input v-model:value="refillForm.notes" placeholder="Contoh: Isi ulang hasil cek rutin" />
                    </a-form-item>
                </a-col>
            </a-row>

            <div class="mb-2 flex items-center justify-between">
                <span class="text-sm font-semibold">Barang yang Dimasukkan ke Kotak</span>
                <a-button size="small" type="dashed" @click="addRefillLine">
                    <template #icon><PlusOutlined /></template>
                    Tambah Item
                </a-button>
            </div>

            <a-alert v-if="refillErrors.items" type="error" show-icon class="mb-3" :message="refillErrors.items" />

            <div class="flex flex-col gap-2.5">
                <div
                    v-for="(line, idx) in refillForm.items"
                    :key="idx"
                    class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                >
                    <div class="flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <a-select
                                v-model:value="line.item_id"
                                show-search
                                option-filter-prop="label"
                                placeholder="Pilih barang..."
                                class="mb-2 w-full"
                                :options="
                                    props.availableItems.map((i) => ({
                                        label: `${i.name} (stok klinik: ${formatQty(i.available_stock)} ${i.base_unit_code})`,
                                        value: i.id,
                                    }))
                                "
                            />
                            <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                                <div class="w-32 sm:w-36">
                                    <a-input-number v-model:value="line.qty" :min="0.01" class="w-full" />
                                </div>
                                <span class="text-xs text-slate-500">
                                    {{ getAvailableItemMeta(line.item_id)?.base_unit_code || '' }}
                                    <template v-if="line.shortage_hint > 0">
                                        (kurang {{ formatQty(line.shortage_hint) }})
                                    </template>
                                </span>
                            </div>
                            <div
                                v-if="
                                    line.item_id &&
                                    getAvailableItemMeta(line.item_id) &&
                                    line.qty > (getAvailableItemMeta(line.item_id)?.available_stock ?? 0)
                                "
                                class="mt-1.5 text-xs text-rose-600"
                            >
                                Stok klinik tidak cukup (tersedia
                                {{ formatQty(getAvailableItemMeta(line.item_id)?.available_stock ?? 0) }}
                                {{ getAvailableItemMeta(line.item_id)?.base_unit_code }}). Ambil stok dulu di menu Ambil Stok.
                            </div>
                        </div>

                        <a-button
                            v-if="refillForm.items.length > 1"
                            type="text"
                            danger
                            @click="refillForm.items.splice(idx, 1)"
                        >
                            <template #icon><DeleteOutlined /></template>
                        </a-button>
                    </div>
                </div>
            </div>
        </a-form>

        <template #footer>
            <div class="flex flex-wrap justify-end gap-2">
                <a-button @click="refillDrawerOpen = false">Batal</a-button>
                <a-button type="primary" :loading="savingRefill" @click="submitRefill">
                    Simpan Isi Ulang & Potong Stok Klinik
                </a-button>
            </div>
        </template>
    </a-drawer>

    <!-- Drawer 4: Detail & Riwayat -->
    <a-drawer
        v-model:open="detailDrawerOpen"
        :title="detailKit ? `${detailKit.name} (${detailKit.code})` : 'Detail Kotak P3K'"
        :width="drawerWidth(620)"
    >
        <template #extra>
            <ExportMenuButton
                v-if="detailKit"
                size="small"
                :label="isPhone ? 'Ekspor' : 'Ekspor Kotak Ini'"
                report-type="first_aid_kits"
                :params="{ kit_id: detailKit.id }"
            />
        </template>
        <template v-if="detailKit">
            <a-descriptions :column="isPhone ? 1 : 2" bordered size="small" class="mb-4">
                <a-descriptions-item label="Lokasi" :span="isPhone ? 1 : 2">{{ detailKit.location }}</a-descriptions-item>
                <a-descriptions-item label="PIC Area">{{ detailKit.pic_name || '-' }}</a-descriptions-item>
                <a-descriptions-item label="Jadwal Cek">Setiap {{ detailKit.check_interval_days }} hari</a-descriptions-item>
                <a-descriptions-item label="Cek Terakhir">{{ formatDate(detailKit.last_checked_at) }}</a-descriptions-item>
                <a-descriptions-item label="Status">
                    <a-tag :color="kitBadge(detailKit).color">{{ kitBadge(detailKit).label }}</a-tag>
                </a-descriptions-item>
            </a-descriptions>

            <a-tabs>
                <a-tab-pane key="items" tab="Isi Saat Ini">
                    <a-table
                        :data-source="detailKit.items"
                        :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                        row-key="id"
                        size="small"
                        :scroll="{ x: 420 }"
                        :columns="[
                            { title: 'Barang', dataIndex: 'item_name', key: 'item_name' },
                            { title: 'Standar', key: 'std', width: 100 },
                            { title: 'Saat Ini', key: 'cur', width: 100 },
                            { title: 'Status', key: 'status', width: 110 },
                        ]"
                    >
                        <template #bodyCell="{ column, record }">
                            <template v-if="column.key === 'std'">
                                {{ formatQty(record.standard_qty) }} {{ record.base_unit_code }}
                            </template>
                            <template v-else-if="column.key === 'cur'">
                                {{ formatQty(record.current_qty) }} {{ record.base_unit_code }}
                            </template>
                            <template v-else-if="column.key === 'status'">
                                <a-tag :color="record.shortage_qty > 0 ? 'warning' : 'success'">
                                    {{ record.shortage_qty > 0 ? `Kurang ${formatQty(record.shortage_qty)}` : 'Cukup' }}
                                </a-tag>
                            </template>
                        </template>
                    </a-table>
                </a-tab-pane>

                <a-tab-pane key="inspections" tab="Riwayat Cek Rutin">
                    <div v-if="detailKit.recent_inspections.length > 0" class="flex flex-col gap-3">
                        <div
                            v-for="insp in detailKit.recent_inspections"
                            :key="insp.id"
                            class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                        >
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-medium">{{ formatDate(insp.inspected_at) }}</div>
                                <a-tag :color="insp.box_condition === 'good' ? 'success' : insp.box_condition === 'damaged' ? 'error' : 'warning'">
                                    {{ insp.box_condition === 'good' ? 'Lengkap' : insp.box_condition === 'damaged' ? 'Rusak' : 'Perlu Isi Ulang' }}
                                </a-tag>
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">
                                Dicek oleh {{ insp.inspector_name }} &bull; Segel: {{ insp.seal_intact ? 'Utuh' : 'Rusak/Terbuka' }}
                            </div>
                            <div v-if="insp.notes" class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ insp.notes }}</div>
                        </div>
                    </div>
                    <EmptyState v-else title="Belum ada riwayat cek" description="Hasil pengecekan rutin akan tercatat di sini." />
                </a-tab-pane>

                <a-tab-pane key="refills" tab="Riwayat Isi Ulang">
                    <div v-if="detailKit.recent_refills.length > 0" class="flex flex-col gap-3">
                        <div
                            v-for="refill in detailKit.recent_refills"
                            :key="refill.id"
                            class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                        >
                            <div class="flex items-center justify-between">
                                <div class="text-sm font-medium">{{ formatDate(refill.refilled_at) }}</div>
                                <span class="font-mono text-xs text-slate-400">{{ refill.issue_number }}</span>
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">Diisi oleh {{ refill.refiller_name }}</div>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <a-tag v-for="ri in refill.items" :key="ri.id" color="blue" class="m-0">
                                    {{ ri.item_name }}: +{{ formatQty(ri.qty) }} {{ ri.base_unit_code }}
                                </a-tag>
                            </div>
                            <div v-if="refill.notes" class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ refill.notes }}</div>
                        </div>
                    </div>
                    <EmptyState v-else title="Belum ada riwayat isi ulang" description="Setiap pengisian ulang dari stok klinik akan tercatat di sini." />
                </a-tab-pane>
            </a-tabs>
        </template>

        <template v-if="detailKit" #footer>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <template v-if="can('first_aid_kits.manage')">
                    <a-popconfirm
                        v-if="!detailKit.has_history"
                        title="Hapus kotak P3K ini?"
                        ok-text="Ya, Hapus"
                        cancel-text="Batal"
                        ok-type="danger"
                        @confirm="deleteFromDetail"
                    >
                        <a-button type="primary" danger>
                            <template #icon><DeleteOutlined /></template>
                            Hapus
                        </a-button>
                    </a-popconfirm>
                    <a-button v-else type="primary" danger @click="openForceDeleteKit(detailKit)">
                        <template #icon><DeleteOutlined /></template>
                        Hapus
                    </a-button>
                </template>
                <span v-else />

                <div class="flex items-center gap-2">
                    <a-button @click="detailDrawerOpen = false">Tutup</a-button>
                    <a-button
                        v-if="can('first_aid_kits.manage')"
                        type="primary"
                        @click="openEditFromDetail"
                    >
                        <template #icon><EditOutlined /></template>
                        Edit Kotak
                    </a-button>
                </div>
            </div>
        </template>
    </a-drawer>

    <!-- Force Delete Kotak P3K Modal -->
    <a-modal
        v-model:open="forceDeleteKitModalOpen"
        title="Hapus Kotak P3K?"
        :width="modalWidth(500)"
        :confirm-loading="deletingKit"
        ok-text="Ya, Hapus"
        ok-type="danger"
        cancel-text="Batal"
        @ok="confirmForceDeleteKit"
    >
        <a-alert
            type="error"
            show-icon
            class="mt-3 mb-3"
            message="Tindakan ini tidak dapat dibatalkan!"
            :description="`Menghapus &quot;${forceDeleteKitTarget?.name ?? ''}&quot; akan menghapus kotak P3K, daftar isi standar, riwayat cek rutin, dan riwayat isi ulang kotak tersebut.`"
        />
        <p class="m-0 text-xs text-slate-600 dark:text-slate-300">
            Stok obat/barang di gudang klinik <strong>tetap aman</strong> dan tidak ikut terhapus.
        </p>
    </a-modal>
</template>
