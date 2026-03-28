<template>
    <div class="rounded-xl border bg-slate-900 p-5 hover:border-slate-700 transition-colors"
         :class="site.clone_info ? 'border-indigo-900/60' : 'border-slate-800'">
        <!-- Header -->
        <div class="flex items-start justify-between mb-3">
            <div class="min-w-0 flex-1">
                <a v-if="isRunning" :href="'https://' + site.domain" target="_blank" rel="noopener noreferrer"
                    class="font-semibold text-slate-100 truncate max-w-[200px] hover:text-emerald-400 transition-colors block" :title="site.domain">{{ site.domain }} ↗</a>
                <h3 v-else class="font-semibold text-slate-100 truncate max-w-[200px]" :title="site.domain">{{ site.domain }}</h3>
                <p class="text-xs text-slate-500 mt-0.5">{{ site.site_name }}</p>
            </div>
            <div class="flex items-center gap-1.5 flex-shrink-0">
                <span :class="statusDot" class="h-2 w-2 rounded-full flex-shrink-0"></span>
                <span :class="statusText" class="text-xs font-medium">{{ statusLabel }}</span>
            </div>
        </div>

        <!-- Clone badge -->
        <div v-if="site.clone_info" class="mb-3 rounded-md bg-indigo-950/60 border border-indigo-900/50 px-2.5 py-1.5 text-xs">
            <span class="text-indigo-400">Клон ←</span>
            <span class="text-indigo-200 font-medium ml-1">{{ site.clone_info.master_domain }}</span>
            <span v-if="site.clone_info.last_synced_at" class="text-slate-500 ml-2">· {{ formatSyncDate(site.clone_info.last_synced_at) }}</span>
            <span v-else class="text-amber-500 ml-2">· не синхронизирован</span>
        </div>

        <!-- Master badge (has children) -->
        <div v-else-if="site.children_count > 0" class="mb-3 rounded-md bg-emerald-950/40 border border-emerald-900/40 px-2.5 py-1.5 text-xs">
            <span class="text-emerald-400">Основной</span>
            <span class="text-slate-400 ml-1">→ {{ site.children_count }} {{ childrenLabel }}</span>
        </div>

        <!-- Container statuses -->
        <div class="flex flex-wrap gap-2 mb-3">
            <span class="inline-flex items-center gap-1 rounded-md bg-slate-800 px-2 py-1 text-xs text-slate-400">
                <span :class="site.wp_status === 'running' ? 'text-emerald-400' : 'text-slate-600'">●</span>
                WP
            </span>
            <span class="inline-flex items-center gap-1 rounded-md bg-slate-800 px-2 py-1 text-xs text-slate-400">
                <span :class="site.nginx_status === 'running' ? 'text-emerald-400' : 'text-slate-600'">●</span>
                Nginx
            </span>
            <span v-if="site.active_theme" class="inline-flex items-center gap-1 rounded-md bg-slate-800 px-2 py-1 text-xs text-slate-400" :title="site.active_theme">
                <span class="text-violet-400">◈</span>
                {{ site.active_theme_name || site.active_theme }}
            </span>
            <span v-if="site.overrides && site.overrides.length" class="inline-flex items-center gap-1 rounded-md bg-indigo-900/40 px-2 py-1 text-xs text-indigo-300">
                {{ site.overrides.length }} override{{ site.overrides.length > 1 ? 's' : '' }}
            </span>
        </div>

        <!-- Actions -->
        <div class="flex flex-wrap gap-2">
            <template v-if="isRunning">
                <ActionButton @click="$emit('stop')" variant="warning" :loading="loading === 'stop'">Стоп</ActionButton>
                <ActionButton @click="$emit('clear-cache')" variant="secondary" :loading="loading === 'cache'">Очистить кэш</ActionButton>
                <ActionButton @click="$emit('wp-login')" variant="secondary">WP Admin ↗</ActionButton>
            </template>
            <template v-else>
                <ActionButton @click="$emit('start')" variant="success" :loading="loading === 'start'">Запустить</ActionButton>
            </template>

            <ActionButton @click="$emit('open-settings')" variant="secondary" :class="hasOverrides ? 'ring-1 ring-amber-500' : ''">
                Настройки{{ hasOverrides ? ' ●' : '' }}
            </ActionButton>

            <!-- Clone actions -->
            <template v-if="site.clone_info">
                <ActionButton @click="$emit('sync')" variant="secondary" :loading="loading === 'sync'" class="ring-1 ring-indigo-700">
                    Синхронизировать
                </ActionButton>
                <ActionButton @click="$emit('open-overrides')" variant="secondary">
                    Переопределения
                </ActionButton>
                <ActionButton @click="showUnlinkConfirm = true" variant="secondary">Отвязать</ActionButton>
            </template>
            <template v-else>
                <ActionButton @click="$emit('open-clone-link')" variant="secondary">Клонировать</ActionButton>
            </template>

            <ActionButton @click="showDeleteConfirm = true" variant="danger">Удалить</ActionButton>
        </div>

        <!-- Unlink confirm -->
        <div v-if="showUnlinkConfirm" class="mt-4 rounded-lg border border-slate-700 bg-slate-800/60 p-3">
            <p class="text-sm text-slate-300 mb-3">Отвязать <strong>{{ site.domain }}</strong> от основного сайта? Данные сайта останутся без изменений.</p>
            <div class="flex gap-2">
                <ActionButton @click="$emit('unlink')" variant="warning" :loading="loading === 'unlink'">Отвязать</ActionButton>
                <ActionButton @click="showUnlinkConfirm = false" variant="secondary">Отмена</ActionButton>
            </div>
        </div>

        <!-- Delete confirm -->
        <div v-if="showDeleteConfirm" class="mt-4 rounded-lg border border-red-900 bg-red-950/50 p-3">
            <p class="text-sm text-red-300 mb-3">Удалить <strong>{{ site.domain }}</strong>? Контейнеры, Docker-тома и база данных будут удалены. Файлы сохранятся в бэкап.</p>
            <div class="flex gap-2">
                <ActionButton @click="$emit('delete')" variant="danger" :loading="loading === 'delete'">Подтвердить удаление</ActionButton>
                <ActionButton @click="showDeleteConfirm = false" variant="secondary">Отмена</ActionButton>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import ActionButton from './ActionButton.vue';

const props = defineProps({
    site:    Object,
    loading: String,
});

defineEmits(['start', 'stop', 'clear-cache', 'wp-login', 'delete', 'open-settings', 'sync', 'unlink', 'open-overrides', 'open-clone-link']);

const showDeleteConfirm = ref(false);
const showUnlinkConfirm = ref(false);

const isRunning = computed(() => props.site.wp_status === 'running' && props.site.nginx_status === 'running');
const isPartial = computed(() => props.site.wp_status === 'running' || props.site.nginx_status === 'running');

const hasOverrides = computed(() => {
    const s = props.site.dashboard_settings ?? {};
    return Object.values(s).some(v => v && v !== 'inherit');
});

const statusDot = computed(() => {
    if (isRunning.value) return 'bg-emerald-400';
    if (isPartial.value) return 'bg-amber-400';
    return 'bg-slate-600';
});

const statusText = computed(() => {
    if (isRunning.value) return 'text-emerald-400';
    if (isPartial.value) return 'text-amber-400';
    return 'text-slate-500';
});

const statusLabel = computed(() => {
    if (isRunning.value) return 'Работает';
    if (isPartial.value) return 'Частично';
    return 'Остановлен';
});

const childrenLabel = computed(() => {
    const n = props.site.children_count;
    const mod10 = n % 10;
    const mod100 = n % 100;
    if (mod100 >= 11 && mod100 <= 14) return 'клонов';
    if (mod10 === 1) return 'клон';
    if (mod10 >= 2 && mod10 <= 4) return 'клона';
    return 'клонов';
});

const formatSyncDate = (iso) => {
    const d = new Date(iso);
    const now = new Date();
    const diffMs = now - d;
    const diffMin = Math.floor(diffMs / 60000);
    const diffH   = Math.floor(diffMs / 3600000);
    const diffD   = Math.floor(diffMs / 86400000);
    if (diffMin < 2)  return 'только что';
    if (diffMin < 60) return `${diffMin} мин. назад`;
    if (diffH < 24)   return `${diffH} ч. назад`;
    return `${diffD} дн. назад`;
};
</script>
