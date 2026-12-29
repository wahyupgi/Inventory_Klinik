<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { SearchOutlined } from '@ant-design/icons-vue';
import ClinicNavIcon from '@/Components/ClinicNavIcon.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import type { GlobalSearchResults } from '@/Types';

const { isPhone, modalWidth } = useBreakpoint();

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const emptyResults = (): GlobalSearchResults => ({
    items: [],
    suppliers: [],
    categories: [],
    locations: [],
    receipts: [],
    issues: [],
    first_aid_kits: [],
    patient_visits: [],
});

const query = ref('');
const loading = ref(false);
const inputRef = ref<{ focus: () => void } | null>(null);
const results = ref<GlobalSearchResults>(emptyResults());

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

const hasResults = computed(
    () =>
        results.value.items.length > 0 ||
        (results.value.first_aid_kits?.length ?? 0) > 0 ||
        (results.value.patient_visits?.length ?? 0) > 0 ||
        results.value.receipts.length > 0 ||
        results.value.issues.length > 0
);

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            await nextTick();
            inputRef.value?.focus();
        } else {
            query.value = '';
            results.value = emptyResults();
        }
    }
);

watch(query, (value) => {
    if (debounceTimer) clearTimeout(debounceTimer);
    const trimmed = value.trim();
    if (trimmed.length < 2) {
        results.value = emptyResults();
        loading.value = false;
        return;
    }

    loading.value = true;
    debounceTimer = setTimeout(async () => {
        try {
            const url = `${route('search.global')}?q=${encodeURIComponent(trimmed)}`;
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                results.value = (await response.json()) as GlobalSearchResults;
            }
        } finally {
            loading.value = false;
        }
    }, 250);
});

function close(): void {
    emit('update:open', false);
}

function goTo(url: string): void {
    close();
    router.visit(url);
}
</script>

<template>
    <a-modal
        :open="open"
        :footer="null"
        :closable="false"
        :width="modalWidth(560)"
        centered
        :body-style="{ padding: isPhone ? '12px' : '16px' }"
        @cancel="close"
    >
        <div class="flex items-center gap-2">
            <a-input
                ref="inputRef"
                v-model:value="query"
                size="large"
                allow-clear
                class="min-w-0 flex-1"
                placeholder="Cari obat, barang, kotak P3K, atau catatan..."
            >
                <template #prefix>
                    <SearchOutlined class="text-slate-400" />
                </template>
            </a-input>
            <a-button type="text" class="shrink-0 sm:hidden" @click="close">
                Batal
            </a-button>
        </div>

        <div class="mt-4 max-h-[60vh] overflow-y-auto sm:max-h-96">
            <div v-if="loading" class="py-8 text-center">
                <a-spin />
            </div>

            <div v-else-if="query.trim().length < 2" class="py-6 text-center text-xs text-slate-500">
                Ketik minimal 2 karakter untuk mencari barang, kotak P3K, atau riwayat.
            </div>

            <div v-else-if="!hasResults" class="py-6 text-center">
                <a-empty description="Tidak ditemukan hasil yang sesuai" />
            </div>

            <div v-else class="flex flex-col gap-4">
                <div v-if="(results.patient_visits?.length ?? 0) > 0">
                    <div class="mb-1.5 px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        Kunjungan Pasien
                    </div>
                    <button
                        v-for="visit in results.patient_visits"
                        :key="`visit-${visit.id}`"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                        @click="goTo(visit.url)"
                    >
                        <ClinicNavIcon name="visits" size="md" class="text-rose-500" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ visit.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{ visit.code }} &bull; {{ visit.subtitle }}
                            </div>
                        </div>
                    </button>
                </div>

                <div v-if="results.items.length > 0">
                    <div class="mb-1.5 px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        Obat &amp; Barang
                    </div>
                    <button
                        v-for="item in results.items"
                        :key="`item-${item.id}`"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                        @click="goTo(item.url)"
                    >
                        <ClinicNavIcon name="stocks" size="md" class="text-sky-600" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ item.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{ item.subtitle }}
                            </div>
                        </div>
                    </button>
                </div>

                <div v-if="(results.first_aid_kits?.length ?? 0) > 0">
                    <div class="mb-1.5 px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        Kotak P3K
                    </div>
                    <button
                        v-for="kit in results.first_aid_kits"
                        :key="`p3k-${kit.id}`"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                        @click="goTo(kit.url)"
                    >
                        <ClinicNavIcon name="p3k" size="md" class="text-teal-600" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ kit.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{ kit.code }} &bull; {{ kit.subtitle }}
                            </div>
                        </div>
                    </button>
                </div>

                <div v-if="results.receipts.length > 0">
                    <div class="mb-1.5 px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        Ambil Stok / Barang Masuk
                    </div>
                    <button
                        v-for="r in results.receipts"
                        :key="`gr-${r.id}`"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                        @click="goTo(r.url)"
                    >
                        <ClinicNavIcon name="restock" size="md" class="text-emerald-600" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ r.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{ r.subtitle }}
                            </div>
                        </div>
                    </button>
                </div>

                <div v-if="results.issues.length > 0">
                    <div class="mb-1.5 px-2 text-xs font-semibold uppercase tracking-wide text-slate-400">
                        Pemakaian / Barang Keluar
                    </div>
                    <button
                        v-for="i in results.issues"
                        :key="`gi-${i.id}`"
                        type="button"
                        class="flex w-full cursor-pointer items-center gap-3 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                        @click="goTo(i.url)"
                    >
                        <ClinicNavIcon name="usage" size="md" class="text-amber-600" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">
                                {{ i.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{ i.subtitle }}
                            </div>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </a-modal>
</template>
