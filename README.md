# SEO Meta Helper for Craft CMS


## Setup

1. Add an **SEO Meta** field to the layout of an entry type with URLs.
2. Choose a Plain Text or rich text field for the description fallback. Choose an Assets field for the share image and set the share type.
3. Open a live entry, fill in the SEO Meta field, and save.

## Writing a snippet

Write a search title and description that tell readers what the page contains. The preview updates as you type. Watch the title width near 600 px and the description count near 160 characters. A blank title uses the entry title. A blank description uses the fallback field with markup stripped. The plugin uses the first image from the selected Assets field for sharing.

## How the tags are printed

By default, the plugin prints tags at the top of the head on entry pages with an SEO Meta field. **Replace tags the template prints** is on by default. It removes existing title, description, Open Graph, canonical, and robots tags from the head. To print the tags yourself, turn off automatic output and add this inside the template head.

```twig
{{ craft.seoMeta.tags(entry) }}
```

## Checking a page

Click **Check live page tags** on a live entry to see which tags its public page contains. Open **Utilities > SEO Meta check** to find entries with no description or a title over 60 characters. The utility scans up to 1,000 recently updated entries with URLs.

## Sitemap

Turn on `/sitemap.xml` in settings if you want a sitemap. It lists live entries with URLs and last-modified dates. You can limit it to selected sections. It omits entries where you turned on **Hide from search engines** in the SEO Meta field.

## Data and privacy

The tag check loads only the site's own entry URL. The optional usage counts setting is off by default. When on, it sends step counts and error codes to https://brightdeskapps.com/ev. It excludes titles, descriptions, and URLs.

## Troubleshooting

- Preview shows the entry title. Fill in the search title field.
- Tag check says only live entries. Use a live entry with a public URL.
- Page did not answer within 8 seconds. Check whether the public page responds, then retry.
- HTTP error code. Open the entry URL and check the response.
- Duplicate tags. Check the replace setting and look for both automatic output and the Twig call.
- Sitemap returns 404 when off. Turn it on in settings if you want the URL to respond.

## Links

- Help page: https://brightdeskapps.com/craft/seo-meta-helper
- Privacy: https://brightdeskapps.com/privacy
- Terms: https://brightdeskapps.com/terms
