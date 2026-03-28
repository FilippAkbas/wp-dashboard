<template>
    <button
        :disabled="loading || disabled"
        :class="[baseClass, variantClass]"
        v-bind="$attrs"
    >
        <span v-if="loading" class="inline-block h-3 w-3 animate-spin rounded-full border border-current border-t-transparent mr-1"></span>
        <slot />
    </button>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'secondary' },
    loading: Boolean,
    disabled: Boolean,
});

const baseClass = 'inline-flex items-center rounded-md px-2.5 py-1.5 text-xs font-medium transition-colors disabled:opacity-50 disabled:cursor-not-allowed';

const variantClass = computed(() => ({
    primary:   'bg-indigo-600 text-white hover:bg-indigo-500',
    secondary: 'bg-slate-800 text-slate-300 hover:bg-slate-700',
    success:   'bg-emerald-900 text-emerald-300 hover:bg-emerald-800',
    warning:   'bg-amber-900 text-amber-300 hover:bg-amber-800',
    danger:    'bg-red-900/50 text-red-300 hover:bg-red-900',
}[props.variant]));
</script>
