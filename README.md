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
| The ten services (text, what each includes, the named host and their line, order, host clip) | `src/services/content.json` |
| The work (94 pieces: title, line, services, gallery group, link, clip) | `src/portfolio/content.json` |
| The rest of INU's Instagram, shown only in the Gallery | `src/gallery/instagram.json` |
| Contact details, form choices, questions | `src/talk/contact-content.json` |
| Privacy text | `src/privacy/content.json` |
| Page builder, header and footer | `build/render-site.js`, `src/site/shell.html` |
| How a service, a work card and a row are drawn | `lib/catalog.js`, `lib/templates.js` |
| Design | `src/site/base.css`, `src/site/pages.css`, `src/site/atmosphere.css` |
| Behaviour (clips, rows, viewer, filters, menu) | `src/site/pages.js`, `src/site/shell.js` |
| Pictures and clips | `src/site/assets/`, `src/site/media/` |
| Enquiry delivery | `api/contact.js` |

A piece of work shows in the Portfolio row of every service in its `tags`; the first tag is its main one.
`group` puts it on a Gallery wall. A click on any work goes straight to its Instagram post or website; only the podcast hosts open in the viewer.
Every clip is a WebM with an .mp4 twin of the same name in `src/site/media/` (`build/prepare-clips.py`; Home's film: `build/prepare-hero.py`). Pages name the WebM; `pages.js` uses the twin where WebM does not play.
Music and its button are off: set `music.on` to `true` in `src/site/content.json` and rebuild to bring both back.
The M4 Group shoot and its crew must not appear anywhere (the check fails if they do).
There is no showreel until INU supplies one. `build/prepare-gallery.py` was the one-off that made the Instagram pieces, client logos and team film. The WordPress plugin `inu-media-catalog` mirrors `lib/catalog.js` in PHP and
reads the templates from `catalog.json`: change both together.

Type: Playfair Display (headings, italic for the orange line) and Archivo (text). INU does not want a marker or brush face.

The enquiry form prepares an email draft until `RESEND_API_KEY`, `CONTACT_TO` and `CONTACT_FROM` exist in Vercel and
`deliveryMode` is `api`. The ten host clips play muted: the words they speak were invented by the video tool.
