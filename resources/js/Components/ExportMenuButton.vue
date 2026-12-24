<script setup lang="ts">
import {
    DownOutlined,
    DownloadOutlined,
    FileExcelOutlined,
    FilePdfOutlined,
    FileTextOutlined,
} from '@ant-design/icons-vue';
import { usePermissions } from '@/Composables/usePermissions';

const props = withDefaults(
    defineProps<{
        reportType: string;
        params?: Record<string, string | number | boolean | null | undefined>;
        label?: string;
        size?: 'small' | 'middle' | 'large';
    }>(),
    {
        params: () => ({}),
        label: 'Ekspor',
        size: 'middle',
    }
);

const { can } = usePermissions();

function triggerDownload(format: 'pdf' | 'xlsx' | 'csv'): void {
    const query: Record<string, string | number | boolean> = {
        type: props.reportType,
        format,
    };

    Object.entries(props.params ?? {}).forEach(([key, value]) => {
        if (value === undefined || value === null || value === '' || value === 'all') {
            return;
        }
        query[key] = value;
    });

    const url = route('exports.download', query);
    window.location.assign(url);
}
</script>

<template>
    <a-dropdown v-if="can('reports.export')" trigger="click" placement="bottomRight">
        <a-button :size="size">
            <template #icon><DownloadOutlined /></template>
            {{ label }}
            <DownOutlined class="ml-1 text-[10px]" />
        </a-button>
        <template #overlay>
            <a-menu>
                <a-menu-item key="pdf" @click="triggerDownload('pdf')">
                    <template #icon><FilePdfOutlined class="text-rose-600" /></template>
                    PDF (Siap Cetak)
                </a-menu-item>
                <a-menu-item key="xlsx" @click="triggerDownload('xlsx')">
                    <template #icon><FileExcelOutlined class="text-emerald-600" /></template>
                    Excel (.xlsx)
                </a-menu-item>
                <a-menu-item key="csv" @click="triggerDownload('csv')">
                    <template #icon><FileTextOutlined class="text-blue-600" /></template>
                    CSV (.csv)
                </a-menu-item>
            </a-menu>
        </template>
    </a-dropdown>
</template>
