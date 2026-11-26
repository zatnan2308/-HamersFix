# HamersFix — WordPress Theme

Custom **classic** WordPress theme for **HamersFix Appliance Repair** (Northeast Georgia, US), implementing the Claude Design handoff. All visible text and images are editable through **ACF Pro**; every field falls back to the design defaults in `inc/*-defaults.php`, so the site renders fully before any content is entered.

## Requirements
- WordPress 6.0+ (production runs 7.x), PHP 7.4+ (production runs 8.3)
- **Advanced Custom Fields PRO** — the theme shows an admin notice if it is missing.

## Install
1. Place this folder at `wp-content/themes/hamersfix` (the repo root **is** the theme root).
2. Install & activate **ACF Pro**, then activate **HamersFix**. Activation creates the Home + section pages and the six Service posts.
3. *Settings → Permalinks* → **Post name**.
4. *Appearance → Demo Data* fills every ACF field with the design copy (optional).
5. Global content lives under **Theme Settings** (phone, hours, ZIPs, offers, Google rating, request-form copy, footer).

## Leads
Every page has a **“Request service”** form: in the hero of the landing pages (Home, the six repair services, Deep Cleaning, Air Vent) and in the block before the footer (all pages, anchor `#request`). Submissions are stored in `{prefix}hf_leads`, phone-number clicks in `{prefix}hf_lead_events`.

- **Leads** admin menu: list with filters/search/CSV export, lead detail with status + notes, and statistics tabs — Overview, Sources (Google Ads / organic / UTM campaigns / keywords / landing pages), Locations (city, ZIP, in/out of area), Devices, Services, Calls.
- **Leads → Settings**: notification e-mails, GA4 / GTM / Google Ads conversion IDs + labels, SMS-consent text, Terms URL.
- Attribution (UTM tags, `gclid`/`gbraid`/`wbraid`, referrer, landing page) is kept for 90 days in the visitor’s browser, so a lead submitted on a later page still knows its source.
- Events pushed to `dataLayer`: `hf_lead_submit`, `hf_phone_click`; with gtag configured also GA4 `generate_lead` / `phone_click` and Google Ads conversions.
- Spam protection without CAPTCHA or nonces (pages are page-cached): honeypot, JS token, minimum fill time, per-IP rate limit.

## Deploy (Hostinger, git over SSH)
```bash
cd ~/domains/hamersfix.com/public_html/wp-content/themes/hamersfix && git pull
```
Then purge LiteSpeed Cache and restart PHP / flush OPcache (hPanel), otherwise old PHP output can be served.

## Structure
```
assets/css/   tokens · site · menu · responsive (design system) · theme (WP glue) · pages (page styles) · leads (forms)
assets/js/    nav · scroll-top · zip-checker · lead-form (form, attribution, call tracking, today’s hours)
inc/          setup · enqueue · helpers · *-defaults · cpt · seed · nav-mega · seo · schema · acf · demo-* · editor
inc/leads/    leads-core (tables, settings) · leads-capture (endpoints, e-mail) · leads-front (assets, tags) · leads-admin (screens)
inc/acf-fields/  field groups registered in code
template-parts/  header chrome, footer, drawer, request-block, lead-form, home sections, per-appliance grids
```

---
Website by [Alexey Kachan Agency](https://alexeykachan.com/).
