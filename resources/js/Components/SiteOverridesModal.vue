<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm" @click.self="$emit('close')">
        <div class="w-full max-w-lg rounded-xl border border-slate-700 bg-slate-900 p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
            <!-- Header -->
            <div class="flex items-center justify-between mb-2">
                <div>
                    <h2 class="font-semibold text-slate-100">Переопределения</h2>
                    <p class="text-xs text-slate-500 mt-0.5 truncate max-w-[300px]">{{ domain }}</p>
                </div>
                <button @click="$emit('close')" class="text-slate-500 hover:text-slate-300 text-xl leading-none">&times;</button>
            </div>

            <p class="text-xs text-slate-500 mb-4">
                Эти значения wp_options применяются после каждой синхронизации — они не перезаписываются мастером.
            </p>

            <!-- Existing overrides -->
            <div v-if="overrides.length" class="mb-5 space-y-2">
                <div
                    v-for="ov in overrides"
                    :key="ov.option_name"
                    class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-mono text-indigo-300 truncate">{{ ov.option_name }}</p>
                            <p class="text-xs text-slate-400 mt-0.5 break-all line-clamp-2" :title="ov.option_value">{{ ov.option_value || '(пусто)' }}</p>
                        </div>
                        <button
                            @click="deleteOverride(ov.option_name)"
                            :disabled="deletingMap[ov.option_name]"
                            class="flex-shrink-0 text-slate-600 hover:text-red-400 transition-colors text-lg leading-none disabled:opacity-40"
                            title="Удалить переопределение"
                        >&times;</button>
                    </div>
                </div>
            </div>
            <div v-else class="mb-5 rounded-lg border border-slate-800 bg-slate-800/50 px-3 py-4 text-center text-xs text-slate-500">
                Переопределений нет. Все значения берутся с основного сайта после синхронизации.
            </div>

            <!-- Add new override -->
            <div class="border-t border-slate-700 pt-4">
                <p class="text-sm font-medium text-slate-300 mb-3">Добавить переопределение</p>

                <!-- Quick pick -->
                <div class="mb-3">
                    <label class="block text-xs text-slate-500 mb-1">Быстрый выбор</label>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="preset in presets"
                            :key="preset.key"
                            type="button"
                            @click="applyPreset(preset)"
                            class="rounded-md bg-slate-800 px-2 py-1 text-xs text-slate-400 hover:bg-slate-700 hover:text-slate-200 transition-colors"
                        >{{ preset.label }}</button>
                    </div>
                </div>

                <div class="space-y-2">
                    <div>
                        <label class="block text-xs text-slate-500 mb-1">Имя опции (option_name)</label>
                        <input
                            v-model="newOverride.option_name"
                            type="text"
                            placeholder="blogname"
                            class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 font-mono placeholder-slate-600 focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs text-slate-500">Значение</label>
                            <button
                                type="button"
                                @click="captureValue"
                                :disabled="!newOverride.option_name || capturing"
                                class="text-xs text-indigo-400 hover:text-indigo-300 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                            >
                                <span v-if="capturing" class="inline-block h-3 w-3 animate-spin rounded-full border border-current border-t-transparent mr-1"></span>
                                Прочитать текущее значение
                            </button>
                        </div>
                        <textarea
                            v-model="newOverride.option_value"
                            rows="3"
                            placeholder="Значение..."
                            class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 placeholder-slate-600 focus:border-indigo-500 focus:outline-none resize-y"
                        />
                        <p v-if="captureError" class="mt-1 text-xs text-red-400">{{ captureError }}</p>
                    </div>
                    <div class="flex justify-end">
                        <ActionButton
                            variant="primary"
                            :loading="saving"
                            :disabled="!newOverride.option_name || newOverride.option_value === ''"
                            @click="saveOverride"
                        >Сохранить</ActionButton>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import ActionButton from './ActionButton.vue';

const props = defineProps({
    domain:    { type: String, required: true },
    overrides: { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);

const newOverride  = ref({ option_name: '', option_value: '' });
const saving       = ref(false);
const capturing    = ref(false);
const captureError = ref('');
const deletingMap  = reactive({});

const presets = [
    { key: 'blogname',        label: 'Название сайта' },
    { key: 'blogdescription', label: 'Описание' },
    { key: 'admin_email',     label: 'Email администратора' },
    { key: 'wpseo_titles',    label: 'Yoast SEO: заголовки' },
    { key: 'rank_math_general_settings', label: 'Rank Math: общие' },
];

const applyPreset = (preset) => {
    newOverride.value.option_name  = preset.key;
    newOverride.value.option_value = '';
    captureError.value = '';
};

const captureValue = async () => {
    if (!newOverride.value.option_name) return;
    capturing.value    = true;
    captureError.value = '';
    try {
        const resp = await axios.get(`/sites/${props.domain}/clone/overrides/capture`, {
            params: { option: newOverride.value.option_name },
        });
        if (resp.data.success) {
            newOverride.value.option_value = resp.data.value;
        } else {
            captureError.value = resp.data.error ?? 'Не удалось прочитать значение';
        }
    } catch {
        captureError.value = 'Ошибка запроса';
    } finally {
        capturing.value = false;
    }
};

const saveOverride = () => {
    if (!newOverride.value.option_name) return;
    saving.value = true;
    router.post(
        `/sites/${props.domain}/clone/overrides`,
        { ...newOverride.value },
        {
            preserveState:  true,
            preserveScroll: true,
            onSuccess: () => {
                newOverride.value = { option_name: '', option_value: '' };
                captureError.value = '';
            },
            onFinish: () => { saving.value = false; },
        }
    );
};

const deleteOverride = (optionName) => {
    deletingMap[optionName] = true;
    router.delete(
        `/sites/${props.domain}/clone/overrides/${encodeURIComponent(optionName)}`,
        {
            preserveState:  true,
            preserveScroll: true,
            onFinish: () => { delete deletingMap[optionName]; },
        }
    );
};
</script>
