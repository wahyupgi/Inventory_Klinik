<script setup lang="ts">
import { Empty } from 'ant-design-vue';

defineProps<{
    title: string;
    description?: string;
    compact?: boolean;
}>();
</script>

<template>
    <div class="flex flex-col items-center justify-center text-center" :class="compact ? 'py-4' : 'py-8'">
        <a-empty :image="Empty.PRESENTED_IMAGE_SIMPLE">
            <template #description>
                <div class="mt-1">
                    <p class="m-0 text-sm font-medium text-slate-700 dark:text-slate-200">
                        {{ title }}
                    </p>
                    <p v-if="description" class="mt-1 mb-0 text-xs text-slate-500 dark:text-slate-400">
                        {{ description }}
                    </p>
                </div>
            </template>
            <slot name="action" />
        </a-empty>
    </div>
</template>
