<script setup lang="ts">
import { useTheme } from '@/Composables/useTheme';
import ClinicLogo from '@/Components/ClinicLogo.vue';
import ClinicNavIcon from '@/Components/ClinicNavIcon.vue';

const { isDark, antdThemeConfig, toggleTheme } = useTheme();
</script>

<template>
    <a-config-provider :theme="antdThemeConfig">
        <div
            class="relative flex min-h-screen min-h-dvh flex-col items-center justify-center px-4 py-6 transition-colors sm:px-6 sm:py-10"
            :class="isDark ? 'bg-slate-950 text-slate-100' : 'bg-slate-100 text-slate-900'"
        >
            <div class="absolute top-3 right-3 flex items-center gap-2 sm:top-4 sm:right-4">
                <a-tooltip :title="isDark ? 'Mode Terang' : 'Mode Gelap'">
                    <a-button shape="circle" class="clinic-theme-btn" @click="toggleTheme">
                        <template #icon>
                            <Transition name="theme-icon-swap" mode="out-in">
                                <ClinicNavIcon :key="isDark ? 'sun' : 'moon'" :name="isDark ? 'sun' : 'moon'" size="sm" />
                            </Transition>
                        </template>
                    </a-button>
                </a-tooltip>
            </div>

            <div class="w-full max-w-[420px] sm:max-w-md">
                <div class="mb-6 flex flex-col items-center text-center">
                    <ClinicLogo size="lg" class="mb-3.5" />
                    <h1 class="m-0 text-lg font-semibold tracking-tight text-slate-900 sm:text-xl dark:text-slate-100">
                        Clinic Inventory System
                    </h1>
                    <p class="mt-1 mb-0 text-sm text-slate-500 dark:text-slate-400">
                        Manajemen Inventaris Klinik Pabrik
                    </p>
                </div>

                <a-card :bordered="false" class="shadow-md">
                    <slot />
                </a-card>

                <p class="mt-6 text-center text-xs text-slate-500 dark:text-slate-400">
                    Enterprise Inventory Foundation &bull; Phase 1
                </p>
            </div>
        </div>
    </a-config-provider>
</template>
