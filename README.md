# Mindshare Simple Events

Mindshare Simple Events is a self-contained WordPress events plugin for sites that need a clean events archive, a flexible occurrence editor, and portable event data without WooCommerce or membership dependencies.

## v1 Scope

- `mind_events` and `mind_sub_event` post types with the `mind_event_category` taxonomy, served under `/events/` and `/event_category/`
- admin occurrence calendar for adding, editing, moving, and deleting dates
- month, week, and list views for archives and single events, and a mini calendar display for single events
- an **Events Calendar** block for any page
- category filtering and title search on the public archive
- ICS feed subscription and single-occurrence downloads
- read-only REST API at `/wp-json/simple-events/v1/events`
- plugin-owned organizer, location, and category color data
- self-contained frontend and admin styling with no Bootstrap or Font Awesome requirement

## Not Included In v1

- WooCommerce ticketing
- attendee check-in
- member dashboards
- reporting and CSV exports
- payment tracking
- badges
- reminder automations

## Data Model

### Times

Each occurrence stores its time in exactly two meta keys, as `Y-m-d H:i:s`
in UTC, the same way WordPress stores `post_date_gmt`:

- `mindevents_start_utc`
- `mindevents_end_utc`

Each event keeps its range across all its occurrences, for sorting and
structured data:

- `mindevents_first_start_utc`
- `mindevents_last_end_utc`

Times are entered and displayed in the site timezone (Settings > General).
An end time earlier than the start time is read as the following day, so
22:00 to 01:00 runs overnight. If the site timezone is changed, existing
occurrences keep their moment in time and show at the new local time.
Choose a city rather than a fixed UTC offset, since offsets do not observe
daylight saving.

Read times through `mindevents_get_occurrence_times()`, which returns the
start and end in the site timezone, rather than reading the meta directly.

### Details

Event and occurrence details are stored in these plugin-owned meta keys:

- `mindevents_organizer_name`
- `mindevents_organizer_title`
- `mindevents_organizer_image_id`
- `mindevents_location`
- `mindevents_ticket_url`
- `mindevents_ticket_text` (events only)

Category color is stored in:

- `mindevents_category_color`

## Installation

1. Copy the plugin into `wp-content/plugins/Mindshare-Simple-Events`.
2. Activate it from the WordPress Plugins screen.
3. Visit `Settings > Simple Events` to set the week start day and default occurrence times.
4. Create events under `Events > Add New`.

## Upgrading from 1.x

1.x stored events as `events`, their dates as `sub_event` and categories
as `event_category`. While posts of those types are found, a notice links
to **Tools > Events Migration**, which shows what will be migrated and
runs it. On the command line:

```bash
wp mindevents migrate --dry-run
wp mindevents migrate
```

Back up the database first. The migration:

- renames the post types and taxonomy in place, so IDs, slugs, URLs and
  other plugins' meta carry over
- converts each date's local `event_start_time_stamp` and
  `event_end_time_stamp` to `mindevents_start_utc` and `mindevents_end_utc`.
  A date with no end time, or one before its start, ends when it starts
- points Advanced Custom Fields location rules and taxonomy fields, and
  Yoast SEO primary categories, at the new names

The 1.x meta is kept. Trashed dates are left in the trash. It refuses to
run while anything still registers the old names, so another plugin's
`events` are never moved. Theme code that queries the old names, or
`first_event_date` and `last_event_date`, needs updating by hand.

## Uninstalling

Deleting the plugin from the Plugins screen removes its settings, the
Event Manager role and the event capabilities it added to other roles.

Events, occurrences and event categories are kept, since they are the
site's content. To delete those too, add this to `wp-config.php` before
deleting the plugin:

```php
define('MINDEVENTS_REMOVE_ALL_DATA', true);
```

## Usage

Create an event post, then use the `Occurrences` metabox to add one or more dates. Each occurrence can store its own date, time, short description, color override, organizer details, and location.

### Calendar navigation

The previous and next links on month and week calendars load the new
month in place, without reloading the page, and update the address so
Back, Forward and refresh still work. They are ordinary links underneath:
opened in a new tab, or with JavaScript off, they load the page as usual.

### Ticket links

An event's **Ticket Link** (Event Settings) puts a **Buy Tickets** button
on each of its dates, in the calendar dialog and on list cards. A date can
have its own Ticket Link, which it uses instead. With neither, there is no
button. Read it with `mindevents_get_occurrence_ticket_url()`, and change
it with the `mindevents_ticket_url` filter:

```php
add_filter('mindevents_ticket_url', function ($url, $occurrence_id, $event_id) {
    return $url;
}, 10, 3);
```

The button reads **Buy Tickets** unless the event has **Ticket Link
Text** (Event Settings), such as RSVP, which all its dates use. Read it
with `mindevents_get_ticket_text()`, and change it with the
`mindevents_ticket_text` filter:

```php
add_filter('mindevents_ticket_text', function ($text, $event_id) {
    return $text;
}, 10, 2);
```

On an event's own page, the dialog and list cards leave out links to that
page.

### Dialog image

A date's dialog shows its event's featured image. To show another image,
return its attachment ID, or 0 for none:

```php
add_filter('mindevents_dialog_image_id', function ($image_id, $occurrence_id, $event_id) {
    return $image_id;
}, 10, 3);
```

### Events Calendar block

Add the **Events Calendar** block to any page or post. Its settings, in
the block sidebar:

- **Display type**: calendar, list or mini calendar
- **Event**: all events, or one event and its dates
- **Categories**: with all events, show only those in the ticked categories
- **Recurring events**: in a list of all events, show every date, or stack
  each event's dates

Lists and mini calendars of all events show upcoming dates only. One event
follows its own Past Events setting.

A stacked event shows once in the list, at its next date, as its usual
card with the edges of cards showing behind it. A button under the card
unfolds its other dates, each with its own buttons, and folds them away
again. A date shows its own location or description only where it differs
from the card's. The `mindevents_occurrence_count_label` filter, with the
context `stack` or `stack-more`, words the card's "12 dates" and the
button's "11 more dates".

Theme overrides are supported with these template files:

- `archive-events.php`
- `single-events.php`
- `taxonomy-event-category.php`

## Hooks for add-ons

`mindevents_occurrence_actions` runs where a date's buttons are: on its
card in a list, and in the dialog a calendar opens. An add-on echoes its
own buttons there.

```php
add_action('mindevents_occurrence_actions', function ($occurrence_id, $context) {
    // $context is 'list' or 'detail'.
    echo '<a class="mindevents-button" href="...">Book</a>';
}, 10, 2);
```

## REST API

Endpoint:

- `GET /wp-json/simple-events/v1/events`

Supported filters:

- `page`
- `per_page`
- `status`
- `after`: a date or date-time, read in the site timezone unless it carries an offset
- `before`
- `orderby`
- `order`
- `categories`
- `search`
- `parent`
- `include`
- `exclude`

Response fields:

- `id`
- `parent_id`
- `title`
- `permalink`
- `excerpt`
- `image`
- `start`: ISO 8601 with the site's UTC offset, e.g. `2030-07-01T19:00:00-06:00`
- `end`
- `location`
- `organizer`
- `categories`

Only published events appear in public results. To hide an event from the public, set its visibility to Private in the Publish box: WordPress then hides it, and its occurrences, from the site, search, feeds, sitemaps and every API.

## Calendar Feeds

- Site feed: `/events-feed.ics`
- Single occurrence: `/event-ics/{occurrence_id}/`

## Development

Install build dependencies and compile styles:

```bash
npm install
npm run build
```

Available scripts:

- `npm run build`
- `npm run watch`

## Releases

`composer build-zip` builds `dist/Mindshare-Simple-Events.zip` from the
committed HEAD, ready to upload through Plugins > Add New. Development
files (tests, Sass, build tooling, docs) are left out by the
`export-ignore` rules in `.gitattributes`, which also apply to GitHub's
own downloads. Every CI run also builds the zip and attaches it to the run.

## Continuous integration

Every push runs `.github/workflows/ci.yml`: the test suite against a fresh
WordPress install on PHP 8.2 and 8.4, the coding standards, a syntax check
on PHP 7.4 (the oldest supported version), and a check that the committed
CSS matches the Sass.

## Coding standards

`composer lint` runs the WordPress security, database and translation
checks, and a PHP 7.4 compatibility check, over the plugin code. It must
pass before release.

Where a check cannot see that output is already safe, the line carries a
`phpcs:ignore` naming the specific rule and the reason.

## Translations

Strings use the `simple-events` text domain. Translations are loaded from
`languages/`, and from `wp-content/languages/plugins/` as usual.

Regenerate the template after changing any translatable string (needs GNU
gettext's `xgettext`):

```bash
composer make-pot
```

## Tests

Tests run against the WordPress install the plugin sits in, with the plugin
active. Each test runs inside a database transaction that is rolled back
afterwards, so the site's data is never changed.

```bash
composer install
composer test
```

Machine-specific settings go in a local `phpunit.xml` (gitignored), copied
from `phpunit.xml.dist`. A MAMP install, for example, needs its MySQL socket:

```xml
<php>
    <ini name="mysqli.default_socket" value="/Applications/MAMP/tmp/mysql/mysql.sock"/>
</php>
```

Set `WP_LOAD_PATH` to test against a different install.

## License

GPL-3.0-or-later. See [LICENSE.txt](LICENSE.txt).
