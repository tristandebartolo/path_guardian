# Path Guardian

Automatically detects and bans IPs that scan your Drupal site for foreign CMS
paths (WordPress, Magento, Joomla, PrestaShop, ASP.NET, etc.).

## Features

- **Pre-bootstrap middleware** (priority 260) — blocks malicious requests before
  Drupal's page cache and full bootstrap.
- **Smart path normalization** — detects scans through language prefixes
  (`/fr/wp-admin`), double slashes (`//xmlrpc.php`), and probe sub-paths
  (`/blog/wp-includes/...`).
- **Threshold-based banning** — uses Drupal's Flood API to count attempts before
  auto-banning repeat offenders.
- **Ban expiration** — bans can expire after a configurable duration, cleaned up
  automatically via cron.
- **CIDR range banning** — ban entire IP ranges (e.g. `192.168.1.0/24`).
- **IP geolocation** — resolve IPs to country/city using a local MaxMind
  GeoLite2 database.
- **Activity report** — filterable, sortable, paginated log with bulk
  delete operations.
- **Drush integration** — full CLI management of bans, patterns, and statistics.
- **Pluggable ban providers** — internal table or Drupal core Ban module.
- **Status report** — shows protection status on Drupal's status report page
  (`/admin/reports/status`).

## Requirements

- Drupal 10.3+ or 11
- PHP 8.3+
- (Optional) `geoip2/geoip2` composer package for IP geolocation
- (Optional) MaxMind GeoLite2-City database file

## Installation

```bash
composer require drupal/path_guardian

# Optional: IP geolocation support
composer require geoip2/geoip2

drush en path_guardian -y
drush cr
```

### GeoIP setup (optional)

1. Create a free account at [MaxMind](https://www.maxmind.com/en/geolite2/signup).
2. Go to **Account > Manage License Keys** and generate a license key.
3. Download `GeoLite2-City.mmdb` from **Download Databases** (GZIP format).
4. Decompress and place the `.mmdb` file on your server.
5. Configure the **absolute server path** in **Path Guardian settings > GeoIP**.

The path must be the one seen by PHP on the server, not the host machine path.
Leave the field empty to disable geolocation (the module works normally, the
Location column will show `-`).

**Example with DDEV:**

```bash
# Create the directory
mkdir -p web/sites/default/files/geoip

# Place the downloaded file
cp ~/Downloads/GeoLite2-City.mmdb web/sites/default/files/geoip/

# In the settings form, enter:
# /var/www/html/web/sites/default/files/geoip/GeoLite2-City.mmdb
```

**Example with a standard server:**

```bash
# Common location
sudo mkdir -p /var/lib/GeoIP
sudo cp GeoLite2-City.mmdb /var/lib/GeoIP/

# In the settings form, enter:
# /var/lib/GeoIP/GeoLite2-City.mmdb
```

## Configuration

Navigate to **Administration > Configuration > System > Path Guardian**
(`/admin/config/system/path-guardian`).

The admin interface uses **tabs** to separate concerns:

| Tab | Path | Description |
|-----|------|-------------|
| Settings | `/admin/config/system/path-guardian` | Module configuration |
| Banned IPs | `/admin/config/system/path-guardian/banned` | Manage banned IPs |
| Activity | `/admin/config/system/path-guardian/activity` | View activity logs |

### Settings

| Setting | Default | Description |
|---------|---------|-------------|
| Enabled | Yes | Global on/off switch |
| Ban provider | Internal | `internal` (dedicated table) or `core_ban` (Drupal Ban module) |
| Threshold | 5 | Suspicious requests before auto-ban |
| Time window | 3600s | Period in which attempts are counted |
| Ban duration | 0 (permanent) | Auto-ban duration in seconds (0 = permanent) |
| Patterns | 36 default patterns | One per line, comments with `#` |
| IP whitelist | 127.0.0.1, ::1 | IPs/CIDR ranges that are never blocked |
| GeoIP database path | (empty) | Absolute path to GeoLite2-City.mmdb |
| Ban message | Configurable HTML | Shown to banned IPs (403) |
| Block message | Configurable HTML | Shown on pattern match before ban (403) |

### Permissions

| Permission | Description |
|------------|-------------|
| `administer path_guardian` | Configure settings (patterns, thresholds, whitelist) |
| `manage path_guardian bans` | View, ban, and unban IP addresses |
| `view path_guardian reports` | View activity logs and statistics |

### Default patterns

The module ships with 36 patterns covering:

- **WordPress**: `wp-admin`, `wp-login`, `wp-content`, `wp-includes`, `wp-cron`,
  `wp-config`, `wp-json/wp`, `xmlrpc.php`
- **Magento**: `/admin_`, `/downloader`, `/magento_version`, `/skin/adminhtml`
- **PrestaShop**: `/prestashop`, `/modules/autoupgrade`
- **Joomla**: `/administrator/`, `/com_admin`, `/configuration.php.bak`
- **ASP.NET/IIS**: `.aspx`, `.asp`, `.ashx`, `/web.config`, `/elmah.axd`
- **Common probes**: `.env`, `.git/config`, `.sql`, `.bak`, `/phpinfo.php`,
  `/adminer.php`, `/phpmyadmin`, `/pma`, `/myadmin`, `/mysql`,
  `/db/phpmyadmin`, `/admin-dev`, `/admin123`

### Path normalization

The pattern matcher normalizes incoming paths before matching:

1. **Double slashes**: `//wp-admin` → `/wp-admin`
2. **Language prefixes**: `/fr/wp-admin` → `/wp-admin` (reads configured
   language prefixes from Drupal's `language.negotiation` settings)
3. **Scanner probe paths**: `/blog/wp-includes/...` → `/wp-includes/...`
   (strips common prefixes: `blog`, `web`, `wordpress`, `site`, `cms`, `new`,
   `old`, `test`, `temp`, `backup`)

The original (non-normalized) path is preserved in activity logs for forensic
review.

## Activity report

Navigate to **Administration > Configuration > System > Path Guardian > Activity**
(`/admin/config/system/path-guardian/activity`).

- Filter by IP, event type (Suspicious / Ban / Unban / Manual ban), and date
  range
- Sort by date, IP, or event type (clickable column headers)
- Bulk delete selected entries
- Clear all logs
- GeoIP location column (when configured)
- Paginated (50 entries per page)

## Banned IPs management

Navigate to **Administration > Configuration > System > Path Guardian > Banned IPs**
(`/admin/config/system/path-guardian/banned`).

- View all banned IPs with location, reason, ban date, and expiration
- Ban individual IPs or CIDR ranges with optional duration
- Bulk unban selected IPs
- Per-row unban link (confirm form)
- Expired bans are cleaned up automatically via cron

## Drush commands

| Command | Alias | Description |
|---------|-------|-------------|
| `path-guardian:status` | `pgrdn:status` | Show module status |
| `path-guardian:list-banned` | `pgrdn:list` | List banned IPs with location and expiration |
| `path-guardian:ban <ip> [--duration=N]` | `pgrdn:ban` | Ban an IP or CIDR range (optionally for N seconds) |
| `path-guardian:unban <ip>` | `pgrdn:unban` | Unban an IP or CIDR range |
| `path-guardian:patterns` | `pgrdn:patterns` | List active patterns |
| `path-guardian:stats` | `pgrdn:stats` | Show statistics |

### Examples

```bash
# Ban a single IP permanently
drush pgrdn:ban 203.0.113.50

# Ban a CIDR range for 24 hours
drush pgrdn:ban 203.0.113.0/24 --duration=86400

# List all banned IPs (with location and expiration)
drush pgrdn:list

# View statistics
drush pgrdn:stats

# Unban an IP
drush pgrdn:unban 203.0.113.50

# Show module status
drush pgrdn:status
```

## Architecture

```
Request --> PathGuardianMiddleware (pri 260)
              |
              +--> Whitelisted? --> pass through
              +--> Already banned? --> 403 (+ check expiration & CIDR)
              +--> Normalize path (slashes, langcode, probe prefixes)
              +--> Pattern match? --> No --> pass through
              +--> Yes --> flood.register()
              |      +--> Under threshold --> 403 (no ban)
              |      +--> Over threshold --> ban (with expiration) + 403
              |
         BanMiddleware (pri 250, core)
              |
         PageCache (pri 200)
              |
         Full Drupal bootstrap (pri 100)
```

### Ban providers

The module uses a pluggable `BanProviderInterface` with two implementations:

- **InternalBanProvider** (default): Uses a dedicated `path_guardian_ban` table.
  Supports ban expiration, CIDR ranges, and stores ban reason/timestamp.
  Independent of any other module.
- **CoreBanProvider**: Delegates to Drupal's core Ban module
  (`ban.ip_manager`). Does not support expiration or CIDR. Note: the Ban module
  is deprecated in Drupal 11.

The active provider is resolved at container compilation time by the
`PathGuardianServiceProvider`, which reads `ban_provider` from the config sync
directory or falls back to the module's default config.

### Database schema

**`path_guardian_ban`** — banned IPs:

| Column | Type | Description |
|--------|------|-------------|
| `iid` | serial | Primary key |
| `ip` | varchar(43) | IP address or CIDR range |
| `reason` | varchar(255) | Ban reason (nullable) |
| `created` | int | Unix timestamp |
| `expires` | int | Expiration timestamp (NULL = permanent) |

**`path_guardian_log`** — activity log:

| Column | Type | Description |
|--------|------|-------------|
| `lid` | serial | Primary key |
| `ip` | varchar(40) | IP address |
| `path` | varchar(2048) | Requested path |
| `pattern` | varchar(255) | Matched pattern (nullable) |
| `event_type` | varchar(32) | `suspicious`, `ban`, `unban`, `manual_ban` |
| `user_agent` | varchar(512) | User-Agent header (nullable) |
| `created` | int | Unix timestamp |

### Cron

The module's `hook_cron()` automatically:

- Cleans up expired bans (InternalBanProvider only)
- Removes activity log entries older than 30 days

### Uninstall

On uninstall (`hook_uninstall`), the module cleans up its State API counters
(`path_guardian.total_banned`, `path_guardian.total_blocked`). Database tables
are dropped automatically by Drupal.

## API

### Services

| Service | Class | Description |
|---------|-------|-------------|
| `path_guardian.ban_provider` | `BanProviderInterface` | Ban/unban IPs, check ban status |
| `path_guardian.pattern_matcher` | `PatternMatcherInterface` | URL pattern matching with normalization |
| `path_guardian.activity_logger` | `ActivityLoggerInterface` | Activity logging, statistics, cleanup |
| `path_guardian.geoip_resolver` | `GeoIpResolver` | IP geolocation (country/city) |

### Extending

**Custom ban provider:** Implement `BanProviderInterface` and override the
`path_guardian.ban_provider` service definition in your module's
`ServiceProvider`:

```php
// src/MyModuleServiceProvider.php
public function alter(ContainerBuilder $container): void {
  $definition = $container->getDefinition('path_guardian.ban_provider');
  $definition->setClass(MyCustomBanProvider::class);
  $definition->setArguments([new Reference('my_service')]);
}
```

### Hooks

| Hook | Description |
|------|-------------|
| `hook_help()` | Help page at `/admin/help/path_guardian` |
| `hook_requirements()` | Status report integration (enabled/disabled, counters) |
| `hook_cron()` | Expired bans + old logs cleanup |
| `hook_schema()` | `path_guardian_ban` and `path_guardian_log` tables |
| `hook_uninstall()` | State API cleanup |

## Testing

The module includes unit, kernel, and functional tests:

```bash
# Run all tests
phpunit web/modules/custom/path_guardian

# Run only unit tests
phpunit web/modules/custom/path_guardian/tests/src/Unit

# Run only kernel tests
phpunit web/modules/custom/path_guardian/tests/src/Kernel

# Run only functional tests
phpunit web/modules/custom/path_guardian/tests/src/Functional
```

### Test coverage

| Test | Type | Covers |
|------|------|--------|
| `IpUtilsTest` | Unit | CIDR matching, IP/CIDR validation |
| `PatternMatcherTest` | Unit | Pattern matching, path normalization |
| `PathGuardianMiddlewareTest` | Unit | Middleware logic, ban duration, flood, state counters |
| `GeoIpResolverTest` | Unit | GeoIP fallback behavior, caching |
| `InternalBanProviderTest` | Kernel | Ban/unban, expiration, CIDR, cleanup |
| `ActivityLoggerKernelTest` | Kernel | Logging, statistics, delete, cleanup |
| `PathGuardianSettingsFormTest` | Functional | Config, form fields, validation |
| `PathGuardianNavigationTest` | Functional | Permissions, routes, ban/unban forms, CIDR |
| `BannedIpListTest` | Functional | Tableselect, bulk unban, expires column |
| `ActivityReportTest` | Functional | Filters, bulk delete, clear all, sorting |

## Similar modules

- [Advanced Ban](https://www.drupal.org/project/advban) — Expirable bans and
  ranges, but no path-based auto-detection.
- [Perimeter](https://www.drupal.org/project/perimeter) — Bans on first access,
  no threshold, minimally maintained.
- [Autoban](https://www.drupal.org/project/autoban) — Analyses watchdog logs
  post-hoc, requires dblog.
- [Antibot](https://www.drupal.org/project/antibot) — Focuses on form spam,
  not path scanning.

## License

GPL-2.0-or-later
