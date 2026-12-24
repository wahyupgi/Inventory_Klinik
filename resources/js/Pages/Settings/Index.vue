<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { DeleteOutlined, PlusOutlined, SaveOutlined } from '@ant-design/icons-vue';
import PageHeader from '@/Components/PageHeader.vue';
import ActionIconButton from '@/Components/ActionIconButton.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { usePermissions } from '@/Composables/usePermissions';
import type {
    SimpleCategorySettingItem,
    SimpleUnitSettingItem,
    SystemSettingsForm,
} from '@/Types';

const props = defineProps<{
    settings: SystemSettingsForm;
    timezones: Array<{ label: string; value: string }>;
    categories: SimpleCategorySettingItem[];
    units: SimpleUnitSettingItem[];
}>();

const { can } = usePermissions();
const { modalWidth } = useBreakpoint();

const form = useForm({
    clinic_name: props.settings.clinic_name,
    expiry_critical_days: props.settings.expiry_critical_days,
    expiry_warning_days: props.settings.expiry_warning_days,
    p3k_check_interval_days: props.settings.p3k_check_interval_days ?? 30,
});

function submitSettings(): void {
    form.put(route('settings.update'), { preserveScroll: true });
}

/* ---------- Kategori ---------- */
const catModalOpen = ref(false);
const catSaving = ref(false);
const catErrors = ref<Record<string, string>>({});
const catForm = reactive({
    code: '',
    name: '',
    item_type: 'medicine',
});

function openAddCategory(): void {
    catErrors.value = {};
    catForm.code = '';
    catForm.name = '';
    catForm.item_type = 'medicine';
    catModalOpen.value = true;
}

function submitCategory(): void {
    catErrors.value = {};
    catSaving.value = true;
    router.post(
        route('master.categories.store'),
        {
            code: catForm.code || `CAT-${Date.now().toString().slice(-4)}`,
            name: catForm.name,
            item_type: catForm.item_type,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                catErrors.value = errors;
            },
            onSuccess: () => {
                catModalOpen.value = false;
            },
            onFinish: () => {
                catSaving.value = false;
            },
        }
    );
}

function deleteCategory(id: number): void {
    router.delete(route('master.categories.destroy', id), { preserveScroll: true });
}

/* ---------- Satuan ---------- */
const unitModalOpen = ref(false);
const unitSaving = ref(false);
const unitErrors = ref<Record<string, string>>({});
const unitForm = reactive({
    code: '',
    name: '',
    allow_decimal: false,
});

function openAddUnit(): void {
    unitErrors.value = {};
    unitForm.code = '';
    unitForm.name = '';
    unitForm.allow_decimal = false;
    unitModalOpen.value = true;
}

function submitUnit(): void {
    unitErrors.value = {};
    unitSaving.value = true;
    router.post(
        route('master.units.store'),
        {
            code: unitForm.code.toUpperCase(),
            name: unitForm.name,
            allow_decimal: unitForm.allow_decimal,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                unitErrors.value = errors;
            },
            onSuccess: () => {
                unitModalOpen.value = false;
            },
            onFinish: () => {
                unitSaving.value = false;
            },
        }
    );
}

function deleteUnit(id: number): void {
    router.delete(route('master.units.destroy', id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Pengaturan" />

    <PageHeader
        title="Pengaturan Klinik"
        subtitle="Atur nama klinik, pengingat kadaluarsa, jadwal cek Kotak P3K, serta daftar kategori & satuan barang."
    />

    <a-card :bordered="false" class="shadow-xs">
        <a-tabs>
            <!-- Tab 1: Klinik & Peringatan -->
            <a-tab-pane key="general" tab="Klinik & Peringatan">
                <a-form :model="form" layout="vertical" class="max-w-2xl" @finish="submitSettings">
                    <a-form-item
                        label="Nama Klinik"
                        required
                        :validate-status="form.errors.clinic_name ? 'error' : ''"
                        :help="form.errors.clinic_name"
                    >
                        <a-input v-model:value="form.clinic_name" :disabled="!can('settings.manage')" />
                    </a-form-item>

                    <a-row :gutter="16">
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Peringatan Kritis (Hari)"
                                required
                                extra="Merah / sangat dekat"
                                :validate-status="form.errors.expiry_critical_days ? 'error' : ''"
                                :help="form.errors.expiry_critical_days"
                            >
                                <a-input-number
                                    v-model:value="form.expiry_critical_days"
                                    :min="1"
                                    :max="365"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Peringatan Utama (Hari)"
                                required
                                extra="Kuning / mulai siapkan"
                                :validate-status="form.errors.expiry_warning_days ? 'error' : ''"
                                :help="form.errors.expiry_warning_days"
                            >
                                <a-input-number
                                    v-model:value="form.expiry_warning_days"
                                    :min="2"
                                    :max="730"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                        <a-col :xs="24" :sm="8">
                            <a-form-item
                                label="Interval Cek P3K (Hari)"
                                required
                                extra="Default jadwal cek rutin"
                                :validate-status="form.errors.p3k_check_interval_days ? 'error' : ''"
                                :help="form.errors.p3k_check_interval_days"
                            >
                                <a-input-number
                                    v-model:value="form.p3k_check_interval_days"
                                    :min="1"
                                    :max="365"
                                    class="w-full"
                                    :disabled="!can('settings.manage')"
                                />
                            </a-form-item>
                        </a-col>
                    </a-row>

                    <a-button
                        v-if="can('settings.manage')"
                        type="primary"
                        html-type="submit"
                        :loading="form.processing"
                    >
                        <template #icon><SaveOutlined /></template>
                        Simpan Pengaturan
                    </a-button>
                </a-form>
            </a-tab-pane>

            <!-- Tab 2: Kategori & Satuan -->
            <a-tab-pane key="refs" tab="Kategori & Satuan">
                <a-row :gutter="[16, 16]">
                    <a-col :xs="24" :lg="12">
                        <div class="mb-3 flex items-center justify-between">
                            <div class="text-sm font-semibold">Kategori Barang</div>
                            <a-button v-if="can('categories.manage')" size="small" type="primary" ghost @click="openAddCategory">
                                <template #icon><PlusOutlined /></template>
                                Tambah
                            </a-button>
                        </div>
                        <a-table
                            :data-source="props.categories"
                            :pagination="false"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                            :columns="[
                                { title: 'No', key: 'no', width: 50, align: 'center' as const },
                                { title: 'Nama', dataIndex: 'name', key: 'name' },
                                { title: 'Jenis', dataIndex: 'item_type_label', key: 'item_type_label', width: 120 },
                                { title: 'Barang', dataIndex: 'items_count', key: 'items_count', width: 70 },
                                { title: '', key: 'actions', width: 50 },
                            ]"
                        >
                            <template #bodyCell="{ column, record, index }">
                                <template v-if="column.key === 'no'">
                                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ index + 1 }}</span>
                                </template>
                                <template v-else-if="column.key === 'actions'">
                                    <a-popconfirm
                                        v-if="can('categories.manage') && record.items_count === 0"
                                        title="Hapus kategori ini?"
                                        ok-text="Hapus"
                                        cancel-text="Batal"
                                        ok-type="danger"
                                        @confirm="deleteCategory(record.id)"
                                    >
                                        <ActionIconButton tone="danger" title="Hapus Kategori">
                                            <DeleteOutlined />
                                        </ActionIconButton>
                                    </a-popconfirm>
                                </template>
                            </template>
                        </a-table>
                    </a-col>

                    <a-col :xs="24" :lg="12">
                        <div class="mb-3 flex items-center justify-between">
                            <div class="text-sm font-semibold">Satuan Barang</div>
                            <a-button v-if="can('units.manage')" size="small" type="primary" ghost @click="openAddUnit">
                                <template #icon><PlusOutlined /></template>
                                Tambah
                            </a-button>
                        </div>
                        <a-table
                            :data-source="props.units"
                            :pagination="false"
                            row-key="id"
                            size="small"
                            :scroll="{ x: 420 }"
                            :columns="[
                                { title: 'No', key: 'no', width: 50, align: 'center' as const },
                                { title: 'Kode', dataIndex: 'code', key: 'code', width: 85 },
                                { title: 'Nama', dataIndex: 'name', key: 'name' },
                                { title: 'Barang', dataIndex: 'items_count', key: 'items_count', width: 70 },
                                { title: '', key: 'actions', width: 50 },
                            ]"
                        >
                            <template #bodyCell="{ column, record, index }">
                                <template v-if="column.key === 'no'">
                                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ index + 1 }}</span>
                                </template>
                                <template v-else-if="column.key === 'actions'">
                                    <a-popconfirm
                                        v-if="can('units.manage') && record.items_count === 0"
                                        title="Hapus satuan ini?"
                                        ok-text="Hapus"
                                        cancel-text="Batal"
                                        ok-type="danger"
                                        @confirm="deleteUnit(record.id)"
                                    >
                                        <ActionIconButton tone="danger" title="Hapus Satuan">
                                            <DeleteOutlined />
                                        </ActionIconButton>
                                    </a-popconfirm>
                                </template>
                            </template>
                        </a-table>
                    </a-col>
                </a-row>
            </a-tab-pane>
        </a-tabs>
    </a-card>

    <!-- Add Category Modal -->
    <a-modal
        v-model:open="catModalOpen"
        title="Tambah Kategori"
        :width="modalWidth(480)"
        ok-text="Simpan"
        cancel-text="Batal"
        :confirm-loading="catSaving"
        @ok="submitCategory"
    >
        <a-form layout="vertical" class="mt-3">
            <a-form-item
                label="Nama Kategori"
                required
                :validate-status="catErrors.name ? 'error' : ''"
                :help="catErrors.name"
            >
                <a-input v-model:value="catForm.name" placeholder="Contoh: Obat Luka / Antiseptik" />
            </a-form-item>
            <a-form-item label="Jenis Barang" required>
                <a-select
                    v-model:value="catForm.item_type"
                    :options="[
                        { label: 'Obat-obatan', value: 'medicine' },
                        { label: 'BMHP (Habis Pakai)', value: 'bmhp' },
                        { label: 'Alat Kesehatan', value: 'equipment' },
                    ]"
                />
            </a-form-item>
        </a-form>
    </a-modal>

    <!-- Add Unit Modal -->
    <a-modal
        v-model:open="unitModalOpen"
        title="Tambah Satuan"
        :width="modalWidth(480)"
        ok-text="Simpan"
        cancel-text="Batal"
        :confirm-loading="unitSaving"
        @ok="submitUnit"
    >
        <a-form layout="vertical" class="mt-3">
            <a-form-item
                label="Kode Singkat"
                required
                :validate-status="unitErrors.code ? 'error' : ''"
                :help="unitErrors.code"
            >
                <a-input v-model:value="unitForm.code" placeholder="Contoh: ROLL" />
            </a-form-item>
            <a-form-item
                label="Nama Satuan"
                required
                :validate-status="unitErrors.name ? 'error' : ''"
                :help="unitErrors.name"
            >
                <a-input v-model:value="unitForm.name" placeholder="Contoh: Roll" />
            </a-form-item>
            <a-form-item label="Izinkan Angka Desimal">
                <a-switch v-model:checked="unitForm.allow_decimal" />
            </a-form-item>
        </a-form>
    </a-modal>
</template>
