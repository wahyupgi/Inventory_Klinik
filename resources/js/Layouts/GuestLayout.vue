<script setup lang="ts">
import { useTheme } from '@/Composables/useTheme';
import { provideAuthStage } from '@/Composables/useAuthStage';
import AuthClinicalStage from '@/Components/AuthClinicalStage.vue';
import ClinicLogo from '@/Components/ClinicLogo.vue';
import ClinicNavIcon from '@/Components/ClinicNavIcon.vue';

const { isDark, antdThemeConfig, toggleTheme } = useTheme();
const { isSubmitting } = provideAuthStage();
</script>

<template>
    <a-config-provider :theme="antdThemeConfig">
        <div
            class="min-h-screen min-h-dvh w-full transition-colors lg:grid lg:grid-cols-12"
            :class="isDark ? 'bg-[#0b1120] text-slate-100' : 'bg-slate-100/80 text-slate-900 lg:bg-white'"
        >
            <!-- Desktop left visual stage -->
            <div class="hidden lg:col-span-7 lg:flex lg:min-h-dvh">
                <AuthClinicalStage />
            </div>

            <!-- Right authentication pane (full-width on mobile/tablet) -->
            <div
                class="relative flex min-h-screen min-h-dvh flex-col transition-colors lg:col-span-5"
                :class="isDark ? 'bg-[#0b1120] text-slate-100' : 'bg-slate-100/80 text-slate-900 lg:bg-white'"
            >
                <!-- Precision top progress hairline during form submission -->
                <div
                    class="pointer-events-none absolute top-0 right-0 left-0 z-30 h-[2.5px] overflow-hidden"
                    aria-hidden="true"
                >
                    <div
                        class="h-full w-full transition-opacity duration-200"
                        :class="isSubmitting ? 'opacity-100' : 'opacity-0'"
                    >
                        <div
                            class="auth-progress-sweep h-full w-2/5"
                            :class="isDark ? 'bg-[#38bdf8]' : 'bg-[#1677ff]'"
                        />
                    </div>
                </div>

                <!-- Theme toggle -->
                <div class="absolute top-3.5 right-3.5 z-20 flex items-center gap-2 sm:top-5 sm:right-5">
                    <a-tooltip :title="isDark ? 'Mode Terang' : 'Mode Gelap'">
                        <a-button shape="circle" class="clinic-theme-btn" @click="toggleTheme">
                            <template #icon>
                                <Transition name="theme-icon-swap" mode="out-in">
                                    <ClinicNavIcon
                                        :key="isDark ? 'sun' : 'moon'"
                                        :name="isDark ? 'sun' : 'moon'"
                                        size="sm"
                                    />
                                </Transition>
                            </template>
                        </a-button>
                    </a-tooltip>
                </div>

                <!-- Compact clinical header banner for mobile & tablet -->
                <header class="auth-mobile-banner relative overflow-hidden px-5 pt-7 pb-6 text-white sm:px-8 sm:pt-8 sm:pb-7 lg:hidden">
                    <div class="auth-mobile-grid pointer-events-none absolute inset-0" aria-hidden="true" />
                    <div class="relative z-10 flex items-center gap-3.5 pr-12">
                        <ClinicLogo size="md" variant="on-dark" animated />
                        <div class="min-w-0 overflow-hidden pb-0.5">
                            <h1 class="auth-mask-line m-0 truncate text-[17px] leading-tight font-bold tracking-tight text-white">
                                Clinic Inventory System
                            </h1>
                            <p
                                class="auth-mask-line mt-0.5 mb-0 truncate text-xs text-sky-100/80"
                                style="--mask-delay: 70ms"
                            >
                                Manajemen Inventaris Klinik Pabrik
                            </p>
                        </div>
                    </div>
                </header>

                <!-- Centered form slot -->
                <main class="flex flex-1 items-center justify-center px-4 py-7 sm:px-8 lg:px-12 xl:px-16">
                    <div
                        class="w-full max-w-[390px] rounded-2xl border p-6 shadow-sm sm:p-8 lg:rounded-none lg:border-0 lg:p-0 lg:shadow-none"
                        :class="
                            isDark
                                ? 'border-slate-800 bg-[#111827] lg:bg-transparent'
                                : 'border-slate-200/80 bg-white lg:bg-transparent'
                        "
                    >
                        <slot />
                    </div>
                </main>

                <footer class="px-6 pb-5 text-center sm:pb-6">
                    <p
                        class="m-0 text-xs"
                        :class="isDark ? 'text-slate-500' : 'text-slate-400'"
                    >
                        Sistem Internal Inventaris Klinik Pabrik
                    </p>
                </footer>
            </div>
        </div>
    </a-config-provider>
</template>

<style scoped>
.auth-mobile-banner {
    background: var(--app-auth-mobile-banner-bg);
    border-bottom: 1px solid var(--app-auth-stage-border);
}

.auth-mobile-grid {
    background-image:
        linear-gradient(to right, var(--app-auth-stage-grid) 1px, transparent 1px),
        linear-gradient(to bottom, var(--app-auth-stage-grid) 1px, transparent 1px);
    background-size: 28px 28px;
}
</style>
