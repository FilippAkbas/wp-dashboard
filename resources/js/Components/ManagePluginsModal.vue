<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="$emit('close')"></div>
        <div class="relative w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 shadow-2xl max-h-[85vh] flex flex-col">

            <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4 flex-shrink-0">
                <h2 class="font-semibold text-slate-100">Библиотека плагинов</h2>
                <button @click="$emit('close')" class="text-slate-400 hover:text-slate-200 text-xl leading-none">&times;</button>
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-4">

                <!-- Список плагинов -->
                <div v-if="list.length > 0" class="space-y-2">
                    <div
                        v-for="plugin in list"
                        :key="plugin.slug"
                        class="rounded-lg border border-slate-700 bg-slate-800/50 px-4 py-3"
                    >
                        <div v-if="editing?.slug !== plugin.slug" class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-slate-200 truncate">{{ plugin.name }}</p>
                                <p class="text-xs text-slate-500 truncate mt-0.5">{{ plugin.url || '— нет URL —' }}</p>
                            </div>
                            <div class="flex gap-2 flex-shrink-0">
                                <button @click="startEdit(plugin)" class="text-xs text-slate-400 hover:text-slate-200 transition-colors">Изменить</button>
                                <button @click="remove(plugin.slug)" class="text-xs text-red-400 hover:text-red-300 transition-colors">Удалить</button>
                            </div>
                        </div>

                        <!-- Edit inline -->
                        <div v-else class="space-y-2">
                            <input v-model="editing.name" placeholder="Название" class="w-full rounded border border-slate-600 bg-slate-700 px-2.5 py-1.5 text-sm text-slate-100 focus:border-indigo-500 focus:outline-none" />
                            <input v-model="editing.url" placeholder="https://..." class="w-full rounded border border-slate-600 bg-slate-700 px-2.5 py-1.5 text-sm text-slate-100 focus:border-indigo-500 focus:outline-none" />
                            <div class="flex justify-end gap-2">
                                <button @click="editing = null" class="text-xs text-slate-400 hover:text-slate-200">Отмена</button>
                                <button @click="saveEdit(plugin.slug)" class="text-xs text-indigo-400 hover:text-indigo-300 font-medium">Сохранить</button>
                            </div>
                        </div>
                    </div>
                </div>

                <p v-else class="text-sm text-slate-500 text-center py-4">Список пуст. Добавьте первый плагин.</p>

                <!-- Форма добавления -->
                <div class="rounded-lg border border-slate-700 bg-slate-800/30 p-4 space-y-3">
                    <p class="text-xs font-medium text-slate-400 uppercase tracking-wide">Добавить плагин</p>

                    <div class="grid grid-cols-2 gap-2">
                        <input
                            v-model="newPlugin.name"
                            placeholder="Название"
                            class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                        />
                        <input
                            v-model="newPlugin.slug"
                            placeholder="slug (напр. woocommerce)"
                            class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>

                    <input
                        v-model="newPlugin.url"
                        placeholder="https://downloads.wordpress.org/plugin/slug.latest-stable.zip"
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    />

                    <p class="text-xs text-slate-500">
                        WordPress.org: <code class="text-slate-400">https://downloads.wordpress.org/plugin/SLUG.latest-stable.zip</code>
                    </p>

                    <p v-if="addError" class="text-xs text-red-400">{{ addError }}</p>

                    <button
                        @click="add"
                        :disabled="adding || !newPlugin.name || !newPlugin.slug || !newPlugin.url"
                        class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-40 transition-colors"
                    >
                        {{ adding ? 'Добавление...' : '+ Добавить' }}
                    </button>
                </div>
            </div>

            <div class="border-t border-slate-800 px-6 py-4 flex-shrink-0">
                <button @click="$emit('close')" class="w-full rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800 transition-colors">
                    Закрыть
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
    initialPlugins: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'updated']);

const list    = ref([...props.initialPlugins]);
const editing = ref(null);
const adding  = ref(false);
const addError = ref('');

const newPlugin = ref({ slug: '', name: '', url: '' });

// Auto-fill slug from WordPress.org URL
watch(() => newPlugin.value.url, (url) => {
    if (!newPlugin.value.slug && url) {
        const m = url.match(/\/plugin\/([a-z0-9_-]+)\./i);
        if (m) newPlugin.value.slug = m[1];
    }
});

const add = async () => {
    addError.value = '';
    adding.value = true;
    try {
        await axios.post('/plugin-library', newPlugin.value);
        list.value.push({ ...newPlugin.value });
        newPlugin.value = { slug: '', name: '', url: '' };
        emit('updated', list.value);
    } catch (e) {
        addError.value = e.response?.data?.error ?? 'Ошибка добавления';
    } finally {
        adding.value = false;
    }
};

const remove = async (slug) => {
    await axios.delete(`/plugin-library/${slug}`);
    list.value = list.value.filter(p => p.slug !== slug);
    emit('updated', list.value);
};

const startEdit = (plugin) => {
    editing.value = { ...plugin };
};

const saveEdit = async (slug) => {
    await axios.put(`/plugin-library/${slug}`, {
        name: editing.value.name,
        url:  editing.value.url,
    });
    const idx = list.value.findIndex(p => p.slug === slug);
    if (idx !== -1) list.value[idx] = { ...editing.value };
    editing.value = null;
    emit('updated', list.value);
};
</script>
