<script setup lang="ts">
import { Form, Head, router, usePage, usePoll } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import AppLayout from '@/layouts/AppLayout.vue'
import LeadsLayout from '@/layouts/LeadsLayout.vue'
import ContactList from '@/components/ContactList.vue'
import ListDetail from '@/components/ListDetail.vue'
import SearchingBanner from '@/components/SearchingBanner.vue'
import { useTableQuery } from '@/lib/table'
import { relativeUrl } from '@/lib/utils'
import companyRoutes from '@/routes/companies'
import contactRoutes from '@/routes/contacts'
import type { Activity, Company, Paginated } from '@/types'

defineOptions({ layout: [AppLayout, LeadsLayout] })

type View = 'all' | 'awaiting' | 'approved' | 'no_contact' | 'set_aside'

// Written out rather than `defineProps<CompanyPage>()`: the compiler cannot
// resolve a type alias imported through the `@/types` barrel, and it fails by
// declaring no props at all, so the page renders with everything undefined.
const props = defineProps<{
    companies: Paginated<Company>
    profiles: { id: number, name: string }[]
    filters: {
        profile: number | null
        min_score: number
        excluded: boolean
        unapproved: boolean
        view: View | null
        search: string | null
        filter: Record<string, string>
        sort: string | null
        direction: string | null
    }
    total: number
    unsearched: number
    unapproved: number
    counts: { all: number, awaiting: number, approved: number, no_contact: number, set_aside: number }
    activity: Activity
    knownClients: { companies: number, leads: number } | null
}>()

const page = usePage()

// Anything in flight, not just a contact search: a discovery run fills this
// list for minutes, and a page that sits still meanwhile reads as an empty
// market rather than as one still being searched.
const searching = computed(() => props.activity.searching)

const poll = usePoll(4000, { only: ['companies', 'activity', 'total', 'unsearched', 'unapproved', 'counts'] }, { autoStart: searching.value })

watch(searching, busy => busy ? poll.start() : poll.stop())

const profile = ref(props.filters.profile ?? 0)
const minScore = ref(props.filters.min_score ?? 0)
const view = ref<View>(props.filters.view ?? 'all')

const table = useTableQuery(
    companyRoutes.index.url({ project: page.props.currentProject!.slug }),
    props.filters,
    ['companies', 'filters', 'total', 'unsearched', 'unapproved', 'counts'],
    () => ({
        profile: profile.value || undefined,
        min_score: minScore.value || undefined,
        view: view.value === 'all' ? undefined : view.value
    })
)

watch([profile, minScore, view], () => table.reload())

const PROFILE_OPTIONS = computed(() => [
    { label: 'Every profile', value: 0 },
    ...props.profiles.map(item => ({ label: item.name, value: item.id }))
])

// A company arriving by paste still needs a profile to score it against: fit
// score lives on the (company, profile) pair, never on the company alone. No
// "every profile" option here, unlike the filter above.
const addingLinks = ref(false)
const linkProfile = ref<number | undefined>(props.profiles[0]?.id)
const links = ref('')
const PROFILE_SELECT_OPTIONS = computed(() => props.profiles.map(item => ({ label: item.name, value: item.id })))

// Clients the user already had, told to the app before a search run finds
// them by hand. No profile select, unlike "Add links": marked `client`
// straight away, never scored against anything.
const addingKnownClients = ref(false)
const knownClientEntries = ref('')

const SCORE_OPTIONS = [
    { label: 'Any score', value: 0 },
    { label: '50 and above', value: 50 },
    { label: '70 and above', value: 70 },
    { label: '85 and above', value: 85 }
]

// The status pills above the list. Backed by `view` above: each one is a
// whole replacement for "which companies", never another switch stacked on
// top of another.
const PILLS: { key: View, label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'awaiting', label: 'Awaiting approval' },
    { key: 'approved', label: 'Approved' },
    { key: 'no_contact', label: 'No contact yet' },
    { key: 'set_aside', label: 'Set aside' }
]

// One column filter box per column, same set the old table exposed.
const FILTERABLE = [
    { key: 'name', label: 'Company' },
    { key: 'domain', label: 'Domain' },
    { key: 'industry', label: 'Industry' },
    { key: 'size', label: 'Size' },
    { key: 'location', label: 'Location' }
]

// Open when the person arrived with a column filter already applied, so a
// narrowed list never looks unfiltered.
const columnFilters = ref(Object.keys(props.filters.filter ?? {}).length > 0)

// The literal class names Tailwind needs to see somewhere in source: a
// `text-${color}` interpolation would never be picked up by the scanner.
const SCORE_CLASSES: Record<'success' | 'warning' | 'neutral', { text: string, bar: string }> = {
    success: { text: 'text-success', bar: 'bg-success' },
    warning: { text: 'text-warning', bar: 'bg-warning' },
    neutral: { text: 'text-muted', bar: 'bg-muted' }
}

function scoreColor (score: number | null) {
    if (score === null) {
        return 'neutral' as const
    }

    return score >= 70 ? 'success' as const : score >= 50 ? 'warning' as const : 'neutral' as const
}

function best (company: Company) {
    return company.evaluations[0] ?? null
}

function metaParts (company: Company): string[] {
    return [company.industry, company.size, company.location].filter((value): value is string => !!value)
}

function day (value: string) {
    return new Date(value).toLocaleDateString()
}

/** What the contact line under a company reads, if anything. */
function contactState (company: Company): 'found' | 'looking' | 'none' | 'unreadable' | null {
    if (company.contacts_count > 0) {
        return 'found'
    }

    if (company.contacts_status === 'queued') {
        return 'looking'
    }

    if (company.contacts_status === 'done') {
        return 'none'
    }

    if (company.contacts_status === 'failed') {
        return 'unreadable'
    }

    // Never searched: nothing to report yet, so nothing is said.
    return null
}

// The picked company. With none picked, a wide screen shows the first one,
// and a phone shows only the list.
const picked = ref<number | null>(null)
const current = computed(() => props.companies.data.find(company => company.id === picked.value) ?? props.companies.data[0] ?? null)
const sheetOpen = computed(() => picked.value !== null && current.value?.id === picked.value)

function status (company: Company) {
    if (company.excluded) {
        return { label: 'Set aside', icon: 'i-lucide-circle-minus', class: 'text-muted' }
    }

    return company.approved
        ? { label: 'Approved', icon: 'i-lucide-circle-check', class: 'text-success' }
        : { label: 'Waiting for your yes', icon: 'i-lucide-clock', class: 'text-warning' }
}

const CONTACT_STATE = {
    looking: 'Looking for people',
    none: 'No contact found yet',
    unreadable: 'Website could not be read'
}

const pillTabs = computed(() => PILLS.map(pill => ({ label: pill.label, value: pill.key, badge: props.counts[pill.key] })))

// Selection lives in the browser only, never in the URL: it is a scratch pad
// for the bulk toolbar, and it is cleared the moment the list underneath it
// changes shape.
const selected = ref<number[]>([])

watch(() => props.companies.data, clearSelection)

function toggle (id: number) {
    selected.value = selected.value.includes(id)
        ? selected.value.filter(existing => existing !== id)
        : [...selected.value, id]
}

function clearSelection () {
    selected.value = []
}

// "Select all" only ever reaches the page currently on screen -- the
// underlying dataset can run to hundreds of rows across pages, and picking
// all of them at once needs the bulk endpoints to accept a filter instead of
// an id list, which they do not today.
const pageIds = computed(() => props.companies.data.map(company => company.id))
const allOnPage = computed(() => pageIds.value.length > 0 && pageIds.value.every(id => selected.value.includes(id)))
const someOnPage = computed(() => pageIds.value.some(id => selected.value.includes(id)))
const headerCheckboxState = computed<boolean | 'indeterminate'>(() => {
    if (allOnPage.value) {
        return true
    }

    return someOnPage.value ? 'indeterminate' : false
})

function toggleAll () {
    selected.value = allOnPage.value ? [] : [...pageIds.value]
}

function bulkApprove () {
    router.put(
        companyRoutes.approval.url({ project: page.props.currentProject!.slug }),
        { companies: selected.value, approved: true },
        { preserveScroll: true, onSuccess: clearSelection }
    )
}

function bulkFindContacts () {
    router.post(
        contactRoutes.search.url({ project: page.props.currentProject!.slug }),
        { companies: selected.value },
        { preserveScroll: true, onSuccess: clearSelection }
    )
}

function bulkSetAside () {
    router.put(
        companyRoutes.status.bulk.url({ project: page.props.currentProject!.slug }),
        { companies: selected.value, status: 'rejected' },
        { preserveScroll: true, onSuccess: clearSelection }
    )
}

function approve (company: Company) {
    router.put(
        companyRoutes.approval.url({ project: page.props.currentProject!.slug }),
        { companies: [company.id], approved: true },
        { preserveScroll: true, preserveState: true }
    )
}

function setAside (company: Company) {
    router.put(companyRoutes.status.url({ project: page.props.currentProject!.slug, company: company.id }), { status: 'rejected' }, { preserveScroll: true, preserveState: true })
}

function putBack (company: Company) {
    router.put(companyRoutes.status.url({ project: page.props.currentProject!.slug, company: company.id }), { status: 'new' }, { preserveScroll: true, preserveState: true })
}

function findContacts (company: Company) {
    router.post(contactRoutes.search.url({ project: page.props.currentProject!.slug }), { company: company.id }, { preserveScroll: true })
}
</script>

<template>
    <Head title="Companies" />

    <div class="space-y-4">
        <SearchingBanner :activity="activity" />

        <UAlert
            v-if="props.knownClients"
            color="success"
            variant="subtle"
            icon="i-lucide-badge-check"
            :title="`${props.knownClients.companies} compan${props.knownClients.companies === 1 ? 'y' : 'ies'} and ${props.knownClients.leads} contact${props.knownClients.leads === 1 ? '' : 's'} marked as client`"
        />

        <!-- One bar holds everything that narrows the list: the free
             search, the score/profile selects, and the column boxes. -->
        <div class="space-y-3 rounded-lg p-3 ring ring-default">
            <div class="flex flex-wrap items-center gap-3">
                <UInput
                    v-model="table.search.value"
                    icon="i-lucide-search"
                    placeholder="Search name, domain, industry, size, location"
                    class="w-full sm:w-96"
                />

                <USelect
                    v-model="profile"
                    :items="PROFILE_OPTIONS"
                    class="w-full sm:w-48"
                />

                <USelect
                    v-model="minScore"
                    :items="SCORE_OPTIONS"
                    class="w-full sm:w-40"
                />

                <UButton
                    :icon="columnFilters ? 'i-lucide-chevron-up' : 'i-lucide-sliders-horizontal'"
                    color="neutral"
                    variant="ghost"
                    :label="table.activeCount() ? `Columns (${table.activeCount()})` : 'Columns'"
                    @click="columnFilters = !columnFilters"
                />

                <UButton
                    v-if="table.activeCount()"
                    icon="i-lucide-x"
                    color="neutral"
                    variant="ghost"
                    label="Clear"
                    @click="table.clear()"
                />

                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <UButton
                        v-if="unsearched"
                        icon="i-lucide-users"
                        color="neutral"
                        variant="subtle"
                        :label="`Find contacts (${unsearched})`"
                        @click="router.post(contactRoutes.search.url({ project: page.props.currentProject!.slug }), {}, { preserveScroll: true })"
                    />

                    <!-- A lead somebody already had. One way companies
                         arrive, not a place you go -- same reasoning as
                         importing a list of contacts. -->
                    <UButton
                        icon="i-lucide-link"
                        color="neutral"
                        variant="subtle"
                        label="Add links"
                        @click="addingLinks = true"
                    />

                    <!-- Clients the user already had, so a later search
                         never writes them in as a fresh lead. -->
                    <UButton
                        icon="i-lucide-badge-check"
                        color="neutral"
                        variant="subtle"
                        label="Mark existing clients"
                        @click="addingKnownClients = true"
                    />
                </div>
            </div>

            <div
                v-if="columnFilters"
                class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5"
            >
                <UFormField
                    v-for="column in FILTERABLE"
                    :key="column.key"
                    :label="column.label"
                    :name="column.key"
                    size="xs"
                >
                    <UInput
                        v-model="table.filter[column.key]"
                        :placeholder="`Any ${column.label.toLowerCase()}`"
                        class="w-full"
                    />
                </UFormField>
            </div>
        </div>

        <!-- One view is always active, `view` above holds which. -->
        <UTabs
            v-model="view"
            :items="pillTabs"
            :content="false"
            class="overflow-x-auto"
            :ui="{ list: 'w-max min-w-full', trigger: 'shrink-0 grow-0', label: 'overflow-visible' }"
        />

        <!-- The header checkbox picks or clears the whole page; the bulk
             actions only appear once something is picked. -->
        <div
            v-if="companies.data.length"
            class="flex flex-wrap items-center gap-3 rounded-lg px-3.5 py-2.5 ring transition-colors"
            :class="selected.length ? 'bg-primary/10 ring-primary/25' : 'ring-default'"
        >
            <UCheckbox
                :model-value="headerCheckboxState"
                aria-label="Select all leads on this page"
                @update:model-value="toggleAll"
            />
            <span class="text-sm font-medium text-highlighted">
                {{ selected.length ? `${selected.length} selected` : 'Select all' }}
            </span>
            <div
                v-if="selected.length"
                class="ml-auto flex flex-wrap items-center gap-1.5"
            >
                <UButton
                    label="Approve"
                    size="xs"
                    @click="bulkApprove"
                />
                <UButton
                    label="Find contacts"
                    size="xs"
                    color="neutral"
                    variant="outline"
                    @click="bulkFindContacts"
                />
                <UButton
                    label="Set aside"
                    size="xs"
                    color="neutral"
                    variant="ghost"
                    @click="bulkSetAside"
                />
                <UButton
                    label="Clear"
                    size="xs"
                    color="neutral"
                    variant="link"
                    @click="clearSelection"
                />
            </div>
        </div>

        <ListDetail
            v-if="current"
            :open="sheetOpen"
            @close="picked = null"
        >
            <template #list>
                <div
                    v-for="company in companies.data"
                    :key="company.id"
                    class="flex items-center gap-3 px-3 first:rounded-t-xl"
                    :class="company.id === current.id ? 'lg:bg-primary/10' : 'hover:bg-elevated'"
                >
                    <UCheckbox
                        :model-value="selected.includes(company.id)"
                        :aria-label="`Select ${company.name}`"
                        @update:model-value="toggle(company.id)"
                    />
                    <button
                        type="button"
                        :aria-pressed="company.id === current.id"
                        class="flex min-w-0 flex-1 cursor-pointer items-center gap-3 py-3 text-left"
                        @click="picked = company.id"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-highlighted">{{ company.name }}</span>
                            <span class="block truncate text-xs text-muted">{{ company.industry ?? company.domain }}</span>
                        </span>
                        <span
                            v-if="company.contacts_count > 0"
                            class="flex shrink-0 items-center gap-1 text-xs text-muted"
                        >
                            <UIcon
                                name="i-lucide-users"
                                class="size-3.5"
                            />
                            {{ company.contacts_count }}
                        </span>
                        <span
                            v-if="company.fit_score !== null"
                            class="shrink-0 font-mono text-xs"
                            :class="SCORE_CLASSES[scoreColor(company.fit_score)].text"
                        >{{ company.fit_score }}</span>
                        <UIcon
                            :name="status(company).icon"
                            :aria-label="status(company).label"
                            role="img"
                            class="size-4 shrink-0"
                            :class="status(company).class"
                        />
                    </button>
                </div>
            </template>

            <template #detail>
                <div class="space-y-4">
                    <div class="space-y-1">
                        <h3 class="text-xl font-semibold text-balance text-highlighted">
                            {{ current.name }}
                        </h3>
                        <p
                            class="flex items-center gap-1.5 text-sm"
                            :class="status(current).class"
                        >
                            <UIcon
                                :name="status(current).icon"
                                class="size-4 shrink-0"
                            />
                            {{ status(current).label }}
                        </p>
                    </div>

                    <ul class="space-y-1.5 text-sm text-muted">
                        <li
                            v-if="current.website || current.source_url"
                            class="flex items-center gap-2"
                        >
                            <UIcon
                                name="i-lucide-globe"
                                class="size-4 shrink-0"
                            />
                            <ULink
                                :href="current.website ?? current.source_url!"
                                target="_blank"
                                rel="noopener"
                                class="min-w-0 truncate text-primary"
                            >{{ current.website ? current.domain : 'View source' }}</ULink>
                        </li>
                        <li
                            v-if="metaParts(current).length"
                            class="flex items-start gap-2"
                        >
                            <UIcon
                                name="i-lucide-building-2"
                                class="mt-0.5 size-4 shrink-0"
                            />
                            {{ metaParts(current).join(' · ') }}
                        </li>
                        <li class="flex items-center gap-2">
                            <UIcon
                                name="i-lucide-users"
                                class="size-4 shrink-0"
                            />
                            <ULink
                                v-if="contactState(current) === 'found'"
                                :href="relativeUrl(contactRoutes.index.url({ project: page.props.currentProject!.slug }, { query: { company: current.id } }))"
                                class="text-primary"
                            >{{ current.contacts_count }} contact{{ current.contacts_count === 1 ? '' : 's' }}</ULink>
                            <span v-else>{{ contactState(current) ? CONTACT_STATE[contactState(current) as keyof typeof CONTACT_STATE] : 'Not searched for people yet' }}</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <UIcon
                                name="i-lucide-calendar"
                                class="size-4 shrink-0"
                            />
                            Found {{ day(current.discovered_at) }}
                        </li>
                    </ul>

                    <!-- The reason is not a note to ourselves: it is the
                         line the first email opens with. -->
                    <div
                        v-if="best(current)"
                        class="space-y-1.5 rounded-lg bg-elevated p-4"
                    >
                        <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-highlighted">
                            <UIcon
                                name="i-lucide-target"
                                class="size-4 shrink-0 text-primary"
                            />
                            Why it fits
                            <span
                                class="font-mono"
                                :class="SCORE_CLASSES[scoreColor(current.fit_score)].text"
                            >{{ current.fit_score }}/100</span>
                        </p>
                        <p class="max-w-[70ch] text-sm text-toned">
                            {{ best(current)?.fit_reason }}
                        </p>
                        <p class="text-xs text-muted">
                            For: {{ best(current)?.profile ?? 'Deleted profile' }}
                        </p>
                    </div>

                    <div
                        v-if="current.contacts?.length || contactState(current) === 'looking'"
                        class="space-y-2"
                    >
                        <h4 class="text-sm font-medium text-highlighted">
                            Contacts
                        </h4>
                        <ContactList
                            :contacts="current.contacts ?? []"
                            :searching="contactState(current) === 'looking'"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <UButton
                            v-if="current.excluded"
                            icon="i-lucide-undo-2"
                            label="Put back"
                            color="neutral"
                            variant="subtle"
                            @click="putBack(current)"
                        />
                        <template v-else-if="!current.approved">
                            <UButton
                                icon="i-lucide-check"
                                label="Approve"
                                @click="approve(current)"
                            />
                            <UButton
                                icon="i-lucide-circle-minus"
                                label="Set aside"
                                color="neutral"
                                variant="ghost"
                                @click="setAside(current)"
                            />
                        </template>
                        <UButton
                            v-else-if="current.contacts_count === 0 && contactState(current) !== 'looking'"
                            icon="i-lucide-user-search"
                            label="Find contacts"
                            color="neutral"
                            variant="subtle"
                            @click="findContacts(current)"
                        />
                        <UButton
                            trailing-icon="i-lucide-arrow-right"
                            label="Full details"
                            color="neutral"
                            variant="ghost"
                            :to="relativeUrl(companyRoutes.show.url({ project: page.props.currentProject!.slug, company: current.id }))"
                        />
                    </div>
                </div>
            </template>
        </ListDetail>

        <p
            v-else
            class="flex items-center gap-3 rounded-xl p-5 text-sm text-muted ring ring-default"
        >
            <UIcon
                name="i-lucide-search-x"
                class="size-5 shrink-0"
            />
            Nothing here. Run a search from Targets, or loosen the filters above.
        </p>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="text-xs text-dimmed">Showing {{ companies.data.length }} of {{ companies.meta.total }} companies</span>

            <UPagination
                v-if="companies.meta.last_page > 1"
                :default-page="companies.meta.current_page"
                :items-per-page="companies.meta.per_page"
                :total="companies.meta.total"
                @update:page="page => table.reload({ page })"
            />
        </div>
    </div>

    <UModal
        v-model:open="addingLinks"
        title="Add links"
        description="A company site, a directory page, anything you already found by hand. Each one is read and routed the same way a search result is."
        :ui="{ content: 'max-w-xl' }"
    >
        <template #body>
            <Form
                v-slot="{ errors, processing }"
                v-bind="companyRoutes.links.store.form({ project: page.props.currentProject!.slug })"
                class="space-y-4"
                @success="addingLinks = false; links = ''"
            >
                <UFormField
                    label="Score against"
                    name="target_profile"
                    :error="errors.target_profile"
                >
                    <USelect
                        v-model="linkProfile"
                        name="target_profile"
                        :items="PROFILE_SELECT_OPTIONS"
                        class="w-full"
                    />
                </UFormField>

                <UFormField
                    label="Links"
                    name="links"
                    :error="errors.links"
                    help="One per line, up to 50."
                >
                    <UTextarea
                        v-model="links"
                        name="links"
                        placeholder="https://example.com&#10;https://directory.example.com/plumbers/namur"
                        :rows="6"
                        class="w-full"
                    />
                </UFormField>

                <div class="flex justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        label="Cancel"
                        :disabled="processing"
                        @click="addingLinks = false"
                    />
                    <UButton
                        type="submit"
                        label="Add links"
                        :loading="processing"
                    />
                </div>
            </Form>
        </template>
    </UModal>

    <UModal
        v-model:open="addingKnownClients"
        title="Mark existing clients"
        description="Emails or websites of clients you already have. Marked as client right away, so a search run never contacts them as a new lead."
        :ui="{ content: 'max-w-xl' }"
    >
        <template #body>
            <Form
                v-slot="{ errors, processing }"
                v-bind="companyRoutes.knownClients.store.form({ project: page.props.currentProject!.slug })"
                class="space-y-4"
                @success="addingKnownClients = false; knownClientEntries = ''"
            >
                <UFormField
                    label="Emails or websites"
                    name="entries"
                    :error="errors.entries"
                    help="One per line, up to 500."
                >
                    <UTextarea
                        v-model="knownClientEntries"
                        name="entries"
                        placeholder="jean@example.com&#10;https://example.com"
                        :rows="8"
                        class="w-full"
                    />
                </UFormField>

                <div class="flex justify-end gap-2">
                    <UButton
                        color="neutral"
                        variant="ghost"
                        label="Cancel"
                        :disabled="processing"
                        @click="addingKnownClients = false"
                    />
                    <UButton
                        type="submit"
                        label="Mark as clients"
                        :loading="processing"
                    />
                </div>
            </Form>
        </template>
    </UModal>
</template>
