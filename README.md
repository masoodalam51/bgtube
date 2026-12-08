# BGTube

Click-to-load YouTube embeds for WordPress. The page ships a thumbnail and a play button. The YouTube player loads only after a visitor clicks.

Requires WordPress 6.3 and PHP 7.4 or newer. No build step, no jQuery, no external service.

## Usage

Shortcode (all earlier forms still work):

```text
[bgtube v="aqz-KE-bpKQ"]
[bgtube v="aqz-KE-bpKQ" title="Product walkthrough"]
```

New in 3.0, all optional:

```text
[bgtube v="https://youtu.be/aqz-KE-bpKQ"]
[bgtube url="https://www.youtube.com/watch?v=aqz-KE-bpKQ&t=90s"]
[bgtube v="aqz-KE-bpKQ" start="1m30s" ratio="4:3"]
[bgtube v="aqz-KE-bpKQ" image="123"]
```

- `v` takes an 11-character ID or any YouTube URL (watch, youtu.be, embed, shorts, live).
- `start` takes seconds, `1:30` or `1m30s`. A `t=` or `start=` value inside a pasted URL is used when `start` is not set.
- `ratio` takes `16:9`, `4:3`, `21:9`, `1:1` or `9:16`.
- `image` takes a Media Library attachment ID and replaces the thumbnail of that one embed.
- `[bgtube]` with no `v` shows the default video from the settings page (starts as `aqz-KE-bpKQ`, as before).

Block: add **BGTube YouTube** from the Embed category and paste a link. The sidebar has title, start time and aspect ratio. Wide and full alignment and margin controls are supported.

## Settings

Settings > BGTube.

- **Thumbnails**: host a copy on your site (default), load from YouTube, or show no thumbnail.
- **Player**: privacy-enhanced domain on or off, and related videos limited to the same channel.
- **Default aspect ratio** and **default video**.
- **WordPress YouTube links**: render links pasted into posts with BGTube. Playlists are left alone.
- **SEO structured data** and an optional **YouTube API key**.
- **Custom images** and **Clear images**, described below.

Purge your page cache after changing settings, because the settings are written into the page HTML.

## Custom images

Each video can use the YouTube thumbnail or an image you upload. In Settings > BGTube > Custom images, enter a video URL or ID and choose a JPEG, PNG or WebP file (up to 5 MB). The image is decoded and saved again as a JPEG no wider than 1280 px, which removes metadata and any non-image data. It then replaces the YouTube thumbnail for that video everywhere on the site. Remove it from the list to return to the YouTube thumbnail.

For a single embed, use the `image` shortcode attribute or **Thumbnail** in the block sidebar. Order of preference: image chosen on the embed, image uploaded for the video, then the YouTube thumbnail.

## Clearing images

Settings > BGTube > Clear images removes stored files from `wp-content/uploads/bgtube/`. Two choices:

- **Delete downloaded YouTube thumbnails only** (default). Your uploaded images stay.
- **Delete everything, including the images I uploaded.** This needs the warning box ticked, because uploaded images cannot be recovered.

After a clear, every video still used on the site gets a fresh thumbnail. That happens on the next page view that renders the video, and through a background check that WordPress cron starts about 30 seconds after the clear. The same check runs daily and also fills the video details used for structured data. Images from the Media Library are never touched.

## Structured data

Each embed adds a `VideoObject` to one JSON-LD block in the page footer, with `name`, `description`, `thumbnailUrl`, `uploadDate` and `embedUrl`.

- The title comes from YouTube's oEmbed endpoint, or from the `title` you set. The request runs on your server and the result is cached for 30 days.
- `thumbnailUrl` is the image shown on your page, so it points at your own domain.
- Without an API key, YouTube does not share the upload date, so the publish date of your page is used. With a YouTube Data API v3 key, the real upload date, description and duration are used.
- If an SEO plugin already prints video data, turn the option off or return `false` from `bgtube_schema_item`.
- The data is a JSON block, not executable script, so a strict Content Security Policy does not block it. Check results with Google's Rich Results Test.

## Privacy

With the default settings a visitor's browser makes no request to YouTube or Google until the play button is clicked. The server downloads each thumbnail once from `i.ytimg.com`, stores it in `wp-content/uploads/bgtube/` and serves it from your domain. If that folder cannot be written, the embed shows a dark box with the video title. It does not fall back to YouTube on its own.

With structured data on, your server (not the visitor) asks YouTube for the video title, and for more details if you add an API key.

After a click the player loads from `youtube-nocookie.com`. That domain reduces tracking before playback but YouTube still sees the visit once the player loads.

## Hosting notes

- Output is static HTML with no per-visitor data, so full-page caches and CDNs work normally.
- No inline scripts or styles. For a strict Content Security Policy allow `frame-src https://www.youtube-nocookie.com https://www.youtube.com`.
- CSS and JavaScript load only on pages that contain an embed. The script is deferred and about 3 KB.
- One delegated click listener handles every embed, including content added after page load.
- Thumbnails and video details are fetched when a post is saved, so the first visitor does not wait. A page render downloads at most 3 new thumbnails and makes at most 2 detail lookups, and each backs off after a failure.
- A daily WP-Cron task finds every video on published content and fills anything missing. If more than one run can handle, it continues 5 minutes later. On hosts that disable WP-Cron, call `wp-cron.php` from a real cron job.
- Feeds receive a plain link instead of a player.
- Multisite: each site has its own settings and thumbnail folder. Uninstall cleans every site.
- Deleting the plugin removes its option and its thumbnail folder.

## Security

- Every video ID is validated against `[A-Za-z0-9_-]{11}` on the server and again in the browser. URLs are accepted only from `youtube.com`, `youtube-nocookie.com` and `youtu.be`.
- All output is escaped. Settings are whitelisted on save.
- The thumbnail download uses `wp_safe_remote_get` against a fixed host. No user input shapes the request. The response must be a JPEG under 1 MB.
- Files are written under the validated name `{ID}.jpg` through a temporary file, so a partial image is never served.
- Clear, upload and remove actions check the `manage_options` capability and a nonce. Deleting your own images also needs the confirmation box.
- Uploaded images are size limited, type checked by content, decoded and re-encoded, and stored under a name built from the validated video ID.
- The API key is kept out of the page, shown as a password field and never printed back.
- Structured data is encoded with tag and ampersand escaping, so video titles cannot break out of the script block.
- Editors see a notice for a bad ID. Visitors see nothing.

## YouTube Error 153

The iframe sets `referrerpolicy="strict-origin-when-cross-origin"` and passes the site origin. Error 153 means YouTube did not receive a Referer. The plugin cannot override a site-wide `Referrer-Policy: no-referrer` header, a browser extension or a privacy proxy. If the error remains, check the response headers of your site.

## Developer hooks

- `bgtube_thumbnail_url` (string `$url`, string `$video_id`, string `$source`): change or remove the thumbnail URL.
- `bgtube_schema_item` (array|false `$item`, string `$video_id`): change a VideoObject or return `false` to skip it.
- `bgtube_thumbnail_loading` (string `$loading`, string `$video_id`): return `eager` for a video at the top of the page.

The functions `bgtube_render_embed()` and `bgtube_is_valid_video_id()` from earlier versions still exist.

## Upgrading from 2.x

- The `youtube-player` class and the duplicate `data-id` attribute are gone. Use `bgtube-player` in custom CSS.
- The thumbnail request to YouTube on page load is replaced by a local copy.

## Changelog

### 3.0.0
- Clear images with a choice to keep or delete your own uploads, plus a warning and confirmation.
- Custom image per video (settings page), per embed (shortcode `image`, block sidebar).
- Daily and after-clear background refresh of thumbnails.
- VideoObject structured data with optional YouTube API key.
- Rewritten as namespaced classes with a settings page.
- Local thumbnail hosting with prefetch on save.
- Server-rendered markup. The script is a single delegated listener.
- Accepts YouTube URLs, start time and aspect ratio in the shortcode and block.
- Optional replacement of WordPress YouTube embeds.
- Block supports alignment, anchor and margin, with a thumbnail preview in the editor.
- Preconnect on hover, focus return to the player after click, Space key support.
- Uninstall cleanup and multisite support.
