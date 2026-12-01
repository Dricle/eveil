<script setup lang="ts">
// The top of a connection screen: one sentence saying what it connects, and the
// way to the step by step guide. The screen itself does not repeat the guide.
defineProps<{
    summary: string
    /** Path on the documentation site, e.g. `product/social#connecting-bluesky`. */
    guide?: string
    /** A full address instead, when the server already knows it. */
    href?: string
}>()
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-primary/10 p-4">
        <p class="min-w-0 flex-1 basis-64 text-sm text-highlighted">
            {{ summary }}
        </p>

        <UButton
            :href="href ?? `https://docs.eveil.cloud/${guide}`"
            target="_blank"
            rel="noopener"
            external
            icon="i-lucide-book-open"
            trailing-icon="i-lucide-external-link"
            variant="outline"
            label="Step-by-step guide"
        />
    </div>
</template>
