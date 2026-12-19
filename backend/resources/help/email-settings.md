## What it does

Email settings is the email account the site uses: the **sending (SMTP)** server for alerts, reports, contact notifications and the Mailbox, and the **Mailbox (IMAP)** server the [Mailbox](/admin/help/mailbox) reads. Only **owners** can open it, because whoever controls this account can read every email the site sends.

Every field is optional. An empty field uses the server's own setting, which is shown under it, so the site keeps working exactly as before until you save something here. Emptying a field later undoes it.

## Changing the account

1. Fill in what changes. For Hostinger: sending server `smtp.hostinger.com`, port 465, SSL; Mailbox server `imap.hostinger.com`, port 993, SSL; the full email address as the username.
2. Empty Mailbox fields follow the sending settings: `smtp.example.com` becomes `imap.example.com`, with the same username and password.
3. Enter your dashboard password and choose **Save email settings**.

Before the new settings are used, every administrator is emailed straight away, through the account that is known to work, about what changed. Passwords are never shown or included. If you didn't make the change, change your dashboard password and check this page.

Passwords are stored encrypted. An empty password box keeps the saved password; tick **Remove the saved password** to go back to the server's.

## Checking it works

- **Send a test email** sends one to your dashboard account's address. If it fails, the mail server's answer is shown.
- **Test the Mailbox sign-in** signs in to the Mailbox server and counts its folders.

**In use right now** shows the settings the site is really using, and whether it sends real email.
