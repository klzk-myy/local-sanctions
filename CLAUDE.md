# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

This is a sanctions list search application that stores and searches entities from [OpenSanctions](https://www.opensanctions.org/). Data is downloaded as NDJSON and imported into MySQL.

## Architecture

### Database (Two-Tier Design)

**matches table** - Searchable fields optimized for queries:
- name, dob, id_number, country

**entities table** - Full JSON data with foreign key to matches:
- match_id (FK), schema_type, caption, full_json (JSON), dataset, is_target

The JOIN between matches and entities is used for search results display.

### Key Files

| File | Purpose |
|------|---------|
| `index.php` | Main search page with form and paginated results |
| `lib/search.php` | Search functions: `searchMatches()`, `getEntityFullJson()` |
| `lib/db.php` | Database connection singleton `getDB()` |
| `api/search.php` | REST API endpoint returning JSON |
| `setup/sync.php` | Incremental sync page - compares downloaded data with DB |
| `setup/start_compare.php` | Background comparison worker (AJAX-driven) |
| `setup/progress_status.php` | Live progress UI for comparison |
| `setup/etl.php` | Initial bulk import from NDJSON to MySQL |

### Data Flow

1. **Download**: `sync.php` downloads latest `targets.nested.json` from OpenSanctions
2. **Compare**: `start_compare.php` compares downloaded file against database (batch processing, 500 records/batch)
3. **Apply**: Changes are shown and user approves before database is modified
4. **Search**: `index.php` searches `matches` table with JOIN to `entities`

## Development

### Running Tests
Playwright is installed for browser testing. Tests are in `node_modules/` (not in project root).

### Database
- Host: localhost
- Database: sanctions_db
- Credentials: Hardcoded in `lib/db.php` and `setup/etl.php`

### Important Notes

- `lib/search.php` and `setup/etl.php` both have duplicate `extractDOB()`, `extractID()`, `extractCountry()` helper functions
- The ETL script (`etl.php`) imports from `targets.nested.json.1` (note the `.1` suffix)
- Incremental sync compares by computing MD5 hash of `full_json` against new data
- Comparison progress is tracked via JSON files in `setup/` directory
