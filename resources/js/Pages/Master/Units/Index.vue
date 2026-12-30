<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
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
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { PaginatedResponse, UnitRecord } from '@/Types';

const props = defineProps<{
    units: PaginatedResponse<UnitRecord>;
    filters: {
        search: string;
        status: string;
        allow_decimal: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();

const filterState = reactive({
    search: props.filters.search || '',
    status: props.filters.status || 'all',
    allow_decimal: props.filters.allow_decimal || 'all',
});

const modalOpen = ref(false);
const editing = ref<UnitRecord | null>(null);
const submitting = ref(false);
const formErrors = ref<Record<string, string>>({});

const form = reactive({
    code: '',
    name: '',
    allow_decimal: false,
    is_active: true,
});

useAutoClearErrors(formErrors, {
    code: () => form.code,
    name: () => form.name,
});

const columns = [
    { title: 'Kode', dataIndex: 'code', key: 'code', sorter: true, width: 140 },
    { title: 'Nama Satuan', dataIndex: 'name', key: 'name', sorter: true },
    { title: 'Desimal', key: 'allow_decimal', width: 140 },
    { title: 'Barang / Konversi', key: 'usage', width: 160 },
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
        route('master.units.index'),
        {
            search: filterState.search || undefined,
            status: filterState.status,
            allow_decimal: filterState.allow_decimal,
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
    filterState.status = 'all';
    filterState.allow_decimal = 'all';
    applyFilters({ page: 1, search: undefined, status: 'all', allow_decimal: 'all' });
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
    form.allow_decimal = false;
    form.is_active = true;
    modalOpen.value = true;
}

function openEdit(record: UnitRecord): void {
    editing.value = record;
    formErrors.value = {};
    form.code = record.code;
    form.name = record.name;
    form.allow_decimal = record.allow_decimal;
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
        router.put(route('master.units.update', editing.value.id), form, options);
    } else {
        router.post(route('master.units.store'), form, options);
    }
}

function toggleStatus(record: UnitRecord): void {
    router.patch(route('master.units.toggle-status', record.id), {}, { preserveScroll: true });
}

function deleteUnit(record: UnitRecord): void {
    router.delete(route('master.units.destroy', record.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Satuan Barang" />

        <PageHeader
            title="Satuan Barang"
            subtitle="Atur satuan dasar dan kemasan (Box, Strip, Tablet, mL, dll.) beserta izin angka desimal."
        >
            <template #actions>
                <a-button v-if="can('units.manage')" type="primary" @click="openCreate">
                    <template #icon><PlusOutlined /></template>
                    Tambah Satuan
                </a-button>
            </template>
        </PageHeader>

        <a-card :bordered="false" class="shadow-xs">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari kode atau nama satuan..."
                    class="w-full sm:w-64"
                    @press-enter="applyFilters({ page: 1 })"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

                <a-select
                    v-model:value="filterState.allow_decimal"
                    class="w-full sm:w-44"
                    @change="applyFilters({ page: 1 })"
                >
                    <a-select-option value="all">Semua Format</a-select-option>
                    <a-select-option value="yes">Izinkan Desimal</a-select-option>
                    <a-select-option value="no">Bilangan Bulat</a-select-option>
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
                :data-source="props.units.data"
                row-key="id"
                :scroll="{ x: 760 }"
                :pagination="{
                    current: props.units.current_page,
                    pageSize: props.units.per_page,
                    total: props.units.total,
                    showSizeChanger: false,
                    showTotal: (total: number) => `Total ${total} satuan`,
                }"
                @change="handleTableChange"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'code'">
                        <span class="font-mono text-xs font-semibold">{{ record.code }}</span>
                    </template>
                    <template v-else-if="column.key === 'allow_decimal'">
                        <a-tag :color="record.allow_decimal ? 'blue' : 'default'">
                            {{ record.allow_decimal ? 'Desimal (0.5)' : 'Bulat' }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'usage'">
                        <span class="text-xs text-slate-500">
                            {{ record.items_count }} item / {{ record.conversions_count }} konv.
                        </span>
                    </template>
                    <template v-else-if="column.key === 'status'">
                        <a-tag :color="record.is_active ? 'success' : 'default'">
                            {{ record.is_active ? 'Aktif' : 'Nonaktif' }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'actions'">
                        <div v-if="can('units.manage')" class="flex items-center gap-1">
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
                                title="Hapus satuan ini?"
                                ok-text="Ya, Hapus"
                                cancel-text="Batal"
                                ok-type="danger"
                                @confirm="deleteUnit(record)"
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
            :title="editing ? 'Edit Satuan' : 'Tambah Satuan'"
            :confirm-loading="submitting"
            ok-text="Simpan"
            cancel-text="Batal"
            @ok="submitForm"
        >
            <a-form :model="form" layout="vertical" class="mt-4" @finish="submitForm">
                <a-form-item
                    label="Kode Satuan"
                    :required="needsRequiredMark(isValidCode(form.code, 30), formErrors.code)"
                    :validate-status="formErrors.code ? 'error' : ''"
                    :help="formErrors.code"
                >
                    <a-input v-model:value="form.code" placeholder="SACHET" />
                </a-form-item>

                <a-form-item
                    label="Nama Satuan"
                    :required="needsRequiredMark(isValidText(form.name, { max: 100 }), formErrors.name)"
                    :validate-status="formErrors.name ? 'error' : ''"
                    :help="formErrors.name"
                >
                    <a-input v-model:value="form.name" placeholder="Sachet" />
                </a-form-item>

                <div class="flex items-center justify-between rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <div>
                        <div class="text-sm font-medium">Izinkan Angka Desimal</div>
                        <div class="text-xs text-slate-500">
                            Aktifkan untuk satuan cairan/berat (contoh: mL, Liter).
                        </div>
                    </div>
                    <a-switch v-model:checked="form.allow_decimal" />
                </div>
            </a-form>
        </a-modal>
</template>
