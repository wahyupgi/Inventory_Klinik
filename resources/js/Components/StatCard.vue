<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    title: string;
    value: number | string;
    suffix?: string;
    description?: string;
    tone?: 'default' | 'primary' | 'success' | 'warning' | 'danger';
    icon?: Component;
}>();

const toneClasses: Record<string, string> = {
    default: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    primary: 'bg-blue-50 text-blue-600 dark:bg-blue-950/60 dark:text-blue-300',
    success: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    warning: 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    danger: 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
};
</script>

<template>
    <a-card :bordered="false" class="h-full shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <a-statistic
                    :title="title"
                    :value="value"
                    :suffix="suffix"
                    :value-style="{ fontSize: '26px', fontWeight: 600, lineHeight: '32px' }"
                />
                <p v-if="description" class="mt-2 mb-0 text-xs text-slate-500 dark:text-slate-400">
                    {{ description }}
                </p>
            </div>
            <div
                v-if="icon"
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-lg"
                :class="toneClasses[tone || 'primary']"
            >
                <component :is="icon" />
            </div>
        </div>
    </a-card>
</template>
