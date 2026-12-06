<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { CircleAlert, ImageOff, Plus, RotateCcw } from '@lucide/vue';
import { computed, watch } from 'vue';
import MoneyText from '@/components/MoneyText.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { create, index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types';

const props = defineProps<{
    generations: Paginated<Generation>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

// Live status: reload just the list every two seconds while anything is still running.
const inFlight = computed(() =>
    props.generations.data.some(
        (generation) =>
            generation.status === 'queued' ||
            generation.status === 'processing',
    ),
);

const { start, stop } = usePoll(
    2000,
    { only: ['generations', 'credits'] },
    { autoStart: false },
);

watch(inFlight, (running) => (running ? start() : stop()), {
    immediate: true,
});

const waiting: Record<string, string> = {
    queued: 'Waiting in the Pixelforge queue…',
    processing: 'Pixelforge is drawing your image…',
};

function when(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <Head title="History" />

    <div class="space-y-6 p-4">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">History</h1>
                <p class="text-sm text-muted-foreground">
                    Every image you asked for, what we estimated, and what it
                    actually cost.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()"><Plus /> New image</Link>
            </Button>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-xl border border-dashed p-12 text-center text-sm text-muted-foreground"
        >
            No images yet.
            <Link :href="create()" class="underline">Generate your first</Link>.
        </div>

        <div
            v-else
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4"
        >
            <article
                v-for="generation in generations.data"
                :key="generation.id"
                class="flex flex-col overflow-hidden rounded-xl border bg-card"
                data-test="generation"
            >
                <div
                    class="relative flex aspect-[4/3] items-center justify-center bg-muted"
                >
                    <a
                        v-if="generation.image_url"
                        :href="generation.image_url"
                        target="_blank"
                        rel="noopener"
                        class="block size-full"
                    >
                        <img
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            class="size-full object-contain"
                            loading="lazy"
                        />
                    </a>
                    <div
                        v-else-if="generation.status === 'succeeded'"
                        class="flex flex-col items-center gap-2 p-4 text-center text-xs text-muted-foreground"
                    >
                        <ImageOff class="size-6" />
                        Pixelforge keeps images for 24 hours. This link has
                        expired.
                    </div>
                    <div
                        v-else-if="generation.status === 'failed'"
                        class="flex flex-col items-center gap-2 p-4 text-center text-sm text-red-700 dark:text-red-300"
                    >
                        <CircleAlert class="size-6" />
                        {{ generation.error_message }}
                    </div>
                    <div
                        v-else
                        class="flex flex-col items-center gap-2 p-4 text-center text-sm text-muted-foreground"
                    >
                        <Spinner class="size-6" />
                        {{ generation.notice ?? waiting[generation.status] }}
                    </div>
                </div>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <StatusBadge :status="generation.status" />
                        <span class="text-xs text-muted-foreground">{{
                            when(generation.created_at)
                        }}</span>
                    </div>

                    <p class="line-clamp-3 text-sm" :title="generation.prompt">
                        {{ generation.prompt }}
                    </p>

                    <p class="text-xs text-muted-foreground capitalize">
                        {{ generation.size.replace('x', ' × ') }} ·
                        {{ generation.quality }}
                        <template v-if="generation.reference_images.length">
                            ·
                            {{ generation.reference_images.length }} reference{{
                                generation.reference_images.length > 1
                                    ? 's'
                                    : ''
                            }}
                        </template>
                    </p>

                    <dl
                        class="mt-auto grid grid-cols-2 gap-2 border-t pt-3 text-xs"
                    >
                        <div>
                            <dt class="text-muted-foreground">Estimated</dt>
                            <dd>
                                ≈
                                <MoneyText
                                    :value="generation.estimate.typical"
                                />
                                <span class="text-muted-foreground">
                                    (max
                                    <MoneyText
                                        :value="generation.estimate.max"
                                    />)</span
                                >
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Charged</dt>
                            <dd class="font-medium" data-test="cost">
                                <template v-if="generation.status === 'failed'">
                                    Free, not charged
                                </template>
                                <MoneyText
                                    v-else-if="generation.cost"
                                    :value="generation.cost"
                                />
                                <span v-else class="text-muted-foreground"
                                    >When finished</span
                                >
                            </dd>
                        </div>
                    </dl>

                    <Button
                        v-if="generation.status === 'failed'"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <Link
                            :href="create({ query: { retry: generation.id } })"
                            ><RotateCcw /> Try again</Link
                        >
                    </Button>
                </div>
            </article>
        </div>

        <nav
            v-if="generations.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Link
                v-if="generations.prev_page_url"
                :href="generations.prev_page_url"
                class="underline"
                >Newer</Link
            >
            <span v-else />
            <span class="text-muted-foreground"
                >Page {{ generations.current_page }} of
                {{ generations.last_page }}</span
            >
            <Link
                v-if="generations.next_page_url"
                :href="generations.next_page_url"
                class="underline"
                >Older</Link
            >
            <span v-else />
        </nav>
    </div>
</template>
