# Logical Faults Fix — Design Specification

## Overview

Fix four logical faults in the sanctions list search application:
1. Caption collision bug causing duplicate entries
2. Stale matches table on entity updates
3. LIKE wildcard injection in search
4. No deletion detection for removed sanctions

## Database Schema Changes

**File: `setup/schema.sql`**

Add to `entities` table:
```sql
external_id VARCHAR(100) UNIQUE COMMENT 'OpenSanctions stable ID',
INDEX idx_external_id (external_id)
```

**Non-breaking change.** Existing records will have `external_id = NULL` until next sync.

---

## Sync Comparison Logic

**File: `setup/start_compare.php`**

Change lookup from caption-based to external_id-based:

```php
// Before
$sql = "SELECT id, match_id, caption, md5(full_json) as hash 
        FROM entities WHERE caption IN ($placeholders)";
$existing[$row['caption']] = $row;

// After
$sql = "SELECT id, match_id, external_id, caption, md5(full_json) as hash 
        FROM entities WHERE external_id IN ($placeholders)";
$existing[$row['external_id']] = $row;
```

- New records store `external_id` from `$record['id']`
- Updates matched by `external_id` instead of caption

---

## Apply Changes — Update Both Tables

**File: `setup/sync.php`**

For updates, extract fields from new JSON and sync to both tables:

```php
} elseif ($change['type'] === 'updated') {
    $props = $change['properties'] ?? [];
    $newName = $change['caption'];
    $newDob = extractDOB($props);
    $newIdNumber = extractID($props);
    $newCountry = extractCountry($props);

    $updateMatch = $db->prepare(
        "UPDATE matches SET name = ?, dob = ?, id_number = ?, country = ? WHERE id = ?"
    );
    $updateMatch->bind_param('ssssi', $newName, $newDob, $newIdNumber, $newCountry, $change['match_id']);
    $updateMatch->execute();

    $updateEntity = $db->prepare("UPDATE entities SET full_json = ? WHERE id = ?");
    $updateEntity->bind_param('si', $change['new_json'], $change['entity_id']);
    $updateEntity->execute();
}
```

---

## Hard Delete Detection

**File: `setup/start_compare.php`**

After processing all records, detect entities in DB that no longer exist in downloaded file:

```php
// After main batch loop, in processBatch():
$sql = "SELECT id, match_id, external_id FROM entities WHERE external_id IS NOT NULL";
$allExternalIds = $db->query($sql)->fetch_all(MYSQLI_ASSOC);
$seenIds = array_column($batch, 'id');

foreach ($allExternalIds as $entity) {
    if (!in_array($entity['external_id'], $seenIds)) {
        $result['deleted'][] = [
            'type' => 'deleted',
            'entity_id' => $entity['id'],
            'match_id' => $entity['match_id'],
            'external_id' => $entity['external_id']
        ];
    }
}
```

**File: `setup/sync.php`**

Handle deletion in applyChanges():

```php
} elseif ($change['type'] === 'deleted') {
    $deleteEntity = $db->prepare("DELETE FROM entities WHERE id = ?");
    $deleteEntity->bind_param('i', $change['entity_id']);
    $deleteEntity->execute();

    $deleteMatch = $db->prepare("DELETE FROM matches WHERE id = ?");
    $deleteMatch->bind_param('i', $change['match_id']);
    $deleteMatch->execute();
}
```

---

## LIKE Wildcard Escaping

**File: `lib/search.php`**

Escape LIKE wildcards to prevent unintended matches:

```php
// Before
$values[] = '%' . $db->escape_string($params['name']) . '%';

// After
$escaped = $db->escape_string($params['name']);
$escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $escaped);
$values[] = '%' . $escaped . '%';
```

This preserves intentional wildcards while making unintended ones literal.

---

## Files to Modify

| File | Changes |
|------|---------|
| `setup/schema.sql` | Add `external_id` column and index |
| `setup/start_compare.php` | Match on `external_id`, detect deletions |
| `setup/sync.php` | Update `matches` on changes, handle deletes |
| `lib/search.php` | Escape LIKE wildcards |

## Testing Considerations

- Verify new records get `external_id` populated
- Verify updates sync both `matches` and `entities`
- Verify deleted records are removed from both tables
- Verify search for `100%` matches literal `100%`, not `100x`
