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
import { useBreakpoint } from '@/Composables/useBreakpoint';
import {
    isValidCode,
    isValidText,
    needsRequiredMark,
    useAutoClearErrors,
} from '@/Composables/useFormFieldValidation';
import { usePermissions } from '@/Composables/usePermissions';
import type { PaginatedResponse, SupplierRecord } from '@/Types';

const props = defineProps<{
    suppliers: PaginatedResponse<SupplierRecord>;
    suggestedCode: string;
    filters: {
        search: string;
        status: string;
        sort_by: string;
        sort_dir: string;
        per_page: number;
    };
}>();

const { can } = usePermissions();
const { isMobile, drawerWidth } = useBreakpoint();

const filterState = reactive({
    search: props.filters.search || '',
    status: props.filters.status || 'all',
});

const drawerOpen = ref(false);
const editing = ref<SupplierRecord | null>(null);
const submitting = ref(false);
const formErrors = ref<Record<string, string>>({});

const form = reactive({
    code: '',
    name: '',
    contact_person: '',
    phone: '',
    email: '',
    address: '',
    tax_id: '',
    notes: '',
    is_active: true,
});

useAutoClearErrors(formErrors, {
    code: () => form.code,
    name: () => form.name,
    tax_id: () => form.tax_id,
    contact_person: () => form.contact_person,
    phone: () => form.phone,
    email: () => form.email,
});

const columns = [
    { title: 'Kode', dataIndex: 'code', key: 'code', sorter: true, width: 120 },
    { title: 'Nama Supplier', dataIndex: 'name', key: 'name', sorter: true, width: 230 },
    { title: 'Kontak Person', dataIndex: 'contact_person', key: 'contact_person', width: 160 },
    { title: 'Telepon / Email', key: 'contact', width: 200 },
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
        route('master.suppliers.index'),
        {
            search: filterState.search || undefined,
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
    filterState.status = 'all';
    applyFilters({ page: 1, search: undefined, status: 'all' });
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
    form.code = props.suggestedCode;
    form.name = '';
    form.contact_person = '';
    form.phone = '';
    form.email = '';
    form.address = '';
    form.tax_id = '';
    form.notes = '';
    form.is_active = true;
    drawerOpen.value = true;
}

function openEdit(record: SupplierRecord): void {
    editing.value = record;
    formErrors.value = {};
    form.code = record.code;
    form.name = record.name;
    form.contact_person = record.contact_person || '';
    form.phone = record.phone || '';
    form.email = record.email || '';
    form.address = record.address || '';
    form.tax_id = record.tax_id || '';
    form.notes = record.notes || '';
    form.is_active = record.is_active;
    drawerOpen.value = true;
}

function submitForm(): void {
    submitting.value = true;
    formErrors.value = {};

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

    if (editing.value) {
        router.put(route('master.suppliers.update', editing.value.id), form, options);
    } else {
        router.post(route('master.suppliers.store'), form, options);
    }
}

function toggleStatus(record: SupplierRecord): void {
    router.patch(route('master.suppliers.toggle-status', record.id), {}, { preserveScroll: true });
}

function deleteSupplier(record: SupplierRecord): void {
    router.delete(route('master.suppliers.destroy', record.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Data Supplier" />

        <PageHeader
            title="Data Supplier"
            subtitle="Kelola distributor obat, PBF, dan vendor penyedia BMHP serta alat kesehatan klinik."
        >
            <template #actions>
                <a-button v-if="can('suppliers.manage')" type="primary" @click="openCreate">
                    <template #icon><PlusOutlined /></template>
                    Tambah Supplier
                </a-button>
            </template>
        </PageHeader>

        <a-card :bordered="false" class="shadow-xs">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <a-input
                    v-model:value="filterState.search"
                    allow-clear
                    placeholder="Cari kode, nama, kontak, telepon, atau email..."
                    class="w-full sm:w-80"
                    @press-enter="applyFilters({ page: 1 })"
                >
                    <template #prefix><SearchOutlined class="text-slate-400" /></template>
                </a-input>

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
                :data-source="props.suppliers.data"
                row-key="id"
                :size="isMobile ? 'small' : 'middle'"
                :scroll="{ x: 920 }"
                :pagination="{
                    current: props.suppliers.current_page,
                    pageSize: props.suppliers.per_page,
                    total: props.suppliers.total,
                    showSizeChanger: false,
                    showTotal: (total: number) => `Total ${total} supplier`,
                }"
                @change="handleTableChange"
            >
                <template #bodyCell="{ column, record }">
                    <template v-if="column.key === 'code'">
                        <span class="font-mono text-xs font-semibold">{{ record.code }}</span>
                    </template>
                    <template v-else-if="column.key === 'name'">
                        <div class="font-medium text-slate-900 dark:text-slate-100">{{ record.name }}</div>
                        <div v-if="record.address" class="truncate text-xs text-slate-500">
                            {{ record.address }}
                        </div>
                    </template>
                    <template v-else-if="column.key === 'contact_person'">
                        <span>{{ record.contact_person || '-' }}</span>
                    </template>
                    <template v-else-if="column.key === 'contact'">
                        <div class="text-xs">{{ record.phone || '-' }}</div>
                        <div v-if="record.email" class="text-xs text-slate-500">{{ record.email }}</div>
                    </template>
                    <template v-else-if="column.key === 'status'">
                        <a-tag :color="record.is_active ? 'success' : 'default'">
                            {{ record.is_active ? 'Aktif' : 'Nonaktif' }}
                        </a-tag>
                    </template>
                    <template v-else-if="column.key === 'actions'">
                        <div v-if="can('suppliers.manage')" class="flex items-center gap-1">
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
                                title="Hapus supplier ini?"
                                ok-text="Ya, Hapus"
                                cancel-text="Batal"
                                ok-type="danger"
                                @confirm="deleteSupplier(record)"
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

        <a-drawer
            v-model:open="drawerOpen"
            :title="editing ? 'Edit Supplier' : 'Tambah Supplier Baru'"
            :width="drawerWidth(520)"
        >
            <a-form :model="form" layout="vertical" @finish="submitForm">
                <a-row :gutter="12">
                    <a-col :span="10">
                        <a-form-item
                            label="Kode Supplier"
                            :required="needsRequiredMark(isValidCode(form.code, 40), formErrors.code)"
                            :validate-status="formErrors.code ? 'error' : ''"
                            :help="formErrors.code"
                        >
                            <a-input v-model:value="form.code" placeholder="SUP-0001">
                                <template v-if="!editing" #addonAfter>
                                    <button
                                        type="button"
                                        class="cursor-pointer border-0 bg-transparent text-xs text-blue-600"
                                        @click="form.code = props.suggestedCode"
                                    >
                                        Auto
                                    </button>
                                </template>
                            </a-input>
                        </a-form-item>
                    </a-col>
                    <a-col :span="14">
                        <a-form-item
                            label="NPWP / Tax ID"
                            :validate-status="formErrors.tax_id ? 'error' : ''"
                            :help="formErrors.tax_id"
                        >
                            <a-input v-model:value="form.tax_id" placeholder="Opsional" />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-form-item
                    label="Nama Supplier / PBF"
                    :required="needsRequiredMark(isValidText(form.name, { max: 180 }), formErrors.name)"
                    :validate-status="formErrors.name ? 'error' : ''"
                    :help="formErrors.name"
                >
                    <a-input v-model:value="form.name" placeholder="PT Kimia Farma Trading" />
                </a-form-item>

                <a-row :gutter="12">
                    <a-col :span="12">
                        <a-form-item label="Kontak Person" :help="formErrors.contact_person">
                            <a-input v-model:value="form.contact_person" placeholder="Nama PIC" />
                        </a-form-item>
                    </a-col>
                    <a-col :span="12">
                        <a-form-item label="No. Telepon" :help="formErrors.phone">
                            <a-input v-model:value="form.phone" placeholder="08xxxxxxxxxx" />
                        </a-form-item>
                    </a-col>
                </a-row>

                <a-form-item
                    label="Email"
                    :validate-status="formErrors.email ? 'error' : ''"
                    :help="formErrors.email"
                >
                    <a-input v-model:value="form.email" type="email" placeholder="order@supplier.co.id" />
                </a-form-item>

                <a-form-item label="Alamat">
                    <a-textarea v-model:value="form.address" :rows="2" />
                </a-form-item>

                <a-form-item label="Catatan">
                    <a-textarea v-model:value="form.notes" :rows="2" />
                </a-form-item>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <a-button @click="drawerOpen = false">Batal</a-button>
                    <a-button type="primary" html-type="submit" :loading="submitting">
                        {{ editing ? 'Simpan Perubahan' : 'Simpan Supplier' }}
                    </a-button>
                </div>
            </a-form>
        </a-drawer>
</template>
