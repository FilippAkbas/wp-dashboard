<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="$emit('close')"></div>
        <div class="relative w-full max-w-md rounded-xl border border-slate-700 bg-slate-900 shadow-2xl max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between border-b border-slate-800 px-6 py-4 flex-shrink-0">
                <h2 class="font-semibold text-slate-100">Создать сайт</h2>
                <button @click="$emit('close')" class="text-slate-400 hover:text-slate-200 text-xl leading-none">&times;</button>
            </div>

            <form @submit.prevent="submit" class="p-6 space-y-4 overflow-y-auto">
                <!-- Domain -->
                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Домен <span class="text-red-400">*</span></label>
                    <input
                        v-model="form.domain"
                        type="text"
                        required
                        placeholder="example.com"
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.domain" class="mt-1 text-xs text-red-400">{{ form.errors.domain }}</p>
                    <p class="mt-1 text-xs text-slate-500">Без www. SSL выпускается автоматически.</p>
                </div>

                <!-- Title -->
                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Название сайта</label>
                    <input
                        v-model="form.title"
                        type="text"
                        :placeholder="form.domain || 'My WordPress Site'"
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                </div>

                <!-- Admin Email -->
                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Email администратора</label>
                    <input
                        v-model="form.admin_email"
                        type="email"
                        :placeholder="'admin@' + (form.domain || 'example.com')"
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                    <p v-if="form.errors.admin_email" class="mt-1 text-xs text-red-400">{{ form.errors.admin_email }}</p>
                </div>

                <!-- Theme -->
                <div v-if="themes.length > 0">
                    <label class="block text-sm font-medium text-slate-300 mb-1.5">Тема</label>
                    <select
                        v-model="form.theme"
                        class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    >
                        <option value="">По умолчанию (Twenty Twenty-Five)</option>
                        <option v-for="theme in themes" :key="theme.slug" :value="theme.slug">
                            {{ theme.name }}
                        </option>
                    </select>
                </div>

                <!-- Plugins -->
                <div v-if="plugins.length > 0">
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-slate-300">Плагины</label>
                        <button type="button" @click="$emit('manage-plugins')" class="text-xs text-indigo-400 hover:text-indigo-300 transition-colors">
                            + Настроить список
                        </button>
                    </div>
                    <div class="rounded-lg border border-slate-700 bg-slate-800/50 divide-y divide-slate-700/50">
                        <label
                            v-for="plugin in plugins"
                            :key="plugin.slug"
                            class="flex items-center gap-3 px-3 py-2.5 cursor-pointer hover:bg-slate-700/30 transition-colors"
                        >
                            <input
                                type="checkbox"
                                :value="plugin.slug"
                                v-model="form.plugins"
                                class="rounded border-slate-600 bg-slate-700 text-indigo-500 focus:ring-indigo-500 focus:ring-offset-slate-900"
                            />
                            <span class="text-sm text-slate-200">{{ plugin.name }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.plugins" class="mt-1 text-xs text-red-400">{{ form.errors.plugins }}</p>
                </div>

                <!-- Info box -->
                <div class="rounded-lg bg-slate-800/50 px-4 py-3 text-xs text-slate-400 space-y-1">
                    <p>Будет создано автоматически:</p>
                    <ul class="ml-3 space-y-0.5 list-disc list-inside">
                        <li>База данных MariaDB</li>
                        <li>Контейнеры WordPress + Nginx</li>
                        <li>SSL-сертификат Let's Encrypt</li>
                        <li>WordPress установлен и готов к работе</li>
                    </ul>
                    <p class="pt-1 text-slate-500">Используйте кнопку «WP Admin» для входа без пароля.</p>
                </div>

                <div class="flex justify-end gap-3 pt-2 flex-shrink-0">
                    <button type="button" @click="$emit('close')" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800 transition-colors">
                        Отмена
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50 transition-colors"
                    >
                        {{ form.processing ? 'Создание (~2 мин)...' : 'Создать сайт' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    themes:  { type: Array, default: () => [] },
    plugins: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'manage-plugins']);

const form = useForm({
    domain:      '',
    title:       '',
    admin_email: '',
    theme:       '',
    plugins:     [],
});

const submit = () => {
    form.post('/sites', {
        onSuccess: () => emit('close'),
    });
};
</script>
