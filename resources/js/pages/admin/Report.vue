<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Check, TriangleAlert } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { report } from '@/routes/admin';

type Reported = { generations: number; cost: string; matches: boolean };

type Line = {
    generations: number;
    charged: string;
    provider: string;
    profit: string;
    pixelforge?: Reported | null;
};

defineProps<{
    start: string;
    end: string;
    days: (Line & { date: string })[];
    users: (Line & {
        user: { id: number; name: string; email: string };
    })[];
    totals: Line;
    usage_error: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Admin report', href: report() }],
    },
});
</script>

<template>
    <Head title="Admin report" />

    <div class="space-y-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold">Admin report</h1>
                <p class="text-sm text-muted-foreground">
                    Exact amounts in US dollars. A generation counts on the UTC
                    day it completed, as Pixelforge bills it.
                </p>
            </div>
            <Form
                v-bind="report.form()"
                class="flex items-end gap-2"
                :options="{ preserveScroll: true }"
            >
                <div class="grid gap-1">
                    <Label for="start" class="text-xs">From</Label>
                    <Input
                        id="start"
                        name="start"
                        type="date"
                        :default-value="start"
                    />
                </div>
                <div class="grid gap-1">
                    <Label for="end" class="text-xs">To</Label>
                    <Input
                        id="end"
                        name="end"
                        type="date"
                        :default-value="end"
                    />
                </div>
                <Button type="submit" variant="outline">Show</Button>
            </Form>
        </div>

        <Alert v-if="usage_error" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Couldn't load Pixelforge usage</AlertTitle>
            <AlertDescription>{{ usage_error }}</AlertDescription>
        </Alert>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border p-4">
                <div class="text-xs text-muted-foreground">
                    Charged to users
                </div>
                <div class="mt-1 font-mono text-lg">${{ totals.charged }}</div>
            </div>
            <div class="rounded-xl border p-4">
                <div class="text-xs text-muted-foreground">
                    Pixelforge cost (ours)
                </div>
                <div class="mt-1 font-mono text-lg">${{ totals.provider }}</div>
            </div>
            <div class="rounded-xl border p-4">
                <div class="text-xs text-muted-foreground">Profit</div>
                <div class="mt-1 font-mono text-lg">${{ totals.profit }}</div>
            </div>
            <div class="rounded-xl border p-4">
                <div class="text-xs text-muted-foreground">
                    Pixelforge cost (their GET /v1/usage)
                </div>
                <div
                    v-if="totals.pixelforge"
                    class="mt-1 flex items-center gap-2 font-mono text-lg"
                >
                    ${{ totals.pixelforge.cost }}
                    <Check
                        v-if="totals.pixelforge.matches"
                        class="size-4 text-emerald-600"
                    />
                    <TriangleAlert v-else class="size-4 text-red-600" />
                </div>
                <div v-else class="mt-1 text-sm text-muted-foreground">
                    Unavailable
                </div>
            </div>
        </div>

        <section class="space-y-2">
            <h2 class="font-medium">By day</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 text-left">Day (UTC)</th>
                            <th class="px-3 py-2 text-right">Images</th>
                            <th class="px-3 py-2 text-right">Charged</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge cost
                            </th>
                            <th class="px-3 py-2 text-right">Profit</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge reports
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y font-mono">
                        <tr
                            v-for="day in days"
                            :key="day.date"
                            :class="{
                                'bg-red-50 dark:bg-red-950/40':
                                    day.pixelforge && !day.pixelforge.matches,
                                'text-muted-foreground':
                                    day.generations === 0 &&
                                    (!day.pixelforge ||
                                        day.pixelforge.generations === 0),
                            }"
                            data-test="report-day"
                        >
                            <td class="px-3 py-2 font-sans">{{ day.date }}</td>
                            <td class="px-3 py-2 text-right">
                                {{ day.generations }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ day.charged }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ day.provider }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                {{ day.profit }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                <span
                                    v-if="day.pixelforge"
                                    class="inline-flex items-center gap-1"
                                >
                                    {{ day.pixelforge.cost }}
                                    ({{ day.pixelforge.generations }})
                                    <Check
                                        v-if="day.pixelforge.matches"
                                        class="size-3.5 text-emerald-600"
                                        aria-label="Matches"
                                    />
                                    <TriangleAlert
                                        v-else
                                        class="size-3.5 text-red-600"
                                        aria-label="Does not match"
                                    />
                                </span>
                                <span v-else>–</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-2">
            <h2 class="font-medium">By user</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th class="px-3 py-2 text-left">User</th>
                            <th class="px-3 py-2 text-right">Images</th>
                            <th class="px-3 py-2 text-right">Charged</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge cost
                            </th>
                            <th class="px-3 py-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="users.length === 0">
                            <td
                                colspan="5"
                                class="px-3 py-6 text-center text-muted-foreground"
                            >
                                No billed images in this period.
                            </td>
                        </tr>
                        <tr v-for="line in users" :key="line.user.id">
                            <td class="px-3 py-2">
                                {{ line.user.name }}
                                <span class="text-xs text-muted-foreground">{{
                                    line.user.email
                                }}</span>
                            </td>
                            <td class="px-3 py-2 text-right font-mono">
                                {{ line.generations }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono">
                                {{ line.charged }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono">
                                {{ line.provider }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono">
                                {{ line.profit }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
