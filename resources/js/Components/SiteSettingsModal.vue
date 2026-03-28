<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm" @click.self="$emit('close')">
        <div class="w-full max-w-md rounded-xl border border-slate-700 bg-slate-900 p-6 shadow-2xl">
            <!-- Header -->
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h2 class="font-semibold text-slate-100">Настройки сайта</h2>
                    <p class="text-xs text-slate-500 mt-0.5 truncate max-w-[280px]">{{ domain }}</p>
                </div>
                <button @click="$emit('close')" class="text-slate-500 hover:text-slate-300 text-xl leading-none">&times;</button>
            </div>

            <form @submit.prevent="submit">
                <!-- Indexing -->
                <div class="mb-5">
                    <label class="block text-sm font-medium text-slate-300 mb-1">Indexing</label>
                    <p class="text-xs text-slate-500 mb-2">
                        Настройка дашборда переопределяет ACF-поле и код темы.
                    </p>
                    <div class="flex flex-col gap-2">
                        <label
                            v-for="(label, value) in indexingOptions"
                            :key="value"
                            class="flex items-center gap-3 rounded-lg border px-3 py-2.5 cursor-pointer transition-colors"
                            :class="form.indexing === value
                                ? 'border-indigo-500 bg-indigo-500/10'
                                : 'border-slate-700 bg-slate-800 hover:border-slate-600'"
                        >
                            <input
                                type="radio"
                                :value="value"
                                v-model="form.indexing"
                                class="accent-indigo-500"
                            />
                            <div>
                                <span class="text-sm text-slate-200">{{ label }}</span>
                                <span
                                    v-if="value !== 'inherit' && currentSettings.indexing === value"
                                    class="ml-2 text-xs text-indigo-400"
                                >активно</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Info banner when overrides are active -->
                <div v-if="hasActiveOverrides" class="mb-4 rounded-lg border border-amber-800 bg-amber-950/40 px-3 py-2 text-xs text-amber-300">
                    Переопределения дашборда активны. Они имеют приоритет над ACF-полями и кодом темы.
                </div>

                <!-- Actions -->
                <div class="flex gap-2 justify-end">
                    <ActionButton type="button" variant="secondary" @click="$emit('close')">Отмена</ActionButton>
                    <ActionButton type="submit" variant="primary" :loading="saving">Сохранить</ActionButton>
                </div>
            </form>

            <!-- Theme section -->
            <div v-if="themes && themes.length" class="mt-5 pt-5 border-t border-slate-700">
                <label class="block text-sm font-medium text-slate-300 mb-1">Тема</label>
                <p class="text-xs text-slate-500 mb-3">
                    Активная тема:
                    <span class="text-violet-400 font-medium">{{ activeTheme || '—' }}</span>
                </p>
                <div class="flex gap-2">
                    <select
                        v-model="selectedTheme"
                        class="flex-1 rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 focus:border-indigo-500 focus:outline-none"
                    >
                        <option value="" disabled>Выбрать тему...</option>
                        <option v-for="t in themes" :key="t.slug" :value="t.slug">{{ t.name }}</option>
                    </select>
                    <ActionButton
                        type="button"
                        variant="primary"
                        :loading="applyingTheme"
                        :disabled="!selectedTheme"
                        @click="applyTheme"
                    >
                        Применить
                    </ActionButton>
                </div>
                <p v-if="themeMessage" class="mt-2 text-xs" :class="themeError ? 'text-red-400' : 'text-emerald-400'">
                    {{ themeMessage }}
                </p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import ActionButton from './ActionButton.vue';

const props = defineProps({
    domain: String,
    currentSettings: {
        type: Object,
        default: () => ({}),
    },
    themes: {
        type: Array,
        default: () => [],
    },
    activeTheme: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close']);

const indexingOptions = {
    inherit: 'Наследовать от сайта (ACF / тема)',
    index:   'Принудительно Index (index, follow)',
    noindex: 'Принудительно Noindex (noindex, nofollow)',
};

const form = ref({
    indexing: props.currentSettings.indexing ?? 'inherit',
});

const saving        = ref(false);
const selectedTheme = ref('');
const applyingTheme = ref(false);
const themeMessage  = ref('');
const themeError    = ref(false);

const hasActiveOverrides = computed(() =>
    Object.entries(form.value).some(([key, val]) => val !== 'inherit' && val !== null && val !== '')
);

const submit = () => {
    saving.value = true;
    router.post(
        `/sites/${props.domain}/settings`,
        { ...form.value },
        {
            onFinish: () => {
                saving.value = false;
                emit('close');
            },
        }
    );
};

const applyTheme = () => {
    if (!selectedTheme.value) return;
    applyingTheme.value = true;
    themeMessage.value  = '';
    router.post(
        `/sites/${props.domain}/theme`,
        { theme: selectedTheme.value },
        {
            onSuccess: () => {
                themeMessage.value = `Тема «${selectedTheme.value}» применена`;
                themeError.value   = false;
                selectedTheme.value = '';
            },
            onError: (errors) => {
                themeMessage.value = Object.values(errors)[0] ?? 'Ошибка при применении темы';
                themeError.value   = true;
            },
            onFinish: () => {
                applyingTheme.value = false;
            },
        }
    );
};
</script>
