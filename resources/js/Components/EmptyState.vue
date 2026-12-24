<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex flex-col items-center justify-center py-8 text-center">
        <a-empty :description="false">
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
        </a-empty>
    </div>
</template>
