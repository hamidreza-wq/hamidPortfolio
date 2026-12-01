## What it does

The blog lists your posts newest first at `hamidbayat.co.uk/blog`. Each post has its own address, `hamidbayat.co.uk/blog/your-post`, a date, a reading time and optional tags. Readers can click a tag to see every post with it, and follow new posts through the RSS feed at `/blog/feed.xml`.

## Writing a post

1. Open **Blog**, press **New post** and give it a **title**. The **address** is made from the title, or you can choose your own.
2. Write the **content** in Markdown:
   - `## A heading`
   - `**bold**` and `*italic*`
   - `- a list item`
   - `[link text](https://example.com)`
   - `` `code` ``, or a block of code between lines of three backticks
3. To add an image, copy its URL from the [media library](/admin/media) and write `![what the image shows](that URL)`.
4. Add a **summary**. It appears in the blog list, under the title and in search results.
5. Add **tags**, separated by commas, such as `Laravel, Accessibility`.
6. Choose a **featured image** if you like. It shows on the post, in the list and when the post is shared.
7. Choose the **status** and press **Create post**.

## Dates, drafts and scheduling

- **Draft**: only you can see it, using **Preview**.
- **Published** with no date: live straight away, dated now.
- **Published** with a date in the past: live, showing that date. Use this for posts written elsewhere first.
- **Published** with a date in the future: scheduled. It appears on its own at that time (UTC), and the list shows it as *Scheduled*.

A published post keeps its original date when you edit it later.

## Putting the blog in a menu

On [Menus](/admin/menus), add an item of type **A site page** and choose **Blog**. The link only shows once at least one post is live.

## Undo, duplicate and trash

- Every save keeps the previous version in [Content history](/admin/revisions), where you can restore it.
- **Duplicate** makes a draft copy.
- **Move to trash** takes a post offline straight away. Restore it from the **Trash** tab, or delete it permanently from there.

## Good to know

> HTML, scripts and images from other websites aren't allowed in posts. This keeps the site safe even if someone gets hold of your account.

- Changing a published post's address breaks links people already have.
- Published posts are added to the sitemap, unless you tick **Ask search engines not to list this post**.
