## What it does

Notifications collect everything that needs your attention in one place, in seven categories:

- **Security**: a burst of failed sign-ins, a sign-in from a new place, two-factor sign-in being turned on or off, a recovery code being used, passwords and users changed, backups downloaded, deleted or restored, personal data exported or erased, email settings changed, and security advisories for the software the site uses.
- **Site health**: website errors, errors written to the server log, failed scheduled tasks, and red checks on the [Health](/admin/health) page, such as low disk space, an expiring certificate or a stopped scheduler.
- **Backups** that fail.
- **Updates**: the website being updated to a new version (with what changed), new releases, and failed updates or deployments.
- **Messages**: new contact messages, and testimonials waiting for review.
- **SEO** problems and broken pages.
- **GitHub** repositories to review.

The same problem never appears twice. A notification reopens only if it changes, or comes back after being fixed, and most clear themselves once the problem is gone. For example, the messages notification clears when you've read every message.

## Working with notifications

- Use the category buttons, and the **Show** filter, to see only what you need: open items, unread only, or everything, including resolved items.
- **Open related page** takes you to the page where the problem is fixed.
- **Mark read** clears an item from your unread count. **Mark all read** does it for everything shown.
- **Snooze 24 hours** hides it from the badge for a day. **Dismiss** hides it until it changes or comes back.

## Emails

Under **What you're told about, and how**:

- Untick categories you don't want in your unread badge and emails. They still appear on the page.
- **Email me straight away about alerts** (on by default) emails every high- and medium-priority alert in the ticked categories, such as a website error, a failed backup, a sign-in from a new place or the website being updated. Alerts are grouped, with at most one email every 15 minutes, and a problem that's only reworded doesn't email you again. Low-priority items, such as unread contact messages, stay on this page.
- **Daily report email** (on by default) arrives every morning at 07:00 UK time: health problems, security advisories, server errors and warnings, failed background tasks, backups, alerts and dashboard activity from the last 24 hours, with "!" next to anything that needs a look.
- **Daily software updates email** (on by default) arrives every day at 02:00 UK time: the site checks which of its packages have a newer version and emails the result, bigger updates first (or "everything is up to date").
- **Summary email** sends a daily or weekly roundup of unread notifications.

Emails go to your dashboard account's email address, through the account set on [Email settings](/admin/help/email-settings).

> Emails need the server's mail settings and its scheduler. They never contain message text, the names of people who wrote to you, or passwords: only what happened, and a link back here.
