<script setup lang="ts">
// The figures a screen has produced, in the order work flows: a bar, a number,
// what it counts. Green marks the outcome, not just another step.
defineProps<{
    steps: { icon: string, value: number, label: string, note?: string | null, good?: boolean }[]
}>()
</script>

<template>
    <dl class="grid grid-cols-2 gap-1 sm:grid-flow-col sm:auto-cols-fr sm:grid-cols-none">
        <div
            v-for="step in steps"
            :key="step.label"
            class="flex flex-col border-t-[6px] pt-3 pb-1"
            :class="step.good ? 'border-success' : 'border-primary'"
        >
            <dt class="order-2 flex items-center gap-1.5 text-sm">
                <UIcon
                    :name="step.icon"
                    class="size-4 shrink-0 text-muted"
                />
                {{ step.label }}
            </dt>
            <dd
                class="order-1 font-mono text-3xl"
                :class="step.good ? 'text-success' : 'text-highlighted'"
            >
                {{ step.value.toLocaleString() }}
            </dd>
            <dd
                v-if="step.note"
                class="order-3 text-xs text-muted"
            >
                {{ step.note }}
            </dd>
        </div>
    </dl>
</template>
