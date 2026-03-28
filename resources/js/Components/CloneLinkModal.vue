<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm" @click.self="$emit('close')">
        <div class="w-full max-w-md rounded-xl border border-slate-700 bg-slate-900 p-6 shadow-2xl">
            <!-- Header -->
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h2 class="font-semibold text-slate-100">Привязать как клон</h2>
                    <p class="text-xs text-slate-500 mt-0.5 truncate max-w-[280px]">{{ domain }}</p>
                </div>
                <button @click="$emit('close')" class="text-slate-500 hover:text-slate-300 text-xl leading-none">&times;</button>
            </div>

            <form @submit.prevent="submit">
                <!-- Master site selection -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-slate-300 mb-1">Основной сайт</label>
                    <p class="text-xs text-slate-500 mb-2">
                        Этот сайт будет полностью скопирован с основного (БД, контент, настройки). Домен сохранится.
                    </p>
                    <select
                        v-model="form.master_domain"
                        required
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 focus:border-indigo-500 focus:outline-none"
                    >
                        <option value="" disabled>Выберите основной сайт...</option>
                        <option v-for="d in availableDomains" :key="d" :value="d">{{ d }}</option>
                    </select>
                </div>

                <!-- Sync now toggle -->
                <label class="flex items-start gap-3 rounded-lg border border-slate-700 bg-slate-800 px-3 py-3 cursor-pointer mb-5"
                       :class="form.sync_now ? 'border-indigo-500/60' : ''">
                    <input type="checkbox" v-model="form.sync_now" class="mt-0.5 accent-indigo-500 flex-shrink-0" />
                    <div>
                        <span class="text-sm text-slate-200 block">Синхронизировать сразу</span>
                        <span class="text-xs text-slate-500">База данных основного сайта будет скопирована немедленно. Это может занять 1–3 минуты.</span>
                    </div>
                </label>

                <!-- Warning -->
                <div v-if="form.sync_now" class="mb-4 rounded-lg border border-amber-800 bg-amber-950/40 px-3 py-2 text-xs text-amber-300">
                    Текущая база данных <strong>{{ domain }}</strong> будет полностью заменена содержимым основного сайта.
                </div>

                <!-- Actions -->
                <div class="flex gap-2 justify-end">
                    <ActionButton type="button" variant="secondary" @click="$emit('close')">Отмена</ActionButton>
                    <ActionButton type="submit" variant="primary" :loading="loading" :disabled="!form.master_domain">
                        Привязать{{ form.sync_now ? ' и синхронизировать' : '' }}
                    </ActionButton>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import ActionButton from './ActionButton.vue';

const props = defineProps({
    domain:      { type: String, required: true },
    allDomains:  { type: Array, default: () => [] },
});

const emit = defineEmits(['close']);

const form = ref({
    master_domain: '',
    sync_now: true,
});

const loading = ref(false);

const availableDomains = computed(() =>
    props.allDomains.filter(d => d !== props.domain)
);

const submit = () => {
    loading.value = true;
    router.post(
        `/sites/${props.domain}/clone/link`,
        { ...form.value },
        {
            onFinish: () => { loading.value = false; },
            onSuccess: () => emit('close'),
        }
    );
};
</script>
