# CMS-Proyekt — Single-File CMS

A lightweight, WordPress-like content management system built as a **single PHP file** (`index.php`). It runs on any standard PHP hosting (cPanel/Plesk) with **no separate database server** — it uses SQLite.

## Features

- **Admin panel** at `?admin` (default login: `admin` / `admin123`)
- **Page builder** with 23 block types (hero, text, image, gallery, features, contact form, product grid, FAQ, support form, CTA, HTML, news list, custom form, video, columns, button, testimonial, pricing, team, stats, map, spacer, divider)
- **Three editing modes**: Live (in-place, synchronous), Builder (drag & drop), and classic form editor
- **Three header versions**: Classic, Centered, Top bar
- **Theme editor**: primary color, custom CSS, logo, header/footer HTML
- **News module** with public news page
- **Form builder** with custom fields and submissions view
- **E-commerce**: products, cart, orders
- **Contact messages** and **technical support tickets**
- **Two design modes** chosen at first setup: Block mode or Builder mode
- **Bilingual tutorial** (Azerbaijani / English) in the admin panel

## Requirements

- PHP 7.4+ with PDO SQLite extension
- Any standard web hosting

## Installation

1. Upload `index.php`, the `data/` and `uploads/` folders to your hosting `public_html` directory.
2. Open the site — the database is created automatically on first run.
3. Choose a design mode, then log in to the admin panel at `?admin`.

## Local testing

```bash
php -S 127.0.0.1:8090
```

Then open `http://127.0.0.1:8090`.

## License

This project is licensed under the **GNU Affero General Public License v3.0** (AGPL-3.0). See the [LICENSE](LICENSE) file for details.
