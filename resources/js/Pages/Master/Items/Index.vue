<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    DeleteOutlined,
    EditOutlined,
    EyeOutlined,
    PlusOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import type { TableProps } from 'ant-design-vue';
import PageHeader from '@/Components/PageHeader.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    clearErrorKey,
    isPositiveId,
    isValidCode,
    isValidNumber,
    isValidOption,
    isValidText,
    ITEM_TYPE_VALUES,
    needsRequiredMark,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    CategoryRef,
    ItemRecord,
    ItemTypeValue,
    ItemUnitConversionRecord,
    PaginatedResponse,
    UnitRef,
} from '@/Types';

const props = defineProps<{
    items: PaginatedResponse<ItemRecord>;
    categories: CategoryRef[];
    units: UnitRef[];
    skuSuggestions: Record<ItemTypeValue, string>;
    filters: {
        search: string;
        item_type: string;
        category_id: number | null;
        status: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isPhone, isMobile, drawerWidth, modalWidth } = useBreakpoint();

const filterState = reactive({
    search: props.filters.search || '',
    item_type: props.filters.item_type || '',
    category_id: props.filters.category_id ?? undefined,
    status: props.filters.status || 'all',
});

const drawerOpen = ref(false);
const detailDrawerOpen = ref(false);
const editingItem = ref<ItemRecord | null>(null);
const selectedItem = ref<ItemRecord | null>(null);
const submitting = ref(false);
const forceDeleteModalOpen = ref(false);
const forceDeleteTarget = ref<ItemRecord | null>(null);
const forceDeleting = ref(false);
const formErrors = ref<Record<string, string>>({});

const form = reactive({
    sku: '',
    barcode: '',
    name: '',
    generic_name: '',
    item_type: 'medicine' as ItemTypeValue,
    category_id: undefined as number | undefined,
    base_unit_id: undefined as number | undefined,
    track_batch: true,
    track_expiry: true,
    min_stock: 0,
    max_stock: null as number | null,
    storage_requirement: '',
    description: '',
    is_active: true,
    unit_conversions: [] as Array<{ from_unit_id: number | undefined; conversion_factor: number }>,
});

useAutoClearErrors(formErrors, {
    item_type: () => form.item_type,
    category_id: () => form.category_id,
    sku: () => form.sku,
    barcode: () => form.barcode,
    name: () => form.name,
    generic_name: () => form.generic_name,
    base_unit_id: () => form.base_unit_id,
    min_stock: () => form.min_stock,
    max_stock: () => form.max_stock,
    track_batch: () => form.track_batch,
    storage_requirement: () => form.storage_requirement,
});

watch(
    [() => form.min_stock, () => form.max_stock],
    ([minStock, maxStock]) => {
        if (
            formErrors.value.max_stock &&
            (maxStock === null || maxStock === undefined || Number(maxStock) >= Number(minStock))
        ) {
            clearErrorKey(formErrors, 'max_stock');
        }
    }
);

const itemTypeOptions = [
    { label: 'Obat-obatan', value: 'medicine' },
    { label: 'BMHP', value: 'bmhp' },
    { label: 'Alat Kesehatan', value: 'equipment' },
    { label: 'Barang Klinik', value: 'clinic_supply' },
];

const typeMeta: Record<ItemTypeValue, { label: string; color: string }> = {
    medicine: { label: 'Obat', color: 'blue' },
    bmhp: { label: 'BMHP', color: 'cyan' },
    equipment: { label: 'Alkes', color: 'purple' },
    clinic_supply: { label: 'Barang Klinik', color: 'green' },
};

const filteredFormCategories = computed(() =>
    props.categories.filter((c) => c.item_type === form.item_type)
);

const conversionUnitOptions = computed(() =>
    props.units
        .filter((u) => u.id !== form.base_unit_id)
        .map((u) => ({ label: `${u.code} - ${u.name}`, value: u.id }))
);

const selectedBaseUnitCode = computed(
    () => props.units.find((u) => u.id === form.base_unit_id)?.code || 'Unit Dasar'
);

const columns = computed(() => [
    { title: 'SKU / Barcode', dataIndex: 'sku', key: 'sku', sorter: true, width: 150 },
    { title: 'Nama Barang', dataIndex: 'name', key: 'name', sorter: true, width: 240 },
    { title: 'Tipe / Kategori', key: 'category', width: 170 },
    { title: 'Satuan', key: 'unit', width: 120 },
    { title: 'Pelacakan', key: 'tracking', width: 135 },
    { title: 'Stok / Min', dataIndex: 'min_stock', key: 'stock', sorter: true, width: 145 },
    { title: 'Status', key: 'status', width: 100 },
    { title: 'Aksi', key: 'actions', width: 170, fixed: isPhone.value ? undefined : ('right' as const) },
]);

function applyFilters(extra: Record<string, unknown> = {}): void {
    router.get(
        route('master.items.index'),
        {
            search: filterState.search || undefined,
            item_type: filterState.item_type || undefined,
            category_id: filterState.category_id || undefined,
            status: filterState.status,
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
    filterState.item_type = '';
    filterState.category_id = undefined;
    filterState.status = 'all';
    applyFilters({ page: 1, search: undefined, item_type: undefined, category_id: undefined, status: 'all' });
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

function handleItemTypeChange(value: ItemTypeValue): void {
    form.category_id = undefined;
    if (!editingItem.value) {
        form.sku = props.skuSuggestions[value] || '';
        if (value === 'equipment' || value === 'clinic_supply') {
            form.track_batch = false;
            form.track_expiry = false;
        } else {
            form.track_batch = true;
            form.track_expiry = true;
        }
    }
}

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function openCreate(): void {
    editingItem.value = null;
    formErrors.value = {};
    form.item_type = 'medicine';
    form.sku = props.skuSuggestions.medicine || '';
    form.barcode = '';
    form.name = '';
    form.generic_name = '';
    form.category_id = props.categories.find((c) => c.item_type === 'medicine')?.id;
    form.base_unit_id = props.units[0]?.id;
    form.track_batch = true;
    form.track_expiry = true;
    form.min_stock = 0;
    form.max_stock = null;
    form.storage_requirement = '';
    form.description = '';
    form.is_active = true;
    form.unit_conversions = [];
    drawerOpen.value = true;
}

function openEdit(record: ItemRecord): void {
    editingItem.value = record;
    formErrors.value = {};
    form.item_type = record.item_type;
    form.sku = record.sku;
    form.barcode = record.barcode || '';
    form.name = record.name;
    form.generic_name = record.generic_name || '';
    form.category_id = record.category_id;
    form.base_unit_id = record.base_unit_id;
    form.track_batch = record.track_batch;
    form.track_expiry = record.track_expiry;
    form.min_stock = record.min_stock;
    form.max_stock = record.max_stock;
    form.storage_requirement = record.storage_requirement || '';
    form.description = record.description || '';
    form.is_active = record.is_active;
    form.unit_conversions = record.unit_conversions.map((c: ItemUnitConversionRecord) => ({
        from_unit_id: c.from_unit_id ?? undefined,
        conversion_factor: c.conversion_factor,
    }));
    drawerOpen.value = true;
}

function openDetail(record: ItemRecord): void {
    selectedItem.value = record;
    detailDrawerOpen.value = true;
}

function addConversionRow(): void {
    form.unit_conversions.push({ from_unit_id: undefined, conversion_factor: 1 });
}

function removeConversionRow(index: number): void {
    form.unit_conversions.splice(index, 1);
}

function useSuggestedSku(): void {
    form.sku = props.skuSuggestions[form.item_type] || '';
}

function submitForm(): void {
    submitting.value = true;
    formErrors.value = {};

    const payload = {
        ...form,
        unit_conversions: form.unit_conversions.filter((c) => c.from_unit_id !== undefined),
    };

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            drawerOpen.value = false;
        },
        onError: (errors: Record<string, string>) => {
            formErrors.value = errors;
        },
        onFinish: () => {
            submitting.value = false;
        },
    };

    if (editingItem.value) {
        router.put(route('master.items.update', editingItem.value.id), payload, options);
    } else {
        router.post(route('master.items.store'), payload, options);
    }
}

function toggleStatus(record: ItemRecord): void {
    router.patch(route('master.items.toggle-status', record.id), {}, { preserveScroll: true });
}

function deleteItem(record: ItemRecord): void {
    router.delete(route('master.items.destroy', record.id), { preserveScroll: true });
}

function openForceDelete(record: ItemRecord): void {
    forceDeleteTarget.value = record;
    forceDeleteModalOpen.value = true;
}

function confirmForceDelete(): void {
    if (!forceDeleteTarget.value) return;
    forceDeleting.value = true;
    router.delete(route('master.items.force-destroy', forceDeleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            forceDeleteModalOpen.value = false;
            forceDeleteTarget.value = null;
        },
        onFinish: () => {
            forceDeleting.value = false;
        },
    });
}

function isLowStock(record: ItemRecord): boolean {
    return record.min_stock > 0 && record.total_stock <= record.min_stock;
}
</script>

<template>
    <Head title="Master Data Barang" />

        <PageHeader
            title="Master Data Barang"
            subtitle="Kelola obat-obatan, BMHP, alat kesehatan, satuan dasar, konversi, dan aturan pelacakan batch/expired."
        >
            <template #actions>
                <a-button v-if="can('items.create')" type="primary" @click="openCreate">
                    <template #icon><PlusOutlined /></template>
                    Tambah Barang
                </a-button>
            </template>
        </PageHeader>

        <a-card :bordered="false" class="shadow-xs">
            <!-- Filters -->
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari SKU, barcode, nama, atau generik..."
                    class="w-full sm:w-72"
                    @press-enter="applyFilters({ page: 1 })"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

                <a-select
                    v-model:value="filterState.item_type"
                    placeholder="Semua Tipe"
                    class="w-full sm:w-40"
                    @change="applyFilters({ page: 1 })"
                >
                    <a-select-option value="">Semua Tipe</a-select-option>
                    <a-select-option v-for="opt in itemTypeOptions" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
                    </a-select-option>
                </a-select>

                <a-select
                    v-model:value="filterState.category_id"
                    allow-clear
                    show-search
                    option-filter-prop="label"
                    placeholder="Semua Kategori"
                    class="w-full sm:w-48"
                    @change="applyFilters({ page: 1 })"
                >
                    <a-select-option
                        v-for="cat in props.categories"
                        :key="cat.id"
                        :value="cat.id"
                        :label="cat.name"
                    >
                        {{ cat.name }}
                    </a-select-option>
                </a-select>

                <a-select
                    v-model:value="filterState.status"
                    class="w-full sm:w-36"
                    @change="applyFilters({ page: 1 })"
                >
                    <a-select-option value="all">Semua Status</a-select-option>
                    <a-select-option value="active">Aktif</a-select-option>
                    <a-select-option value="inactive">Nonaktif</a-select-option>
                </a-select>

                <div class="flex w-full items-center gap-2 sm:w-auto">
                    <a-button type="primary" ghost @click="applyFilters({ page: 1 })">Cari</a-button>
                    <a-button @click="resetFilters">
                        <template #icon><ReloadOutlined /></template>
                        Reset
                    </a-button>
                </div>
            </div>

            <a-table
                :columns="columns"
                :data-source="props.items.data"
                row-key="id"
                :size="isMobile ? 'small' : 'middle'"
                :scroll="{ x: 1120 }"
                :pagination="{
                    current: props.items.current_page,
                    pageSize: props.items.per_page,
                    total: props.items.total,
                    showSizeChanger: false,
                    showTotal: (total: number) => `Total ${total} barang`,
                }"
                @change="handleTableChange"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'sku'">
                        <div class="font-mono text-xs font-semibold text-slate-800 dark:text-slate-100">
                            {{ record.sku }}
                        </div>
                        <div v-if="record.barcode" class="font-mono text-[11px] text-slate-400">
                            {{ record.barcode }}
                        </div>
                    </template>

                    <template v-else-if="column.key === 'name'">
                        <div class="font-medium text-slate-900 dark:text-slate-100">
                            {{ record.name }}
                        </div>
                        <div v-if="record.generic_name" class="text-xs text-slate-500">
                            {{ record.generic_name }}
                        </div>
                    </template>

                    <template v-else-if="column.key === 'category'">
                        <a-tag :color="typeMeta[record.item_type as ItemTypeValue]?.color || 'default'">
                            {{ typeMeta[record.item_type as ItemTypeValue]?.label || record.item_type }}
                        </a-tag>
                        <div class="mt-1 text-xs text-slate-500">
                            {{ record.category?.name || '-' }}
                        </div>
                    </template>

                    <template v-else-if="column.key === 'unit'">
                        <div class="font-medium">{{ record.base_unit?.code || '-' }}</div>
                        <div
                            v-if="record.unit_conversions.length > 0"
                            class="text-[11px] text-blue-600 dark:text-blue-400"
                        >
                            +{{ record.unit_conversions.length }} konversi
                        </div>
                    </template>

                    <template v-else-if="column.key === 'tracking'">
                        <div class="flex flex-wrap gap-1">
                            <a-tag v-if="record.track_batch" color="blue">Batch</a-tag>
                            <a-tag v-if="record.track_expiry" color="orange">FEFO</a-tag>
                            <span v-if="!record.track_batch && !record.track_expiry" class="text-xs text-slate-400">
                                Non-batch
                            </span>
                        </div>
                    </template>

                    <template v-else-if="column.key === 'stock'">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="font-semibold"
                                :class="
                                    isLowStock(record)
                                        ? 'text-amber-600 dark:text-amber-400'
                                        : 'text-slate-900 dark:text-slate-100'
                                "
                            >
                                {{ record.total_stock }}
                            </span>
                            <a-tag v-if="isLowStock(record)" color="warning">Rendah</a-tag>
                        </div>
                        <div class="text-[11px] text-slate-500">Min: {{ record.min_stock }}</div>
                    </template>

                    <template v-else-if="column.key === 'status'">
                        <a-tag :color="record.is_active ? 'success' : 'default'">
                            {{ record.is_active ? 'Aktif' : 'Nonaktif' }}
                        </a-tag>
                    </template>

                    <template v-else-if="column.key === 'actions'">
                        <div class="flex items-center gap-1">
                            <a-tooltip title="Detail">
                                <a-button type="text" size="small" @click="openDetail(record)">
                                    <template #icon><EyeOutlined /></template>
                                </a-button>
                            </a-tooltip>
                            <a-tooltip v-if="can('items.update')" title="Edit">
                                <a-button type="text" size="small" @click="openEdit(record)">
                                    <template #icon><EditOutlined /></template>
                                </a-button>
                            </a-tooltip>
                            <a-tooltip
                                v-if="can('items.deactivate')"
                                :title="record.is_active ? 'Nonaktifkan' : 'Aktifkan'"
                            >
                                <a-switch
                                    :checked="record.is_active"
                                    size="small"
                                    @change="toggleStatus(record)"
                                />
                            </a-tooltip>
                            <template v-if="!record.has_history && can('items.deactivate')">
                                <a-popconfirm
                                    title="Hapus barang ini secara permanen?"
                                    ok-text="Ya, Hapus"
                                    cancel-text="Batal"
                                    ok-type="danger"
                                    @confirm="deleteItem(record)"
                                >
                                    <a-tooltip title="Hapus">
                                        <a-button type="text" size="small" danger>
                                            <template #icon><DeleteOutlined /></template>
                                        </a-button>
                                    </a-tooltip>
                                </a-popconfirm>
                            </template>
                            <a-tooltip v-else-if="record.has_history && can('items.force_delete')" title="Hapus">
                                <a-button type="text" size="small" danger @click="openForceDelete(record)">
                                    <template #icon><DeleteOutlined /></template>
                                </a-button>
                            </a-tooltip>
                        </div>
                    </template>
                </template>
            </a-table>
        </a-card>

        <!-- Create / Edit Drawer -->
        <a-drawer
            v-model:open="drawerOpen"
            :title="editingItem ? 'Edit Data Barang' : 'Tambah Barang Baru'"
            :width="drawerWidth(640)"
            :destroy-on-close="false"
        >
            <a-form :model="form" layout="vertical" @finish="submitForm">
                <a-row :gutter="12">
                    <a-col :xs="24" :sm="12">
                        <a-form-item
                            label="Tipe Barang"
                            :required="needsRequiredMark(isValidOption(form.item_type, ITEM_TYPE_VALUES), formErrors.item_type)"
                            :validate-status="formErrors.item_type ? 'error' : ''"
                            :help="formErrors.item_type"
                        >
                            <a-select
                                v-model:value="form.item_type"
                                :options="itemTypeOptions"
                                @change="(v: any) => handleItemTypeChange(v as ItemTypeValue)"
                            />
                        </a-form-item>
                    </a-col>
                    <a-col :xs="24" :sm="12">
                        <a-form-item
                            label="Kategori"
                            :required="
                                needsRequiredMark(
                                    isPositiveId(form.category_id) &&
                                        filteredFormCategories.some((c) => c.id === form.category_id),
                                    formErrors.category_id
                                )
                            "
                            :validate-status="formErrors.category_id ? 'error' : ''"
                            :help="formErrors.category_id"
                        >
                            <a-select
                                v-model:value="form.category_id"
                                show-search
                                option-filter-prop="label"
                                placeholder="Pilih kategori"
                            >
                                <a-select-option
                                    v-for="cat in filteredFormCategories"
                                    :key="cat.id"
                                    :value="cat.id"
                                    :label="cat.name"
                                >
                                    {{ cat.code }} - {{ cat.name }}
                                </a-select-option>
                            </a-select>
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-row :gutter="12">
                    <a-col :xs="24" :sm="12">
                        <a-form-item
                            label="SKU"
                            :required="needsRequiredMark(isValidCode(form.sku, 60), formErrors.sku)"
                            :validate-status="formErrors.sku ? 'error' : ''"
                            :help="formErrors.sku"
                        >
                            <a-input v-model:value="form.sku" placeholder="OBT-0001">
                                <template v-if="!editingItem" #addonAfter>
                                    <button
                                        type="button"
                                        class="cursor-pointer border-0 bg-transparent text-xs text-blue-600"
                                        @click="useSuggestedSku"
                                    >
                                        Auto
                                    </button>
                                </template>
                            </a-input>
                        </a-form-item>
                    </a-col>
                    <a-col :xs="24" :sm="12">
                        <a-form-item
                            label="Barcode (Opsional)"
                            :validate-status="formErrors.barcode ? 'error' : ''"
                            :help="formErrors.barcode"
                        >
                            <a-input v-model:value="form.barcode" placeholder="899xxxxxxxxxx" />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-row :gutter="12">
                    <a-col :xs="24" :sm="14">
                        <a-form-item
                            label="Nama Barang"
                            :required="needsRequiredMark(isValidText(form.name, { max: 200 }), formErrors.name)"
                            :validate-status="formErrors.name ? 'error' : ''"
                            :help="formErrors.name"
                        >
                            <a-input v-model:value="form.name" placeholder="Paracetamol 500mg" />
                        </a-form-item>
                    </a-col>
                    <a-col :xs="24" :sm="10">
                        <a-form-item
                            label="Nama Generik"
                            :validate-status="formErrors.generic_name ? 'error' : ''"
                            :help="formErrors.generic_name"
                        >
                            <a-input v-model:value="form.generic_name" placeholder="Opsional" />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-row :gutter="12">
                    <a-col :xs="24" :sm="8">
                        <a-form-item
                            label="Satuan Dasar"
                            :required="needsRequiredMark(isPositiveId(form.base_unit_id), formErrors.base_unit_id)"
                            :validate-status="formErrors.base_unit_id ? 'error' : ''"
                            :help="formErrors.base_unit_id"
                        >
                            <a-select
                                v-model:value="form.base_unit_id"
                                show-search
                                option-filter-prop="label"
                                :disabled="Boolean(editingItem?.has_history)"
                            >
                                <a-select-option
                                    v-for="u in props.units"
                                    :key="u.id"
                                    :value="u.id"
                                    :label="`${u.code} ${u.name}`"
                                >
                                    {{ u.code }} - {{ u.name }}
                                </a-select-option>
                            </a-select>
                        </a-form-item>
                    </a-col>
                    <a-col :xs="12" :sm="8">
                        <a-form-item
                            label="Stok Minimum"
                            :required="needsRequiredMark(isValidNumber(form.min_stock, { min: 0 }), formErrors.min_stock)"
                            :validate-status="formErrors.min_stock ? 'error' : ''"
                            :help="formErrors.min_stock"
                        >
                            <a-input-number v-model:value="form.min_stock" :min="0" class="w-full" />
                        </a-form-item>
                    </a-col>
                    <a-col :xs="12" :sm="8">
                        <a-form-item
                            label="Stok Maksimum"
                            :validate-status="formErrors.max_stock ? 'error' : ''"
                            :help="formErrors.max_stock"
                        >
                            <a-input-number v-model:value="form.max_stock" :min="0" class="w-full" />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-row :gutter="[12, 12]" class="mb-3">
                    <a-col :xs="24" :sm="12">
                        <div class="flex items-center justify-between rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                            <div>
                                <div class="text-xs font-medium">Lacak Batch/Lot</div>
                                <div class="text-[11px] text-slate-500">Wajib nomor batch</div>
                            </div>
                            <a-switch v-model:checked="form.track_batch" />
                        </div>
                    </a-col>
                    <a-col :xs="24" :sm="12">
                        <div class="flex items-center justify-between rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                            <div>
                                <div class="text-xs font-medium">Lacak Kedaluwarsa</div>
                                <div class="text-[11px] text-slate-500">Aktifkan FEFO</div>
                            </div>
                            <a-switch v-model:checked="form.track_expiry" />
                        </div>
                    </a-col>
                </a-row>
                <div v-if="formErrors.track_batch" class="mb-3 text-xs text-rose-600">
                    {{ formErrors.track_batch }}
                </div>

                <a-form-item label="Syarat Penyimpanan" :help="formErrors.storage_requirement">
                    <a-input
                        v-model:value="form.storage_requirement"
                        placeholder="Contoh: Suhu ruang (< 30°C) / Lemari pendingin (2–8°C)"
                    />
                </a-form-item>

                <a-form-item label="Keterangan">
                    <a-textarea v-model:value="form.description" :rows="2" placeholder="Catatan opsional" />
                </a-form-item>

                <a-divider>Konversi Satuan (Opsional)</a-divider>
                <p class="mt-0 mb-3 text-xs text-slate-500">
                    Contoh: <strong>1 BOX = 100 {{ selectedBaseUnitCode }}</strong>
                </p>

                <div
                    v-for="(row, index) in form.unit_conversions"
                    :key="index"
                    class="mb-2 flex flex-wrap items-center gap-2"
                >
                    <span class="text-xs text-slate-500">1</span>
                    <a-select
                        v-model:value="row.from_unit_id"
                        placeholder="Satuan input"
                        class="min-w-[140px] flex-1"
                        :options="conversionUnitOptions"
                    />
                    <span class="text-xs text-slate-500">=</span>
                    <a-input-number
                        v-model:value="row.conversion_factor"
                        :min="0.0001"
                        :step="1"
                        class="w-24 sm:w-28"
                    />
                    <span class="min-w-12 text-xs text-slate-500">{{ selectedBaseUnitCode }}</span>
                    <a-button type="text" danger @click="removeConversionRow(index)">
                        <template #icon><DeleteOutlined /></template>
                    </a-button>
                </div>

                <a-button type="dashed" block class="mb-5" @click="addConversionRow">
                    <template #icon><PlusOutlined /></template>
                    Tambah Konversi Satuan
                </a-button>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <a-button @click="drawerOpen = false">Batal</a-button>
                    <a-button type="primary" html-type="submit" :loading="submitting">
                        {{ editingItem ? 'Simpan Perubahan' : 'Simpan Barang' }}
                    </a-button>
                </div>
            </a-form>
        </a-drawer>

        <!-- Detail Drawer -->
        <a-drawer v-model:open="detailDrawerOpen" title="Detail Barang" :width="drawerWidth(480)">
            <template v-if="selectedItem">
                <a-descriptions :column="1" bordered size="small">
                    <a-descriptions-item label="SKU">{{ selectedItem.sku }}</a-descriptions-item>
                    <a-descriptions-item label="Barcode">{{ selectedItem.barcode || '-' }}</a-descriptions-item>
                    <a-descriptions-item label="Nama Barang">{{ selectedItem.name }}</a-descriptions-item>
                    <a-descriptions-item label="Nama Generik">
                        {{ selectedItem.generic_name || '-' }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Tipe">
                        {{ typeMeta[selectedItem.item_type]?.label }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Kategori">
                        {{ selectedItem.category?.name || '-' }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Satuan Dasar">
                        {{ selectedItem.base_unit?.code }} - {{ selectedItem.base_unit?.name }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Stok Saat Ini">
                        {{ selectedItem.total_stock }} {{ selectedItem.base_unit?.code }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Stok Min / Max">
                        {{ selectedItem.min_stock }} / {{ selectedItem.max_stock ?? '-' }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Pelacakan">
                        <a-tag v-if="selectedItem.track_batch" color="blue">Batch</a-tag>
                        <a-tag v-if="selectedItem.track_expiry" color="orange">FEFO/Expired</a-tag>
                        <span v-if="!selectedItem.track_batch && !selectedItem.track_expiry">-</span>
                    </a-descriptions-item>
                    <a-descriptions-item label="Penyimpanan">
                        {{ selectedItem.storage_requirement || '-' }}
                    </a-descriptions-item>
                    <a-descriptions-item label="Keterangan">
                        {{ selectedItem.description || '-' }}
                    </a-descriptions-item>
                </a-descriptions>

                <a-divider>Konversi Satuan</a-divider>
                <a-list
                    v-if="selectedItem.unit_conversions.length > 0"
                    size="small"
                    bordered
                    :data-source="selectedItem.unit_conversions"
                >
                    <template #renderItem="{ item: conv }">
                        <a-list-item>
                            1 <strong>{{ conv.from_unit_code }}</strong> =
                            <strong>{{ conv.conversion_factor }}</strong>
                            {{ selectedItem.base_unit?.code }}
                        </a-list-item>
                    </template>
                </a-list>
                <a-empty v-else description="Tidak ada konversi satuan tambahan" />
            </template>
        </a-drawer>

        <!-- Force Delete Confirmation Modal -->
        <a-modal
            v-model:open="forceDeleteModalOpen"
            title="Hapu Barang Permanen?"
            :width="modalWidth(500)"
            :confirm-loading="forceDeleting"
            ok-text="Ya, Hapus"
            ok-type="danger"
            cancel-text="Batal"
            @ok="confirmForceDelete"
        >
            <a-alert
                type="error"
                show-icon
                class="mt-3 mb-3"
                message="Tindakan ini tidak dapat dibatalkan!"
                :description="`Menghapus &quot;${forceDeleteTarget?.name ?? ''}&quot; akan ikut menghapus seluruh data terkait secara permanen: daftar isi &amp; cek rutin Kotak P3K, Stok &amp; batch, mutasi stok, serta baris obat ini pada transaksi lama.`"
            />
            <p class="m-0 text-xs text-slate-600 dark:text-slate-300">
                Jika Anda tetap ingin menyimpan riwayat transaksi dan laporan lama, sebaiknya batal dan <strong>Nonaktifkan</strong> barang saja.
            </p>
        </a-modal>
</template>
