# FleetGoa on Drupal

[![CI](https://github.com/lopeselio/fleetgoa-drupal/actions/workflows/ci.yml/badge.svg)](https://github.com/lopeselio/fleetgoa-drupal/actions/workflows/ci.yml)

A booking enquiry site for chauffeur-driven wedding cars in Goa, built on Drupal 11. Families browse the fleet, open a car,
and ask about it; the owner gets an email and works each enquiry through to a booking, and a report shows which cars and
traffic sources turn enquiries into bookings.

It is the Drupal version of FleetGoa, a Next.js booking site I built for
rental firms in Goa, rebuilt to show the same product as a content-managed site. The two can also run together, with
Drupal headless behind the booking site: see [Working with the booking site](#working-with-the-booking-site).

![The fleet on the home page](docs/home.png)

## What is in it

| Area | What it does | Where |
| --- | --- | --- |
| Content model | A **Car** content type: daily rate, seats, occasions, a photo with required alt text, and a description. Editors manage the fleet from the normal Drupal admin. | `config/sync/node.type.car.yml`, `field.*.car.*` |
| Enquiry funnel | An "Ask about this car" form beside every car: phone and date checks, a honeypot for bots, five sends per IP per hour (Drupal's flood service), and the visitor's `utm_source` kept with the lead. | `fleetgoa/src/Form/EnquiryForm.php`, `src/Plugin/Block/EnquiryBlock.php` |
| Leads | Each enquiry is an **Enquiry** content entity with a status (new, contacted, booked, lost), listed under *Content → Enquiries*. The owner is emailed as soon as one arrives. | `src/Entity/Enquiry.php`, `src/Hook/EnquiryMailHooks.php` |
| Conversion | *Reports → Enquiries and bookings*: enquiries, contacted, booked and booking rate per car and per traffic source, for 7 to 365 days. | `src/Controller/EnquiryReportController.php` |
| SEO | Readable URLs (`/cars/jaguar-xf`, Pathauto), an XML sitemap, a title, meta description and canonical URL per car (Metatag), and schema.org `Product` + `Offer` JSON-LD priced per day. | `src/StructuredData.php`, `config/sync/metatag.*`, `pathauto.*`, `simple_sitemap.*` |
| Accessibility | Skip link, one visible focus style, AA colour contrast, 44 px tap targets, labelled form fields, required alt text, the whole car card clickable through one link, and reduced motion respected. | `fleetgoa_theme/css/base/base.css`, `templates/content/node--car--teaser.html.twig` |
| Page speed | System fonts and no JavaScript on public pages, aggregated CSS, AVIF images through image styles, lazy-loaded card photos with an eager hero image, and anonymous pages cached for an hour. | theme, `config/sync/core.entity_view_display.node.car.*`, `system.performance.yml` |
| Observability | `GET /health` for uptime monitors: database, cron and files checks, `503` when the site cannot serve pages, never cached. FleetGoa events go to their own log channel. | `src/Controller/HealthController.php`, `fleetgoa.services.yml` |
| Theme | A starterkit-generated theme with its own page layout (content and a sticky booking sidebar on wide screens) and Twig templates for the car page and car cards. | `web/themes/custom/fleetgoa_theme` |

The custom module is `web/modules/custom/fleetgoa`. It uses Drupal 11's attribute-based APIs: `#[ContentEntityType]`,
`#[Block]` and object-oriented `#[Hook]` classes, with services autowired.

## Quality checks

```bash
vendor/bin/phpcs                       # Drupal and DrupalPractice coding standards
vendor/bin/phpstan analyse             # PHPStan level 6 with phpstan-drupal
vendor/bin/phpunit --testsuite unit    # the phone and date rules
vendor/bin/phpunit --testsuite kernel  # entity, email, report and JSON-LD
vendor/bin/phpunit --testsuite functional   # forms, APIs and pages over HTTP (serve the site first, see below)
```

33 tests: unit tests for the rules every enquiry is held to; kernel tests for the enquiry entity, the owner's email,
the bookings report and the structured data; browser tests for sending an enquiry, each validation rule, the honeypot,
the hourly limit, the form appearing only on car pages, the JSON-LD in the page head, report access, `/health`, the
enquiries API (key, validation, car matching) and the JSON:API allowlist.

[CI](.github/workflows/ci.yml) runs all of them on every push, plus `composer audit`, and installs a fresh site from
the exported configuration to check that it matches and serves a healthy home page.

## Run it locally

Needs PHP 8.3 or later with `gd` and `pdo_sqlite`, and Composer. The database is a local SQLite file, so nothing else
is required.

```bash
scripts/setup.sh                          # install from config/sync
vendor/bin/drush php:script scripts/seed.php   # six demo cars
vendor/bin/drush runserver 127.0.0.1:8888
vendor/bin/drush user:login               # one-time admin login link
```

`scripts/setup.sh --fresh` starts again from an empty database. For a MySQL or PostgreSQL database, set `DB_DRIVER`,
`DB_NAME`, `DB_USER`, `DB_PASSWORD` and `DB_HOST`; set `DRUPAL_HASH_SALT` and `TRUSTED_HOSTS` in production
(`web/sites/default/settings.php` reads them, so no secret is committed). Set `DRUSH_OPTIONS_URI` to the site's address
so the sitemap and emailed links use it.

Changes to configuration go through the usual loop: change it in the admin, `drush config:export`, commit
`config/sync`, and `drush deploy` on the next environment.

## Working with the booking site

The [Next.js booking site](https://wedding-alpha-sepia.vercel.app) can use this site headless, for car copy and leads.
Each car has a **Booking site slug** field holding the slug of the same car there, which links the two.

- **Car copy, read through JSON:API.** JSON:API is on and read-only, and limited to cars and their photo files and to
  the fields the booking site reads (`src/EventSubscriber/JsonApiAllowlist.php`); users, enquiries and configuration
  are not published. The booking site asks for `/jsonapi/node/car?filter[field_booking_slug]=<slug>` and shows the
  description edited here, caching it for five minutes.
- **Leads, sent to `POST /api/fleetgoa/enquiries`.** The booking site sends every enquiry it saves, as JSON, with the
  shared key in an `X-FleetGoa-Key` header (`src/Controller/EnquiryApiController.php`). The lead passes the same rules
  as the form here (`src/EnquiryRules.php`) and the entity's own validation, is linked to the car by its slug, and is
  recorded with the source `booking-site`, so the owner works every lead in one list, gets the same email, and the
  bookings report shows how leads from the booking site convert. Answers: `201` with the new ID, `401` for a wrong
  key, `422` with a message per field, `503` until a key is set.

Set `FLEETGOA_API_KEY` here, and the same value as `DRUPAL_API_KEY` on the booking site, with `DRUPAL_URL` pointing
here. Generate a key with `php -r 'echo bin2hex(random_bytes(32)), "\n";'`. The seeded S-Class and 7 Series are
already linked to the booking site's demo fleet.

```bash
curl -X POST http://127.0.0.1:8888/api/fleetgoa/enquiries \
  -H 'Content-Type: application/json' -H "X-FleetGoa-Key: $FLEETGOA_API_KEY" \
  -d '{"name":"Asha Naik","phone":"+91 98765 43210","car_slug":"bmw-7-series-black","event_date":"2027-02-14"}'
```

## Decisions worth knowing

- **Minimal install profile.** The standard profile has an install hook, so Drupal refuses to install it from
  configuration. Minimal does not, which lets CI and new developers build the exact site from `config/sync`.
- **`drupal/core`, not `drupal/core-recommended`.** The recommended package pins Symfony to exact versions; depending on
  core directly lets `composer update` pick up Symfony security releases the day they ship, and `composer audit` in CI
  catches the rest.
- **Leads as a content entity, not webform submissions.** Enquiries have a status that staff change, reference a car,
  and are counted by the report, so a small entity with base fields is simpler than a general form builder.
- **The booking site keeps its own database.** Bookings, prices and payments need the booking site's car IDs, so
  Drupal owns the copy and the lead pipeline and the booking site owns everything that takes money. Matching on a slug
  keeps the two loosely coupled, and either site works when the other is down.
- **A small endpoint for leads, not JSON:API writes.** Turning on JSON:API writes would open every published resource
  to writes. One endpoint with one shared key and the same validation as the form is easier to secure and to test.
- **The car type lives in site configuration.** Tests build it with a small trait (`tests/src/Traits/CarTypeTrait.php`)
  so the module stays installable on its own.

## How it was built

I built this with Claude Code as a pair programmer: I set the scope and the decisions above, reviewed every change, and
kept the history to one small step per commit. The coding standards, static analysis and tests above are how the
output was checked, not an afterthought; a deliberately broken honeypot check, for example, makes the browser test
fail.
