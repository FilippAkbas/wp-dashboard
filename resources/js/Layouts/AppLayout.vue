<template>
    <div class="min-h-screen bg-slate-950 text-slate-100">
        <!-- Navbar -->
        <nav class="border-b border-slate-800 bg-slate-900">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex h-14 items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="flex h-7 w-7 items-center justify-center rounded bg-indigo-600 text-xs font-bold text-white">WP</div>
                        <span class="font-semibold text-slate-100">Dashboard</span>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="text-sm text-slate-400">{{ $page.props.auth.user?.email }}</span>
                        <form @submit.prevent="logout">
                            <button type="submit" class="text-sm text-slate-400 hover:text-slate-200 transition-colors">
                                Выйти
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Flash messages -->
        <div v-if="$page.props.flash.success || $page.props.flash.error" class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pt-4">
            <div v-if="$page.props.flash.success" class="rounded-lg border border-emerald-800 bg-emerald-950 px-4 py-3 text-sm text-emerald-400">
                {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash.error" class="rounded-lg border border-red-800 bg-red-950 px-4 py-3 text-sm text-red-400">
                {{ $page.props.flash.error }}
            </div>
        </div>

        <!-- Content -->
        <main class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-6">
            <slot />
        </main>
    </div>
</template>

<script setup>
import { router } from '@inertiajs/vue3';

const logout = () => {
    router.post('/logout');
};
</script>
