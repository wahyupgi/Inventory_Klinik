<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    DeleteOutlined,
    EditOutlined,
    PlusOutlined,
    ReloadOutlined,
    SearchOutlined,
} from '@ant-design/icons-vue';
import type { TableProps } from 'ant-design-vue';
import PageHeader from '@/Components/PageHeader.vue';
import {
    isValidCode,
    isValidOption,
    isValidText,
    ITEM_TYPE_VALUES,
    needsRequiredMark,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { CategoryRecord, CategoryRef, ItemTypeValue, PaginatedResponse } from '@/Types';

const props = defineProps<{
    categories: PaginatedResponse<CategoryRecord>;
    parentOptions: CategoryRef[];
    filters: {
        search: string;
        item_type: string;
        status: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();

const filterState = reactive({
    search: props.filters.search || '',
    item_type: props.filters.item_type || '',
    status: props.filters.status || 'all',
});

const modalOpen = ref(false);
const editing = ref<CategoryRecord | null>(null);
const submitting = ref(false);
const formErrors = ref<Record<string, string>>({});

const form = reactive({
    code: '',
    name: '',
    item_type: 'medicine' as ItemTypeValue,
    parent_id: undefined as number | undefined,
    description: '',
    is_active: true,
});

useAutoClearErrors(formErrors, {
    code: () => form.code,
    name: () => form.name,
    item_type: () => form.item_type,
    parent_id: () => form.parent_id,
});

const itemTypeOptions = [
    { label: 'Obat-obatan', value: 'medicine' },
    { label: 'BMHP', value: 'bmhp' },
    { label: 'Alat Kesehatan', value: 'equipment' },
    { label: 'Barang Klinik', value: 'clinic_supply' },
];

const typeMeta: Record<ItemTypeValue, { label: string; color: string }> = {
    medicine: { label: 'Obat-obatan', color: 'blue' },
    bmhp: { label: 'BMHP', color: 'cyan' },
    equipment: { label: 'Alat Kesehatan', color: 'purple' },
    clinic_supply: { label: 'Barang Klinik', color: 'green' },
};

const availableParents = computed(() =>
    props.parentOptions.filter(
        (c) => c.item_type === form.item_type && c.id !== editing.value?.id
    )
);

const columns = [
    { title: 'Kode', dataIndex: 'code', key: 'code', sorter: true, width: 140 },
    { title: 'Nama Kategori', dataIndex: 'name', key: 'name', sorter: true },
    { title: 'Tipe Barang', key: 'item_type', width: 150 },
    { title: 'Induk', key: 'parent', width: 180 },
    { title: 'Jumlah Barang', dataIndex: 'items_count', key: 'items_count', width: 130 },
    { title: 'Status', key: 'status', width: 100 },
    { title: 'Aksi', key: 'actions', width: 150 },
];

watch(
    () => props.filters.search,
    (next) => {
        filterState.search = next || '';
    }
);

function applyFilters(extra: Record<string, unknown> = {}): void {
    router.get(
        route('master.categories.index'),
        {
            search: filterState.search || undefined,
            item_type: filterState.item_type || undefined,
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
    filterState.status = 'all';
    applyFilters({ page: 1, search: undefined, item_type: undefined, status: 'all' });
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

function openCreate(): void {
    editing.value = null;
    formErrors.value = {};
    form.code = '';
    form.name = '';
    form.item_type = 'medicine';
    form.parent_id = undefined;
    form.description = '';
    form.is_active = true;
    modalOpen.value = true;
}

function openEdit(record: CategoryRecord): void {
    editing.value = record;
    formErrors.value = {};
    form.code = record.code;
    form.name = record.name;
    form.item_type = record.item_type;
    form.parent_id = record.parent_id ?? undefined;
    form.description = record.description || '';
    form.is_active = record.is_active;
    modalOpen.value = true;
}

function submitForm(): void {
    submitting.value = true;
    formErrors.value = {};

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
        },
        onError: (errors: Record<string, string>) => {
            formErrors.value = errors;
        },
        onFinish: () => {
            submitting.value = false;
        },
    };

    if (editing.value) {
        router.put(route('master.categories.update', editing.value.id), form, options);
    } else {
        router.post(route('master.categories.store'), form, options);
    }
}

function toggleStatus(record: CategoryRecord): void {
    router.patch(route('master.categories.toggle-status', record.id), {}, { preserveScroll: true });
}

function deleteCategory(record: CategoryRecord): void {
    router.delete(route('master.categories.destroy', record.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Kategori Barang" />

        <PageHeader
            title="Kategori Barang"
            subtitle="Kelompokkan obat-obatan, BMHP, alat kesehatan, dan barang klinik termasuk subkategori hierarkis."
        >
            <template #actions>
                <a-button v-if="can('categories.manage')" type="primary" @click="openCreate">
                    <template #icon><PlusOutlined /></template>
                    Tambah Kategori
                </a-button>
            </template>
        </PageHeader>

        <a-card :bordered="false" class="shadow-xs">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari kode atau nama kategori..."
                    class="w-full sm:w-64"
                    @press-enter="applyFilters({ page: 1 })"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

                <a-select
                    v-model:value="filterState.item_type"
                    class="w-full sm:w-44"
                    @change="applyFilters({ page: 1 })"
                >
                    <a-select-option value="">Semua Tipe</a-select-option>
                    <a-select-option v-for="opt in itemTypeOptions" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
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

                <a-button type="primary" ghost @click="applyFilters({ page: 1 })">Cari</a-button>
                <a-button @click="resetFilters">
                    <template #icon><ReloadOutlined /></template>
                    Reset
                </a-button>
            </div>

            <a-table
                :columns="columns"
                :data-source="props.categories.data"
                row-key="id"
                :scroll="{ x: 860 }"
                :pagination="{
                    current: props.categories.current_page,
                    pageSize: props.categories.per_page,
                    total: props.categories.total,
                    showSizeChanger: false,
                    showTotal: (total: number) => `Total ${total} kategori`,
                }"
                @change="handleTableChange"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'code'">
                        <span class="font-mono text-xs font-semibold">{{ record.code }}</span>
                    </template>
                    <template v-else-if="column.key === 'item_type'">
                        <a-tag :color="typeMeta[record.item_type as ItemTypeValue]?.color || 'default'">
                            {{ typeMeta[record.item_type as ItemTypeValue]?.label || record.item_type }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'parent'">
                        <span class="text-xs text-slate-500">{{ record.parent?.name || '-' }}</span>
                    </template>
                    <template v-else-if="column.key === 'status'">
                        <a-tag :color="record.is_active ? 'success' : 'default'">
                            {{ record.is_active ? 'Aktif' : 'Nonaktif' }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'actions'">
                        <div v-if="can('categories.manage')" class="flex items-center gap-1">
                            <a-tooltip title="Edit">
                                <a-button type="text" size="small" @click="openEdit(record)">
                                    <template #icon><EditOutlined /></template>
                                </a-button>
                            </a-tooltip>
                            <a-switch
                                :checked="record.is_active"
                                size="small"
                                @change="toggleStatus(record)"
                            />
                            <a-popconfirm
                                title="Hapus kategori ini?"
                                ok-text="Ya, Hapus"
                                cancel-text="Batal"
                                ok-type="danger"
                                @confirm="deleteCategory(record)"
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

        <a-modal
            v-model:open="modalOpen"
            :title="editing ? 'Edit Kategori' : 'Tambah Kategori'"
            :confirm-loading="submitting"
            ok-text="Simpan"
            cancel-text="Batal"
            @ok="submitForm"
        >
            <a-form :model="form" layout="vertical" class="mt-4" @finish="submitForm">
                <a-row :gutter="12">
                    <a-col :span="10">
                        <a-form-item
                            label="Kode"
                            :required="needsRequiredMark(isValidCode(form.code, 40), formErrors.code)"
                            :validate-status="formErrors.code ? 'error' : ''"
                            :help="formErrors.code"
                        >
                            <a-input v-model:value="form.code" placeholder="OBT-ANALGESIK" />
                        </a-form-item>
                    </a-col>
                    <a-col :span="14">
                        <a-form-item
                            label="Tipe Barang"
                            :required="needsRequiredMark(isValidOption(form.item_type, ITEM_TYPE_VALUES), formErrors.item_type)"
                            :validate-status="formErrors.item_type ? 'error' : ''"
                            :help="formErrors.item_type"
                        >
                            <a-select
                                v-model:value="form.item_type"
                                :options="itemTypeOptions"
                                @change="form.parent_id = undefined"
                            />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-form-item
                    label="Nama Kategori"
                    :required="needsRequiredMark(isValidText(form.name, { max: 150 }), formErrors.name)"
                    :validate-status="formErrors.name ? 'error' : ''"
                    :help="formErrors.name"
                >
                    <a-input v-model:value="form.name" placeholder="Analgesik & Antipiretik" />
                </a-form-item>

                <a-form-item
                    label="Kategori Induk (Opsional)"
                    :validate-status="formErrors.parent_id ? 'error' : ''"
                    :help="formErrors.parent_id"
                >
                    <a-select
                        v-model:value="form.parent_id"
                        allow-clear
                        placeholder="Kategori utama (tanpa induk)"
                    >
                        <a-select-option v-for="p in availableParents" :key="p.id" :value="p.id">
                            {{ p.code }} - {{ p.name }}
                        </a-select-option>
                    </a-select>
                </a-form-item>

                <a-form-item label="Deskripsi">
                    <a-textarea v-model:value="form.description" :rows="2" />
                </a-form-item>
            </a-form>
        </a-modal>
</template>
