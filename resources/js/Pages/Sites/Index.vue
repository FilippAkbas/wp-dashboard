<template>
    <AppLayout>
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-lg font-semibold text-slate-100">Сайты</h1>
                <p class="text-sm text-slate-400">{{ sites.length }} {{ sitesCountLabel }}</p>
            </div>
            <button
                @click="showCreateModal = true"
                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 transition-colors"
            >
                <span class="text-lg leading-none">+</span>
                Новый сайт
            </button>
        </div>

        <!-- Empty state -->
        <div v-if="sites.length === 0" class="rounded-xl border border-slate-800 bg-slate-900 p-12 text-center">
            <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-slate-800 text-2xl">🌐</div>
            <h3 class="font-medium text-slate-200 mb-1">Сайтов пока нет</h3>
            <p class="text-sm text-slate-400 mb-4">Создайте первый WordPress-сайт.</p>
            <button
                @click="showCreateModal = true"
                class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 transition-colors"
            >
                + Создать сайт
            </button>
        </div>

        <!-- Sites grid -->
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <SiteCard
                v-for="site in sites"
                :key="site.domain"
                :site="site"
                :loading="loadingMap[site.domain]"
                @start="handleStart(site.domain)"
                @stop="handleStop(site.domain)"
                @clear-cache="handleClearCache(site.domain)"
                @wp-login="handleWpLogin(site.domain)"
                @delete="handleDelete(site.domain)"
                @open-settings="handleOpenSettings(site.domain)"
                @sync="handleSync(site.domain)"
                @unlink="handleUnlink(site.domain)"
                @open-overrides="handleOpenOverrides(site.domain)"
                @open-clone-link="handleOpenCloneLink(site.domain)"
            />
        </div>

        <!-- Create modal -->
        <CreateSiteModal
            v-if="showCreateModal"
            :themes="themes"
            :plugins="currentPlugins"
            @close="showCreateModal = false"
            @manage-plugins="showManagePlugins = true"
        />

        <!-- Manage plugins modal -->
        <ManagePluginsModal
            v-if="showManagePlugins"
            :initial-plugins="currentPlugins"
            @close="showManagePlugins = false"
            @updated="currentPlugins = $event"
        />

        <!-- Settings modal -->
        <SiteSettingsModal
            v-if="settingsModal"
            :domain="settingsModal.domain"
            :current-settings="settingsModal.currentSettings"
            :themes="themes"
            :active-theme="settingsModal.activeTheme"
            @close="settingsModal = null"
        />

        <!-- Clone link modal -->
        <CloneLinkModal
            v-if="cloneLinkModal"
            :domain="cloneLinkModal"
            :all-domains="site_domains"
            @close="cloneLinkModal = null"
        />

        <!-- Site overrides modal -->
        <SiteOverridesModal
            v-if="overridesModal"
            :domain="overridesModal.domain"
            :overrides="overridesModal.overrides"
            @close="overridesModal = null"
        />
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SiteCard from '@/Components/SiteCard.vue';
import CreateSiteModal from '@/Components/CreateSiteModal.vue';
import ManagePluginsModal from '@/Components/ManagePluginsModal.vue';
import SiteSettingsModal from '@/Components/SiteSettingsModal.vue';
import CloneLinkModal from '@/Components/CloneLinkModal.vue';
import SiteOverridesModal from '@/Components/SiteOverridesModal.vue';

const props = defineProps({
    sites:        Array,
    themes:       { type: Array, default: () => [] },
    plugins:      { type: Array, default: () => [] },
    site_domains: { type: Array, default: () => [] },
});

const sitesCountLabel = computed(() => {
    const n = props.sites.length;
    const mod10 = n % 10;
    const mod100 = n % 100;
    if (mod100 >= 11 && mod100 <= 14) return 'сайтов';
    if (mod10 === 1) return 'сайт';
    if (mod10 >= 2 && mod10 <= 4) return 'сайта';
    return 'сайтов';
});

const showCreateModal   = ref(false);
const showManagePlugins = ref(false);
const loadingMap        = ref({});
const settingsModal     = ref(null);
const cloneLinkModal    = ref(null);
const overridesModal    = ref(null);
const currentPlugins    = ref(props.plugins);

const withLoading = (domain, action, fn) => {
    loadingMap.value[domain] = action;
    fn(() => { loadingMap.value[domain] = null; });
};

const handleStart = (domain) => {
    withLoading(domain, 'start', (done) => {
        router.post(`/sites/${domain}/start`, {}, { onFinish: done });
    });
};

const handleStop = (domain) => {
    withLoading(domain, 'stop', (done) => {
        router.post(`/sites/${domain}/stop`, {}, { onFinish: done });
    });
};

const handleClearCache = (domain) => {
    withLoading(domain, 'cache', (done) => {
        router.post(`/sites/${domain}/clear-cache`, {}, { onFinish: done });
    });
};

const handleWpLogin = (domain) => {
    window.open(`/sites/${domain}/wp-login`, '_blank');
};

const handleDelete = (domain) => {
    withLoading(domain, 'delete', (done) => {
        router.delete(`/sites/${domain}`, { onFinish: done });
    });
};

const handleOpenSettings = (domain) => {
    const site = props.sites.find(s => s.domain === domain);
    settingsModal.value = {
        domain,
        currentSettings: site?.dashboard_settings ?? {},
        activeTheme: site?.active_theme ?? '',
    };
};

const handleSync = (domain) => {
    withLoading(domain, 'sync', (done) => {
        router.post(`/sites/${domain}/clone/sync`, {}, { onFinish: done });
    });
};

const handleUnlink = (domain) => {
    withLoading(domain, 'unlink', (done) => {
        router.delete(`/sites/${domain}/clone/link`, { onFinish: done });
    });
};

const handleOpenOverrides = (domain) => {
    const site = props.sites.find(s => s.domain === domain);
    overridesModal.value = {
        domain,
        overrides: site?.overrides ?? [],
    };
};

const handleOpenCloneLink = (domain) => {
    cloneLinkModal.value = domain;
};
</script>
