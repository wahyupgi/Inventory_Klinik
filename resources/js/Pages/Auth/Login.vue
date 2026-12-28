<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { LockOutlined, UserOutlined } from '@ant-design/icons-vue';
import { useAuthStage } from '@/Composables/useAuthStage';
import type { SharedPageProps } from '@/Types';

const props = defineProps<{
    expiredMessage?: string | null;
}>();

const page = usePage<SharedPageProps>();

const noticeAlert = computed<{ type: 'warning' | 'error' | 'success'; message: string } | null>(() => {
    const flash = page.props.flash;
    if (flash?.error) {
        return { type: 'error', message: flash.error };
    }
    if (flash?.warning) {
        return { type: 'warning', message: flash.warning };
    }
    if (props.expiredMessage) {
        return { type: 'warning', message: props.expiredMessage };
    }
    if (flash?.success) {
        return { type: 'success', message: flash.success };
    }
    return null;
});

const form = useForm({
    username: '',
    password: '',
    remember: false,
});

const { focusedField, errorPulseKey, setFocus, setSubmitting, triggerError, clearError } =
    useAuthStage();

const isShaking = ref<boolean>(false);
let shakeTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => form.processing,
    (processing) => {
        setSubmitting(processing);
    },
    { immediate: true }
);

watch(errorPulseKey, (next, prev) => {
    if (next <= prev) {
        return;
    }
    isShaking.value = false;
    if (shakeTimer !== null) {
        clearTimeout(shakeTimer);
    }
    window.requestAnimationFrame(() => {
        isShaking.value = true;
        shakeTimer = setTimeout(() => {
            isShaking.value = false;
            shakeTimer = null;
        }, 340);
    });
});

onUnmounted(() => {
    if (shakeTimer !== null) {
        clearTimeout(shakeTimer);
        shakeTimer = null;
    }
    setSubmitting(false);
    setFocus('idle');
});

function handleInput(): void {
    clearError();
}

function submit(): void {
    form.post(route('login.store'), {
        onError: () => {
            triggerError();
        },
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Masuk" />

    <div :class="{ 'auth-form-shake': isShaking }">
        <div class="auth-reveal-item mb-6" style="--stagger: 0">
            <h2 class="m-0 text-xl font-bold tracking-tight text-slate-900 sm:text-[22px] dark:text-slate-100">
             Selamat Datang 
            </h2>
            <p class="mt-1.5 mb-0 text-sm leading-relaxed text-slate-500 dark:text-slate-400">
                Gunakan username dan password akun perawat klinik untuk masuk.
            </p>
        </div>

        <Transition name="auth-alert">
            <a-alert
                v-if="noticeAlert && !form.errors.username"
                :type="noticeAlert.type"
                show-icon
                :message="noticeAlert.message"
                class="mb-4"
            />
        </Transition>

        <Transition name="auth-alert">
            <a-alert
                v-if="form.errors.username"
                type="error"
                show-icon
                :message="form.errors.username"
                class="mb-4"
            />
        </Transition>

        <a-form :model="form" layout="vertical" @finish="submit">
            <div class="auth-reveal-item" style="--stagger: 1">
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
                        @focus="setFocus('username')"
                        @blur="setFocus('idle')"
                        @input="handleInput"
                    >
                        <template #prefix>
                            <UserOutlined
                                class="transition-colors duration-200"
                                :class="
                                    focusedField === 'username'
                                        ? 'text-[#07609A] dark:text-[#38BDF8]'
                                        : 'text-slate-400'
                                "
                            />
                        </template>
                    </a-input>
                </a-form-item>
            </div>

            <div class="auth-reveal-item" style="--stagger: 2">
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
                        @focus="setFocus('password')"
                        @blur="setFocus('idle')"
                        @input="handleInput"
                    >
                        <template #prefix>
                            <LockOutlined
                                class="transition-colors duration-200"
                                :class="
                                    focusedField === 'password'
                                        ? 'text-[#07609A] dark:text-[#38BDF8]'
                                        : 'text-slate-400'
                                "
                            />
                        </template>
                    </a-input-password>
                </a-form-item>
            </div>

            <div class="auth-reveal-item" style="--stagger: 3">
                <a-button
                    type="primary"
                    html-type="submit"
                    size="large"
                    block
                    class="auth-submit-btn"
                    :loading="form.processing"
                >
                    Masuk
                </a-button>
            </div>
        </a-form>
    </div>
</template>
