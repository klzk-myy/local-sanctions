# Sanctions List Search Application

A web-based sanctions list search application using OpenSanctions data, designed for BNM-regulated non-bank financial institutions.

## Overview

This application downloads, imports, and allows searching of sanctions list data from [OpenSanctions](https://www.opensanctions.org/). It provides both a web UI and REST API for searching entities.

## BNM Compliance

This application is designed to meet **Bank Negara Malaysia (BNM)** requirements for non-bank financial institutions. The consolidated OpenSanctions dataset includes:

- UN Security Council Sanctions (mandatory)
- OFAC SDN + Consolidated Sanctions
- EU, UK, Australia, Canada sanctions
- FATF-aligned lists

## Architecture

### Database (Two-Tier Design)

| Table | Purpose |
|-------|---------|
| `matches` | Searchable fields: name, dob, id_number, country |
| `entities` | Full JSON data with FK to matches |

### Key Files

| File | Purpose |
|------|---------|
| `index.php` | Main search page with paginated results |
| `api/search.php` | REST API endpoint (JSON) |
| `lib/search.php` | Search functions |
| `lib/db.php` | Database connection singleton |
| `lib/extraction.php` | Shared extraction functions (DOB, ID, country) |
| `setup/sync.php` | Download + compare new data |
| `setup/start_compare.php` | Comparison worker (AJAX) |
| `setup/progress_status.php` | Live progress UI |
| `setup/etl.php` | Initial bulk import |
| `setup/import.php` | Web import admin page |
| `config.php` | All configuration constants |

## API Reference

### Endpoint

```
GET /api/search.php
```

### Parameters

| Parameter | Alias | Description | Example |
|-----------|-------|-------------|---------|
| `q` | `name` | Name search (partial match) | `q=Ivan` |
| `dob` | - | Date of birth (exact) | `dob=1952-10-07` |
| `id` | `id_number` | ID number (exact) | `id=123456` |
| `country` | - | Country code (exact) | `country=RU` |
| `page` | - | Page number (default: 1) | `page=2` |
| `per_page` | - | Results per page (default: 10, max: 100) | `per_page=50` |

### Response

```json
{
  "success": true,
  "data": {
    "matches": [
      {
        "id": 1,
        "name": "IVAN PETROV",
        "caption": "IVAN PETROV",
        "schema_type": "Person",
        "dob": "1952-10-07",
        "id_number": "123456",
        "country": "RU",
        "dataset": "us_ofac_sdn",
        "is_target": true
      }
    ],
    "total": 593,
    "page": 1,
    "per_page": 10,
    "total_pages": 60
  }
}
```

### Example Requests

```bash
# Search by name
curl "http://localhost/api/search.php?q=Ivan"

# Search with pagination
curl "http://localhost/api/search.php?q=Ivan&page=2&per_page=20"

# Combined search
curl "http://localhost/api/search.php?q=Ivan&country=RU&dob=1952-10-07"

# Search by ID number
curl "http://localhost/api/search.php?id=123456"
```

## Configuration

All configuration is centralized in `config.php`:

```php
// Database
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', 'Klzk@9199');
define('DB_NAME', 'sanctions_db');

// OpenSanctions
define('OPENSANCTIONS_BASE_URL', 'https://www.opensanctions.org/datasets/sanctions/');
define('OPENSANCTIONS_DATASET_PATTERN', 'https://data.opensanctions.org/datasets/%s/sanctions/targets.nested.json');

// File paths
define('SETUP_DIR', __DIR__ . '/setup');
define('LOCAL_NEW_FILE', SETUP_DIR . '/targets.nested.new.json');
define('LOCAL_ETL_FILE', dirname(__DIR__) . '/targets.nested.json.1');

// Batch sizes
define('ETL_BATCH_SIZE', 1000);
define('COMPARE_BATCH_SIZE', 500);
define('MAX_CHANGES_TO_STORE', 100);
```

## Data Flow

```
┌─────────────────────────────────────────────────────────────┐
│ OpenSanctions (targets.nested.json)                         │
│ https://data.opensanctions.org/datasets/{date}/...          │
└─────────────────┬───────────────────────────────────────────┘
                  │
                  ▼
┌─────────────────────────────────────────────────────────────┐
│ setup/etl.php - Initial bulk import                         │
│ - Reads targets.nested.json.1                               │
│ - Batch inserts (1000 records/batch)                        │
│ - Extracts: name, dob, id_number, country                   │
│ - Stores full JSON in entities table                         │
└─────────────────┬───────────────────────────────────────────┘
                  │
                  ▼
┌─────────────────────────────────────────────────────────────┐
│ Database: matches + entities tables                         │
│ - matches: searchable fields (name, dob, id, country)       │
│ - entities: full JSON with FK to matches                    │
└─────────────────┬───────────────────────────────────────────┘
                  │
                  ▼
┌─────────────────────────────────────────────────────────────┐
│ Incremental Sync (setup/sync.php)                           │
│ 1. Download latest targets.nested.new.json                 │
│ 2. Compare with database (batch 500 records)                │
│ 3. Show changes (new/updated) for approval                  │
│ 4. Apply approved changes                                    │
└─────────────────────────────────────────────────────────────┘
                  │
                  ▼
┌─────────────────────────────────────────────────────────────┐
│ Search: index.php (web) or api/search.php (REST)            │
│ - Full-text name search (LIKE)                               │
│ - Exact match: dob, id_number, country                       │
│ - Pagination (max 100 per page)                             │
└─────────────────────────────────────────────────────────────┘
```

## Setup & Installation

### Requirements

- PHP 8.0+
- MySQL 5.7+
- PHP mysqli extension
- Web server (Apache/Nginx)

### Database Setup

```bash
mysql -u root -p < setup/schema.sql
```

### Initial Import

```bash
php setup/etl.php
```

### Configure Web Server

Point document root to application directory. Example Apache config:

```apache
<VirtualHost *:80>
    ServerName ztp.schnellnetz.com
    DocumentRoot /www/wwwroot/ztp.schnellnetz.com
    <Directory /www/wwwroot/ztp.schnellnetz.com>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

## Testing

```bash
# Run all tests
php tests/unit/extraction.test.php   # 35 tests - ETL extraction functions
php tests/unit/config.test.php       # 31 tests - Configuration constants
php tests/unit/api.test.php         # 46 tests - API parameter handling
node tests/e2e/search-flow.test.js  # 10 tests - Search UI flow
node tests/e2e/sync-flow.test.js    #  9 tests - Sync UI flow
node tests/e2e/import-flow.test.js  #  6 tests - Import UI flow
```

**Total: 137 tests**

## Pages

| URL | Purpose |
|-----|---------|
| `/index.php` | Main search interface |
| `/api/search.php` | REST API |
| `/setup/sync.php` | Incremental data sync |
| `/setup/progress_status.php` | Comparison progress |
| `/setup/import.php` | Bulk import admin |

## Known Limitations

1. **ETL vs Sync field extraction** - ETL checks more ID fields than sync
2. **No authentication** - All pages are publicly accessible
3. **No CSRF protection** - Forms lack CSRF tokens

## Security Notes

- Database credentials are in `config.php` (not in web root)
- Search uses prepared statements (SQL injection protected)
- Name search properly escapes LIKE wildcards (`%`, `_`)
- JSON output uses `JSON_UNESCAPED_UNICODE`

## Data Integrity

- Entity matching uses OpenSanctions stable `external_id` (not name/caption)
- Updates sync both `matches` and `entities` tables
- Hard deletes remove entities that no longer appear in OpenSanctions data
