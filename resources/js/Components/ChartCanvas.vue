<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue';
import Chart from 'chart.js/auto';
import type { ChartData, ChartOptions } from 'chart.js';

Chart.defaults.font.family =
    "'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif";
Chart.defaults.font.weight = 600;

const props = withDefaults(
    defineProps<{
        type: 'line' | 'bar' | 'doughnut';
        data: ChartData;
        options?: ChartOptions;
        height?: number;
    }>(),
    {
        options: () => ({}),
        height: 250,
    }
);

const canvasRef = ref<HTMLCanvasElement | null>(null);
let chartInstance: Chart | null = null;

function renderChart(): void {
    if (!canvasRef.value) return;

    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }

    chartInstance = new Chart(canvasRef.value, {
        type: props.type,
        data: props.data,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            ...props.options,
        },
    });
}

onMounted(() => {
    renderChart();
});

onUnmounted(() => {
    if (chartInstance) {
        chartInstance.destroy();
        chartInstance = null;
    }
});

watch(
    () => props.data,
    (nextData) => {
        if (!chartInstance) {
            renderChart();
            return;
        }
        chartInstance.data = nextData;
        chartInstance.update('none');
    },
    { deep: true }
);

watch(
    () => props.options,
    (nextOptions) => {
        if (!chartInstance) {
            renderChart();
            return;
        }
        chartInstance.options = {
            responsive: true,
            maintainAspectRatio: false,
            ...nextOptions,
        };
        chartInstance.update('none');
    },
    { deep: true }
);
</script>

<template>
    <div class="relative w-full" :style="{ height: `${height}px` }">
        <canvas ref="canvasRef" />
    </div>
</template>
