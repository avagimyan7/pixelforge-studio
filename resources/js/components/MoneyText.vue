<script setup lang="ts">
import type { Money } from '@/types';

defineProps<{ value: Money }>();
</script>

<template>
    <span class="tabular-nums" :title="`$${value.exact} exactly`">{{
        value.display
    }}</span>
</template>
