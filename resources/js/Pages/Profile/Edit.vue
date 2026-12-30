<script setup lang="ts">
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import {
    isValidUsername,
    needsRequiredMark,
    useAutoClearFormErrors,
} from '@/Composables/useFormFieldValidation';
import { useTheme } from '@/Composables/useTheme';
import type { SharedPageProps } from '@/Types';

const page = usePage<SharedPageProps>();
const user = computed(() => page.props.auth?.user);
const { isDark, setTheme } = useTheme();

const profileForm = useForm({
    name: user.value?.name || '',
    username: user.value?.username || '',
    email: user.value?.email || '',
    phone: user.value?.phone || '',
    job_title: user.value?.job_title || 'Perawat Klinik',
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

useAutoClearFormErrors(profileForm);
useAutoClearFormErrors(passwordForm);

function submitProfile(): void {
    profileForm.put(route('profile.update'), {
        preserveScroll: true,
    });
}

function submitPassword(): void {
    passwordForm.put(route('profile.password'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
}

function handleThemeSwitch(checked: boolean | string | number, event?: Event): void {
    setTheme(checked ? 'dark' : 'light', true, event);
}
</script>

<template>
    <Head title="Profil Saya" />

        <PageHeader
            title="Profil Saya"
            subtitle="Kelola informasi akun, keamanan password, dan preferensi tampilan aplikasi."
        />

        <a-row :gutter="[16, 16]">
            <a-col :xs="24" :lg="14">
                <a-card title="Informasi Akun" :bordered="false" class="mb-4 shadow-xs">
                    <a-form :model="profileForm" layout="vertical" @finish="submitProfile">
                        <a-form-item
                            label="Nama Lengkap"
                            :validate-status="profileForm.errors.name ? 'error' : ''"
                            :help="profileForm.errors.name"
                        >
                            <a-input v-model:value="profileForm.name" placeholder="Nama lengkap" />
                        </a-form-item>

                        <a-row :gutter="16">
                            <a-col :xs="24" :sm="12">
                                <a-form-item
                                    label="Username"
                                    :required="needsRequiredMark(isValidUsername(profileForm.username), profileForm.errors.username)"
                                    :validate-status="profileForm.errors.username ? 'error' : ''"
                                    :help="profileForm.errors.username"
                                >
                                    <a-input v-model:value="profileForm.username" placeholder="contoh: perawat" />
                                </a-form-item>
                            </a-col>
                            <a-col :xs="24" :sm="12">
                                <a-form-item
                                    label="Email (Opsional)"
                                    :validate-status="profileForm.errors.email ? 'error' : ''"
                                    :help="profileForm.errors.email"
                                >
                                    <a-input v-model:value="profileForm.email" type="email" placeholder="Opsional" />
                                </a-form-item>
                            </a-col>
                        </a-row>

                        <a-row :gutter="16">
                            <a-col :xs="24" :sm="12">
                                <a-form-item
                                    label="No. Telepon"
                                    :validate-status="profileForm.errors.phone ? 'error' : ''"
                                    :help="profileForm.errors.phone"
                                >
                                    <a-input v-model:value="profileForm.phone" placeholder="Opsional" />
                                </a-form-item>
                            </a-col>
                            <a-col :xs="24" :sm="12">
                                <a-form-item
                                    label="Jabatan"
                                    :validate-status="profileForm.errors.job_title ? 'error' : ''"
                                    :help="profileForm.errors.job_title"
                                >
                                    <a-input v-model:value="profileForm.job_title" />
                                </a-form-item>
                            </a-col>
                        </a-row>

                        <a-button
                            type="primary"
                            html-type="submit"
                            :loading="profileForm.processing"
                        >
                            Simpan Perubahan
                        </a-button>
                    </a-form>
                </a-card>

                <a-card title="Ubah Password" :bordered="false" class="shadow-xs">
                    <a-form :model="passwordForm" layout="vertical" @finish="submitPassword">
                        <a-form-item
                            label="Password Saat Ini"
                            :validate-status="passwordForm.errors.current_password ? 'error' : ''"
                            :help="passwordForm.errors.current_password"
                        >
                            <a-input-password
                                v-model:value="passwordForm.current_password"
                                autocomplete="current-password"
                            />
                        </a-form-item>

                        <a-row :gutter="16">
                            <a-col :xs="24" :sm="12">
                                <a-form-item
                                    label="Password Baru"
                                    extra="Minimal 8 karakter, kombinasi huruf besar, huruf kecil, dan angka."
                                    :validate-status="passwordForm.errors.password ? 'error' : ''"
                                    :help="passwordForm.errors.password"
                                >
                                    <a-input-password
                                        v-model:value="passwordForm.password"
                                        autocomplete="new-password"
                                    />
                                </a-form-item>
                            </a-col>
                            <a-col :xs="24" :sm="12">
                                <a-form-item label="Konfirmasi Password Baru">
                                    <a-input-password
                                        v-model:value="passwordForm.password_confirmation"
                                        autocomplete="new-password"
                                    />
                                </a-form-item>
                            </a-col>
                        </a-row>

                        <a-button
                            type="primary"
                            html-type="submit"
                            :loading="passwordForm.processing"
                        >
                            Perbarui Password
                        </a-button>
                    </a-form>
                </a-card>
            </a-col>

            <a-col :xs="24" :lg="10">
                <a-card title="Preferensi Tampilan" :bordered="false" class="mb-4 shadow-xs">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <div class="text-sm font-medium text-slate-900 dark:text-slate-100">
                                Mode Gelap (Dark Mode)
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                Preferensi tema disimpan otomatis pada akun Anda.
                            </div>
                        </div>
                        <a-switch class="clinic-theme-switch" :checked="isDark" @change="handleThemeSwitch" />
                    </div>
                </a-card>

                <a-card title="Hak Akses Aktif" :bordered="false" class="shadow-xs">
                    <div class="mb-3 text-xs text-slate-500 dark:text-slate-400">
                        Role yang ditetapkan pada akun Anda:
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a-tag
                            v-for="role in page.props.auth.roles"
                            :key="role"
                            color="blue"
                            class="uppercase"
                        >
                            {{ role }}
                        </a-tag>
                    </div>
                    <a-divider />
                    <div class="text-xs text-slate-500 dark:text-slate-400">
                        Total izin aktif:
                        <strong class="text-slate-800 dark:text-slate-200">
                            {{ page.props.auth.permissions.length }} permissions
                        </strong>
                    </div>
                </a-card>
            </a-col>
        </a-row>
</template>
