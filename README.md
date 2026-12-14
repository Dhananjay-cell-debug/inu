# INU Media website

Live: https://inuxsynapsis.vercel.app (Vercel publishes `main`). Local preview: http://localhost:3300

## Workflow

`npm run build`, `npm run check`, then `npm start`. No hot reload: rebuild, then refresh.
`dist/` (Vercel) and `site/` (preview) are generated. Never edit them by hand.

To put the same build into the local WordPress, run `SYNC WEBSITE TO WORDPRESS.ps1` in the folder above.

## Where things are

| What | File |
| --- | --- |
| Words of every page, menu, numbers, clients | `src/site/content.json` |
| The ten services (text, what each includes, order, host clip) | `src/services/content.json` |
| The work (59 pieces: title, line, services, gallery group, link, clip) | `src/portfolio/content.json` |
| Contact details, form choices, questions | `src/talk/contact-content.json` |
| Privacy text | `src/privacy/content.json` |
| Page builder, header and footer | `build/render-site.js`, `src/site/shell.html` |
| How a service, a work card and a row are drawn | `lib/catalog.js`, `lib/templates.js` |
| Design | `src/site/base.css`, `src/site/pages.css`, `src/site/atmosphere.css` |
| Behaviour (clips, rows, viewer, filters, menu) | `src/site/pages.js`, `src/site/shell.js` |
| Pictures and clips | `src/site/assets/`, `src/site/media/` |
| Enquiry delivery | `api/contact.js` |

A piece of work shows in the Portfolio row of every service in its `tags`; the first tag is its main one.
`group` puts it on a Gallery wall. The WordPress plugin `inu-media-catalog` mirrors `lib/catalog.js` in PHP and
reads the templates from `catalog.json`: change both together.

Type: Playfair Display (headings, italic for the orange line) and Archivo (text). INU does not want a marker or brush face.

The enquiry form prepares an email draft until `RESEND_API_KEY`, `CONTACT_TO` and `CONTACT_FROM` exist in Vercel and
`deliveryMode` is `api`. The ten host clips play muted: the words they speak were invented by the video tool.
