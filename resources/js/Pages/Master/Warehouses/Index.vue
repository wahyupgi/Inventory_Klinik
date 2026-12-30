<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    DeleteOutlined,
    EditOutlined,
    EnvironmentOutlined,
    PlusOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import {
    isValidCode,
    isValidOption,
    isValidText,
    needsRequiredMark,
    STORAGE_ZONE_VALUES,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { StorageLocationRecord, Warehouse } from '@/Types';

const props = defineProps<{
    warehouse: Warehouse | null;
    locations: StorageLocationRecord[];
    filters: {
        search: string;
        zone_type: string;
        status: string;
    };
}>();

const { can } = usePermissions();

const filterState = reactive({
    search: props.filters.search || '',
    zone_type: props.filters.zone_type || '',
    status: props.filters.status || 'all',
});

const warehouseModalOpen = ref(false);
const warehouseSubmitting = ref(false);
const warehouseErrors = ref<Record<string, string>>({});
const warehouseForm = reactive({
    name: '',
    address: '',
});

useAutoClearErrors(warehouseErrors, {
    name: () => warehouseForm.name,
});

const locationModalOpen = ref(false);
const editingLocation = ref<StorageLocationRecord | null>(null);
const locationSubmitting = ref(false);
const locationErrors = ref<Record<string, string>>({});
const locationForm = reactive({
    warehouse_id: props.warehouse?.id ?? 0,
    code: '',
    name: '',
    zone_type: 'medicine',
    description: '',
    is_active: true,
});

useAutoClearErrors(locationErrors, {
    code: () => locationForm.code,
    name: () => locationForm.name,
    zone_type: () => locationForm.zone_type,
});

const zoneOptions = [
    { label: 'Obat-obatan', value: 'medicine', color: 'blue' },
    { label: 'BMHP', value: 'bmhp', color: 'cyan' },
    { label: 'Alat Kesehatan', value: 'equipment', color: 'purple' },
    { label: 'Barang Klinik', value: 'clinic_supply', color: 'green' },
    { label: 'Suhu Dingin (2–8°C)', value: 'cold_chain', color: 'geekblue' },
    { label: 'Karantina / Expired', value: 'quarantine', color: 'red' },
    { label: 'Umum', value: 'general', color: 'default' },
];

const zoneMeta = Object.fromEntries(zoneOptions.map((z) => [z.value, z]));

const columns = [
    { title: 'Kode Rak', dataIndex: 'code', key: 'code', width: 170 },
    { title: 'Nama Lokasi', dataIndex: 'name', key: 'name', width: 220 },
    { title: 'Zona', key: 'zone_type', width: 160 },
    { title: 'Deskripsi', dataIndex: 'description', key: 'description' },
    { title: 'Batch', dataIndex: 'batches_count', key: 'batches_count', width: 90 },
    { title: 'Status', key: 'status', width: 100 },
    { title: 'Aksi', key: 'actions', width: 150 },
];

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function applyFilters(): void {
    router.get(
        route('master.warehouses.index'),
        {
            search: filterState.search || undefined,
            zone_type: filterState.zone_type || undefined,
            status: filterState.status,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function resetFilters(): void {
    filterState.search = '';
    filterState.zone_type = '';
    filterState.status = 'all';
    applyFilters();
}

function openEditWarehouse(): void {
    if (!props.warehouse) return;
    warehouseErrors.value = {};
    warehouseForm.name = props.warehouse.name;
    warehouseForm.address = props.warehouse.address || '';
    warehouseModalOpen.value = true;
}

function submitWarehouse(): void {
    if (!props.warehouse) return;
    warehouseSubmitting.value = true;
    warehouseErrors.value = {};

    router.put(route('master.warehouses.update', props.warehouse.id), warehouseForm, {
        preserveScroll: true,
        onSuccess: () => {
            warehouseModalOpen.value = false;
        },
        onError: (errors) => {
            warehouseErrors.value = errors;
        },
        onFinish: () => {
            warehouseSubmitting.value = false;
        },
    });
}

function openCreateLocation(): void {
    if (!props.warehouse) return;
    editingLocation.value = null;
    locationErrors.value = {};
    locationForm.warehouse_id = props.warehouse.id;
    locationForm.code = '';
    locationForm.name = '';
    locationForm.zone_type = 'medicine';
    locationForm.description = '';
    locationForm.is_active = true;
    locationModalOpen.value = true;
}

function openEditLocation(record: StorageLocationRecord): void {
    editingLocation.value = record;
    locationErrors.value = {};
    locationForm.warehouse_id = record.warehouse_id;
    locationForm.code = record.code;
    locationForm.name = record.name;
    locationForm.zone_type = record.zone_type || 'general';
    locationForm.description = record.description || '';
    locationForm.is_active = record.is_active;
    locationModalOpen.value = true;
}

function submitLocation(): void {
    locationSubmitting.value = true;
    locationErrors.value = {};

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            locationModalOpen.value = false;
        },
        onError: (errors: Record<string, string>) => {
            locationErrors.value = errors;
        },
        onFinish: () => {
            locationSubmitting.value = false;
        },
    };

    if (editingLocation.value) {
        router.put(route('master.warehouses.locations.update', editingLocation.value.id), locationForm, options);
    } else {
        router.post(route('master.warehouses.locations.store'), locationForm, options);
    }
}

function toggleLocation(record: StorageLocationRecord): void {
    router.patch(route('master.warehouses.locations.toggle-status', record.id), {}, { preserveScroll: true });
}

function deleteLocation(record: StorageLocationRecord): void {
    router.delete(route('master.warehouses.locations.destroy', record.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Gudang & Lokasi Rak" />

        <PageHeader
            title="Gudang & Lokasi Penyimpanan"
            subtitle="V1 mengelola 1 gudang utama klinik dengan struktur siap diperluas ke multi-warehouse."
        />

        <!-- Active Warehouse Card -->
        <a-card v-if="props.warehouse" :bordered="false" class="mb-5 shadow-xs">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-xl text-blue-600 dark:bg-blue-950/60 dark:text-blue-300"
                    >
                        <EnvironmentOutlined />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="m-0 text-base font-semibold text-slate-900 dark:text-slate-100">
                                {{ props.warehouse.name }}
                            </h2>
                            <a-tag color="blue">{{ props.warehouse.code }}</a-tag>
                            <a-tag v-if="props.warehouse.is_default" color="blue">Gudang Utama</a-tag>
                        </div>
                        <p class="mt-1 mb-0 text-sm text-slate-500 dark:text-slate-400">
                            {{ props.warehouse.address || 'Alamat belum diatur.' }}
                        </p>
                    </div>
                </div>
                <a-button v-if="can('warehouses.manage')" @click="openEditWarehouse">
                    <template #icon><EditOutlined /></template>
                    Edit Profil Gudang
                </a-button>
            </div>
        </a-card>

        <!-- Storage Locations Table -->
        <a-card title="Rak & Lokasi Penyimpanan" :bordered="false" class="shadow-xs">
            <template #extra>
                <a-button
                    v-if="can('warehouses.manage') && props.warehouse"
                    type="primary"
                    @click="openCreateLocation"
                >
                    <template #icon><PlusOutlined /></template>
                    Tambah Rak
                </a-button>
            </template>

            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari kode atau nama rak..."
                    class="w-full sm:w-64"
                    @press-enter="applyFilters"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

                <a-select
                    v-model:value="filterState.zone_type"
                    class="w-full sm:w-48"
                    @change="applyFilters"
                >
                    <a-select-option value="">Semua Zona</a-select-option>
                    <a-select-option v-for="z in zoneOptions" :key="z.value" :value="z.value">
                        {{ z.label }}
                    </a-select-option>
                </a-select>

                <a-select
                    v-model:value="filterState.status"
                    class="w-full sm:w-36"
                    @change="applyFilters"
                >
                    <a-select-option value="all">Semua Status</a-select-option>
                    <a-select-option value="active">Aktif</a-select-option>
                    <a-select-option value="inactive">Nonaktif</a-select-option>
                </a-select>

                <a-button type="primary" ghost @click="applyFilters">Cari</a-button>
                <a-button @click="resetFilters">
                    <template #icon><ReloadOutlined /></template>
                    Reset
                </a-button>
            </div>

            <a-table
                :columns="columns"
                :data-source="props.locations"
                row-key="id"
                :pagination="{ pageSize: 10, showSizeChanger: false, hideOnSinglePage: true }"
                :scroll="{ x: 900 }"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'code'">
                        <span class="font-mono text-xs font-semibold">{{ record.code }}</span>
                    </template>
                    <template v-else-if="column.key === 'zone_type'">
                        <a-tag :color="zoneMeta[record.zone_type || 'general']?.color || 'default'">
                            {{ zoneMeta[record.zone_type || 'general']?.label || record.zone_type }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'description'">
                        <span class="text-xs text-slate-500">{{ record.description || '-' }}</span>
                    </template>
                    <template v-else-if="column.key === 'status'">
                        <a-tag :color="record.is_active ? 'success' : 'default'">
                            {{ record.is_active ? 'Aktif' : 'Nonaktif' }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'actions'">
                        <div v-if="can('warehouses.manage')" class="flex items-center gap-1">
                            <a-tooltip title="Edit">
                                <a-button type="text" size="small" @click="openEditLocation(record)">
                                    <template #icon><EditOutlined /></template>
                                </a-button>
                            </a-tooltip>
                            <a-switch
                                :checked="record.is_active"
                                size="small"
                                @change="toggleLocation(record)"
                            />
                            <a-popconfirm
                                title="Hapus lokasi rak ini?"
                                ok-text="Ya, Hapus"
                                cancel-text="Batal"
                                ok-type="danger"
                                @confirm="deleteLocation(record)"
                            >
                                <a-tooltip title="Hapus">
                                    <a-button type="text" size="small" danger>
                                        <template #icon><DeleteOutlined /></template>
                                    </a-button>
                                </a-tooltip>
                            </a-popconfirm>
                        </div>
                    </template>
                </template>
            </a-table>
        </a-card>

        <!-- Edit Warehouse Modal -->
        <a-modal
            v-model:open="warehouseModalOpen"
            title="Edit Profil Gudang"
            :confirm-loading="warehouseSubmitting"
            ok-text="Simpan"
            cancel-text="Batal"
            @ok="submitWarehouse"
        >
            <a-form :model="warehouseForm" layout="vertical" class="mt-4" @finish="submitWarehouse">
                <a-form-item
                    label="Nama Gudang"
                    :required="needsRequiredMark(isValidText(warehouseForm.name, { max: 150 }), warehouseErrors.name)"
                    :validate-status="warehouseErrors.name ? 'error' : ''"
                    :help="warehouseErrors.name"
                >
                    <a-input v-model:value="warehouseForm.name" />
                </a-form-item>
                <a-form-item label="Alamat / Lokasi Gedung">
                    <a-textarea v-model:value="warehouseForm.address" :rows="3" />
                </a-form-item>
            </a-form>
        </a-modal>

        <!-- Create / Edit Location Modal -->
        <a-modal
            v-model:open="locationModalOpen"
            :title="editingLocation ? 'Edit Lokasi Rak' : 'Tambah Lokasi Rak'"
            :confirm-loading="locationSubmitting"
            ok-text="Simpan"
            cancel-text="Batal"
            @ok="submitLocation"
        >
            <a-form :model="locationForm" layout="vertical" class="mt-4" @finish="submitLocation">
                <a-row :gutter="12">
                    <a-col :span="10">
                        <a-form-item
                            label="Kode Rak"
                            :required="needsRequiredMark(isValidCode(locationForm.code, 50), locationErrors.code)"
                            :validate-status="locationErrors.code ? 'error' : ''"
                            :help="locationErrors.code"
                        >
                            <a-input v-model:value="locationForm.code" placeholder="RAK-EMERGENSI" />
                        </a-form-item>
                    </a-col>
                    <a-col :span="14">
                        <a-form-item
                            label="Zona Penyimpanan"
                            :required="needsRequiredMark(isValidOption(locationForm.zone_type, STORAGE_ZONE_VALUES), locationErrors.zone_type)"
                        >
                            <a-select v-model:value="locationForm.zone_type">
                                <a-select-option v-for="z in zoneOptions" :key="z.value" :value="z.value">
                                    {{ z.label }}
                                </a-select-option>
                            </a-select>
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-form-item
                    label="Nama Lokasi"
                    :required="needsRequiredMark(isValidText(locationForm.name, { max: 150 }), locationErrors.name)"
                    :validate-status="locationErrors.name ? 'error' : ''"
                    :help="locationErrors.name"
                >
                    <a-input v-model:value="locationForm.name" placeholder="Rak Obat Emergensi" />
                </a-form-item>

                <a-form-item label="Deskripsi">
                    <a-textarea v-model:value="locationForm.description" :rows="2" />
                </a-form-item>
            </a-form>
        </a-modal>
</template>
