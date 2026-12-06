<script setup lang="ts">
import { computed } from 'vue';
import type { GenerationStatus } from '@/types';

const props = defineProps<{ status: GenerationStatus }>();

const styles: Record<GenerationStatus, string> = {
    queued: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    processing: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    succeeded:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
};

const label = computed(
    () => props.status.charAt(0).toUpperCase() + props.status.slice(1),
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium"
        :class="styles[status]"
        data-test="status"
    >
        <span
            v-if="status === 'queued' || status === 'processing'"
            class="size-1.5 animate-pulse rounded-full bg-current"
        />
        {{ label }}
    </span>
</template>
