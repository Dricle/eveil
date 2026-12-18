/**
 * A mailbox as the settings screen sees it. No passwords: they are write-only
 * from the UI's point of view, so an edit form that leaves them blank means
 * "keep the one you have".
 */
export type Mailbox = {
    id: number
    name: string
    from_name: string
    from_email: string
    smtp_host: string
    smtp_port: number
    smtp_username: string
    smtp_encryption: string | null
    imap_host: string
    imap_port: number
    imap_username: string
    imap_encryption: string | null
    /** How it logs in when not with a password: 'google', 'microsoft', or null. */
    connected_with: 'google' | 'microsoft' | null
    signature: string | null
    daily_limit: number
    /** Null means this mailbox uses the instance default. */
    max_bounce_rate: number | null
    /** What the breaker actually compares against right now: the override above, or the instance default. */
    effective_max_bounce_rate: number
    status: 'active' | 'paused' | 'error'
    last_error: string | null
    last_checked_at: string | null
    /** Today's figure, which is the daily limit unless a ramp-up is running. */
    allowance_today: number
    remaining_today: number
    sent_today: number
    ramping_up: boolean
    /** When the gap since the last send expires, or null when it already has. */
    ready_at: string | null
    /** The projects granted this mailbox, as ids, because it is a checkbox list. */
    projects: number[]
}

export type ProviderPreset = {
    label: string
    smtp_host: string
    smtp_port: number
    smtp_encryption: string
    imap_host: string
    imap_port: number
    imap_encryption: string
    /** The one sentence that decides whether the login works, shown under the password. */
    note: string
    /** Where to create the app password, when the provider wants one. */
    url?: string
    /** Runs on the user's own machine, so a cloud instance cannot reach it. */
    selfHostedOnly?: boolean
}

/**
 * Host and port pairs for the providers this app's users actually have. The
 * Google and Microsoft notes are the expensive ones: an account password is
 * refused on both, and neither says so in a way anybody reads before typing it.
 */
export const PROVIDER_PRESETS: ProviderPreset[] = [
    {
        label: 'Google',
        smtp_host: 'smtp.gmail.com',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'imap.gmail.com',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'An app password, not your Google password.',
        url: 'https://myaccount.google.com/apppasswords'
    },
    {
        label: 'Microsoft',
        smtp_host: 'smtp.office365.com',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'outlook.office365.com',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'Only works if your admin turned on SMTP AUTH for this mailbox.'
    },
    {
        label: 'Infomaniak',
        smtp_host: 'mail.infomaniak.com',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'mail.infomaniak.com',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'The mailbox password.'
    },
    {
        label: 'OVH',
        smtp_host: 'ssl0.ovh.net',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'ssl0.ovh.net',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'The mailbox password, not your OVH account password.'
    },
    {
        label: 'Gandi',
        smtp_host: 'mail.gandi.net',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'mail.gandi.net',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'The mailbox password, not your Gandi account password.'
    },
    {
        label: 'Zoho',
        smtp_host: 'smtp.zoho.eu',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'imap.zoho.eu',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'Turn on IMAP in Zoho Mail settings first. Account created outside Europe? Use the .com servers.'
    },
    {
        label: 'Fastmail',
        smtp_host: 'smtp.fastmail.com',
        smtp_port: 587,
        smtp_encryption: 'starttls',
        imap_host: 'imap.fastmail.com',
        imap_port: 993,
        imap_encryption: 'tls',
        note: 'An app password with IMAP and SMTP access, not your account password.'
    },
    {
        label: 'Proton Mail',
        smtp_host: '127.0.0.1',
        smtp_port: 1025,
        smtp_encryption: 'starttls',
        imap_host: '127.0.0.1',
        imap_port: 1143,
        imap_encryption: 'starttls',
        note: 'Through Proton Mail Bridge, running: the password Bridge shows, not your Proton password. In Docker, set the host to the Bridge container name, or host.docker.internal.',
        selfHostedOnly: true
    }
]
