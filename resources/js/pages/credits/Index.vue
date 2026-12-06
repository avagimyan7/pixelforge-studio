<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import MoneyText from '@/components/MoneyText.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index, store } from '@/routes/credits';
import type { Money } from '@/types';

defineProps<{
    balance: Money;
    available: Money;
    packs: number[];
    transactions: {
        id: number;
        type: 'purchase' | 'charge';
        amount: Money;
        generation_id: string | null;
        created_at: string;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Credits', href: index() }],
    },
});

const form = useForm({ amount: 0 });

function buy(amount: number): void {
    form.amount = amount;
    form.submit(store(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Credits" />

    <div class="max-w-3xl space-y-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">Credits</h1>
            <p class="text-sm text-muted-foreground">
                One credit is one US dollar. This is a demo: buying credits
                takes no payment.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardDescription>Balance</CardDescription>
                    <CardTitle class="text-3xl" data-test="balance">
                        <MoneyText :value="balance" />
                    </CardTitle>
                </CardHeader>
                <CardContent class="text-xs text-muted-foreground">
                    <MoneyText :value="available" /> available. Images still
                    being made hold their maximum price until they finish.
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardDescription>Buy credits</CardDescription>
                </CardHeader>
                <CardContent class="flex gap-2">
                    <Button
                        v-for="pack in packs"
                        :key="pack"
                        variant="outline"
                        :disabled="form.processing"
                        :data-test="`buy-${pack}`"
                        @click="buy(pack)"
                    >
                        ${{ pack }}
                    </Button>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Activity</CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="transactions.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Nothing yet.
                </p>
                <table v-else class="w-full text-sm">
                    <tbody class="divide-y">
                        <tr
                            v-for="transaction in transactions"
                            :key="transaction.id"
                        >
                            <td class="py-2">
                                {{
                                    transaction.type === 'purchase'
                                        ? 'Bought credits'
                                        : 'Image generated'
                                }}
                            </td>
                            <td class="py-2 text-muted-foreground">
                                {{
                                    new Date(
                                        transaction.created_at,
                                    ).toLocaleString()
                                }}
                            </td>
                            <td
                                class="py-2 text-right font-medium"
                                :class="
                                    transaction.type === 'purchase'
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : ''
                                "
                            >
                                <MoneyText :value="transaction.amount" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </CardContent>
        </Card>
    </div>
</template>
