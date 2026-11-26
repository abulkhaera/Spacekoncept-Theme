# Spacekoncept Theme

Block theme for spacekoncept.com: an editorial, warm design for space-saving furniture and hardware in Singapore. It controls how the site looks; the **Spacekoncept Core** plugin controls how the shop works.

- **Version:** 0.5.85
- **Requires:** WordPress 6.6+, PHP 8.2+
- **Works with:** WooCommerce, Spacekoncept Core, Rank Math
- **Text domain:** `spacekoncept`

---

## What the theme does

### Pages and templates
- **Home**:
  - Hero slider (image or video slides from Core's Hero slides)
  - New Arrivals carousel
  - Category showcase
  - Customisation feature
  - Showroom and trust sections
- **Shop and categories:** product grid with filters (category chips, price, sort) and search.
- **Product page:**
  - Gallery
  - Specification and warranty details from Core
  - Hardware "Request a Quote" form
  - Related products
- **Cart and checkout:** inside the site header and footer.
- **Journal (blog):** article grid with categories and sorting; article page with hero, breadcrumb and related posts.
- **Policy pages:** Privacy, Terms, Delivery, Warranty, all on one consistent layout.
- **About, Contact, Customization, Showroom appointment, Trade access** pages.
- **404 and search results.**

### Design
- `theme.json` colours, typography and spacing. Georgia serif headings, warm neutral palette.
- Charcoal and gold styling on Home and About.
- Mobile-first layout, keyboard-accessible menu, skip link and visible focus states.

### Product cards (everywhere)
- Product name first. "Price available on quotation" is smaller and sits below it.
- Products with no price or out of stock show **View details** instead of "Read more".
- Equal-height cards with buttons lined up at the bottom.

### Performance
- The first hero image or video poster is preloaded with high priority, because it is the page's main element (LCP).
- The hero video starts downloading only after the page has loaded, and never autoplays on phones or with reduced motion.
- On Home:
  - Classic WooCommerce CSS is removed (the page uses blocks only).
  - jQuery is deferred.
  - The home stylesheet is written inline into the page.
  - The mini-cart drawer CSS loads without blocking.
- Small core block styles are inlined to save requests.

### SEO
- When **Rank Math** is active, Rank Math alone prints the title, meta, canonical and schema. The theme's own SEO output switches off, and WordPress's duplicate `<title>` is removed.
- Clean internal blog links, with no `?lang=` parameters.

### Accessibility
- The hero slider is a labelled carousel with "1 of 4" slide labels, pause control, and keyboard and swipe support.
- Correct heading order: one H1 per page.

---

## File structure

```
spacekoncept/
├── style.css            Theme header
├── theme.json           Colours, fonts, spacing, block settings
├── functions.php        Assets, hero slider, product cards, SEO and performance hooks
├── includes/journal.php Blog (Journal) presentation
├── templates/           Page templates (front-page, single-product, archive-product, single, home, page-policy, …)
├── parts/               Header, footer, catalog controls and grid
├── patterns/            Home sections (hero, category showcase, showroom, trust, CTA, …)
└── assets/
    ├── css/             site, pages, homepage, about, v3-commerce, trade-access
    └── js/              hero-slider, navigation, new-arrivals-carousel, product-detail, journal, pages, site-utilities
```

---

## Installation

1. Appearance → Themes → Add New → Upload Theme → choose `spacekoncept-theme-x.x.x.zip`.
2. If the theme is already installed, choose **Replace current with uploaded**.
3. Activate. Keep **Spacekoncept Core** and **WooCommerce** active.
4. Clear the page cache and any CDN cache.

## After each update, check

- **Home:** the hero plays (desktop), New Arrivals loads, add to cart works, the mini-cart opens.
- **One hardware product:** "Request a Quote" form and related product cards.
- **One blog post:** breadcrumb links have no `?lang=en`.
- **View Source on any page:** exactly one `<title>`.

---

## Changelog (recent)

| Version | Changes |
|---|---|
| 0.5.85 | Single `<title>` with Rank Math; theme SEO output off when Rank Math is active; clean Journal links (no `?lang=en`) |
| 0.5.84 | Product card text sizes (quote text below the name); tighter related-product spacing; "Read more" → "View details" |
| 0.5.83 | Hero video downloads after page load |
| 0.5.82 | Home page render-blocking cuts: classic WooCommerce CSS removed, jQuery deferred, inline home CSS, non-blocking mini-cart CSS |
| 0.5.81 | Hero slides use `div` (accessibility); LCP poster preload; first hero image eager with high priority |
| 0.5.80 | Removed the fallback bare Product schema |
| 0.5.78 | Warranty link falls back to `/warranty/` |
| 0.5.77 | Cart and checkout use the theme header and footer |

## Credits

Developed by Anis Abulkhaer for FJ & Joseph Pte Ltd (Spacekoncept), Singapore.
