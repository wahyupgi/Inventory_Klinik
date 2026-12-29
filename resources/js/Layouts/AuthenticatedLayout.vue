<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { message } from 'ant-design-vue';
import idID from 'ant-design-vue/es/locale/id_ID';
import dayjs, { type Dayjs } from 'dayjs';
import {
    ClockCircleOutlined,
    CloseOutlined,
    DownOutlined,
    LogoutOutlined,
    MenuFoldOutlined,
    MenuOutlined,
    MenuUnfoldOutlined,
    SearchOutlined,
    UserOutlined,
} from '@ant-design/icons-vue';
import ClinicLogo from '@/Components/ClinicLogo.vue';
import ClinicNavIcon, { type ClinicNavIconName } from '@/Components/ClinicNavIcon.vue';
import GlobalSearchModal from '@/Components/GlobalSearchModal.vue';
import { useBreakpoint } from '@/Composables/useBreakpoint';
import { useIdleLogout } from '@/Composables/useIdleLogout';
import { useTheme } from '@/Composables/useTheme';
import { usePermissions } from '@/Composables/usePermissions';
import type { SharedPageProps } from '@/Types';

interface NavLeafItem {
    key: string;
    routeName: string;
    label: string;
    icon: ClinicNavIconName;
}

interface NavGroupItem {
    key: string;
    label: string;
    icon: ClinicNavIconName;
    children: NavLeafItem[];
}

type NavEntry = NavLeafItem | NavGroupItem;

function isNavGroup(entry: NavEntry): entry is NavGroupItem {
    return 'children' in entry;
}

const MASTER_DATA_KEY = 'master-data';
const MASTER_DATA_CHILD_KEYS = new Set(['stocks', 'restock', 'usage', 'clinic-supplies']);

const page = usePage<SharedPageProps>();
const { isDark, antdThemeConfig, toggleTheme } = useTheme();
const { can } = usePermissions();
const { viewportWidth, isPhone, isMobile, isTablet, isDesktop } = useBreakpoint();
const {
    warningOpen: idleWarningOpen,
    formattedRemaining: idleFormattedRemaining,
    timeoutLabel: idleTimeoutLabel,
    extending: idleExtending,
    loggingOut: idleLoggingOut,
    extendSession: handleExtendSession,
    logoutNow: handleIdleLogoutNow,
    broadcastManualLogout,
} = useIdleLogout();

const collapsed = ref<boolean>(Boolean(page.props.auth?.user?.preferences?.sidebar_collapsed));
const navDrawerOpen = ref<boolean>(false);
const searchOpen = ref<boolean>(false);
const profileMenuOpen = ref<boolean>(false);
const kpiPickerOpen = ref<boolean>(false);
let kpiPickerCloseTimer: ReturnType<typeof setTimeout> | null = null;

const navDrawerWidth = computed(() => Math.min(280, Math.round(viewportWidth.value * 0.85)));

const navItems = computed<NavEntry[]>(() => {
    const masterDataChildren: Array<NavLeafItem & { allowed: boolean }> = [
        {
            key: 'stocks',
            routeName: 'inventory.stocks.index',
            label: 'Stok & Barang',
            icon: 'stocks',
            allowed: can('stocks.view'),
        },
        {
            key: 'restock',
            routeName: 'transactions.goods-receipts.index',
            label: 'Ambil Stok',
            icon: 'restock',
            allowed: can('goods_receipts.view'),
        },
        {
            key: 'usage',
            routeName: 'transactions.goods-issues.index',
            label: 'Pemakaian Klinik',
            icon: 'usage',
            allowed: can('goods_issues.view'),
        },
        {
            key: 'clinic-supplies',
            routeName: 'master.clinic-supplies.index',
            label: 'Barang Klinik',
            icon: 'clinic-supplies',
            allowed: can('stocks.view') || can('goods_receipts.view') || can('goods_issues.view'),
        },
    ];

    const allowedMasterChildren: NavLeafItem[] = masterDataChildren
        .filter((item) => item.allowed)
        .map(({ allowed: _allowed, ...item }) => item);

    const items: NavEntry[] = [];

    if (can('dashboard.view')) {
        items.push({
            key: 'dashboard',
            routeName: 'dashboard',
            label: 'Dashboard',
            icon: 'dashboard',
        });
    }

    if (can('patient_visits.view')) {
        items.push({
            key: 'visits',
            routeName: 'patient-visits.index',
            label: 'Kunjungan Pasien',
            icon: 'visits',
        });
    }

    if (allowedMasterChildren.length > 0) {
        items.push({
            key: MASTER_DATA_KEY,
            label: 'Master Data',
            icon: 'master-data',
            children: allowedMasterChildren,
        });
    }

    if (can('first_aid_kits.view')) {
        items.push({
            key: 'p3k',
            routeName: 'first-aid-kits.index',
            label: 'Kotak P3K',
            icon: 'p3k',
        });
    }

    if (can('settings.view')) {
        items.push({
            key: 'settings',
            routeName: 'settings.edit',
            label: 'Pengaturan',
            icon: 'settings',
        });
    }

    return items;
});

watch(isDesktop, (desktop) => {
    if (desktop) {
        navDrawerOpen.value = false;
    }
});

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
    if (component.startsWith('Master/ClinicSupplies/')) return 'clinic-supplies';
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
    if (clean.includes('/master/barang-klinik')) return 'clinic-supplies';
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

const isSiderCollapsed = computed(() => isTablet.value || collapsed.value);

const selectedKeys = ref<string[]>([routeBasedKey.value]);
const siderOpenKeys = ref<string[]>([]);
const drawerOpenKeys = ref<string[]>([]);

watch(
    [pendingKey, routeBasedKey],
    ([pending, resolved]) => {
        selectedKeys.value = [pending ?? resolved];
    },
    { immediate: true }
);

watch(
    [routeBasedKey, isSiderCollapsed],
    ([resolvedKey, siderCollapsed]) => {
        if (siderCollapsed) {
            siderOpenKeys.value = [];
            return;
        }
        if (MASTER_DATA_CHILD_KEYS.has(resolvedKey) && !siderOpenKeys.value.includes(MASTER_DATA_KEY)) {
            siderOpenKeys.value = [...siderOpenKeys.value, MASTER_DATA_KEY];
        }
    },
    { immediate: true }
);

watch(
    [routeBasedKey, navDrawerOpen],
    ([resolvedKey]) => {
        if (MASTER_DATA_CHILD_KEYS.has(resolvedKey) && !drawerOpenKeys.value.includes(MASTER_DATA_KEY)) {
            drawerOpenKeys.value = [...drawerOpenKeys.value, MASTER_DATA_KEY];
        }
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

const kpiPeriodValue = computed<Dayjs>(() => {
    const raw = user.value?.preferences?.kpi_period;
    const parsed = raw ? dayjs(`${raw}-01`, 'YYYY-MM-DD') : dayjs();
    return parsed.isValid() ? parsed : dayjs();
});

function isDisabledKpiMonth(current: Dayjs): boolean {
    const year = current.year();
    return year < 2020 || year > dayjs().year() + 1;
}

function handleKpiPickerOpenChange(open: boolean): void {
    if (kpiPickerCloseTimer) {
        clearTimeout(kpiPickerCloseTimer);
        kpiPickerCloseTimer = null;
    }
    if (open) {
        kpiPickerOpen.value = true;
    } else {
        kpiPickerCloseTimer = setTimeout(() => {
            kpiPickerOpen.value = false;
            kpiPickerCloseTimer = null;
        }, 150);
    }
}

function handleProfileMenuOpenChange(nextOpen: boolean): void {
    if (!nextOpen && kpiPickerOpen.value) {
        return;
    }
    profileMenuOpen.value = nextOpen;
}

function handleKpiPeriodChange(value: Dayjs | string | null): void {
    if (!value) return;
    const parsed = dayjs.isDayjs(value) ? value : dayjs(value);
    if (!parsed.isValid()) return;

    if (kpiPickerCloseTimer) {
        clearTimeout(kpiPickerCloseTimer);
        kpiPickerCloseTimer = null;
    }
    kpiPickerOpen.value = false;
    profileMenuOpen.value = false;
    navDrawerOpen.value = false;

    router.patch(
        route('profile.preferences'),
        { kpi_period: parsed.format('YYYY-MM') },
        {
            preserveScroll: true,
            preserveState: true,
        }
    );
}

function openProfileFromDropdown(): void {
    profileMenuOpen.value = false;
    navigate('profile.edit');
}

function logoutFromDropdown(): void {
    profileMenuOpen.value = false;
    handleLogout();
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
    'master.clinic-supplies.index': 'clinic-supplies',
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
        {
            name: 'master.clinic-supplies.index',
            allowed: can('stocks.view') || can('goods_receipts.view') || can('goods_issues.view'),
        },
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
    if (kpiPickerCloseTimer) clearTimeout(kpiPickerCloseTimer);
    cancelScheduledPrefetch();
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
    if (!isDesktop.value) {
        navDrawerOpen.value = !navDrawerOpen.value;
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
    navDrawerOpen.value = false;
    const targetKey = routeKeyMap[routeName];
    if (routeBasedKey.value === targetKey && pendingKey.value === null) {
        return;
    }
    pendingKey.value = targetKey ?? null;
    router.visit(route(routeName));
}

function handleThemeChange(_checked: boolean | string | number, event?: Event): void {
    toggleTheme(event);
}

function handleLogout(): void {
    broadcastManualLogout();
    router.flushAll();
    router.post(route('logout'));
}
</script>

<template>
    <a-config-provider :theme="antdThemeConfig" :locale="idID">
        <a-layout class="min-h-screen">
            <!-- Tablet Icon Rail & Desktop Sidebar -->
            <a-layout-sider
                v-if="!isMobile"
                :collapsed="isSiderCollapsed"
                :trigger="null"
                collapsible
                :width="isTablet ? 72 : 244"
                :collapsed-width="isTablet ? 72 : 76"
                theme="dark"
                class="clinic-sidebar sticky! top-0 z-30 h-screen self-start border-r"
            >
                <div class="flex h-full flex-col">
                    <div
                        class="flex h-16 shrink-0 items-center gap-3 border-b border-white/15 px-4 dark:border-slate-700/50"
                        :class="isSiderCollapsed ? 'justify-center px-0' : ''"
                    >
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/95 p-1.5 shadow-xs ring-1 ring-white/25 dark:bg-sky-950/70 dark:ring-sky-400/25">
                            <ClinicLogo size="sm" class="h-7! w-7!" />
                        </div>
                        <div v-if="!isSiderCollapsed" class="min-w-0 leading-tight">
                            <div class="truncate text-[15px] font-bold tracking-tight text-white">
                         Inventory Klinik
                            </div>
                            <div class="mt-0.5 truncate text-[11px] font-semibold tracking-wide text-sky-100/80 dark:text-slate-300/80">
                                {{ clinicName }}
                            </div>
                        </div>
                    </div>

                    <div class="flex-1 overflow-x-hidden overflow-y-auto py-3">
                        <a-menu
                            v-model:open-keys="siderOpenKeys"
                            :selected-keys="selectedKeys"
                            mode="inline"
                            theme="dark"
                            class="clinic-sidebar-menu border-r-0!"
                            style="background: transparent"
                        >
                            <template v-for="item in navItems" :key="item.key">
                                <a-sub-menu
                                    v-if="isNavGroup(item)"
                                    :key="item.key"
                                    popup-class-name="clinic-sidebar-popup"
                                >
                                    <template #icon><ClinicNavIcon :name="item.icon" /></template>
                                    <template #title>{{ item.label }}</template>
                                    <a-menu-item
                                        v-for="child in item.children"
                                        :key="child.key"
                                        @mouseenter="schedulePrefetch(child.routeName)"
                                        @mouseleave="cancelScheduledPrefetch"
                                        @click="navigate(child.routeName)"
                                    >
                                        <template #icon><ClinicNavIcon :name="child.icon" size="sm" /></template>
                                        <span>{{ child.label }}</span>
                                    </a-menu-item>
                                </a-sub-menu>
                                <a-menu-item
                                    v-else
                                    :key="item.key"
                                    @mouseenter="schedulePrefetch(item.routeName)"
                                    @mouseleave="cancelScheduledPrefetch"
                                    @click="navigate(item.routeName)"
                                >
                                    <template #icon><ClinicNavIcon :name="item.icon" /></template>
                                    <span>{{ item.label }}</span>
                                </a-menu-item>
                            </template>
                        </a-menu>
                    </div>
                </div>
            </a-layout-sider>

            <!-- Phone & Tablet Navigation Drawer -->
            <a-drawer
                v-if="!isDesktop"
                v-model:open="navDrawerOpen"
                placement="left"
                :width="navDrawerWidth"
                :closable="false"
                :body-style="{ padding: 0 }"
            >
                <div class="clinic-sidebar-surface flex h-full flex-col">
                    <div
                        class="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-white/15 px-4 sm:h-16 dark:border-slate-700/50"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/95 p-1.5 shadow-xs ring-1 ring-white/25 dark:bg-sky-950/70 dark:ring-sky-400/25">
                                <ClinicLogo size="sm" class="h-7! w-7!" />
                            </div>
                            <div class="min-w-0 leading-tight">
                                <div class="truncate text-[15px] font-bold tracking-tight text-white">
                                Inventory Klinik
                                </div>
                                <div class="mt-0.5 truncate text-[11px] font-semibold tracking-wide text-sky-100/80 dark:text-slate-300/80">
                                    {{ clinicName }}
                                </div>
                            </div>
                        </div>

                        <a-button
                            type="text"
                            size="small"
                            aria-label="Tutup menu"
                            class="text-white/85! hover:bg-white/15! hover:text-white!"
                            @click="navDrawerOpen = false"
                        >
                            <template #icon><CloseOutlined /></template>
                        </a-button>
                    </div>

                    <div class="flex-1 overflow-y-auto py-2">
                        <a-menu
                            v-model:open-keys="drawerOpenKeys"
                            :selected-keys="selectedKeys"
                            mode="inline"
                            theme="dark"
                            class="clinic-sidebar-menu border-r-0!"
                            style="background: transparent"
                        >
                            <template v-for="item in navItems" :key="item.key">
                                <a-sub-menu v-if="isNavGroup(item)" :key="item.key">
                                    <template #icon><ClinicNavIcon :name="item.icon" /></template>
                                    <template #title>{{ item.label }}</template>
                                    <a-menu-item
                                        v-for="child in item.children"
                                        :key="child.key"
                                        @click="navigate(child.routeName)"
                                    >
                                        <template #icon><ClinicNavIcon :name="child.icon" size="sm" /></template>
                                        <span>{{ child.label }}</span>
                                    </a-menu-item>
                                </a-sub-menu>
                                <a-menu-item
                                    v-else
                                    :key="item.key"
                                    @click="navigate(item.routeName)"
                                >
                                    <template #icon><ClinicNavIcon :name="item.icon" /></template>
                                    <span>{{ item.label }}</span>
                                </a-menu-item>
                            </template>
                        </a-menu>
                    </div>

                    <div
                        class="shrink-0 border-t border-white/15 bg-black/15 p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] dark:border-slate-700/50 dark:bg-black/25"
                    >
                        <div class="mb-2.5 flex items-center gap-2.5">
                            <a-avatar
                                :size="34"
                                style="background-color: #20a7eb; font-weight: 600"
                                class="shrink-0 ring-2 ring-white/25"
                            >
                                {{ userInitials }}
                            </a-avatar>
                            <div class="min-w-0 flex-1 leading-tight">
                                <div class="truncate text-sm font-medium text-white">
                                    {{ user?.name }}
                                </div>
                                <div class="truncate text-xs text-sky-100/80 dark:text-slate-300/80">
                                    {{ user?.job_title || primaryRole }}
                                </div>
                            </div>
                        </div>
                        <div v-if="can('dashboard.view')" class="mb-2.5">
                            <div class="mb-1 text-[11px] font-medium text-sky-100/80 dark:text-slate-300/80">
                                Periode KPI
                            </div>
                            <a-date-picker
                                :value="kpiPeriodValue"
                                picker="month"
                                format="MMMM YYYY"
                                size="small"
                                :allow-clear="false"
                                :input-read-only="true"
                                :disabled-date="isDisabledKpiMonth"
                                class="w-full"
                                @change="handleKpiPeriodChange"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <a-button
                                size="small"
                                class="border-white/25! bg-white/12! text-white! hover:border-white/40! hover:bg-white/20!"
                                @click="navigate('profile.edit')"
                            >
                                <template #icon><UserOutlined /></template>
                                Profil
                            </a-button>
                            <a-button
                                size="small"
                                class="border-rose-300/40! bg-rose-500/20! text-rose-100! hover:border-rose-300/60! hover:bg-rose-500/35! hover:text-white!"
                                @click="handleLogout"
                            >
                                <template #icon><LogoutOutlined /></template>
                                Keluar
                            </a-button>
                        </div>
                    </div>
                </div>
            </a-drawer>

            <!-- Main Content -->
            <a-layout class="min-w-0">
                <a-layout-header
                    class="sticky! top-0 z-20 flex h-14! sm:h-16! items-center justify-between gap-2 border-b px-3! sm:px-5! lg:px-6!"
                    :class="isDark ? 'border-slate-800 bg-slate-900!' : 'border-slate-200 bg-white!'"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                        <a-button type="text" class="shrink-0" aria-label="Buka atau lipat menu" @click="toggleSidebar">
                            <template #icon>
                                <MenuOutlined v-if="isMobile" />
                                <MenuUnfoldOutlined v-else-if="isTablet || collapsed" />
                                <MenuFoldOutlined v-else />
                            </template>
                        </a-button>

                        <button
                            type="button"
                            class="flex min-w-0 flex-1 max-w-[200px] sm:max-w-xs md:max-w-sm lg:w-auto lg:flex-none cursor-pointer items-center gap-2 rounded-lg border px-2.5 sm:px-3 py-1.5 text-xs transition"
                            :class="
                                isDark
                                    ? 'border-slate-700 bg-slate-800 text-slate-300 hover:border-slate-600'
                                    : 'border-slate-200 bg-slate-50 text-slate-500 hover:border-slate-300'
                            "
                            @click="searchOpen = true"
                        >
                            <SearchOutlined class="shrink-0" />
                            <span class="truncate sm:hidden">Cari...</span>
                            <span class="hidden truncate sm:inline lg:hidden">Cari obat, barang, atau P3K...</span>
                            <span class="hidden lg:inline">Cari obat, barang, atau kotak P3K...</span>
                            <kbd
                                class="hidden rounded border px-1.5 py-0.5 font-mono text-[10px] lg:inline"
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

                    <div class="flex shrink-0 items-center gap-1.5 sm:gap-3">
                        <a-tooltip :title="isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'">
                            <a-switch
                                class="clinic-theme-switch"
                                :checked="isDark"
                                :size="isPhone ? 'small' : 'default'"
                                @change="handleThemeChange"
                            >
                                <template #checkedChildren><ClinicNavIcon name="moon" size="xs" /></template>
                                <template #unCheckedChildren><ClinicNavIcon name="sun" size="xs" /></template>
                            </a-switch>
                        </a-tooltip>

                        <a-dropdown
                            :open="profileMenuOpen"
                            trigger="click"
                            placement="bottomRight"
                            @open-change="handleProfileMenuOpenChange"
                        >
                            <button
                                type="button"
                                class="flex cursor-pointer items-center gap-2 rounded-lg border-0 bg-transparent px-1.5 py-1 text-left transition hover:bg-slate-100 sm:px-2 sm:py-1.5 dark:hover:bg-slate-800"
                            >
                                <a-avatar
                                    :size="isPhone ? 30 : 32"
                                    style="background-color: #2563eb; font-weight: 600"
                                    class="shrink-0"
                                >
                                    {{ userInitials }}
                                </a-avatar>
                                <span class="hidden max-w-[140px] truncate text-sm font-medium text-slate-900 sm:inline dark:text-slate-100">
                                    {{ user?.name }}
                                </span>
                                <DownOutlined class="hidden text-[11px] text-slate-400 sm:inline" />
                            </button>
                            <template #overlay>
                                <div
                                    class="w-64 rounded-xl border py-1.5 shadow-lg"
                                    :class="
                                        isDark
                                            ? 'border-slate-700 bg-slate-900 text-slate-100'
                                            : 'border-slate-200 bg-white text-slate-900'
                                    "
                                >
                                    <div class="px-4 py-2.5">
                                        <div class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                            {{ user?.name }}
                                        </div>
                                        <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                                            {{ user?.job_title || primaryRole }}
                                        </div>
                                    </div>

                                    <template v-if="can('dashboard.view')">
                                        <div
                                            class="border-t"
                                            :class="isDark ? 'border-slate-800' : 'border-slate-100'"
                                        />
                                        <div class="px-4 py-3" @click.stop>
                                            <div class="mb-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
                                                Periode KPI
                                            </div>
                                            <a-date-picker
                                                :value="kpiPeriodValue"
                                                picker="month"
                                                format="MMMM YYYY"
                                                :allow-clear="false"
                                                :input-read-only="true"
                                                :disabled-date="isDisabledKpiMonth"
                                                class="w-full"
                                                @open-change="handleKpiPickerOpenChange"
                                                @change="handleKpiPeriodChange"
                                            />
                                        </div>
                                    </template>

                                    <div
                                        class="border-t"
                                        :class="isDark ? 'border-slate-800' : 'border-slate-100'"
                                    />

                                    <div class="px-1.5 py-1">
                                        <button
                                            type="button"
                                            class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg border-0 bg-transparent px-2.5 py-2 text-left text-sm text-slate-700 transition hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800"
                                            @click="openProfileFromDropdown"
                                        >
                                            <UserOutlined class="text-slate-500 dark:text-slate-400" />
                                            <span>Profil Saya</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg border-0 bg-transparent px-2.5 py-2 text-left text-sm text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40"
                                            @click="logoutFromDropdown"
                                        >
                                            <LogoutOutlined />
                                            <span>Keluar</span>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </a-dropdown>
                    </div>
                </a-layout-header>

                <a-layout-content class="p-3 sm:p-4 md:p-5 lg:p-6 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                    <div class="mx-auto w-full min-w-0 max-w-7xl">
                        <slot />
                    </div>
                </a-layout-content>
            </a-layout>
        </a-layout>

        <GlobalSearchModal v-model:open="searchOpen" />

        <a-modal
            :open="idleWarningOpen"
            :closable="false"
            :mask-closable="false"
            :keyboard="false"
            :footer="null"
            :width="420"
            centered
        >
            <div class="flex flex-col items-center px-1 pt-2 pb-1 text-center">
                <div
                    class="mb-4 flex h-14 w-14 items-center justify-center rounded-full"
                    :class="isDark ? 'bg-amber-500/15 text-amber-400' : 'bg-amber-50 text-amber-600'"
                >
                    <ClockCircleOutlined class="text-2xl" />
                </div>

                <h3
                    class="m-0 text-lg font-bold tracking-tight"
                    :class="isDark ? 'text-slate-100' : 'text-slate-900'"
                >
                    Sesi Akan Segera Berakhir
                </h3>

                <p
                    class="mt-2 mb-0 text-sm leading-relaxed"
                    :class="isDark ? 'text-slate-300' : 'text-slate-600'"
                >
                    Tidak ada aktivitas selama hampir {{ idleTimeoutLabel }}. Demi keamanan data klinik, Anda akan keluar otomatis dalam:
                </p>

                <div
                    class="my-4 inline-flex min-w-[120px] items-center justify-center rounded-xl border px-5 py-2.5 font-mono text-2xl font-bold tracking-wider tabular-nums"
                    :class="
                        isDark
                            ? 'border-amber-500/30 bg-amber-500/10 text-amber-300'
                            : 'border-amber-200 bg-amber-50/80 text-amber-700'
                    "
                >
                    {{ idleFormattedRemaining }}
                </div>

                <div class="flex w-full items-center justify-center gap-2.5 pt-1">
                    <a-button
                        block
                        :disabled="idleExtending || idleLoggingOut"
                        :loading="idleLoggingOut"
                        @click="handleIdleLogoutNow"
                    >
                        Keluar Sekarang
                    </a-button>
                    <a-button
                        type="primary"
                        block
                        :loading="idleExtending"
                        :disabled="idleLoggingOut"
                        @click="handleExtendSession"
                    >
                        Lanjutkan Sesi
                    </a-button>
                </div>
            </div>
        </a-modal>
    </a-config-provider>
</template>
