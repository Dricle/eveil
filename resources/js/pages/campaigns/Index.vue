<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue'
import { Head, router, usePage, usePoll } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import ResultsStrip from '@/components/ResultsStrip.vue'
import CampaignSwitch from '@/components/CampaignSwitch.vue'
import ReviewScheduleSelect from '@/components/ReviewScheduleSelect.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { relativeUrl } from '@/lib/utils'
// Suffixed on purpose: an import named `campaigns` would shadow the prop of
// that name in every template expression, silently.
import campaignRoutes from '@/routes/campaigns'
import type { CampaignStatus, TargetProfile } from '@/types'

defineOptions({ layout: AppLayout })

const page = usePage()

type Campaign = {
    id: number
    name: string
    status: CampaignStatus
    steps_count: number
    live_leads_count: number
    sent_count: number
    replies_count: number
    discussion_count: number
    won_count: number
    days_to_close: number | null
    next_action_at: string | null
    updated_at: string
    target_profile: { id: number | null, name: string | null, type: string | null } | null
}

type Decision = {
    id: number
    label: string
    about: string
    reasoning: string
    status: 'proposed' | 'approved' | 'applied' | 'rejected' | 'blocked' | 'failed'
    outcome: string | null
    subject: string | null
    body: string | null
    criteria: Record<string, string | string[]> | null
}

// Folded by default: a review writes paragraphs and whole emails, and the
// campaigns must stay in sight under them.
const unfolded = ref<number[]>([])

function toggle (id: number) {
    unfolded.value = unfolded.value.includes(id)
        ? unfolded.value.filter(other => other !== id)
        : [...unfolded.value, id]
}

// Rejecting asks why first: the answer is read back at the next review.
const rejecting = ref<number | null>(null)
const reason = ref('')

function startRejecting (id: number) {
    rejecting.value = id
    reason.value = ''
}

function decide (decision: Decision, answer: 'approve' | 'reject') {
    router.put(
        campaignRoutes.decisions.update.url({ project: page.props.currentProject!.slug, outreachDecision: decision.id }),
        { decision: answer, reason: answer === 'reject' ? reason.value : null },
        { preserveScroll: true }
    )
}

// A resource collection arrives as a plain array: only a PAGINATED one is
// wrapped in `data`.
const props = defineProps<{
    campaigns: Campaign[]
    profiles: TargetProfile[]
    uncovered: { id: number, name: string }[]
    decisions: Decision[]
    reviewFrequency: string
    reviewCredits: number | null
    writing: boolean
    writingError: string | null
    stats: { sent_this_week: number, replies: number, positive: number, awaiting: number }
    bySource: { source: string, contacted: number, replied: number, interested: number }[]
    autonomyLevel: 'supervised' | 'semi_auto' | 'autonomous'
}>()

const profile = ref<number | undefined>(props.profiles[0]?.id)

// Same vocabulary as the dashboard's own campaign list (`Dashboard.vue`'s
// `CAMPAIGN_STATUS`), kept in sync by hand so a status reads the same word
// wherever it shows up.
const STATUS_META: Record<CampaignStatus, { label: string, color: 'success' | 'warning' | 'neutral' }> = {
    draft: { label: 'Draft', color: 'neutral' },
    active: { label: 'Sending', color: 'success' },
    paused: { label: 'Paused', color: 'warning' },
    completed: { label: 'Completed', color: 'neutral' },
    archived: { label: 'Archived', color: 'neutral' }
}

// Where a lead came from, as `leads.source` stores it: an import, or the
// discovery source that found the company. Anything else shows as stored.
const SOURCE_LABEL: Record<string, string> = {
    'import': 'Imported',
    'manual': 'Added by hand',
    'web_search': 'Web search',
    'degoog': 'Web search (second engine)',
    'directory': 'Business directory',
    'overpass': 'Map (OpenStreetMap)',
    'registry': 'Company registry',
    'reddit': 'Reddit',
    'user-submitted': 'Link you submitted',
    'reply': 'Referred in a reply',
    'escalated': 'Referred in a reply',
    'unknown': 'Unknown'
}

function rate (count: number, of: number): string {
    return of === 0 ? '0%' : `${Math.round(count / of * 100)}%`
}

const inSequence = computed(() => props.campaigns.reduce((sum, campaign) => sum + campaign.live_leads_count, 0))

const results = computed(() => [
    { icon: 'i-lucide-users', value: inSequence.value, label: 'people being emailed' },
    { icon: 'i-lucide-send', value: props.stats.sent_this_week, label: 'sent this week' },
    { icon: 'i-lucide-reply', value: props.stats.replies, label: 'replies' },
    { icon: 'i-lucide-star', value: props.stats.positive, label: 'interested', note: `${props.stats.awaiting} waiting on you`, good: true }
])

const STATUS_ICON: Record<CampaignStatus, string> = {
    draft: 'i-lucide-pencil-line',
    active: 'i-lucide-send',
    paused: 'i-lucide-pause',
    completed: 'i-lucide-circle-check',
    archived: 'i-lucide-archive'
}

function figures (campaign: Campaign) {
    return [
        { icon: 'i-lucide-send', value: campaign.sent_count, label: 'sent' },
        { icon: 'i-lucide-reply', value: campaign.replies_count, label: 'replies' },
        { icon: 'i-lucide-messages-square', value: campaign.discussion_count, label: 'talking' },
        { icon: 'i-lucide-trophy', value: campaign.won_count, label: 'won' }
    ]
}

const tabs = computed(() => [
    { label: 'All', value: 'all', badge: props.campaigns.length },
    ...visibleStatuses.value.map(status => ({ label: STATUS_META[status].label, value: status as string, badge: statusCounts.value[status] }))
])

// A folder per status, the way the inbox filters by folder: only statuses
// actually present get a chip, so a fresh project never shows four empty ones.
const filter = ref<CampaignStatus | 'all'>('all')

const statusCounts = computed(() => {
    const counts = {} as Record<CampaignStatus, number>

    for (const campaign of props.campaigns) {
        counts[campaign.status] = (counts[campaign.status] ?? 0) + 1
    }

    return counts
})

const visibleStatuses = computed(() => (Object.keys(statusCounts.value) as CampaignStatus[])
    .sort((a, b) => a.localeCompare(b)))

const filteredCampaigns = computed(() => filter.value === 'all'
    ? props.campaigns
    : props.campaigns.filter(campaign => campaign.status === filter.value))

// The sequence is written on the expensive model and takes a minute or two, so
// the page watches for it rather than leaving the user wondering.
const poll = usePoll(3000, { only: ['campaigns', 'uncovered', 'writing', 'writingError'] }, { autoStart: props.writing })

watch(() => props.writing, busy => busy ? poll.start() : poll.stop())

// When the next mail is owed, for an active campaign only - everything else
// has no send to time, and shows when it was last touched instead.
function timing (campaign: Campaign): string | null {
    if (campaign.status !== 'active') {
        return null
    }

    const at = campaign.next_action_at === null ? null : new Date(campaign.next_action_at)

    if (at === null || Number.isNaN(at.getTime())) {
        return 'Nothing owed right now'
    }

    return at.getTime() <= Date.now() ? 'Next send due now' : `Next send at ${at.toLocaleString()}`
}
</script>

<template>
    <Head title="Email Campaigns" />

    <div class="space-y-6 p-4 md:p-6">
        <PageHeader
            title="Email campaigns"
            description="Eveil writes the emails for each audience. Nothing sends until you switch a campaign on."
        >
            <template #actions>
                <div class="flex max-w-full flex-wrap items-end gap-2">
                    <USelect
                        v-model="profile"
                        :items="profiles.map(p => ({ label: p.name, value: p.id }))"
                        placeholder="For which audience"
                        aria-label="Audience"
                        class="w-full sm:w-64"
                    />

                    <UButton
                        icon="i-lucide-sparkles"
                        :loading="writing"
                        :disabled="writing || !profile"
                        :label="writing ? 'Writing…' : 'Write emails'"
                        @click="router.post(campaignRoutes.generate.url({ project: page.props.currentProject!.slug }), { target_profile: profile })"
                    />

                    <!-- One click for every segment that has none. Doing it one
                         at a time is work the app should be doing. -->
                    <UButton
                        v-if="uncovered.length"
                        icon="i-lucide-layers"
                        color="neutral"
                        variant="subtle"
                        :disabled="writing"
                        :label="`Write all ${uncovered.length} missing`"
                        @click="router.post(campaignRoutes.generate.missing.url({ project: page.props.currentProject!.slug }))"
                    />
                </div>
            </template>
        </PageHeader>

        <!-- Starting a sequence from this list can succeed and still enrol
             nobody. The row's own counters read as zero either way, so the
             reason has to be said once, here. -->
        <UAlert
            v-if="page.props.status"
            color="warning"
            variant="subtle"
            icon="i-lucide-info"
            :description="String(page.props.status)"
        />

        <!-- A segment with no sequence does not appear on a list of
             sequences, so nothing else on this page can point at it. -->
        <UAlert
            v-if="uncovered.length"
            color="warning"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            :title="uncovered.length === 1
                ? 'One audience has no emails yet'
                : `${uncovered.length} audiences have no emails yet`"
            :description="`Nobody can be emailed in: ${uncovered.map(item => item.name).join(', ')}.`"
        >
            <template #actions>
                <UButton
                    color="warning"
                    variant="solid"
                    icon="i-lucide-sparkles"
                    :loading="writing"
                    :disabled="writing"
                    :label="writing ? 'Writing…' : 'Write them now'"
                    @click="router.post(campaignRoutes.generate.missing.url({ project: page.props.currentProject!.slug }))"
                />
            </template>
        </UAlert>

        <UAlert
            v-if="writingError"
            color="error"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            title="The last sequence was not written"
            :description="writingError"
        />

        <ReviewScheduleSelect
            review="outreach"
            :frequency="reviewFrequency"
            :credits="reviewCredits"
        />

        <section
            v-if="decisions.length"
            class="space-y-2"
        >
            <h2 class="text-sm font-semibold text-highlighted">
                What Eveil is changing
            </h2>
            <ul class="divide-y divide-default rounded-xl ring ring-default">
                <li
                    v-for="decision in decisions"
                    :key="decision.id"
                    class="flex flex-wrap items-start gap-3 p-4"
                >
                    <div class="min-w-0 flex-1 basis-80 space-y-1">
                        <p class="text-sm text-highlighted">
                            <span class="font-semibold">{{ decision.label }}</span> · {{ decision.about }}
                        </p>
                        <p
                            class="text-sm text-muted"
                            :class="{ 'line-clamp-1': !unfolded.includes(decision.id) }"
                        >
                            {{ decision.reasoning }}
                        </p>
                        <template v-if="unfolded.includes(decision.id)">
                            <div
                                v-if="decision.body"
                                class="rounded-lg bg-elevated p-3 text-sm text-toned"
                            >
                                <p class="font-medium">
                                    {{ decision.subject }}
                                </p>
                                <p class="whitespace-pre-line">
                                    {{ decision.body }}
                                </p>
                            </div>
                            <p
                                v-for="(value, field) in decision.criteria ?? {}"
                                :key="field"
                                class="text-xs text-muted"
                            >
                                {{ String(field).replaceAll('_', ' ') }}: {{ Array.isArray(value) ? value.join(', ') : value }}
                            </p>
                            <p
                                v-if="decision.outcome"
                                class="text-xs text-dimmed"
                            >
                                {{ decision.outcome }}
                            </p>
                        </template>
                        <UButton
                            variant="link"
                            size="xs"
                            class="px-0"
                            :icon="unfolded.includes(decision.id) ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                            :label="unfolded.includes(decision.id) ? 'Hide details' : 'Show details'"
                            :aria-expanded="unfolded.includes(decision.id)"
                            @click="toggle(decision.id)"
                        />
                    </div>
                    <div
                        v-if="decision.status === 'proposed'"
                        class="flex gap-2"
                    >
                        <UButton
                            size="sm"
                            label="Approve"
                            @click="decide(decision, 'approve')"
                        />
                        <UButton
                            size="sm"
                            color="neutral"
                            variant="ghost"
                            label="Reject"
                            @click="startRejecting(decision.id)"
                        />
                    </div>
                    <UBadge
                        v-else
                        :color="decision.status === 'applied' ? 'success' : 'neutral'"
                        variant="subtle"
                        :label="decision.status"
                    />
                    <form
                        v-if="rejecting === decision.id && decision.status === 'proposed'"
                        class="flex w-full flex-wrap gap-2"
                        @submit.prevent="decide(decision, 'reject')"
                    >
                        <UInput
                            v-model="reason"
                            autofocus
                            :maxlength="1000"
                            placeholder="Why not? Eveil reads this at its next review (optional)"
                            aria-label="Why you reject this"
                            class="min-w-0 flex-1 basis-80"
                        />
                        <UButton
                            type="submit"
                            size="sm"
                            color="error"
                            label="Reject it"
                        />
                        <UButton
                            size="sm"
                            color="neutral"
                            variant="ghost"
                            label="Cancel"
                            @click="rejecting = null"
                        />
                    </form>
                </li>
            </ul>
        </section>

        <p
            v-if="!profiles.length"
            class="text-sm text-muted"
        >
            No active target profile yet. A sequence is written for a segment, so
            start in Targets.
        </p>

        <div
            v-if="!campaigns.length"
            class="rounded-lg p-6 text-sm text-muted ring ring-default"
        >
            Nothing written yet.
        </div>

        <template v-else>
            <ResultsStrip :steps="results" />

            <!-- Which way of finding people gets answers: only worth a table
                 once there are two sources to compare. -->
            <div
                v-if="bySource.length > 1"
                class="overflow-x-auto rounded-lg ring ring-default"
            >
                <table class="w-full text-sm">
                    <thead class="text-xs text-muted">
                        <tr class="border-b border-default">
                            <th class="p-3 text-left font-normal">
                                Where they came from
                            </th>
                            <th class="p-3 text-right font-normal">
                                Written to
                            </th>
                            <th class="p-3 text-right font-normal">
                                Replied
                            </th>
                            <th class="p-3 text-right font-normal">
                                Interested
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in bySource"
                            :key="row.source"
                            class="border-b border-default last:border-0"
                        >
                            <td class="p-3 text-highlighted">
                                {{ SOURCE_LABEL[row.source] ?? row.source }}
                            </td>
                            <td class="p-3 text-right font-mono text-toned">
                                {{ row.contacted.toLocaleString() }}
                            </td>
                            <td class="p-3 text-right font-mono text-toned">
                                {{ rate(row.replied, row.contacted) }}
                                <span class="text-dimmed">({{ row.replied }})</span>
                            </td>
                            <td class="p-3 text-right font-mono text-success">
                                {{ rate(row.interested, row.contacted) }}
                                <span class="text-dimmed">({{ row.interested }})</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <UTabs
                v-model="filter"
                :items="tabs"
                :content="false"
                class="overflow-x-auto"
                :ui="{ list: 'w-max min-w-full', trigger: 'shrink-0 grow-0' }"
            />

            <ul class="divide-y divide-default rounded-xl ring ring-default">
                <li
                    v-for="campaign in filteredCampaigns"
                    :key="campaign.id"
                    class="flex flex-wrap items-center gap-x-5 gap-y-3 p-4"
                >
                    <div class="flex min-w-0 flex-1 basis-80 items-start gap-3">
                        <UIcon
                            :name="STATUS_ICON[campaign.status]"
                            class="mt-0.5 size-5 shrink-0"
                            :class="campaign.status === 'active' ? 'text-success' : campaign.status === 'paused' ? 'text-warning' : 'text-muted'"
                        />
                        <div class="min-w-0">
                            <ULink
                                :href="relativeUrl(campaignRoutes.show.url({ project: page.props.currentProject!.slug, campaign: campaign.id }))"
                                class="font-semibold text-highlighted"
                            >
                                {{ campaign.name }}
                            </ULink>
                            <p class="text-xs text-muted">
                                {{ STATUS_META[campaign.status].label }} · {{ campaign.steps_count }} steps · {{ campaign.live_leads_count }} people
                                <template v-if="timing(campaign)">
                                    · {{ timing(campaign) }}
                                </template>
                            </p>
                            <p
                                v-if="campaign.target_profile?.name"
                                class="mt-0.5 flex items-center gap-1.5 text-xs text-muted"
                            >
                                <UIcon
                                    :name="campaign.target_profile.type === 'partner' ? 'i-lucide-handshake' : 'i-lucide-crosshair'"
                                    class="size-3.5 shrink-0"
                                />
                                <span class="truncate">{{ campaign.target_profile.name }}</span>
                            </p>
                        </div>
                    </div>

                    <!-- A draft has nothing to report yet: say what to do
                         instead of four zeroes. -->
                    <p
                        v-if="campaign.status === 'draft'"
                        class="text-sm text-warning"
                    >
                        Read it, then switch it on.
                    </p>
                    <div
                        v-else
                        class="flex flex-wrap gap-4 text-sm"
                    >
                        <span
                            v-for="figure in figures(campaign)"
                            :key="figure.label"
                            class="flex items-center gap-1.5 text-muted"
                        >
                            <UIcon
                                :name="figure.icon"
                                class="size-4 shrink-0"
                            />
                            <span class="font-mono text-highlighted">{{ figure.value }}</span>
                            {{ figure.label }}
                        </span>
                        <span
                            v-if="campaign.days_to_close !== null"
                            class="text-muted"
                        >{{ campaign.days_to_close }}d to close</span>
                    </div>

                    <div class="ms-auto flex flex-wrap items-center gap-2">
                        <!-- Approved people join active campaigns on their
                             own, except on a supervised project, where the
                             user decides when. -->
                        <UButton
                            v-if="campaign.status === 'active' && autonomyLevel === 'supervised'"
                            icon="i-lucide-refresh-cw"
                            color="neutral"
                            size="sm"
                            variant="ghost"
                            label="Add approved people now"
                            @click="router.post(campaignRoutes.enrol.url({ project: page.props.currentProject!.slug, campaign: campaign.id }), {}, { preserveScroll: true })"
                        />

                        <CampaignSwitch :campaign="campaign" />
                    </div>
                </li>
            </ul>
        </template>
    </div>
</template>
