<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';
import { create } from '@/routes/generations';
</script>

<template>
    <Head title="Welcome" />

    <div
        class="flex min-h-screen flex-col items-center justify-center gap-8 bg-background p-6 text-foreground"
    >
        <div class="max-w-xl space-y-4 text-center">
            <div
                class="mx-auto flex size-12 items-center justify-center rounded-xl bg-indigo-700 text-white"
            >
                <AppLogoIcon class="size-7" />
            </div>
            <h1 class="text-3xl font-semibold tracking-tight">
                Images from a prompt, priced to the last fraction of a cent
            </h1>
            <p class="text-muted-foreground">
                Describe an image, see what it will cost before you submit, and
                pay only for images that succeed: Pixelforge's cost plus 25%.
            </p>
        </div>

        <div class="flex gap-3">
            <Button v-if="$page.props.auth.user" as-child size="lg">
                <Link :href="create()">Generate an image</Link>
            </Button>
            <template v-else>
                <Button as-child size="lg">
                    <Link :href="register()">Create an account</Link>
                </Button>
                <Button as-child size="lg" variant="outline">
                    <Link :href="login()">Log in</Link>
                </Button>
            </template>
        </div>

        <p class="text-xs text-muted-foreground">
            A take-home assessment for PromptEdit. Credits are play money.
        </p>
    </div>
</template>
