# Band Ranker

A mobile-first progressive web app for ranking bands (or anything else) using the ELO rating system — the same algorithm used for chess and football rankings.

You pick a winner from two options, one match at a time. The rankings emerge from your choices. Works fully offline — ideal for flights, trains, or anywhere without wifi.

---

## How it works

Every band starts at ELO 1500. Each match you play, the winner gains points and the loser loses them. The number of points exchanged depends on how surprising the result was — beating a higher-rated band earns more than beating a lower-rated one. Draws give both sides 0.5 points.

Matchmaking keeps opponents close in ELO so you're always making a meaningful choice, and prioritises bands that haven't played many matches yet so the ranking fills out evenly.

With a typical list of 150–200 bands you'll want roughly:
- **500 matches** — top and bottom are clear, middle still forming
- **1,500 matches** — most bands have settled into the right neighbourhood
- **3,000+ matches** — fine distinctions in the middle tiers are meaningful

At 3–5 seconds per match, 100 matches takes about 5–8 minutes.

---

## Files

```
band-ranker.html      The app — everything is in this one file
bands.txt             Your list of bands, one per line
save-rankings.php     Optional server sync endpoint
README.md             This file
```

---

## Quick start (offline only, no server needed)

1. Edit `bands.txt` — put your bands in, one per line
2. Put `band-ranker.html` and `bands.txt` on any web server (or open locally)
3. Visit the URL in Chrome on your phone
4. Tap the three-dot menu → **Add to Home Screen**
5. Open it from your home screen — it's now installed and works offline

All your results are saved automatically in the browser's local storage. They survive closing the app, restarting your phone, everything — unless you clear Chrome's site data or use Full Reset in Settings.

---

## Setting up server sync (optional)

If you want to back up your rankings and match history to a MySQL database, set up `save-rankings.php`.

### 1. Create a database

Create a MySQL database on your web host. You'll need:
- Database name
- Username
- Password
- Host (usually `localhost`)

The tables (`band_rankings` and `band_matches`) are created automatically on first sync — you don't need to run any SQL.

### 2. Configure the PHP file

Open `save-rankings.php` and fill in the config block near the top:

```php
define('DB_HOST',     'localhost');
define('DB_PORT',     3306);
define('DB_NAME',     'your_database_name');
define('DB_USER',     'your_database_user');
define('DB_PASS',     'your_database_password');
define('AUTH_TOKEN',  '');          // see Security below
define('BACKUP_ENABLED', true);    // saves JSON backups alongside this file
```

### 3. Upload

Upload all three files to the same folder on your server:

```
https://yoursite.com/band-ranker/band-ranker.html
https://yoursite.com/band-ranker/bands.txt
https://yoursite.com/band-ranker/save-rankings.php
```

### 4. Enter the sync URL in the app

Open the app → Settings → paste your `save-rankings.php` URL into the Sync field → tap Sync.

A green "✓ Synced at..." message means it worked. The URL is remembered between sessions.

### Security

By default the sync endpoint will accept a POST from anyone who knows the URL. That's probably fine for a personal tool on an obscure URL — but if you want to lock it down, set `AUTH_TOKEN` to any string (e.g. a random 20-character password):

```php
define('AUTH_TOKEN', 'my-secret-token-here');
```

The app sends this as an `X-Auth-Token` header with every sync. Requests without the correct token get a 403.

**Note:** you'll also need to enter the token in the app. Open `band-ranker.html`, find the `AUTH_TOKEN` constant near the top of the `<script>` block, and set it to match.

---

## Adding bands

Three ways, in order of permanence:

**Edit bands.txt on the server** — add a line, save, then tap Reload in Settings. New bands join at ELO 1500. Existing bands keep their scores.

**Settings → Add a single band** — type a name and tap Add. Saved immediately to local storage.

**Settings → Bulk add** — paste a list (one per line) into the textarea and tap Add All.

---

## Database tables

Once you've synced at least once, your database will have two tables.

**band_rankings** — current snapshot, one row per band, updated on every sync:

| Column | Description |
|---|---|
| band_name | Band name |
| elo | Current ELO rating |
| wins / draws / losses | Match record |
| synced_at | When this row was last updated |

**band_matches** — full history, one row per match, never overwritten:

| Column | Description |
|---|---|
| played_at | When the match was played |
| band_a / band_b | The two bands |
| result | 'a', 'b', or 'draw' |
| elo_a_after / elo_b_after | ELO after this match |
| delta_a / delta_b | Points gained/lost |

Some useful queries:

```sql
-- Current top 20
SELECT band_name, elo, wins, draws, losses
FROM band_rankings
ORDER BY elo DESC
LIMIT 20;

-- Head to head between two bands
SELECT * FROM band_matches
WHERE (band_a = 'Blur' AND band_b = 'Pulp')
   OR (band_a = 'Pulp' AND band_b = 'Blur')
ORDER BY played_at;

-- Biggest upsets (lower-rated band won)
SELECT band_a, band_b, result, delta_a, delta_b
FROM band_matches
WHERE (result = 'a' AND delta_a > 20)
   OR (result = 'b' AND delta_b > 20)
ORDER BY ABS(delta_a) DESC
LIMIT 20;

-- ELO history for one band over time
SELECT played_at,
    CASE WHEN band_a = 'Blur' THEN elo_a_after ELSE elo_b_after END AS elo
FROM band_matches
WHERE band_a = 'Blur' OR band_b = 'Blur'
ORDER BY played_at;
```

---

## Export and import

**Export** (Settings → Export) downloads a complete JSON snapshot of your rankings and match history. Keep this as a backup, or use it to move your data to a new phone.

**Import** (Settings → Import) restores from an export file. It merges ELO scores from the file with the current band list — bands in both get their saved ELO restored; bands only in the current list stay at 1500.

---

## Settings reference

| Setting | Default | Description |
|---|---|---|
| ELO window | 400 | Maximum ELO gap between matched opponents. Wider = more random early on; narrower = tighter matches as rankings form. |
| K factor | 32 | How many points move per match. Higher = more volatile rankings, faster to respond to upsets. Lower = more stable, slower to change. |

---

## Requirements

- Any web server with PHP 7.4+ and MySQL 5.7+ (for the sync endpoint)
- Chrome on Android for the best offline/install experience
- Safari on iOS also works — use Share → Add to Home Screen to install

No build step, no dependencies, no npm. It's one HTML file.

---

## Licence

MIT — do whatever you like with it.
