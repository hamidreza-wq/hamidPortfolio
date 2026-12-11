## What it does

The Mailbox is your own email account (the address the site sends from, such as hamid@hamidbayat.co.uk) inside the dashboard. It reads the same mailbox as Hostinger webmail, so anything you do here also shows there, and the other way round. It is separate from the [Contact inbox](/admin/help/inbox), which only holds messages sent through the form on your portfolio.

Only **owners** can open the Mailbox. Other roles, including Administrator, never see it.

## Reading email

- Pick a folder on the left: **Inbox**, **Sent**, **Drafts**, **Spam** and **Trash**, plus any folders of your own. The number next to a folder is how many unread messages it holds.
- Messages are listed newest first, 25 to a page.
- **Search** looks for your words in the sender, the subject and the message text of the folder you are in.
- Opening a message marks it as read. **Mark as unread** puts it back.

## Pictures and links

Emails can contain hidden tracking pictures that tell the sender when you open them, so pictures from the internet are hidden at first. Choose **Load pictures** to show them for that message. Pictures sent inside the email always show.

Every email is cleaned before it is shown: scripts, forms, embedded frames and unsafe links are removed, and the message is displayed in a locked-down frame. Links open in a new tab.

## Attachments

Choose an attachment to download it. Attachments are never opened inside the dashboard, whatever kind of file they are. Only open files you were expecting.

## Writing, replying and forwarding

- **Write an email** starts a new message. Separate several addresses with commas, for example `Jo <jo@example.com>, sam@example.com`.
- **Reply** answers the sender; **Reply all** also copies everyone else on the message (but not you). Replies stay in the same conversation in the other person's email program.
- **Forward** sends the message on. Tick **Include the original attachments** to send its files too.
- You can attach up to 10 files, 10 MB each and 25 MB in total. Messages are sent as plain text.
- Every message you send is also saved in your **Sent** folder.
- To prevent misuse, the dashboard sends at most 30 messages an hour.

## Spam and Trash

- **Move to Spam** and **Move to Trash** file a message away. From Spam or Trash, **Move to Inbox** brings it back.
- **Delete for good** is only offered in Trash, and cannot be undone.

## New mail alerts

The dashboard checks for new mail once a minute while a dashboard tab is open, and pauses while the tab is in the background. When something arrives:

- the **Mailbox** link in the menu shows the unread count,
- the browser tab title starts with the count, for example *(2) Overview*,
- a small notice appears in the corner of the page, and
- the **Unread email** tile on the Overview page updates.

To get alerts on your desktop as well, choose **Turn on desktop alerts** on the Mailbox page and allow notifications when your browser asks. Your browser only asks after you choose that button.

Checking for mail does not keep you signed in: after a long time without using the dashboard you are still signed out as usual.

## If the Mailbox is not available

- **"The mail server refused the sign-in"** means the mailbox password on the server is wrong, for example after you changed it in Hostinger. Update `MAIL_PASSWORD` (or `MAILBOX_IMAP_PASSWORD`) in the server's `.env` file. After a failed sign-in the dashboard waits five minutes before trying again, so the mail server does not lock the account.
- **"The mail server could not be reached"** is usually a short outage. Try again in a minute.

## Settings for the server

The Mailbox signs in to `imap.hostinger.com` (port 993, encrypted) with the same address and password the site uses to send email. To use different details, set `MAILBOX_IMAP_HOST`, `MAILBOX_IMAP_PORT`, `MAILBOX_IMAP_USERNAME` and `MAILBOX_IMAP_PASSWORD`. No email is stored in the site's database; only the unread count is remembered for 30 seconds.
