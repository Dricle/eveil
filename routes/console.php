<?php

use Illuminate\Support\Facades\Schedule;

// Horizon's metrics page stays empty without this. Running the workers does
// not record throughput on its own.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Sending is paced, never bursty: each tick queues at most one mail per mailbox
// and stops. Five minutes is what turns a daily allowance into mail that leaves
// the way a person's does, and nothing goes out outside the sending window,
// which the action itself enforces rather than the schedule.
Schedule::command('eveil:send-due')->everyFiveMinutes();

// A campaign that only looked once, at the moment it was started, leaves every
// contact found afterwards outside it for good. Discovery lands in waves, so
// afterwards is the normal case. Cheap to repeat: this is pure SQL, and it
// refuses anybody already in a live sequence.
Schedule::command('eveil:enrol-due')->everyFiveMinutes();

// A segment with no sequence is one the searches keep filling with companies
// nobody will ever be written to. Hourly, and only where the user asked not to
// be involved: writing three mails is the most expensive call the product
// makes, and segments appear once or twice in a project's life.
Schedule::command('eveil:write-missing')->hourly();

// Replies are the only opt-out channel and the only metric there is, so the
// inbox is read on a rhythm of its own. A mailbox that stopped sending still
// receives the answers to what already went out.
Schedule::command('eveil:fetch-replies')->everyFiveMinutes();

// A discovery run that already succeeded is a budget cap hit, not a market
// exhausted: nothing gets searched for again unless something starts a second
// run. Six hours, not five minutes like enrol/send: this is the expensive
// AI-heavy step, deliberately sparser, and each project's own lead limits cap
// how far it is allowed to go. Contact-finding needs no tick of its own:
// QualifyCandidate already dispatches it the moment a company is kept.
Schedule::command('eveil:discover-due')->everySixHours();

// A step's own track record only settles once it has real volume, and more
// sends accumulate every day, so this re-checks daily rather than judging
// each step once. Cheap either way: nothing to do once every step already
// promoted or still short of the floor is skipped.
Schedule::command('eveil:promote-proven-emails')->daily();

// The shortest posting cadence, on any network, is daily, so daily is the
// right check granularity: nothing to do for a project whose next post is
// not due yet, same reasoning as the command above.
Schedule::command('eveil:social-generate-due')->daily();

// A release is news once, and a day late is still news. The first check of
// a repo only records its latest release, so linking one never posts old news.
Schedule::command('eveil:announce-releases')->daily();

// A post's engagement settles quickly, so daily is enough to catch it. Cheap
// either way: Bluesky's counts are free and public, a LinkedIn account that
// never connected the separate Community Management app is skipped outright
// (LinkedIn grants `r_member_social_feed` selectively), and X is never read,
// its API being paid per call.
Schedule::command('eveil:social-fetch-stats')->daily();

// An Instagram token from an organization's own Meta app lasts 60 days and is
// lost for good once it lapses: daily leaves weeks of retries.
Schedule::command('eveil:instagram-refresh-tokens')->daily();

// Same cadence granularity as the posts' own generate-due check above.
// Nothing to do for a project whose next scan is not due yet, and the
// shortest Reddit scan cadence is also daily.
Schedule::command('eveil:reddit-scan-due')->daily();

// A comment's score settles quickly, so daily is enough to catch it. Cheap
// either way: a reply with no self-reported `comment_permalink` is skipped
// outright, and `FlareSolverrRenderer` already no-ops when the profile
// isn't configured.
Schedule::command('eveil:reddit-fetch-stats')->daily();

// Same daily granularity as the post and Reddit cadences above: the
// shortest article cadence is daily too.
Schedule::command('eveil:articles-generate-due')->daily();

// Daily, and it must stay daily: the action reminds about replies that crossed
// the one-day mark inside the last 24 hours, so each reply mails exactly once.
Schedule::command('eveil:remind-replies')->daily();

// Spend is the one number that must stay fresh: the budget stop runs right
// after each read, so hourly is how far past its month an account can run.
// Google's own reporting lags about three hours, which bounds it anyway.
Schedule::command('eveil:ads-sync')->hourly();

// One review a day: ads need a day of data before anything changes, and
// each review is a full model call reading every account. Placed after a
// sync, so the agent reads the night's numbers.
Schedule::command('eveil:ads-review')->dailyAt('06:30');

// Weekly: cold email earns a few interested replies per hundred people, so a
// day of it says nothing.
Schedule::command('eveil:outreach-review')->weeklyOn(1, '06:00');

// Weekly: competitors change their sites slowly, and each pass is a crawl of
// up to three sites plus a model call. It also reads the competitor mentions
// the daily Reddit scans collected in between.
Schedule::command('eveil:feature-gaps')->weeklyOn(1, '05:00');
