<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import type { DropdownMenuItem } from '@nuxt/ui'
import { computed } from 'vue'
import reviewScheduleRoutes from '@/routes/review-schedule'

const props = defineProps<{
    review: 'ads' | 'outreach'
    frequency: string
    // Left undefined, the menu has no "Review now" entry at all.
    canReviewNow?: boolean
    reviewing?: boolean
}>()

const emit = defineEmits<{ reviewNow: [] }>()

const page = usePage()

const LABELS: Record<string, string> = {
    daily: 'Every day',
    weekly: 'Every week',
    biweekly: 'Every 2 weeks',
    monthly: 'Every month'
}

const frequencies = computed(() => props.review === 'ads'
    ? ['daily', 'weekly', 'biweekly', 'monthly']
    : ['weekly', 'biweekly', 'monthly'])

const enabled = computed(() => props.frequency !== 'off')

function save (value: string) {
    router.put(
        reviewScheduleRoutes.update.url({ project: page.props.currentProject!.slug }),
        { [`${props.review}_review_frequency`]: value },
        { preserveScroll: true }
    )
}

// One menu for the whole review: the switch, how often, and a run right now.
const items = computed<DropdownMenuItem[][]>(() => {
    const groups: DropdownMenuItem[][] = [
        [
            {
                type: 'checkbox',
                label: 'Automatic review',
                checked: enabled.value,
                onUpdateChecked: (checked: boolean) => save(checked ? 'weekly' : 'off'),
                onSelect: (event: Event) => event.preventDefault()
            }
        ],
        frequencies.value.map(value => ({
            type: 'checkbox' as const,
            label: LABELS[value],
            checked: props.frequency === value,
            disabled: !enabled.value,
            onUpdateChecked: () => save(value)
        }))
    ]

    if (props.canReviewNow !== undefined) {
        groups.push([{
            label: props.reviewing ? 'Reviewing…' : 'Review now',
            icon: 'i-lucide-sparkles',
            disabled: !props.canReviewNow || props.reviewing,
            onSelect: () => emit('reviewNow')
        }])
    }

    return groups
})
</script>

<template>
    <UDropdownMenu
        :items="items"
        :content="{ align: 'end' }"
    >
        <UButton
            icon="i-lucide-sparkles"
            color="neutral"
            variant="outline"
            :loading="reviewing"
            :label="enabled ? `Review: ${LABELS[frequency]?.toLowerCase()}` : 'Review: off'"
            trailing-icon="i-lucide-chevron-down"
            :aria-label="`How often to review ${review}`"
        />
    </UDropdownMenu>
</template>
