import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    build: {
        chunkSizeWarningLimit: 1200,
        rolldownOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules/@ant-design/icons-vue')) {
                        return 'antd-icons';
                    }
                    if (id.includes('node_modules/ant-design-vue')) {
                        return 'antd';
                    }
                    if (id.includes('node_modules/vue') || id.includes('node_modules/@inertiajs')) {
                        return 'vue-vendor';
                    }
                    return undefined;
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
