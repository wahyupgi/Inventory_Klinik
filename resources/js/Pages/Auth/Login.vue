<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { LockOutlined, UserOutlined } from '@ant-design/icons-vue';

const form = useForm({
    username: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post(route('login.store'), {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Masuk" />

    <div class="mb-5">
        <h2 class="m-0 text-lg font-semibold text-slate-900 dark:text-slate-100">
            Masuk ke Sistem
        </h2>
        <p class="mt-1 mb-0 text-sm text-slate-500 dark:text-slate-400">
            Gunakan username dan password akun perawat klinik untuk masuk.
        </p>
    </div>

    <a-alert
        v-if="form.errors.username"
        type="error"
        show-icon
        :message="form.errors.username"
        class="mb-4"
    />

    <a-form :model="form" layout="vertical" @finish="submit">
        <a-form-item
            label="Username"
            :validate-status="form.errors.username ? 'error' : ''"
        >
            <a-input
                v-model:value="form.username"
                size="large"
                type="text"
                placeholder="Masukkan username (contoh: perawat)"
                autocomplete="username"
                :disabled="form.processing"
            >
                <template #prefix>
                    <UserOutlined class="text-slate-400" />
                </template>
            </a-input>
        </a-form-item>

        <a-form-item
            label="Password"
            :validate-status="form.errors.password ? 'error' : ''"
            :help="form.errors.password"
        >
            <a-input-password
                v-model:value="form.password"
                size="large"
                placeholder="Masukkan password"
                autocomplete="current-password"
                :disabled="form.processing"
            >
                <template #prefix>
                    <LockOutlined class="text-slate-400" />
                </template>
            </a-input-password>
        </a-form-item>

        <div class="mb-4 flex items-center justify-between">
            <a-checkbox v-model:checked="form.remember">Ingat saya</a-checkbox>
        </div>

        <a-button
            type="primary"
            html-type="submit"
            size="large"
            block
            :loading="form.processing"
        >
            Masuk
        </a-button>
    </a-form>
</template>
