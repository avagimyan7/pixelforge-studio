<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<!-- Pixelforge Studio mark: a staircase of pixels with a spark where the image is still being forged. -->
<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        :class="className"
        v-bind="$attrs"
    >
        <g fill="currentColor">
            <rect x="2" y="2" width="6" height="6" rx="1.25" />
            <rect x="2" y="9" width="6" height="6" rx="1.25" />
            <rect x="9" y="9" width="6" height="6" rx="1.25" />
            <rect x="2" y="16" width="6" height="6" rx="1.25" />
            <rect x="9" y="16" width="6" height="6" rx="1.25" />
            <rect x="16" y="16" width="6" height="6" rx="1.25" />
            <path
                d="M17.5 1.5Q18 5.5 22 6Q18 6.5 17.5 10.5Q17 6.5 13 6Q17 5.5 17.5 1.5Z"
            />
        </g>
    </svg>
</template>
