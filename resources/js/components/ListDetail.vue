<script setup lang="ts">
// A list on the left, the chosen row on the right. Below `lg` there is only
// room for the list: the row opens over the screen, with a way back.
defineProps<{
    /** Whether the person picked a row, which is what opens it on a phone. */
    open: boolean
}>()

defineEmits<{ close: [] }>()
</script>

<template>
    <div class="grid grid-cols-1 rounded-xl ring ring-default lg:grid-cols-[24rem_minmax(0,1fr)]">
        <div class="min-w-0 divide-y divide-default border-default lg:border-e">
            <slot name="list" />
        </div>

        <div
            class="min-w-0"
            :class="open ? 'max-lg:fixed max-lg:inset-0 max-lg:z-30 max-lg:overflow-y-auto max-lg:bg-default' : 'max-lg:hidden'"
        >
            <div class="p-2 lg:hidden">
                <UButton
                    icon="i-lucide-chevron-left"
                    color="neutral"
                    variant="ghost"
                    label="Back to the list"
                    @click="$emit('close')"
                />
            </div>

            <div class="p-4 lg:sticky lg:top-0 [&>*]:ring-0 max-lg:pt-0">
                <slot name="detail" />
            </div>
        </div>
    </div>
</template>
