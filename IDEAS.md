# Ideas

## Site fast paths: open YouTube in under a second

**Status:** idea, not implemented.

### Problem

Opening YouTube the generic way means running megabytes of JavaScript on an engine written in PHP. Measured on one machine, under load, one run each:

| Page | Chrome, clean profile | phpromium |
|---|---|---|
| Home | 1.5 s | 30 s |
| Watch | 2.2 s | 45 s |

Making the engine faster helps every site, but it will not close a gap of about 20 times.

### Observation

The HTML already contains the data the page is built from, as JSON in `ytInitialData` (and `ytInitialPlayerResponse` on watch pages). The scripts mostly turn that data into DOM.

| Page | HTML download | `ytInitialData` | Extract and decode |
|---|---|---|---|
| Home | 0.25 s | 16 kB | 0.3 ms |
| Results | 0.53 s | 973 kB | 7.1 ms |
| Watch | 0.50 s | 436 kB | 3.5 ms |

That leaves roughly half a second for DOM, style, layout, paint and the first thumbnails.

### Idea

Add specialized code that knows the structure of a site and takes a shortcut. It only works for the domains it was written for, such as `youtube.com`. Every other site keeps using the generic path.

1. Match the domain and the kind of page: home, results, watch.
2. Extract the embedded JSON from the HTML.
3. Build a small DOM directly from the known objects: videos, channels, thumbnails, chips.
4. Style it with a small stylesheet shipped with the browser instead of megabytes of site CSS.
5. Paint, then load the visible thumbnails.
6. Handle links, search and scrolling natively, without the site's scripts.

### Sketch

```php
interface SiteFastPath
{
    public function matches(Url $url): bool;

    public function build(string $html): ?Node;
}
```

- A registry asks each fast path in turn. The first one that matches builds the document.
- `build()` returns `null` when the structure is not the expected one, and the page loads the generic way.
- Everything lives in its own namespace, such as `Phpromium\Sites\YouTube`. The engine, CSS and layout stay free of site checks.

### Going further

- **Preload:** open connections and keep fonts, icons and the stylesheet decoded on disk.
- **In-page navigation:** fetch only the next page's data when a video is clicked.
- **Hybrid mode:** show the fast version first and load the real page only for features that need it.
- **Specialized scripts:** recognize known bundles by hash and reuse bytecode or PHP code compiled earlier.
- **Snapshots:** save the JavaScript heap after the site's framework boots and restore it on the next visit.

### Costs and limits

- It breaks whenever the site changes its data, so it needs saved pages as tests and a reliable fallback.
- Each site is separate work, and only the features written by hand exist: comments, menus and sign-in would be missing at first.
- It is not a benchmark of the browser. Speed claims must say when a fast path was used, and a switch must turn it off.
- It does not play video. That still needs a decoder.
- It must not bypass sign-in, DRM or bot detection.

### First experiment

Build only the results page: read `ytInitialData`, render titles, channels, durations and thumbnails, and measure the time until they are visible. Continue only if it stays under one second.
