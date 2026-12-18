> This chapter comes from the full WIPI Shop (Pro) documentation. Parts that belong to add-ons you have not installed are not available in the free core.

# Design system and themes

Since 1.1 every surface of the plugin is built from **one shared source**: storefront, customer account, sign-in page, admin screens, page builder, e-mails and invoices. Four ready-made themes ship, each with its own light and dark palette.

## Themes

| Theme | Mood | Signature |
|---|---|---|
| **Ink** (مرکب) | Editorial, warm | Book-spine edge on cards, stamp badges, saffron bar under buttons, ledger tables |
| **Block** (بلوک) | Bold, structured | Thick ink outlines, hard shadows, buttons that press in, marker-highlighted prices |
| **Luxe** (شب‌زر) | Quiet luxury | Deep green, brass hairlines, gilded card borders, soft shadows |
| **Pop** (پاپ) | Colourful, energetic | Contrasting colours, chunky 3D buttons, geometric shapes, rotating card colours |

## Choosing and customising

- **Settings > Look and colours**: theme cards, a light/dark/auto switch and a **live preview** that follows every colour, corner, button and shadow change.
- **Page builder > Look and colours**: the same theme cards at the top of the tab (Ctrl+Z undoes).
- **Setup wizard, step 2**: pick a theme, optionally with your own main colour.

Choosing a theme writes its values (colours, corner radii, border width, hard shadow, button shape, heading font, sidebar style, card hover) into the normal fields, so **every value stays editable afterwards**. The theme's *signature* (e.g. the book spine) depends on the theme name and survives colour changes.

| Setting | Purpose |
|---|---|
| Theme | Signature (structural look) |
| Storefront mode | Light, dark or auto; every theme has its own dark palette |
| Admin mode | Same three modes for the admin screens |
| Accent colour | Badges, highlights, the welcome-banner button |
| Heading font | Vazirmatn |

> A main or accent colour you pick is kept in dark mode; surface colours (background, text, borders) come from the theme's dark palette there.

## E-mails and invoices

Both follow the active theme (e-mail-safe inline CSS, print-friendly invoice). Colours, radius and texts remain editable in the WIPI builder's E-mail and Invoice tabs.

## For developers

**Add a theme** with the `wipishop_design_presets` filter (see the Persian page for a full array: `light`, `dark`, `shape`). A new theme automatically gets the palette, shape, dark mode, e-mail and invoice. For a structural signature, add your own rules prefixed with `body.wsd-<key> .wipishop …`.

**Build:** `assets/css/src/ds-front.src.css`, `ds-admin.src.css` and `assets/wb/css/src/ds.src.css` are compiled to `ds-*.css` by `python3 tools/build-ds.py` (macros `@c`, `@ink`, `@block`, `@luxe`, `@pop`, suffix `-dk` for dark mode). Do not edit the generated files.

**Hooks and variables:** body classes `wsd`, `wsd-<theme>`, `wsd-mode-light|dark|auto` (admin). New CSS variables: `--ws-accent`, `--ws-on-primary`, `--ws-on-accent`, `--ws-fd` (storefront); `--accent`, `--on-p`, `--fd` (admin).
