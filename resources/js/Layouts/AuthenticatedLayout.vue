<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { message } from 'ant-design-vue';
import {
    ArrowDownOutlined,
    ArrowUpOutlined,
    BulbOutlined,
    DashboardOutlined,
    HeartOutlined,
    InboxOutlined,
    LogoutOutlined,
    MedicineBoxOutlined,
    MenuFoldOutlined,
    MenuOutlined,
    MenuUnfoldOutlined,
    SafetyCertificateOutlined,
    SearchOutlined,
    SettingOutlined,
    UserOutlined,
} from '@ant-design/icons-vue';
import { watch } from 'vue';
import GlobalSearchModal from '@/Components/GlobalSearchModal.vue';
import { useTheme } from '@/Composables/useTheme';
import { usePermissions } from '@/Composables/usePermissions';
import type { SharedPageProps } from '@/Types';

const page = usePage<SharedPageProps>();
const { isDark, antdThemeConfig, toggleTheme } = useTheme();
const { can } = usePermissions();

const collapsed = ref<boolean>(Boolean(page.props.auth?.user?.preferences?.sidebar_collapsed));
const mobileDrawerOpen = ref<boolean>(false);
const isMobile = ref<boolean>(false);
const searchOpen = ref<boolean>(false);

const user = computed(() => page.props.auth?.user);
const clinicName = computed(() => page.props.clinicSettings?.clinic_name || 'Klinik Pabrik');
const primaryRole = computed(() => {
    const role = page.props.auth?.roles?.[0];
    if (!role) return 'Pengguna';
    return role.charAt(0).toUpperCase() + role.slice(1);
});

function resolveKeyFromComponent(component: string | undefined): string | null {
    if (!component) return null;
    if (component.startsWith('Dashboard/')) return 'dashboard';
    if (component.startsWith('Clinic/PatientVisits/')) return 'visits';
    if (component.startsWith('Inventory/') || component.startsWith('Master/')) return 'stocks';
    if (component.startsWith('Transactions/GoodsReceipts/')) return 'restock';
    if (component.startsWith('Transactions/GoodsIssues/')) return 'usage';
    if (component.startsWith('FirstAid/')) return 'p3k';
    if (component.startsWith('Settings/')) return 'settings';
    if (component.startsWith('Profile/')) return 'profile';
    return null;
}

function resolveKeyFromPath(rawUrl: string): string {
    const clean = rawUrl.split('?')[0].split('#')[0];
    if (clean.includes('/kunjungan-pasien')) return 'visits';
    if (clean.includes('/inventory/') || clean.includes('/master/')) return 'stocks';
    if (clean.includes('/transactions/goods-receipts')) return 'restock';
    if (clean.includes('/transactions/goods-issues')) return 'usage';
    if (clean.includes('/kotak-p3k')) return 'p3k';
    if (clean.includes('/settings')) return 'settings';
    if (clean.includes('/profile')) return 'profile';
    return 'dashboard';
}

const pendingKey = ref<string | null>(null);

const routeBasedKey = computed<string>(
    () => resolveKeyFromComponent(page.component) ?? resolveKeyFromPath(page.url)
);

const selectedKeys = ref<string[]>([routeBasedKey.value]);

watch(
    [pendingKey, routeBasedKey],
    ([pending, resolved]) => {
        selectedKeys.value = [pending ?? resolved];
    },
    { immediate: true }
);

const userInitials = computed(() => {
    const name = user.value?.name?.trim() || 'P';
    return name
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
});

function handleResize(): void {
    isMobile.value = window.innerWidth < 992;
    if (!isMobile.value) {
        mobileDrawerOpen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        searchOpen.value = !searchOpen.value;
    }
}

let removeStartListener: (() => void) | null = null;
let removeNavigateListener: (() => void) | null = null;
let removeFinishListener: (() => void) | null = null;
let hoverPrefetchTimer: ReturnType<typeof setTimeout> | null = null;
let warmupTimer: ReturnType<typeof setTimeout> | null = null;
let warmupCancelled = false;

const routeKeyMap: Record<string, string> = {
    dashboard: 'dashboard',
    'patient-visits.index': 'visits',
    'inventory.stocks.index': 'stocks',
    'transactions.goods-receipts.index': 'restock',
    'transactions.goods-issues.index': 'usage',
    'first-aid-kits.index': 'p3k',
    'settings.edit': 'settings',
    'profile.edit': 'profile',
};

function schedulePrefetch(routeName: string): void {
    if (hoverPrefetchTimer) {
        clearTimeout(hoverPrefetchTimer);
    }
    const targetKey = routeKeyMap[routeName];
    if (routeBasedKey.value === targetKey) {
        return;
    }
    hoverPrefetchTimer = setTimeout(() => {
        const url = route(routeName);
        if (!router.getCached(url) && !router.getPrefetching(url)) {
            router.prefetch(url, { method: 'get' }, { cacheFor: ['30s', '5m'] });
        }
    }, 45);
}

function cancelScheduledPrefetch(): void {
    if (hoverPrefetchTimer) {
        clearTimeout(hoverPrefetchTimer);
        hoverPrefetchTimer = null;
    }
}

async function runSequentialWarmup(): Promise<void> {
    const candidates: Array<{ name: string; allowed: boolean }> = [
        { name: 'dashboard', allowed: can('dashboard.view') },
        { name: 'patient-visits.index', allowed: can('patient_visits.view') },
        { name: 'inventory.stocks.index', allowed: can('stocks.view') },
        { name: 'transactions.goods-receipts.index', allowed: can('goods_receipts.view') },
        { name: 'transactions.goods-issues.index', allowed: can('goods_issues.view') },
        { name: 'first-aid-kits.index', allowed: can('first_aid_kits.view') },
        { name: 'settings.edit', allowed: can('settings.view') },
    ];

    for (const item of candidates) {
        if (warmupCancelled) return;
        if (!item.allowed || routeBasedKey.value === routeKeyMap[item.name]) continue;

        const url = route(item.name);
        if (router.getCached(url) || router.getPrefetching(url)) continue;

        await new Promise<void>((resolve) => {
            router.prefetch(
                url,
                {
                    method: 'get',
                    onFinish: () => resolve(),
                    onCancel: () => resolve(),
                    onError: () => resolve(),
                },
                { cacheFor: ['30s', '5m'] }
            );
        });
    }
}

onMounted(() => {
    handleResize();
    window.addEventListener('resize', handleResize);
    window.addEventListener('keydown', handleKeydown);
    removeStartListener = router.on('start', (event) => {
        const visit = event.detail.visit;
        if (visit.prefetch) return;
        if (visit.method && visit.method.toLowerCase() !== 'get') return;
        if (Array.isArray(visit.only) && visit.only.length > 0) return;

        const targetPath = visit.url instanceof URL ? visit.url.pathname : String(visit.url);
        pendingKey.value = resolveKeyFromPath(targetPath);
    });
    removeNavigateListener = router.on('navigate', () => {
        pendingKey.value = null;
        selectedKeys.value = [routeBasedKey.value];
    });
    removeFinishListener = router.on('finish', (event) => {
        if (!event.detail.visit.prefetch) {
            pendingKey.value = null;
        }
    });
    warmupCancelled = false;
    warmupTimer = setTimeout(() => {
        void runSequentialWarmup();
    }, 300);
});

onUnmounted(() => {
    warmupCancelled = true;
    if (warmupTimer) clearTimeout(warmupTimer);
    cancelScheduledPrefetch();
    window.removeEventListener('resize', handleResize);
    window.removeEventListener('keydown', handleKeydown);
    if (removeStartListener) {
        removeStartListener();
    }
    if (removeNavigateListener) {
        removeNavigateListener();
    }
    if (removeFinishListener) {
        removeFinishListener();
    }
});

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) {
            message.success(flash.success);
        }
        if (flash?.error) {
            message.error(flash.error);
        }
        if (flash?.warning) {
            message.warning(flash.warning);
        }
    },
    { deep: true, immediate: true }
);

function toggleSidebar(): void {
    if (isMobile.value) {
        mobileDrawerOpen.value = !mobileDrawerOpen.value;
        return;
    }
    collapsed.value = !collapsed.value;
    router.patch(
        route('profile.preferences'),
        { sidebar_collapsed: collapsed.value },
        { preserveScroll: true, preserveState: true, only: ['auth'] }
    );
}

function navigate(routeName: string): void {
    cancelScheduledPrefetch();
    mobileDrawerOpen.value = false;
    const targetKey = routeKeyMap[routeName];
    if (routeBasedKey.value === targetKey && pendingKey.value === null) {
        return;
    }
    pendingKey.value = targetKey ?? null;
    router.visit(route(routeName));
}

function handleLogout(): void {
    router.post(route('logout'));
}
</script>

<template>
    <a-config-provider :theme="antdThemeConfig">
        <a-layout class="min-h-screen">
            <!-- Desktop Sidebar -->
            <a-layout-sider
                v-if="!isMobile"
                v-model:collapsed="collapsed"
                :trigger="null"
                collapsible
                :width="244"
                :collapsed-width="76"
                :theme="isDark ? 'dark' : 'light'"
                class="sticky! top-0 z-30 h-screen self-start border-r"
                :class="isDark ? 'border-slate-800 bg-slate-900' : 'border-slate-200 bg-white'"
            >
                <div class="flex h-full flex-col">
                    <div
                        class="flex h-16 shrink-0 items-center gap-3 border-b px-4"
                        :class="[
                            isDark ? 'border-slate-800' : 'border-slate-200',
                            collapsed ? 'justify-center' : '',
                        ]"
                    >
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-lg text-white"
                        >
                            <MedicineBoxOutlined />
                        </div>
                        <div v-if="!collapsed" class="min-w-0">
                            <div class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                Stok Klinik
                            </div>
                            <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ clinicName }}
                            </div>
                        </div>
                    </div>

                    <div class="flex-1 overflow-x-hidden overflow-y-auto py-3">
                        <a-menu
                            :selected-keys="selectedKeys"
                            mode="inline"
                            :theme="isDark ? 'dark' : 'light'"
                            class="border-r-0!"
                            style="background: transparent"
                        >
                            <a-menu-item
                                v-if="can('dashboard.view')"
                                key="dashboard"
                                @mouseenter="schedulePrefetch('dashboard')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('dashboard')"
                            >
                                <template #icon><DashboardOutlined /></template>
                                <span>Dashboard</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('patient_visits.view')"
                                key="visits"
                                @mouseenter="schedulePrefetch('patient-visits.index')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('patient-visits.index')"
                            >
                                <template #icon><HeartOutlined /></template>
                                <span>Kunjungan Pasien</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('stocks.view')"
                                key="stocks"
                                @mouseenter="schedulePrefetch('inventory.stocks.index')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('inventory.stocks.index')"
                            >
                                <template #icon><InboxOutlined /></template>
                                <span>Stok & Barang</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('goods_receipts.view')"
                                key="restock"
                                @mouseenter="schedulePrefetch('transactions.goods-receipts.index')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('transactions.goods-receipts.index')"
                            >
                                <template #icon><ArrowDownOutlined /></template>
                                <span>Ambil Stok</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('goods_issues.view')"
                                key="usage"
                                @mouseenter="schedulePrefetch('transactions.goods-issues.index')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('transactions.goods-issues.index')"
                            >
                                <template #icon><ArrowUpOutlined /></template>
                                <span>Pemakaian Klinik</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('first_aid_kits.view')"
                                key="p3k"
                                @mouseenter="schedulePrefetch('first-aid-kits.index')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('first-aid-kits.index')"
                            >
                                <template #icon><SafetyCertificateOutlined /></template>
                                <span>Kotak P3K</span>
                            </a-menu-item>

                            <a-menu-item
                                v-if="can('settings.view')"
                                key="settings"
                                @mouseenter="schedulePrefetch('settings.edit')"
                                @mouseleave="cancelScheduledPrefetch"
                                @click="navigate('settings.edit')"
                            >
                                <template #icon><SettingOutlined /></template>
                                <span>Pengaturan</span>
                            </a-menu-item>
                        </a-menu>
                    </div>
                </div>
            </a-layout-sider>

            <!-- Mobile Drawer -->
            <a-drawer
                v-if="isMobile"
                v-model:open="mobileDrawerOpen"
                placement="left"
                :width="260"
                :closable="false"
                :body-style="{ padding: 0 }"
            >
                <div
                    class="flex h-16 items-center gap-3 border-b px-4"
                    :class="isDark ? 'border-slate-800' : 'border-slate-200'"
                >
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-lg text-white"
                    >
                        <MedicineBoxOutlined />
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                            Stok Klinik
                        </div>
                        <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                            {{ clinicName }}
                        </div>
                    </div>
                </div>
                <a-menu
                    :selected-keys="selectedKeys"
                    mode="inline"
                    :theme="isDark ? 'dark' : 'light'"
                    class="mt-2 border-r-0!"
                    style="background: transparent"
                >
                    <a-menu-item
                        v-if="can('dashboard.view')"
                        key="dashboard"
                        @click="navigate('dashboard')"
                    >
                        <template #icon><DashboardOutlined /></template>
                        <span>Dashboard</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('patient_visits.view')"
                        key="visits"
                        @click="navigate('patient-visits.index')"
                    >
                        <template #icon><HeartOutlined /></template>
                        <span>Kunjungan Pasien</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('stocks.view')"
                        key="stocks"
                        @click="navigate('inventory.stocks.index')"
                    >
                        <template #icon><InboxOutlined /></template>
                        <span>Stok & Barang</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('goods_receipts.view')"
                        key="restock"
                        @click="navigate('transactions.goods-receipts.index')"
                    >
                        <template #icon><ArrowDownOutlined /></template>
                        <span>Ambil Stok</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('goods_issues.view')"
                        key="usage"
                        @click="navigate('transactions.goods-issues.index')"
                    >
                        <template #icon><ArrowUpOutlined /></template>
                        <span>Pemakaian Klinik</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('first_aid_kits.view')"
                        key="p3k"
                        @click="navigate('first-aid-kits.index')"
                    >
                        <template #icon><SafetyCertificateOutlined /></template>
                        <span>Kotak P3K</span>
                    </a-menu-item>

                    <a-menu-item
                        v-if="can('settings.view')"
                        key="settings"
                        @click="navigate('settings.edit')"
                    >
                        <template #icon><SettingOutlined /></template>
                        <span>Pengaturan</span>
                    </a-menu-item>
                </a-menu>
            </a-drawer>

            <!-- Main Content -->
            <a-layout class="min-w-0">
                <a-layout-header
                    class="sticky! top-0 z-20 flex h-16! items-center justify-between gap-2 border-b px-4! sm:px-6!"
                    :class="isDark ? 'border-slate-800 bg-slate-900!' : 'border-slate-200 bg-white!'"
                >
                    <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                        <a-button type="text" @click="toggleSidebar">
                            <template #icon>
                                <MenuOutlined v-if="isMobile" />
                                <MenuUnfoldOutlined v-else-if="collapsed" />
                                <MenuFoldOutlined v-else />
                            </template>
                        </a-button>

                        <button
                            type="button"
                            class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-xs transition"
                            :class="
                                isDark
                                    ? 'border-slate-700 bg-slate-800 text-slate-300 hover:border-slate-600'
                                    : 'border-slate-200 bg-slate-50 text-slate-500 hover:border-slate-300'
                            "
                            @click="searchOpen = true"
                        >
                            <SearchOutlined />
                            <span class="hidden sm:inline">Cari obat, barang, atau kotak P3K...</span>
                            <kbd
                                class="hidden rounded border px-1.5 py-0.5 font-mono text-[10px] md:inline"
                                :class="
                                    isDark
                                        ? 'border-slate-600 bg-slate-900 text-slate-400'
                                        : 'border-slate-300 bg-white text-slate-400'
                                "
                            >
                                Ctrl+K
                            </kbd>
                        </button>
                    </div>

                    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                        <a-tooltip :title="isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'">
                            <a-switch :checked="isDark" @change="toggleTheme">
                                <template #checkedChildren><BulbOutlined /></template>
                                <template #unCheckedChildren><BulbOutlined /></template>
                            </a-switch>
                        </a-tooltip>

                        <a-dropdown trigger="click" placement="bottomRight">
                            <button
                                type="button"
                                class="flex cursor-pointer items-center gap-2.5 rounded-lg border-0 bg-transparent px-2 py-1.5 text-left transition hover:bg-slate-100 dark:hover:bg-slate-800"
                            >
                                <a-avatar
                                    :size="34"
                                    style="background-color: #1677ff; font-weight: 600"
                                >
                                    {{ userInitials }}
                                </a-avatar>
                                <div class="hidden leading-tight sm:block">
                                    <div class="text-sm font-medium text-slate-900 dark:text-slate-100">
                                        {{ user?.name }}
                                    </div>
                                    <div class="text-xs text-slate-500 dark:text-slate-400">
                                        {{ user?.job_title || primaryRole }}
                                    </div>
                                </div>
                            </button>
                            <template #overlay>
                                <a-menu>
                                    <a-menu-item key="profile" @click="navigate('profile.edit')">
                                        <template #icon><UserOutlined /></template>
                                        Profil Saya
                                    </a-menu-item>
                                    <a-menu-divider />
                                    <a-menu-item key="logout" danger @click="handleLogout">
                                        <template #icon><LogoutOutlined /></template>
                                        Keluar
                                    </a-menu-item>
                                </a-menu>
                            </template>
                        </a-dropdown>
                    </div>
                </a-layout-header>

                <a-layout-content class="p-4 sm:p-6">
                    <div class="mx-auto max-w-7xl">
                        <slot />
                    </div>
                </a-layout-content>
            </a-layout>
        </a-layout>

        <GlobalSearchModal v-model:open="searchOpen" />
    </a-config-provider>
</template>
