<script setup lang="ts">
import { useTheme } from '@/Composables/useTheme';
import { BulbOutlined, MedicineBoxOutlined } from '@ant-design/icons-vue';

const { isDark, antdThemeConfig, toggleTheme } = useTheme();
</script>

<template>
    <a-config-provider :theme="antdThemeConfig">
        <div
            class="relative flex min-h-screen flex-col items-center justify-center px-4 py-10 transition-colors"
            :class="isDark ? 'bg-slate-950 text-slate-100' : 'bg-slate-100 text-slate-900'"
        >
            <div class="absolute top-4 right-4 flex items-center gap-2">
                <a-tooltip :title="isDark ? 'Mode Terang' : 'Mode Gelap'">
                    <a-button shape="circle" @click="toggleTheme">
                        <template #icon>
                            <BulbOutlined />
                        </template>
                    </a-button>
                </a-tooltip>
            </div>

            <div class="w-full max-w-md">
                <div class="mb-6 flex flex-col items-center text-center">
                    <div
                        class="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-600 text-2xl text-white shadow-sm"
                    >
                        <MedicineBoxOutlined />
                    </div>
                    <h1 class="m-0 text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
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
