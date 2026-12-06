<script setup lang="ts">
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3';
import { ImagePlus, Info, Plus, X } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import MoneyText from '@/components/MoneyText.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index as creditsIndex } from '@/routes/credits';
import { create, estimate, store } from '@/routes/generations';
import type { Estimate, Money } from '@/types';

type GenerationInput = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

const props = defineProps<{
    sizes: string[];
    qualities: string[];
    available: Money;
    retry: GenerationInput | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

const sizeLabels: Record<string, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

const qualityHints: Record<string, string> = {
    low: 'Fast and cheap',
    medium: 'Balanced',
    high: 'Most detail',
};

const form = useForm<GenerationInput>({
    prompt: props.retry?.prompt ?? '',
    size: props.retry?.size ?? '1024x1024',
    quality: props.retry?.quality ?? 'medium',
    reference_images: props.retry?.reference_images ?? [],
});

// The estimate always comes from the server, so the page and the bill use one formula.
const estimator = useHttp<GenerationInput, Estimate>({
    prompt: '',
    size: '',
    quality: '',
    reference_images: [],
});
const estimateUnavailable = ref(false);

const refreshEstimate = useDebounceFn(async () => {
    estimator.cancel();
    Object.assign(estimator, {
        prompt: form.prompt,
        size: form.size,
        quality: form.quality,
        reference_images: form.reference_images.filter((url) => url !== ''),
    });

    try {
        await estimator.post(estimate().url);
        estimateUnavailable.value = false;
    } catch (error) {
        if ((error as Error).name !== 'HttpCancelledError') {
            estimateUnavailable.value = true;
        }
    }
}, 250);

watch(
    () => [form.prompt, form.size, form.quality, [...form.reference_images]],
    refreshEstimate,
);
onMounted(refreshEstimate);

const cost = computed(() => estimator.response);

// Server-side errors that aren't form fields, like "credits" or "reference_images.0".
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const canAfford = computed(
    () =>
        !cost.value ||
        Number(props.available.exact) >= Number(cost.value.max.exact),
);

const characters = computed(() => [...form.prompt].length);

function addReference(): void {
    if (form.reference_images.length < 4) {
        form.reference_images.push('');
    }
}

function removeReference(position: number): void {
    form.reference_images.splice(position, 1);
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images.filter((url) => url !== ''),
    })).submit(store(), {
        onSuccess: () => form.reset('prompt', 'reference_images'),
    });
}

const formatTokens = (count: number) => count.toLocaleString('en-US');
</script>

<template>
    <Head title="Generate" />

    <div class="grid gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <form class="space-y-6" @submit.prevent="submit">
            <div>
                <h1 class="text-xl font-semibold">Generate an image</h1>
                <p class="text-sm text-muted-foreground">
                    Describe what you want. You'll see the price before you
                    submit, and you pay only for images that succeed.
                </p>
            </div>

            <div class="grid gap-2">
                <div class="flex items-baseline justify-between">
                    <Label for="prompt">Prompt</Label>
                    <span
                        class="text-xs text-muted-foreground tabular-nums"
                        :class="{ 'text-destructive': characters > 4000 }"
                        >{{ characters.toLocaleString('en-US') }} / 4,000</span
                    >
                </div>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="5"
                    required
                    maxlength="4000"
                    placeholder="A lighthouse on a cliff at dawn, oil painting"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                ></textarea>
                <InputError :message="form.errors.prompt" />
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Size</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="size in sizes"
                        :key="size"
                        class="flex cursor-pointer flex-col items-center gap-2 rounded-lg border p-3 text-sm transition-colors has-checked:border-primary has-checked:bg-accent"
                    >
                        <input
                            v-model="form.size"
                            type="radio"
                            name="size"
                            :value="size"
                            class="sr-only"
                        />
                        <span
                            class="rounded-sm border-2 border-current opacity-60"
                            :class="{
                                'h-8 w-8': size === '1024x1024',
                                'h-7 w-10': size === '1536x1024',
                                'h-10 w-7': size === '1024x1536',
                            }"
                        />
                        <span class="font-medium">{{ sizeLabels[size] }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            size.replace('x', ' × ')
                        }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.size" />
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Quality</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="quality in qualities"
                        :key="quality"
                        class="flex cursor-pointer flex-col rounded-lg border p-3 text-sm transition-colors has-checked:border-primary has-checked:bg-accent"
                    >
                        <input
                            v-model="form.quality"
                            type="radio"
                            name="quality"
                            :value="quality"
                            class="sr-only"
                        />
                        <span class="font-medium capitalize">{{
                            quality
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            qualityHints[quality]
                        }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.quality" />
            </fieldset>

            <div class="grid gap-2">
                <Label>Reference images (optional)</Label>
                <p class="text-xs text-muted-foreground">
                    Up to 4 image URLs to guide the style. Each adds 765 input
                    tokens to the price.
                </p>
                <div
                    v-for="(_url, position) in form.reference_images"
                    :key="position"
                    class="grid gap-1"
                >
                    <div class="flex gap-2">
                        <input
                            v-model="form.reference_images[position]"
                            type="url"
                            placeholder="https://example.com/style.png"
                            class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove reference image"
                            @click="removeReference(position)"
                        >
                            <X />
                        </Button>
                    </div>
                    <InputError
                        :message="errors[`reference_images.${position}`]"
                    />
                </div>
                <Button
                    v-if="form.reference_images.length < 4"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="w-fit"
                    @click="addReference"
                >
                    <Plus /> Add reference image
                </Button>
                <InputError :message="form.errors.reference_images" />
            </div>

            <Alert v-if="errors.credits" variant="destructive">
                <AlertTitle>Not enough credits</AlertTitle>
                <AlertDescription>
                    {{ errors.credits }}
                    <Link :href="creditsIndex()" class="underline"
                        >Buy credits</Link
                    >
                </AlertDescription>
            </Alert>

            <Button
                type="submit"
                size="lg"
                :disabled="form.processing || !canAfford"
                data-test="generate-button"
            >
                <Spinner v-if="form.processing" />
                <ImagePlus v-else />
                Generate
                <span v-if="cost" class="font-normal opacity-80"
                    >· up to {{ cost.max.display }}</span
                >
            </Button>
        </form>

        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            <Card>
                <CardHeader>
                    <CardTitle>Price</CardTitle>
                    <CardDescription
                        >Pixelforge's cost plus a
                        {{ cost?.markup_percent ?? 25 }}% service
                        fee</CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-4">
                    <div v-if="estimateUnavailable" class="text-sm">
                        Pixelforge pricing is unavailable right now.
                    </div>
                    <template v-else-if="cost">
                        <div>
                            <div
                                class="text-3xl font-semibold tabular-nums"
                                data-test="estimate"
                            >
                                ≈ <MoneyText :value="cost.typical" />
                            </div>
                            <div class="text-sm text-muted-foreground">
                                at most <MoneyText :value="cost.max" />
                            </div>
                        </div>

                        <table class="w-full text-xs">
                            <tbody class="divide-y">
                                <tr>
                                    <td class="py-1.5">Prompt text</td>
                                    <td class="py-1.5 text-right tabular-nums">
                                        ~{{
                                            formatTokens(
                                                cost.tokens.input_text.typical,
                                            )
                                        }}
                                        (up to
                                        {{
                                            formatTokens(
                                                cost.tokens.input_text.max,
                                            )
                                        }})
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-1.5">Reference images</td>
                                    <td class="py-1.5 text-right tabular-nums">
                                        {{
                                            formatTokens(
                                                cost.tokens.input_image,
                                            )
                                        }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-1.5">Image output</td>
                                    <td class="py-1.5 text-right tabular-nums">
                                        {{ formatTokens(cost.tokens.output) }}
                                    </td>
                                </tr>
                                <tr>
                                    <td class="py-1.5">Model reasoning</td>
                                    <td class="py-1.5 text-right tabular-nums">
                                        {{
                                            formatTokens(
                                                cost.tokens.reasoning.min,
                                            )
                                        }}–{{
                                            formatTokens(
                                                cost.tokens.reasoning.max,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                            <caption
                                class="caption-bottom pt-2 text-left text-muted-foreground"
                            >
                                Tokens. Prompt and reasoning tokens are only
                                known once the image is done, so you're charged
                                the actual cost then. It's never more than the
                                maximum.
                            </caption>
                        </table>
                    </template>
                    <div
                        v-else
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <Spinner /> Working out the price…
                    </div>

                    <div
                        class="flex items-start gap-2 rounded-md bg-muted p-3 text-xs"
                    >
                        <Info class="mt-0.5 size-3.5 shrink-0" />
                        <span
                            >Failed generations are free. Amounts are exact to a
                            billionth of a dollar; hover one to see it.</span
                        >
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="flex items-center justify-between">
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Available credits
                        </div>
                        <div
                            class="text-lg font-semibold"
                            :class="{ 'text-destructive': !canAfford }"
                        >
                            <MoneyText :value="available" />
                        </div>
                    </div>
                    <Button as-child variant="outline" size="sm">
                        <Link :href="creditsIndex()">Buy credits</Link>
                    </Button>
                </CardContent>
                <CardContent v-if="!canAfford" class="pt-0 text-xs">
                    You need at least {{ cost?.max.display }} available to start
                    this generation.
                </CardContent>
            </Card>
        </aside>
    </div>
</template>
